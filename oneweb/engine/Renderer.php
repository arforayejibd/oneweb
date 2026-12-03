<?php

namespace OneWeb\Engine;

class Renderer {
    private string $viewsDir;
    private bool $isJsonResponse = false;

    public function __construct(string $viewsDir) {
        $this->viewsDir = rtrim($viewsDir, '/\\');
    }

    public function isJsonResponse(): bool {
        return $this->isJsonResponse;
    }

    public function renderNodes(array $nodes, array &$context, bool $isRoot = true): string {
        if ($isRoot) {
            $this->bootstrapContext($context);
        }

        // Check for @layout directive at top level
        if ($isRoot) {
            $layoutFile = null;
            foreach ($nodes as $n) {
                if ($n['type'] === 'LayoutNode') {
                    $layoutFile = $n['file'];
                    break;
                }
            }
            if ($layoutFile !== null) {
                $html = $this->renderWithLayout($nodes, $layoutFile, $context);
                $html = $this->applyAutoFormInference($html);
                $this->cleanupFlashAfterRender($context);
                return $html;
            }
        }

        $html = $this->renderNodeList($nodes, $context);

        if ($isRoot) {
            $html = $this->applyAutoFormInference($html);
            $this->cleanupFlashAfterRender($context);
        }

        return $html;
    }

    private function bootstrapContext(array &$context): void {
        unset($GLOBALS['_oneweb_seo']);
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }

        if (!isset($context['auth'])) {
            $user = $_SESSION['user'] ?? null;
            if (is_array($user)) {
                unset($user['password'], $user['password_hash']);
            }
            $context['auth'] = [
                'check' => !empty($user),
                'guest' => empty($user),
                'user'  => $user,
            ];
        }

        if (!isset($context['request'])) {
            $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            $req = array_merge($_GET, [
                'query'  => $_GET,
                'post'   => $_POST,
                'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
                'path'   => $uriPath,
                'uri'    => $_SERVER['REQUEST_URI'] ?? '/',
                'page'   => max(1, (int)($_GET['page'] ?? 1)),
            ]);
            $context['request'] = $req;
        }

        if (!isset($context['params'])) {
            $context['params'] = [];
        }

        if (!isset($context['old'])) {
            $context['old'] = $_SESSION['_oneweb_old'] ?? [];
        }

        if (!isset($context['errors'])) {
            $context['errors'] = $_SESSION['_oneweb_errors'] ?? [];
        }

        if (!isset($context['flash'])) {
            $context['flash'] = [
                'success' => $_SESSION['_oneweb_flash_success'] ?? null,
                'error'   => $_SESSION['_oneweb_flash_error'] ?? null,
            ];
        }

        if (!isset($context['app'])) {
            $cfg = Database::loadConfigFromOneFile();
            $context['app'] = [
                'name' => $cfg['name'] ?? 'OneWeb',
                'url'  => $cfg['url'] ?? '/',
                'env'  => $cfg['env'] ?? 'development',
            ];
        }

        if (!isset($context['cart'])) {
            $context['cart'] = Cart::summary();
        }

        if (!isset($context['wishlist'])) {
            $context['wishlist'] = Cart::wishlistSummary();
        }

        if (!isset($context['bookmarks'])) {
            $context['bookmarks'] = Editorial::bookmarkSummary();
        }

        if (!isset($context['reacted'])) {
            $context['reacted'] = $_SESSION['_oneweb_reacted'] ?? [];
        }
    }

    private function cleanupFlashAfterRender(array &$context): void {
        unset($_SESSION['_oneweb_old'], $_SESSION['_oneweb_errors']);
    }

    private function renderWithLayout(array $nodes, string $layoutFile, array &$context): string {
        $sections = $context['_sections'] ?? [];
        $looseContent = '';

        foreach ($nodes as $node) {
            if ($node['type'] === 'LayoutNode') {
                continue;
            }
            if ($node['type'] === 'SectionNode') {
                if (!empty($node['inline'])) {
                    $sections[$node['name']] = $this->evaluateStringWithContext((string)($node['value'] ?? ''), $context);
                } else {
                    $sections[$node['name']] = $this->renderNodeList($node['children'], $context);
                }
                continue;
            }
            // Execute side-effect / content nodes outside @section (like @set, @fetch, @query, @protect)
            $looseContent .= $this->renderNodeList([$node], $context);
        }

        if (!isset($sections['content']) && trim($looseContent) !== '') {
            $sections['content'] = $looseContent;
        }

        $layoutPath = $this->resolveLayoutPath($layoutFile);
        if (!$layoutPath || !file_exists($layoutPath)) {
            return "<!-- Layout Error: Layout '{$layoutFile}' not found -->" . ($sections['content'] ?? $looseContent);
        }

        $layoutSource = file_get_contents($layoutPath);
        $layoutTokens = Lexer::tokenize($layoutSource);
        $layoutAst = Parser::parse($layoutTokens);

        $context['_sections'] = $sections;
        $renderedLayout = $this->renderNodeList($layoutAst, $context);
        $cleanLayout = htmlspecialchars(trim((string)preg_replace('/\.one$/i', '', basename($layoutFile))), ENT_QUOTES, 'UTF-8');
        if ($cleanLayout !== '' && stripos($renderedLayout, 'data-oneweb-layout=') === false) {
            $renderedLayout = preg_replace('/<body(\s|>)/i', '<body data-oneweb-layout="' . $cleanLayout . '"$1', $renderedLayout, 1) ?? $renderedLayout;
        }
        return $renderedLayout;
    }

    private function renderNodeList(array $nodes, array &$context): string {
        $html = '';

        foreach ($nodes as $node) {
            if ($this->isJsonResponse) {
                break;
            }

            switch ($node['type']) {
                case 'TextNode':
                    $html .= $node['value'];
                    break;

                case 'VarNode':
                    $val = $this->evaluateExpression($node['expression'], $context);
                    if (is_array($val) || is_object($val)) {
                        $val = json_encode($val, JSON_UNESCAPED_UNICODE);
                    }
                    $html .= htmlspecialchars((string)($val ?? ''), ENT_QUOTES, 'UTF-8');
                    break;

                case 'RawVarNode':
                    $val = $this->evaluateExpression($node['expression'], $context);
                    $html .= (string)($val ?? '');
                    break;

                case 'SetNode':
                    $context[$node['name']] = $this->evaluateExpression($node['expression'], $context);
                    break;

                case 'ProtectNode':
                    $user = $context['auth']['user'] ?? null;
                    $isAuth = !empty($context['auth']['check']) || !empty($user);
                    $requiredRole = $node['role'] ?? null;
                    $roleAuthorized = true;

                    if ($isAuth && !empty($requiredRole)) {
                        $allowedRoles = array_map(fn($r) => strtolower(trim($r)), explode(',', $requiredRole));
                        $userRole = strtolower((string)(is_array($user) ? ($user['role'] ?? '') : ($user->role ?? '')));
                        $roleAuthorized = $userRole !== '' && in_array($userRole, $allowedRoles, true);
                    }

                    if (!$isAuth || !$roleAuthorized) {
                        $redirectTarget = $node['redirect'] ?? '/login';
                        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                            @session_start();
                        }
                        $_SESSION['_oneweb_flash_error'] = !$isAuth
                            ? 'Please sign in to access this page.'
                            : 'You do not have permission to access this page.';
                        if (!defined('ONEWEB_TEST_MODE') && !headers_sent()) {
                            header("Location: " . $redirectTarget);
                            exit;
                        }
                        throw new \RuntimeException("ONEWEB_REDIRECT:" . $redirectTarget);
                    }
                    break;

                case 'RoleNode':
                    $user = $context['auth']['user'] ?? null;
                    $allowedRoles = array_map(fn($r) => strtolower(trim($r)), explode(',', (string)($node['roles'] ?? '')));
                    $userRole = strtolower((string)(is_array($user) ? ($user['role'] ?? '') : ($user->role ?? '')));
                    if ($userRole !== '' && in_array($userRole, $allowedRoles, true)) {
                        if (!empty($node['children'])) {
                            $html .= $this->renderNodeList($node['children'], $context);
                        }
                    } elseif (!empty($node['elseChildren'])) {
                        $html .= $this->renderNodeList($node['elseChildren'], $context);
                    }
                    break;

                case 'MailNode':
                    $to = $this->evaluateStringWithContext((string)($node['to'] ?? ''), $context);
                    $subject = $this->evaluateStringWithContext((string)($node['subject'] ?? 'Notification'), $context);
                    $mailBody = !empty($node['children']) ? $this->renderNodeList($node['children'], $context) : '';
                    Mailer::send($to, $subject, $mailBody);
                    break;

                case 'HttpNode':
                    $method = strtoupper((string)($node['method'] ?? 'GET'));
                    $varName = (string)($node['var'] ?? 'http_response');
                    $url = $this->evaluateStringWithContext((string)($node['url'] ?? ''), $context);
                    $body = isset($node['body']) ? $this->evaluateStringWithContext((string)$node['body'], $context) : null;
                    $headers = $body !== null ? ['Content-Type' => 'application/json'] : [];
                    $res = HttpClient::request($method, $url, $headers, $body);
                    $context[$varName] = $res['json'] !== null ? $res['json'] : $res['body'];
                    $context[$varName . '_status'] = $res['status'];
                    $context[$varName . '_ok'] = $res['ok'];
                    break;

                case 'JsonNode':
                    $val = $this->evaluateExpression($node['expression'], $context);
                    $this->isJsonResponse = true;
                    if (!headers_sent()) {
                        header('Content-Type: application/json; charset=utf-8');
                    }
                    return json_encode($val, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

                case 'XmlNode':
                    $xmlOut = !empty($node['children']) ? $this->renderNodeList($node['children'], $context) : '';
                    $this->isJsonResponse = true;
                    if (!headers_sent()) {
                        header('Content-Type: application/xml; charset=utf-8');
                    }
                    return trim($xmlOut);

                case 'PublishDueNode':
                    Editorial::publishDue((string)($node['table'] ?? 'posts'));
                    break;

                case 'SectionNode':
                    // When encountered outside @layout context
                    if (empty($node['inline']) && !empty($node['children'])) {
                        $html .= $this->renderNodeList($node['children'], $context);
                    }
                    break;

                case 'YieldNode':
                    $secName = $node['name'];
                    $sections = $context['_sections'] ?? [];
                    if (array_key_exists($secName, $sections)) {
                        $html .= $sections[$secName];
                    } else {
                        $html .= $this->evaluateStringWithContext((string)($node['default'] ?? ''), $context);
                    }
                    break;

                case 'AuthNode':
                    $isAuth = !empty($context['auth']['check']);
                    if ($isAuth && !empty($node['children'])) {
                        $html .= $this->renderNodeList($node['children'], $context);
                    }
                    break;

                case 'GuestNode':
                    $isAuth = !empty($context['auth']['check']);
                    if (!$isAuth && !empty($node['children'])) {
                        $html .= $this->renderNodeList($node['children'], $context);
                    }
                    break;

                case 'TryCatchNode':
                    try {
                        $html .= $this->renderNodeList($node['tryChildren'], $context);
                    } catch (\Throwable $e) {
                        if (str_starts_with($e->getMessage(), 'ONEWEB_REDIRECT:')) {
                            throw $e;
                        }
                        $catchVar = $node['catchVar'] ?? 'error';
                        $catchContext = $context;
                        $catchContext[$catchVar] = $e->getMessage();
                        if (!empty($node['catchChildren'])) {
                            $html .= $this->renderNodeList($node['catchChildren'], $catchContext);
                        }
                    }
                    break;

                case 'QueryNode':
                    $variable = $node['variable'] ?? $node['table'];
                    $table = $node['table'];
                    $whereParts = [];
                    $whereParams = [];

                    if (!empty($node['where'])) {
                        $whereParts[] = '( ' . $this->buildSafeWhereFromTemplate($node['where'], $context, $whereParams) . ' )';
                    }

                    if (!empty($node['matches']) && is_array($node['matches'])) {
                        foreach ($node['matches'] as $mIdx => $matchSpec) {
                            $col = preg_replace('/[^a-zA-Z0-9_.]/', '', (string)($matchSpec['col'] ?? ''));
                            $rawExpr = (string)($matchSpec['expr'] ?? '');
                            if ($col === '' || $rawExpr === '') continue;
                            $mVal = $this->evalDynamicExprOrLiteral($rawExpr, $context);
                            if ($mVal !== null && trim((string)$mVal) !== '') {
                                $pKey = ':qm' . $mIdx;
                                $whereParts[] = "{$col} = {$pKey}";
                                $whereParams[$pKey] = $mVal;
                            }
                        }
                    }

                    if (!empty($node['searchExpr']) && !empty($node['searchCols'])) {
                        $sVal = trim((string)($this->evalDynamicExprOrLiteral((string)$node['searchExpr'], $context) ?? ''));
                        if ($sVal !== '') {
                            $orBranches = [];
                            foreach ($node['searchCols'] as $sIdx => $sColRaw) {
                                $sCol = preg_replace('/[^a-zA-Z0-9_.]/', '', (string)$sColRaw);
                                if ($sCol === '') continue;
                                $pKey = ':qs' . $sIdx;
                                $orBranches[] = "{$sCol} LIKE {$pKey}";
                                $whereParams[$pKey] = '%' . $sVal . '%';
                            }
                            if (!empty($orBranches)) {
                                $whereParts[] = '( ' . implode(' OR ', $orBranches) . ' )';
                            }
                        }
                    }

                    if (!empty($node['byExpr'])) {
                        $byVal = trim((string)($this->evalDynamicExprOrLiteral((string)$node['byExpr'], $context) ?? ''));
                        if ($byVal === '') {
                            $whereParts[] = '1 = 0';
                        } elseif (ctype_digit($byVal)) {
                            $whereParts[] = '( slug = :owby0 OR id = :owby1 )';
                            $whereParams[':owby0'] = $byVal;
                            $whereParams[':owby1'] = (int)$byVal;
                        } else {
                            $whereParts[] = 'slug = :owby0';
                            $whereParams[':owby0'] = $byVal;
                        }
                    }

                    $whereSql = !empty($whereParts) ? implode(' AND ', $whereParts) : null;

                    $records = $this->executeQueryNode($table, $whereSql, $whereParams, $node, $context);

                    if (!empty($node['paginate'])) {
                        $context[$variable] = $records['data'];
                        $context['pagination'] = $records;
                        $context[$variable . '_pagination'] = $records;
                    } else {
                        $context[$variable] = $records;
                    }

                    if (!empty($node['children'])) {
                        $html .= $this->renderNodeList($node['children'], $context);
                    }
                    break;

                case 'ForeachNode':
                    $arrayVal = $this->evaluateExpression($node['array'], $context);
                    $items = is_array($arrayVal) ? $arrayVal : ($arrayVal instanceof \Traversable ? iterator_to_array($arrayVal) : []);
                    $total = count($items);

                    if ($total === 0) {
                        if (!empty($node['emptyChildren'])) {
                            $html .= $this->renderNodeList($node['emptyChildren'], $context);
                        }
                        break;
                    }

                    $itemVar = $node['item'];
                    $keyVar = $node['key'] ?? null;
                    $i = 0;
                    foreach ($items as $k => $elem) {
                        $loopContext = $context;
                        $loopContext[$itemVar] = $elem;
                        if ($keyVar !== null) {
                            $loopContext[$keyVar] = $k;
                        }
                        $loopMeta = [
                            'index'     => $i + 1,
                            'index0'    => $i,
                            'first'     => $i === 0,
                            'last'      => $i === ($total - 1),
                            'count'     => $total,
                            'remaining' => $total - ($i + 1),
                            'even'      => (($i + 1) % 2) === 0,
                            'odd'       => (($i + 1) % 2) !== 0,
                        ];
                        $loopContext['loop'] = $loopMeta;
                        $loopContext['_loop'] = $loopMeta;
                        $html .= $this->renderNodeList($node['children'], $loopContext);
                        $i++;
                    }
                    break;

                case 'IfNode':
                    $branches = $node['branches'] ?? [
                        ['condition' => $node['condition'], 'children' => $node['ifChildren'] ?? []]
                    ];
                    $matched = false;
                    foreach ($branches as $branch) {
                        if ($this->evaluateCondition($branch['condition'], $context)) {
                            $html .= $this->renderNodeList($branch['children'], $context);
                            $matched = true;
                            break;
                        }
                    }
                    if (!$matched && !empty($node['elseChildren'])) {
                        $html .= $this->renderNodeList($node['elseChildren'], $context);
                    }
                    break;

                case 'IncludeNode':
                    $filename = $node['file'];
                    $filePath = $this->resolveIncludePath($filename);
                    if ($filePath && file_exists($filePath)) {
                        $includeSource = file_get_contents($filePath);
                        $tokens = Lexer::tokenize($includeSource);
                        $astNodeList = Parser::parse($tokens);
                        $incContext = $context;
                        if (!empty($node['with']) && is_array($node['with'])) {
                            foreach ($node['with'] as $wKey => $wVal) {
                                $incContext[$wKey] = is_string($wVal) ? $this->evaluateStringWithContext($wVal, $context) : $wVal;
                            }
                        }
                        $html .= $this->renderNodeList($astNodeList, $incContext);
                        // Only propagate shared auth & layout sections back to parent scope
                        if (isset($incContext['auth'])) {
                            $context['auth'] = $incContext['auth'];
                        }
                        if (isset($incContext['_sections'])) {
                            $context['_sections'] = $incContext['_sections'];
                        }
                    } else {
                        $html .= "<!-- Include Error: Template '{$filename}' not found -->";
                    }
                    break;

                case 'FormNode':
                    $actionType = strtolower($node['actionType']);
                    $table = $node['table'] ?? '';
                    if ($table === '' && in_array($actionType, ['login', 'register'], true)) {
                        $table = 'users';
                    }
                    $where = !empty($node['where']) ? $this->evaluateStringWithContext($node['where'], $context) : '';
                    $redirectRaw = !empty($node['redirect']) ? $this->evaluateStringWithContext($node['redirect'], $context) : ($_SERVER['REQUEST_URI'] ?? '/');
                    $redirect = $this->normalizeRedirectAttr($redirectRaw);
                    $fields = $node['fields'] ?? '';
                    $owner = $node['owner'] ?? '';
                    $allow = $node['allow'] ?? '';
                    $mailTo = !empty($node['mail']) ? $this->evaluateStringWithContext($node['mail'], $context) : '';
                    $mailSubject = !empty($node['mailSubject']) ? $this->evaluateStringWithContext($node['mailSubject'], $context) : '';
                    $gateway = $node['gateway'] ?? '';
                    $amount = !empty($node['amount']) ? $this->evaluateStringWithContext($node['amount'], $context) : '';
                    $currency = $node['currency'] ?? '';
                    $slugFrom = $node['slugFrom'] ?? '';
                    $extra = $node['extra'] ?? '';
                    $validate = $node['validate'] ?? '';
                    $success = !empty($node['success']) ? $this->evaluateStringWithContext($node['success'], $context) : '';
                    $ajaxFlag = !empty($node['ajax']) ? '1' : '';

                    $sigExtra = FormHandler::buildSignatureExtra(
                        $owner, $allow, $mailTo, $mailSubject, $gateway, $amount, $currency,
                        $validate, $success, $ajaxFlag, $slugFrom
                    );
                    $signature = FormHandler::generateSignature($actionType, $table, $where, $fields, $redirect, $sigExtra);
                    $tagName = $node['tagName'] ?? 'form';

                    $formTag = $tagName === 'button'
                        ? "<form method=\"POST\" action=\"\" class=\"inline-block\">\n"
                        : "<form method=\"POST\" action=\"\"{$extra}>\n";

                    $html .= $formTag;
                    $html .= "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"" . htmlspecialchars($actionType, ENT_QUOTES, 'UTF-8') . "\">\n";
                    if ($table !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . htmlspecialchars($table, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($where !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_where\" value=\"" . htmlspecialchars($where, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($fields !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_fields\" value=\"" . htmlspecialchars($fields, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($owner !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_owner\" value=\"" . htmlspecialchars($owner, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($allow !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_allow\" value=\"" . htmlspecialchars($allow, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($mailTo !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_mail_to\" value=\"" . htmlspecialchars($mailTo, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($mailSubject !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_mail_subject\" value=\"" . htmlspecialchars($mailSubject, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($gateway !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_gateway\" value=\"" . htmlspecialchars($gateway, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($amount !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_amount\" value=\"" . htmlspecialchars($amount, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($currency !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_currency\" value=\"" . htmlspecialchars($currency, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($slugFrom !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_slug_from\" value=\"" . htmlspecialchars($slugFrom, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if (!empty($node['ajax'])) {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n";
                    }
                    if ($validate !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_validate\" value=\"" . htmlspecialchars($validate, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    if ($success !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_success_message\" value=\"" . htmlspecialchars($success, ENT_QUOTES, 'UTF-8') . "\">\n";
                    }
                    $html .= "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($signature, ENT_QUOTES, 'UTF-8') . "\">\n";
                    $html .= "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') . "\">\n";

                    if ($tagName === 'form' && in_array($actionType, ['insert', 'update', 'upsert', 'register'], true) && ($fields === '' || $validate === '')) {
                        $autoMeta = base64_encode(json_encode([
                            'action'      => $actionType,
                            'table'       => $table,
                            'where'       => $where,
                            'fields'      => $fields,
                            'redirect'    => $redirect,
                            'owner'       => $owner,
                            'allow'       => $allow,
                            'mailTo'      => $mailTo,
                            'mailSubject' => $mailSubject,
                            'gateway'     => $gateway,
                            'amount'      => $amount,
                            'currency'    => $currency,
                            'validate'    => $validate,
                            'success'     => $success,
                            'ajaxFlag'    => $ajaxFlag,
                            'slugFrom'    => $slugFrom,
                        ], JSON_UNESCAPED_UNICODE) ?: '{}');
                        $html .= "<!--OW_AUTOFORM:{$autoMeta}-->";
                    }

                    if ($tagName === 'button') {
                        $btnChildren = !empty($node['children']) ? $this->renderNodeList($node['children'], $context) : ucfirst($actionType);
                        $html .= "  <button type=\"submit\"{$extra}>{$btnChildren}</button>\n</form>";
                        break;
                    }

                    // Render inline flash alert only if not already consumed by <one-toast /> or <one-flash />
                    if (!empty($_SESSION['_oneweb_flash_success'])) {
                        $html .= "  <div class=\"mb-4 p-3.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium flex items-center gap-2\">\n";
                        $html .= "    <i class=\"fa-solid fa-circle-check text-emerald-600\"></i> " . htmlspecialchars($_SESSION['_oneweb_flash_success']) . "\n";
                        $html .= "  </div>\n";
                        unset($_SESSION['_oneweb_flash_success']);
                    }
                    if (!empty($_SESSION['_oneweb_flash_error'])) {
                        $html .= "  <div class=\"mb-4 p-3.5 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm font-medium flex items-center gap-2\">\n";
                        $html .= "    <i class=\"fa-solid fa-triangle-exclamation text-red-500\"></i> " . htmlspecialchars($_SESSION['_oneweb_flash_error']) . "\n";
                        $html .= "  </div>\n";
                        unset($_SESSION['_oneweb_flash_error']);
                    }
                    break;

                case 'ComponentNode':
                    $childrenHtml = !empty($node['children']) ? $this->renderNodeList($node['children'], $context) : '';

                    $evaluatedAttrs = [];
                    foreach ($node['attributes'] as $attrKey => $attrVal) {
                        if (is_string($attrVal)) {
                            $evaluatedAttrs[$attrKey] = $this->evaluateStringWithContext($attrVal, $context);
                        } else {
                            $evaluatedAttrs[$attrKey] = $attrVal;
                        }
                    }

                    $compName = $node['name'];

                    if (ComponentRegistry::has($compName)) {
                        $html .= ComponentRegistry::render($compName, $evaluatedAttrs, $childrenHtml, $context);
                    } else {
                        $customPath = $this->resolveComponentPath($compName);
                        if ($customPath && file_exists($customPath)) {
                            $compSource = file_get_contents($customPath);
                            $compTokens = Lexer::tokenize($compSource);
                            $compAst = Parser::parse($compTokens);

                            $compContext = array_merge($context, $evaluatedAttrs, ['slot' => $childrenHtml]);
                            $html .= $this->renderNodeList($compAst, $compContext);
                        } else {
                            $attrStr = '';
                            foreach ($evaluatedAttrs as $k => $v) {
                                if ($v === true) $attrStr .= ' ' . htmlspecialchars((string)$k, ENT_QUOTES, 'UTF-8');
                                else $attrStr .= ' ' . htmlspecialchars((string)$k, ENT_QUOTES, 'UTF-8') . '="' . htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8') . '"';
                            }
                            $html .= $childrenHtml === '' ? "<{$compName}{$attrStr} />" : "<{$compName}{$attrStr}>{$childrenHtml}</{$compName}>";
                        }
                    }
                    break;

                default:
                    break;
            }
        }

        return $html;
    }

    /**
     * Safely build parameterized WHERE SQL from template string containing {{ expr }}.
     */
    private function evalDynamicExprOrLiteral(string $raw, array $context): mixed {
        $raw = trim($raw);
        if (preg_match('/^\{\{\s*(.+?)\s*\}\}$/', $raw, $m)) {
            return $this->evaluateExpression($m[1], $context);
        }
        return $this->evaluateExpression($raw, $context);
    }

    private function buildSafeWhereFromTemplate(string $rawWhere, array $context, array &$boundParams): string {
        $idx = 0;
        // Replace quoted "{{ expr }}" or '{{ expr }}' or unquoted {{ expr }} directly with :qN placeholders
        $replaced = preg_replace_callback('/(["\']?)\{\{\s*(.+?)\s*\}\}\1/', function($m) use ($context, &$boundParams, &$idx) {
            $val = $this->evaluateExpression($m[2], $context);
            $paramKey = ':q' . $idx++;
            $boundParams[$paramKey] = $val ?? '';
            return $paramKey;
        }, $rawWhere);

        return (string)$replaced;
    }

    private function executeQueryNode(string $table, ?string $whereTemplate, array $boundParams, array $node, array $context = []): array|object|null {
        return Database::queryOptions($table, [
            'select'   => $node['select'] ?? null,
            'joins'    => $node['joins'] ?? [],
            'where'    => $whereTemplate,
            'groupBy'  => $node['groupBy'] ?? null,
            'orderBy'  => $node['orderBy'] ?? null,
            'limit'    => $node['limit'] ?? null,
            'paginate' => $node['paginate'] ?? null,
            'page'     => max(1, (int)($context['request']['page'] ?? $_GET['page'] ?? 1)),
            'first'    => !empty($node['first']),
        ], $boundParams);
    }

    private function applyAutoFormInference(string $html): string {
        if (strpos($html, '<!--OW_AUTOFORM:') === false) {
            return $html;
        }
        return (string)preg_replace_callback('/(<form\b[^>]*>[\s\S]*?)<!--OW_AUTOFORM:([A-Za-z0-9+\/=]+)-->([\s\S]*?<\/form>)/i', function($m) {
            $prefix = $m[1];
            $meta = json_decode(base64_decode($m[2]) ?: '{}', true);
            $body = $m[3];
            if (!is_array($meta) || empty($meta['action'])) {
                return $prefix . $body;
            }

            $inferredFields = [];
            $ruleMap = [];
            $hasNamedFileInput = false;
            $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($meta['table'] ?? ''));

            if (preg_match_all('/<(?:(select)\b([^>]*)>([\s\S]*?)<\/select|(input|textarea)\b([^>]*))>/i', $body, $fieldMatches, PREG_SET_ORDER)) {
                foreach ($fieldMatches as $fm) {
                    $tag = !empty($fm[1]) ? strtolower($fm[1]) : strtolower($fm[4]);
                    $attrsRaw = !empty($fm[1]) ? ($fm[2] ?? '') : ($fm[5] ?? '');
                    $innerSelect = !empty($fm[1]) ? ($fm[3] ?? '') : '';
                    if (!preg_match('/\bname\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $attrsRaw, $nm)) {
                        continue;
                    }
                    $fName = trim((string)($nm[1] !== '' ? $nm[1] : ($nm[2] ?? '')));
                    if ($fName === '' || str_starts_with($fName, '_oneweb_')) {
                        continue;
                    }
                    $inputType = '';
                    if ($tag === 'input' && preg_match('/\btype\s*=\s*(?:"([^"]+)"|\'([^\']+)\'|([^\s>]+))/i', $attrsRaw, $tm)) {
                        $inputType = strtolower(trim((string)($tm[1] ?: $tm[2] ?: $tm[3] ?? '')));
                        if (in_array($inputType, ['submit', 'button', 'reset', 'image'], true)) {
                            continue;
                        }
                        if ($inputType === 'file') {
                            $hasNamedFileInput = true;
                        }
                    }
                    if (!in_array($fName, $inferredFields, true)) {
                        $inferredFields[] = $fName;
                    }
                    if (($meta['validate'] ?? '') === '') {
                        $rules = $ruleMap[$fName] ?? [];
                        if (preg_match('/(?:^|\s)required(?:\s|=|$)/i', $attrsRaw) && !in_array('required', $rules, true)) {
                            $rules[] = 'required';
                        }
                        if ($inputType === 'email' && !in_array('email', $rules, true)) {
                            $rules[] = 'email';
                        } elseif ($inputType === 'number' && !in_array('numeric', $rules, true)) {
                            $rules[] = 'numeric';
                        }
                        if (preg_match('/\bminlength\s*=\s*["\']?(\d+)["\']?/i', $attrsRaw, $minM)) {
                            $r = 'min:' . (int)$minM[1];
                            if (!in_array($r, $rules, true)) $rules[] = $r;
                        }
                        if (preg_match('/\bmaxlength\s*=\s*["\']?(\d+)["\']?/i', $attrsRaw, $maxM)) {
                            $r = 'max:' . (int)$maxM[1];
                            if (!in_array($r, $rules, true)) $rules[] = $r;
                        }
                        if ($tableClean !== '' && preg_match('/(?:^|\s)unique(?:\s|=|$)/i', $attrsRaw)) {
                            $r = 'unique:' . $tableClean . ',' . $fName;
                            if (!in_array($r, $rules, true)) $rules[] = $r;
                        }
                        if ($tag === 'select' && $innerSelect !== '' && preg_match_all('/<option\b[^>]*\bvalue\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $innerSelect, $optM, PREG_SET_ORDER)) {
                            $optVals = [];
                            $safeOpts = true;
                            foreach ($optM as $om) {
                                $ov = trim((string)($om[1] !== '' ? $om[1] : ($om[2] ?? '')));
                                if ($ov === '') continue;
                                if (preg_match('/[,;|]/', $ov)) {
                                    $safeOpts = false;
                                    break;
                                }
                                if (!in_array($ov, $optVals, true)) {
                                    $optVals[] = $ov;
                                }
                            }
                            if ($safeOpts && !empty($optVals)) {
                                $r = 'in:' . implode(',', $optVals);
                                if (!in_array($r, $rules, true)) $rules[] = $r;
                            }
                        }
                        if (!empty($rules)) {
                            $ruleMap[$fName] = $rules;
                        }
                    }
                }
            }

            if ($hasNamedFileInput && stripos($prefix, 'enctype=') === false) {
                $prefix = preg_replace('/<form\b/i', '<form enctype="multipart/form-data"', $prefix, 1) ?? $prefix;
            }

            if (empty($inferredFields)) {
                return $prefix . $body;
            }

            $finalFields = (string)($meta['fields'] ?? '');
            if ($finalFields === '') {
                $finalFields = implode(',', $inferredFields);
                $fieldsInput = "  <input type=\"hidden\" name=\"_oneweb_fields\" value=\"" . htmlspecialchars($finalFields, ENT_QUOTES, 'UTF-8') . "\">\n";
                $prefix = preg_replace('/(<input[^>]*name="_oneweb_action"[^>]*>\s*)/i', '$1' . $fieldsInput, $prefix, 1) ?? ($prefix . $fieldsInput);
            }

            $finalValidate = (string)($meta['validate'] ?? '');
            if ($finalValidate === '' && !empty($ruleMap)) {
                $ruleParts = [];
                foreach ($ruleMap as $col => $rList) {
                    $ruleParts[] = $col . '|' . implode('|', $rList);
                }
                $finalValidate = implode(';', $ruleParts);
                $valInput = "  <input type=\"hidden\" name=\"_oneweb_validate\" value=\"" . htmlspecialchars($finalValidate, ENT_QUOTES, 'UTF-8') . "\">\n";
                $prefix = preg_replace('/(\s*<input[^>]*name="_oneweb_signature")/i', "\n" . rtrim($valInput) . '$1', $prefix, 1) ?? ($prefix . $valInput);
            }

            $sigExtra = FormHandler::buildSignatureExtra(
                (string)($meta['owner'] ?? ''),
                (string)($meta['allow'] ?? ''),
                (string)($meta['mailTo'] ?? ''),
                (string)($meta['mailSubject'] ?? ''),
                (string)($meta['gateway'] ?? ''),
                (string)($meta['amount'] ?? ''),
                (string)($meta['currency'] ?? ''),
                $finalValidate,
                (string)($meta['success'] ?? ''),
                (string)($meta['ajaxFlag'] ?? ''),
                (string)($meta['slugFrom'] ?? '')
            );
            $newSig = FormHandler::generateSignature(
                (string)$meta['action'],
                (string)($meta['table'] ?? ''),
                (string)($meta['where'] ?? ''),
                $finalFields,
                (string)($meta['redirect'] ?? '/'),
                $sigExtra
            );
            $prefix = preg_replace(
                '/(<input[^>]*name="_oneweb_signature"[^>]*value=")[^"]*(")/i',
                '${1}' . htmlspecialchars($newSig, ENT_QUOTES, 'UTF-8') . '${2}',
                $prefix,
                1
            ) ?? $prefix;

            return $prefix . $body;
        }, $html);
    }

    private function normalizeRedirectAttr(string $redirect): string {
        $redirect = trim($redirect);
        if ($redirect === '' || str_starts_with($redirect, '//') || preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $redirect)) {
            return '/';
        }
        return $redirect;
    }

    private function sanitizeRelativePath(string $file): ?string {
        $file = str_replace('\\', '/', trim($file, '/\\'));
        if ($file === '' || strpos($file, '..') !== false || strpos($file, "\0") !== false) {
            return null;
        }
        return preg_replace('/\.one$/i', '', $file);
    }

    private function resolvePublicDir(): string {
        $norm = str_replace('\\', '/', rtrim($this->viewsDir, '/\\'));
        if (str_ends_with($norm, '/public')) {
            return $norm;
        }
        $pos = strrpos($norm, '/public/');
        if ($pos !== false) {
            return substr($norm, 0, $pos + 7);
        }
        return dirname($this->viewsDir) . '/public';
    }

    private function resolveIncludePath(string $file): ?string {
        $clean = $this->sanitizeRelativePath($file);
        if ($clean === null) return null;

        $publicDir = $this->resolvePublicDir();

        $paths = [
            $publicDir . '/' . $clean . '.one',
            $publicDir . '/includes/' . $clean . '.one',
            $this->viewsDir . '/' . $clean . '.one',
            $this->viewsDir . '/includes/' . $clean . '.one',
            $this->viewsDir . '/' . $clean,
        ];

        foreach ($paths as $path) {
            if (file_exists($path) && !is_dir($path)) {
                return $path;
            }
        }

        return null;
    }

    private function resolveLayoutPath(string $file): ?string {
        $clean = $this->sanitizeRelativePath($file);
        if ($clean === null) return null;

        $publicDir = $this->resolvePublicDir();

        $paths = [
            $publicDir . '/layouts/' . $clean . '.one',
            $publicDir . '/' . $clean . '.one',
            $this->viewsDir . '/layouts/' . $clean . '.one',
            $this->viewsDir . '/' . $clean . '.one',
        ];

        foreach ($paths as $path) {
            if (file_exists($path) && !is_dir($path)) {
                return $path;
            }
        }

        return null;
    }

    private function resolveComponentPath(string $compName): ?string {
        $cleanName = preg_replace('/^one-/i', '', strtolower(trim($compName)));
        if (strpos($cleanName, '..') !== false) return null;

        $publicDir = $this->resolvePublicDir();

        $candidates = [
            $publicDir . '/components/' . $compName . '.one',
            $publicDir . '/components/' . $cleanName . '.one',
            $this->viewsDir . '/components/' . $compName . '.one',
            $this->viewsDir . '/components/' . $cleanName . '.one',
        ];

        foreach ($candidates as $cand) {
            if (file_exists($cand) && !is_dir($cand)) {
                return $cand;
            }
        }

        return null;
    }

    private function evaluateStringWithContext(string $str, array $context): string {
        return (string)preg_replace_callback('/\{\{\s*(.+?)\s*\}\}/', function($m) use ($context) {
            $val = $this->evaluateExpression($m[1], $context);
            return (string)($val ?? '');
        }, $str);
    }

    public function evaluateExpression(string $expr, array $context) {
        $expr = trim($expr);
        if ($expr === '') return '';

        // 1. Pipe filters outside quotes/parens: expr | filter1 | filter2('arg')
        $pipeParts = $this->splitTopLevel($expr, '|');
        if (count($pipeParts) > 1) {
            $baseExpr = array_shift($pipeParts);
            $val = $this->evaluateExpression($baseExpr, $context);
            foreach ($pipeParts as $filter) {
                $val = $this->applyFilter($val, trim($filter), $context);
            }
            return $val;
        }

        // 2. Strip matching outer parentheses: (expr)
        if ($this->hasOuterParens($expr)) {
            return $this->evaluateExpression(substr($expr, 1, -1), $context);
        }

        // 3. Binary arithmetic (+, - at lowest precedence, scanning right-to-left for left-associativity)
        $addPos = $this->findRightmostTopLevelOperator($expr, ['+', '-']);
        if ($addPos !== null) {
            $leftRaw = substr($expr, 0, $addPos['pos']);
            $rightRaw = substr($expr, $addPos['pos'] + 1);
            // Ignore unary leading '-' or '+'
            if (trim($leftRaw) !== '') {
                $left = $this->evaluateExpression($leftRaw, $context);
                $right = $this->evaluateExpression($rightRaw, $context);
                if (is_numeric($left) && is_numeric($right)) {
                    return $addPos['op'] === '+'
                        ? ((float)$left + (float)$right)
                        : ((float)$left - (float)$right);
                }
            }
        }

        // 4. Higher precedence arithmetic (*, /, %)
        $mulPos = $this->findRightmostTopLevelOperator($expr, ['*', '/', '%']);
        if ($mulPos !== null) {
            $left = $this->evaluateExpression(substr($expr, 0, $mulPos['pos']), $context);
            $right = $this->evaluateExpression(substr($expr, $mulPos['pos'] + 1), $context);
            if (is_numeric($left) && is_numeric($right)) {
                return match ($mulPos['op']) {
                    '*' => (float)$left * (float)$right,
                    '/' => ((float)$right != 0) ? ((float)$left / (float)$right) : 0.0,
                    '%' => ((int)$right != 0) ? ((int)$left % (int)$right) : 0,
                    default => 0.0
                };
            }
        }

        // 5. Quoted string literal
        if ((str_starts_with($expr, '"') && str_ends_with($expr, '"')) || (str_starts_with($expr, "'") && str_ends_with($expr, "'"))) {
            return substr($expr, 1, -1);
        }

        // 6. Keywords & numbers
        $lower = strtolower($expr);
        if ($lower === 'true') return true;
        if ($lower === 'false') return false;
        if ($lower === 'null') return null;
        if (is_numeric($expr)) {
            return strpos($expr, '.') !== false ? (float)$expr : (int)$expr;
        }

        // 7. Collection aggregates: var.sum('col'), var.avg('col'), var.min('col'), var.max('col'), var.count, var.first, var.last, var.empty
        if (preg_match('/^([a-zA-Z0-9_]+)\.(sum|avg|min|max)\([\'"]([a-zA-Z0-9_]+)[\'"]\)$/i', $expr, $m)) {
            $collName = $m[1];
            $method = strtolower($m[2]);
            $colName = $m[3];
            $coll = $context[$collName] ?? null;

            if (is_array($coll)) {
                if (empty($coll)) return 0;
                $vals = [];
                foreach ($coll as $item) {
                    $itemArr = (array)$item;
                    if (isset($itemArr[$colName]) && is_numeric($itemArr[$colName])) {
                        $vals[] = (float)$itemArr[$colName];
                    }
                }
                if (empty($vals)) return 0;
                return match ($method) {
                    'sum' => array_sum($vals),
                    'avg' => array_sum($vals) / count($vals),
                    'min' => min($vals),
                    'max' => max($vals),
                    default => 0
                };
            }
            if ($method === 'sum') {
                return Database::sum($collName, $colName);
            }
            return 0;
        }

        if (preg_match('/^([a-zA-Z0-9_]+)\.(count|first|last|empty)(?:\(\))?$/i', $expr, $m)) {
            $collName = $m[1];
            $method = strtolower($m[2]);
            $coll = $context[$collName] ?? null;
            if (is_array($coll)) {
                // If associative array already defines that property (e.g. loop.last, loop.first, loop.count), read it directly
                if (!array_is_list($coll) && array_key_exists($method, $coll)) {
                    return $coll[$method];
                }
                return match ($method) {
                    'count' => count($coll),
                    'first' => !empty($coll) ? reset($coll) : null,
                    'last'  => !empty($coll) ? end($coll) : null,
                    'empty' => empty($coll),
                    default => null
                };
            }
            if (is_object($coll)) {
                return match ($method) {
                    'count' => 1,
                    'first', 'last' => $coll,
                    'empty' => false,
                    default => null
                };
            }
            if (array_key_exists($collName, $context) && $coll === null) {
                return match ($method) {
                    'count' => 0,
                    'empty' => true,
                    default => null
                };
            }
            if ($method === 'count') {
                return Database::count($collName);
            }
            return $method === 'empty' ? true : null;
        }

        // 8. Dot notation property access e.g. user.name, auth.user.email, request.id
        if (strpos($expr, '.') !== false) {
            $parts = explode('.', $expr);
            $current = $context;
            foreach ($parts as $part) {
                if (is_array($current) && array_key_exists($part, $current)) {
                    $current = $current[$part];
                } elseif (is_object($current) && isset($current->$part)) {
                    $current = $current->$part;
                } else {
                    return null;
                }
            }
            return $current;
        }

        // 9. Direct context lookup
        if (array_key_exists($expr, $context)) {
            return $context[$expr];
        }

        return null;
    }

    private function splitTopLevel(string $expr, string $delimiter): array {
        $parts = [];
        $len = strlen($expr);
        $quote = null;
        $depth = 0;
        $start = 0;

        for ($i = 0; $i < $len; $i++) {
            $ch = $expr[$i];
            if ($quote !== null) {
                if ($ch === $quote && ($i === 0 || $expr[$i - 1] !== '\\')) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($depth === 0 && $ch === $delimiter) {
                $parts[] = trim(substr($expr, $start, $i - $start));
                $start = $i + 1;
            }
        }
        $parts[] = trim(substr($expr, $start));
        return $parts;
    }

    private function hasOuterParens(string $expr): bool {
        if (!str_starts_with($expr, '(') || !str_ends_with($expr, ')')) {
            return false;
        }
        $len = strlen($expr);
        $depth = 0;
        $quote = null;
        for ($i = 0; $i < $len; $i++) {
            $ch = $expr[$i];
            if ($quote !== null) {
                if ($ch === $quote) $quote = null;
                continue;
            }
            if ($ch === '"' || $ch === "'") $quote = $ch;
            elseif ($ch === '(') $depth++;
            elseif ($ch === ')') {
                $depth--;
                if ($depth === 0 && $i < $len - 1) {
                    return false;
                }
            }
        }
        return $depth === 0;
    }

    private function findRightmostTopLevelOperator(string $expr, array $ops): ?array {
        $len = strlen($expr);
        $quote = null;
        $depth = 0;
        $match = null;

        for ($i = 0; $i < $len; $i++) {
            $ch = $expr[$i];
            if ($quote !== null) {
                if ($ch === $quote && ($i === 0 || $expr[$i - 1] !== '\\')) $quote = null;
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($depth === 0 && in_array($ch, $ops, true)) {
                // Require at least whitespace or non-identifier context for '-' / '/' inside identifiers
                if ($i === 0) continue;
                $prev = $expr[$i - 1];
                // Skip unary minus after another operator like "5 * -2" or "10 + -3"
                if ($ch === '-' && in_array(trim(substr($expr, 0, $i))[-1] ?? '', ['+', '-', '*', '/', '%', '('], true)) {
                    continue;
                }
                if ($prev === ' ' || $prev === "\t" || $prev === ')' || is_numeric($prev) || ctype_alnum($prev) || $prev === '_') {
                    // For '-' or '/', require spaces around it if preceded by alpha/underscore to avoid splitting snake-case or paths
                    if (($ch === '-' || $ch === '/') && (ctype_alpha($prev) || $prev === '_')) {
                        if ($i + 1 < $len && $expr[$i + 1] !== ' ') {
                            continue;
                        }
                    }
                    $match = ['op' => $ch, 'pos' => $i];
                }
            }
        }

        return $match;
    }

    private function applyFilter($val, string $filterSpec, array $context = []) {
        $filterName = $filterSpec;
        $filterArg = null;
        $filterName = strtolower(trim(strpos($filterSpec, '(') !== false ? substr($filterSpec, 0, (int)strpos($filterSpec, '(')) : $filterSpec));

        if (preg_match('/^([a-zA-Z0-9_]+)\s*\((.*)\)$/s', $filterSpec, $m)) {
            $filterName = strtolower(trim($m[1]));
            $rawArg = trim($m[2]);
            if ((str_starts_with($rawArg, '"') && str_ends_with($rawArg, '"')) || (str_starts_with($rawArg, "'") && str_ends_with($rawArg, "'"))) {
                $filterArg = substr($rawArg, 1, -1);
            } elseif ($rawArg !== '' && !is_numeric($rawArg) && $filterName === 'default') {
                $filterArg = $this->evaluateExpression($rawArg, $context);
            } else {
                $filterArg = $rawArg;
            }
        }

        $filterName = strtolower(trim($filterName));

        switch ($filterName) {
            case 'money':
                if ($val === null || $val === '') return '0.00';
                return is_numeric($val) ? number_format((float)$val, 2, '.', ',') : $val;

            case 'number':
                if ($val === null || $val === '') return '0';
                $decimals = is_numeric($filterArg) ? (int)$filterArg : 0;
                return is_numeric($val) ? number_format((float)$val, $decimals, '.', ',') : $val;

            case 'upper':
                return mb_strtoupper((string)$val, 'UTF-8');

            case 'lower':
                return mb_strtolower((string)$val, 'UTF-8');

            case 'title':
                return mb_convert_case((string)$val, MB_CASE_TITLE, 'UTF-8');

            case 'trim':
                return trim((string)$val);

            case 'default':
                if ($val === null || $val === '' || (is_array($val) && empty($val))) {
                    return $filterArg ?? '';
                }
                return $val;

            case 'limit':
                $max = is_numeric($filterArg) ? (int)$filterArg : 100;
                $str = (string)$val;
                return mb_strlen($str, 'UTF-8') > $max ? mb_substr($str, 0, $max, 'UTF-8') . '...' : $str;

            case 'nl2br':
                return nl2br(htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8'));

            case 'slug':
                $s = strtolower(trim((string)$val));
                $s = preg_replace('/[^a-z0-9]+/', '-', $s);
                return trim((string)$s, '-');

            case 'json':
                return json_encode($val, JSON_UNESCAPED_UNICODE);

            case 'date':
                if (empty($val)) return '';
                $fmt = $filterArg ?: 'd M, Y';
                $ts = is_numeric($val) ? (int)$val : strtotime((string)$val);
                return $ts ? date($fmt, $ts) : (string)$val;

            case 'bangla':
            case 'bn':
                $en = ['0','1','2','3','4','5','6','7','8','9'];
                $bn = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
                return str_replace($en, $bn, (string)$val);

            case 'reading_time':
            case 'read_time':
                return Editorial::readingTime((string)$val, is_numeric($filterArg) ? (int)$filterArg : 200);

            case 'time_ago':
            case 'ago':
                return Editorial::timeAgo($val);

            case 'excerpt':
                return Editorial::excerpt((string)$val, is_numeric($filterArg) ? (int)$filterArg : 160);

            case 'strip_tags':
                return strip_tags((string)$val);

            case 'like':
                return '%' . (string)$val . '%';

            default:
                return $val;
        }
    }

    public function evaluateCondition(string $condition, array $context): bool {
        $condition = trim($condition);
        if ($condition === '') return false;

        // Handle logical OR (|| or ' or ')
        $orParts = $this->splitConditionLogical($condition, ['||', ' or ']);
        if (count($orParts) > 1) {
            foreach ($orParts as $part) {
                if ($this->evaluateCondition($part, $context)) return true;
            }
            return false;
        }

        // Handle logical AND (&& or ' and ')
        $andParts = $this->splitConditionLogical($condition, ['&&', ' and ']);
        if (count($andParts) > 1) {
            foreach ($andParts as $part) {
                if (!$this->evaluateCondition($part, $context)) return false;
            }
            return true;
        }

        // Strip outer parentheses
        if ($this->hasOuterParens($condition)) {
            return $this->evaluateCondition(substr($condition, 1, -1), $context);
        }

        // Unary negation: !cond or not cond
        if (str_starts_with($condition, '!') && !str_starts_with($condition, '!=')) {
            return !$this->evaluateCondition(substr($condition, 1), $context);
        }
        if (preg_match('/^not\s+(.+)$/i', $condition, $nm)) {
            return !$this->evaluateCondition($nm[1], $context);
        }

        // Comparison operators
        if (preg_match('/^(.+?)\s*(===|!==|==|!=|>=|<=|>|<|contains|starts_with|ends_with)\s*(.+)$/i', $condition, $m)) {
            $left = $this->evaluateExpression(trim($m[1]), $context);
            $op = strtolower($m[2]);
            $right = $this->evaluateExpression(trim($m[3]), $context);

            return match ($op) {
                '===' => $left === $right,
                '!==' => $left !== $right,
                '=='  => $left == $right,
                '!='  => $left != $right,
                '>'   => $left > $right,
                '<'   => $left < $right,
                '>='  => $left >= $right,
                '<='  => $left <= $right,
                'contains' => is_array($left)
                    ? in_array($right, $left, false)
                    : str_contains((string)$left, (string)$right),
                'starts_with' => str_starts_with((string)$left, (string)$right),
                'ends_with' => str_ends_with((string)$left, (string)$right),
                default => false
            };
        }

        $val = $this->evaluateExpression($condition, $context);
        if (is_array($val)) {
            return !empty($val);
        }
        return (bool)$val;
    }

    private function splitConditionLogical(string $expr, array $operators): array {
        $parts = [];
        $len = strlen($expr);
        $quote = null;
        $depth = 0;
        $start = 0;

        for ($i = 0; $i < $len; $i++) {
            $ch = $expr[$i];
            if ($quote !== null) {
                if ($ch === $quote && ($i === 0 || $expr[$i - 1] !== '\\')) $quote = null;
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($depth === 0) {
                foreach ($operators as $op) {
                    $opLen = strlen($op);
                    if (strtolower(substr($expr, $i, $opLen)) === $op) {
                        $parts[] = trim(substr($expr, $start, $i - $start));
                        $i += $opLen - 1;
                        $start = $i + 1;
                        break;
                    }
                }
            }
        }
        $parts[] = trim(substr($expr, $start));
        return $parts;
    }
}
