<?php

namespace OneWeb\Engine;

class Renderer {
    private string $viewsDir;

    public function __construct(string $viewsDir) {
        $this->viewsDir = rtrim($viewsDir, '/\\');
    }

    public function renderNodes(array $nodes, array &$context): string {
        $html = '';

        // Inject Auth helper state if not set
        if (!isset($context['auth'])) {
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            $context['auth'] = [
                'check' => !empty($_SESSION['user']),
                'user'  => $_SESSION['user'] ?? null,
            ];
        }

        foreach ($nodes as $node) {
            switch ($node['type']) {
                case 'TextNode':
                    $html .= $node['value'];
                    break;

                case 'VarNode':
                    $val = $this->evaluateExpression($node['expression'], $context);
                    $html .= htmlspecialchars((string)($val ?? ''), ENT_QUOTES, 'UTF-8');
                    break;

                case 'AuthNode':
                    $isAuth = !empty($context['auth']['check']) || !empty($_SESSION['user']);
                    if ($isAuth && !empty($node['children'])) {
                        $html .= $this->renderNodes($node['children'], $context);
                    }
                    break;

                case 'GuestNode':
                    $isAuth = !empty($context['auth']['check']) || !empty($_SESSION['user']);
                    if (!$isAuth && !empty($node['children'])) {
                        $html .= $this->renderNodes($node['children'], $context);
                    }
                    break;

                case 'TryCatchNode':
                    try {
                        $html .= $this->renderNodes($node['tryChildren'], $context);
                    } catch (\Throwable $e) {
                        $catchVar = $node['catchVar'] ?? 'error';
                        $catchContext = $context;
                        $catchContext[$catchVar] = $e->getMessage();
                        if (!empty($node['catchChildren'])) {
                            $html .= $this->renderNodes($node['catchChildren'], $catchContext);
                        }
                    }
                    break;

                case 'QueryNode':
                    $variable = $node['variable'] ?? $node['table'];
                    $table = $node['table'];
                    $whereEvaluated = !empty($node['where']) ? $this->evaluateStringWithContext($node['where'], $context) : null;
                    $records = Database::query($table, $whereEvaluated, $node['orderBy'], $node['limit']);
                    
                    $context[$variable] = $records;

                    if (!empty($node['children'])) {
                        $html .= $this->renderNodes($node['children'], $context);
                    }
                    break;

                case 'ForeachNode':
                    $arrayVal = $this->evaluateExpression($node['array'], $context);
                    if (is_array($arrayVal) || $arrayVal instanceof \Traversable) {
                        $itemKey = $node['item'];
                        foreach ($arrayVal as $idx => $elem) {
                            $loopContext = $context;
                            $loopContext[$itemKey] = $elem;
                            $loopContext['_loop'] = [
                                'index' => $idx + 1,
                                'first' => $idx === 0,
                            ];
                            $html .= $this->renderNodes($node['children'], $loopContext);
                        }
                    }
                    break;

                case 'IfNode':
                    $condResult = $this->evaluateCondition($node['condition'], $context);
                    if ($condResult) {
                        $html .= $this->renderNodes($node['ifChildren'], $context);
                    } elseif (!empty($node['elseChildren'])) {
                        $html .= $this->renderNodes($node['elseChildren'], $context);
                    }
                    break;

                case 'IncludeNode':
                    $filename = $node['file'];
                    $filePath = $this->resolveIncludePath($filename);
                    if (file_exists($filePath)) {
                        $includeSource = file_get_contents($filePath);
                        $tokens = Lexer::tokenize($includeSource);
                        $astNodeList = Parser::parse($tokens);
                        $html .= $this->renderNodes($astNodeList, $context);
                    } else {
                        $html .= "<!-- Include Error: Template '{$filename}' not found -->";
                    }
                    break;

                case 'FormNode':
                    $actionType = strtolower($node['actionType']);
                    $table = $node['table'];
                    $where = !empty($node['where']) ? $this->evaluateStringWithContext($node['where'], $context) : '';
                    $redirect = !empty($node['redirect']) ? $this->evaluateStringWithContext($node['redirect'], $context) : ($_SERVER['REQUEST_URI'] ?? '/');
                    $extra = $node['extra'] ?? '';
                    $validate = $node['validate'] ?? '';

                    $signature = FormHandler::generateSignature($actionType, $table, $where);

                    $html .= "<form method=\"POST\" action=\"\" {$extra}>\n";
                    $html .= "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"" . htmlspecialchars($actionType) . "\">\n";
                    if ($table !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . htmlspecialchars($table) . "\">\n";
                    }
                    if ($where !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_where\" value=\"" . htmlspecialchars($where) . "\">\n";
                    }
                    if ($validate !== '') {
                        $html .= "  <input type=\"hidden\" name=\"_oneweb_validate\" value=\"" . htmlspecialchars($validate) . "\">\n";
                    }
                    $html .= "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($signature) . "\">\n";
                    $html .= "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirect) . "\">\n";

                    // Inject Flash Success or Error Alerts if present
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
                    $childrenHtml = !empty($node['children']) ? $this->renderNodes($node['children'], $context) : '';
                    
                    $evaluatedAttrs = [];
                    foreach ($node['attributes'] as $attrKey => $attrVal) {
                        if (is_string($attrVal)) {
                            $evaluatedAttrs[$attrKey] = $this->evaluateStringWithContext($attrVal, $context);
                        } else {
                            $evaluatedAttrs[$attrKey] = $attrVal;
                        }
                    }

                    $compName = $node['name'];
                    
                    // 1. Check built-in component registry
                    if (ComponentRegistry::has($compName)) {
                        $html .= ComponentRegistry::render($compName, $evaluatedAttrs, $childrenHtml);
                    } else {
                        // 2. Check for Developer Custom Component file in components/ directory
                        $customPath = $this->resolveComponentPath($compName);
                        if ($customPath && file_exists($customPath)) {
                            $compSource = file_get_contents($customPath);
                            $compTokens = Lexer::tokenize($compSource);
                            $compAst = Parser::parse($compTokens);
                            
                            $compContext = array_merge($context, $evaluatedAttrs, ['slot' => $childrenHtml]);
                            $html .= $this->renderNodes($compAst, $compContext);
                        } else {
                            // Fallback to custom tag rendering if not found
                            $html .= "<{$compName}>{$childrenHtml}</{$compName}>";
                        }
                    }
                    break;

                default:
                    break;
            }
        }

        return $html;
    }

    private function resolveIncludePath(string $file): string {
        $file = preg_replace('/\.one$/i', '', trim($file, '/\\'));
        
        $rootDir = dirname($this->viewsDir);
        $publicDir = $rootDir . '/public';

        $paths = [
            $publicDir . '/' . $file . '.one',
            $publicDir . '/includes/' . $file . '.one',
            $this->viewsDir . '/' . $file . '.one',
            $this->viewsDir . '/includes/' . $file . '.one',
            $this->viewsDir . '/' . $file,
        ];

        foreach ($paths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        return $publicDir . '/' . $file . '.one';
    }

    private function resolveComponentPath(string $compName): ?string {
        $cleanName = preg_replace('/^one-/i', '', strtolower(trim($compName)));
        
        $rootDir = dirname($this->viewsDir);
        $publicDir = $rootDir . '/public';

        $candidates = [
            $publicDir . '/components/' . $compName . '.one',
            $publicDir . '/components/' . $cleanName . '.one',
            $this->viewsDir . '/components/' . $compName . '.one',
            $this->viewsDir . '/components/' . $cleanName . '.one',
        ];

        foreach ($candidates as $cand) {
            if (file_exists($cand)) {
                return $cand;
            }
        }

        return null;
    }

    private function evaluateStringWithContext(string $str, array $context): string {
        return preg_replace_callback('/\{\{\s*(.+?)\s*\}\}/', function($m) use ($context) {
            return (string)$this->evaluateExpression($m[1], $context);
        }, $str);
    }

    private function evaluateExpression(string $expr, array $context) {
        $expr = trim($expr);

        // Pipe filter syntax e.g. {{ price | money }} or {{ total | number }}
        if (strpos($expr, '|') !== false) {
            $parts = explode('|', $expr);
            $baseExpr = trim(array_shift($parts));
            $val = $this->evaluateExpression($baseExpr, $context);
            foreach ($parts as $filter) {
                $val = $this->applyFilter($val, trim($filter));
            }
            return $val;
        }

        // Collection methods: e.g. transactions.sum('amount') or transactions.count
        if (preg_match('/^([a-zA-Z0-9_]+)\.sum\([\'"]([a-zA-Z0-9_]+)[\'"]\)$/', $expr, $m)) {
            $collName = $m[1];
            $colName = $m[2];
            $coll = $context[$collName] ?? null;
            if (is_array($coll)) {
                $total = 0.0;
                foreach ($coll as $item) {
                    $itemArr = (array)$item;
                    $total += (float)($itemArr[$colName] ?? 0);
                }
                return $total;
            }
            return Database::sum($collName, $colName);
        }

        if (preg_match('/^([a-zA-Z0-9_]+)\.count(?:\(\))?$/', $expr, $m)) {
            $collName = $m[1];
            $coll = $context[$collName] ?? null;
            if (is_array($coll)) {
                return count($coll);
            }
            return Database::count($collName);
        }

        // Inline Math and Arithmetic Expressions: +, -, *, /
        if (preg_match('/^(.+?)\s*([\+\-\*\/])\s*(.+)$/', $expr, $mathMatches)) {
            $left = $this->evaluateExpression(trim($mathMatches[1]), $context);
            $op = $mathMatches[2];
            $right = $this->evaluateExpression(trim($mathMatches[3]), $context);

            if (is_numeric($left) && is_numeric($right)) {
                return match ($op) {
                    '+' => (float)$left + (float)$right,
                    '-' => (float)$left - (float)$right,
                    '*' => (float)$left * (float)$right,
                    '/' => ((float)$right != 0) ? (float)$left / (float)$right : 0.0,
                    default => 0.0
                };
            }
        }

        // Dot notation property access e.g. user.name, auth.user.email
        if (strpos($expr, '.') !== false) {
            $parts = explode('.', $expr);
            $current = $context;
            foreach ($parts as $part) {
                if (is_array($current) && isset($current[$part])) {
                    $current = $current[$part];
                } elseif (is_object($current) && isset($current->$part)) {
                    $current = $current->$part;
                } else {
                    return null;
                }
            }
            return $current;
        }

        // Direct context variable lookup
        if (array_key_exists($expr, $context)) {
            return $context[$expr];
        }

        // Check if quoted string literal e.g. "active" or 'hello'
        if ((str_starts_with($expr, '"') && str_ends_with($expr, '"')) || (str_starts_with($expr, "'") && str_ends_with($expr, "'"))) {
            return substr($expr, 1, -1);
        }

        // Check if literal number
        if (is_numeric($expr)) {
            return $expr + 0;
        }

        return null;
    }

    private function applyFilter($val, string $filter) {
        $filterName = strtolower(trim($filter));

        switch ($filterName) {
            case 'money':
                if ($val === null || $val === '') return '0.00';
                return is_numeric($val) ? number_format((float)$val, 2, '.', ',') : $val;

            case 'number':
                if ($val === null || $val === '') return '0';
                return is_numeric($val) ? number_format((float)$val, 0, '.', ',') : $val;

            case 'upper':
                return strtoupper((string)$val);

            case 'lower':
                return strtolower((string)$val);

            case 'date':
                if (empty($val)) return '';
                $ts = is_numeric($val) ? (int)$val : strtotime((string)$val);
                return $ts ? date('d M, Y', $ts) : (string)$val;

            case 'bangla':
            case 'bn':
                $en = ['0','1','2','3','4','5','6','7','8','9'];
                $bn = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
                return str_replace($en, $bn, (string)$val);

            default:
                return $val;
        }
    }

    private function evaluateCondition(string $condition, array $context): bool {
        $condition = trim($condition);

        if (preg_match('/^(.+?)\s*(==|!=|>|<|>=|<=)\s*(.+)$/', $condition, $m)) {
            $left = $this->evaluateExpression(trim($m[1]), $context);
            $rightRaw = trim($m[3]);
            $right = (substr($rightRaw, 0, 1) === '"' || substr($rightRaw, 0, 1) === "'") 
                ? trim($rightRaw, '"\'') 
                : $this->evaluateExpression($rightRaw, $context);

            switch ($m[2]) {
                case '==': return $left == $right;
                case '!=': return $left != $right;
                case '>':  return $left > $right;
                case '<':  return $left < $right;
                case '>=': return $left >= $right;
                case '<=': return $left <= $right;
            }
        }

        $val = $this->evaluateExpression($condition, $context);
        if (is_array($val)) {
            return !empty($val);
        }
        return (bool)$val;
    }
}
