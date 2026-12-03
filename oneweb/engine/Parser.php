<?php

namespace OneWeb\Engine;

class Parser {
    private array $tokens;
    private int $pos = 0;

    public function __construct(array $tokens) {
        $this->tokens = $tokens;
    }

    public static function parse(array $tokens): array {
        $parser = new self($tokens);
        return $parser->parseNodes();
    }

    private function parseNodes(array|string|null $untilTokenTypes = null, ?string $secondaryUntil = null): array {
        $stopTypes = [];
        if (is_array($untilTokenTypes)) {
            $stopTypes = $untilTokenTypes;
        } elseif ($untilTokenTypes !== null) {
            $stopTypes[] = $untilTokenTypes;
        }
        if ($secondaryUntil !== null) {
            $stopTypes[] = $secondaryUntil;
        }

        $nodes = [];
        $count = count($this->tokens);

        while ($this->pos < $count) {
            $token = $this->tokens[$this->pos];
            $type = $token['type'];

            if (!empty($stopTypes) && in_array($type, $stopTypes, true)) {
                break;
            }

            $this->pos++;

            switch ($type) {
                case 'T_TEXT':
                    $nodes[] = ['type' => 'TextNode', 'value' => $token['value']];
                    break;

                case 'T_VAR':
                    $nodes[] = ['type' => 'VarNode', 'expression' => $token['value']];
                    break;

                case 'T_RAW_VAR':
                    $nodes[] = ['type' => 'RawVarNode', 'expression' => $token['value']];
                    break;

                case 'T_SET':
                    $nodes[] = [
                        'type'       => 'SetNode',
                        'name'       => $token['name'],
                        'expression' => $token['expression']
                    ];
                    break;

                case 'T_PROTECT':
                    $nodes[] = [
                        'type'     => 'ProtectNode',
                        'redirect' => $token['redirect'] ?? '/login',
                        'role'     => $token['role'] ?? null
                    ];
                    break;

                case 'T_ROLE_START':
                    $ifChildren = $this->parseNodes(['T_ELSE', 'T_ROLE_END']);
                    $elseChildren = [];
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_ELSE') {
                        $this->pos++;
                        $elseChildren = $this->parseNodes('T_ROLE_END');
                    }
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_ROLE_END') {
                        $this->pos++;
                    }
                    $nodes[] = [
                        'type'         => 'RoleNode',
                        'roles'        => $token['roles'] ?? '',
                        'children'     => $ifChildren,
                        'elseChildren' => $elseChildren
                    ];
                    break;

                case 'T_MAIL_START':
                    $bodyChildren = $this->parseNodes('T_MAIL_END');
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_MAIL_END') {
                        $this->pos++;
                    }
                    $nodes[] = [
                        'type'     => 'MailNode',
                        'to'       => $token['to'] ?? '',
                        'subject'  => $token['subject'] ?? 'Notification',
                        'children' => $bodyChildren
                    ];
                    break;

                case 'T_HTTP':
                    $nodes[] = [
                        'type'   => 'HttpNode',
                        'method' => $token['method'] ?? 'GET',
                        'var'    => $token['var'] ?? 'http_response',
                        'url'    => $token['url'] ?? '',
                        'body'   => $token['body'] ?? null
                    ];
                    break;

                case 'T_JSON':
                    $nodes[] = [
                        'type'       => 'JsonNode',
                        'expression' => $token['expression']
                    ];
                    break;

                case 'T_XML_START':
                    $xmlChildren = $this->parseNodes('T_XML_END');
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_XML_END') {
                        $this->pos++;
                    }
                    $nodes[] = [
                        'type'     => 'XmlNode',
                        'children' => $xmlChildren
                    ];
                    break;

                case 'T_PUBLISH_DUE':
                    $nodes[] = [
                        'type'  => 'PublishDueNode',
                        'table' => $token['table'] ?? 'posts'
                    ];
                    break;

                case 'T_LAYOUT':
                    $nodes[] = [
                        'type' => 'LayoutNode',
                        'file' => $token['file']
                    ];
                    break;

                case 'T_SECTION_INLINE':
                    $nodes[] = [
                        'type'     => 'SectionNode',
                        'name'     => $token['name'],
                        'inline'   => true,
                        'value'    => $token['value'],
                        'children' => []
                    ];
                    break;

                case 'T_SECTION_START':
                    $children = $this->parseNodes('T_SECTION_END');
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_SECTION_END') {
                        $this->pos++;
                    }
                    $nodes[] = [
                        'type'     => 'SectionNode',
                        'name'     => $token['name'],
                        'inline'   => false,
                        'children' => $children
                    ];
                    break;

                case 'T_YIELD':
                    $nodes[] = [
                        'type'    => 'YieldNode',
                        'name'    => $token['name'],
                        'default' => $token['default'] ?? ''
                    ];
                    break;

                case 'T_AUTH_START':
                    $children = $this->parseNodes('T_AUTH_END');
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_AUTH_END') {
                        $this->pos++;
                    }
                    $nodes[] = ['type' => 'AuthNode', 'children' => $children];
                    break;

                case 'T_GUEST_START':
                    $children = $this->parseNodes('T_GUEST_END');
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_GUEST_END') {
                        $this->pos++;
                    }
                    $nodes[] = ['type' => 'GuestNode', 'children' => $children];
                    break;

                case 'T_TRY_START':
                    $tryChildren = $this->parseNodes(['T_TRY_END', 'T_CATCH_START']);
                    $catchChildren = [];
                    $catchVar = 'error';

                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_CATCH_START') {
                        $catchVar = $this->tokens[$this->pos]['var'] ?? 'error';
                        $this->pos++;
                        $catchChildren = $this->parseNodes('T_TRY_END');
                    }

                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_TRY_END') {
                        $this->pos++;
                    }

                    $nodes[] = [
                        'type'          => 'TryCatchNode',
                        'tryChildren'   => $tryChildren,
                        'catchChildren' => $catchChildren,
                        'catchVar'      => $catchVar
                    ];
                    break;

                case 'T_FETCH':
                    $nodes[] = [
                        'type'       => 'QueryNode',
                        'variable'   => $token['variable'] ?? $token['table'],
                        'table'      => $token['table'],
                        'select'     => $token['select'] ?? null,
                        'joins'      => $token['joins'] ?? [],
                        'where'      => $token['where'] ?? null,
                        'matches'    => $token['matches'] ?? [],
                        'searchExpr' => $token['searchExpr'] ?? null,
                        'searchCols' => $token['searchCols'] ?? [],
                        'byExpr'     => $token['byExpr'] ?? null,
                        'groupBy'    => $token['groupBy'] ?? null,
                        'orderBy'    => $token['orderBy'] ?? null,
                        'limit'      => $token['limit'] ?? null,
                        'paginate'   => $token['paginate'] ?? null,
                        'first'      => $token['first'] ?? false,
                        'children'   => []
                    ];
                    break;

                case 'T_QUERY_START':
                    $children = $this->parseNodes('T_QUERY_END');
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_QUERY_END') {
                        $this->pos++;
                    }
                    $nodes[] = [
                        'type'       => 'QueryNode',
                        'variable'   => $token['variable'] ?? $token['table'],
                        'table'      => $token['table'],
                        'select'     => $token['select'] ?? null,
                        'joins'      => $token['joins'] ?? [],
                        'where'      => $token['where'] ?? null,
                        'matches'    => $token['matches'] ?? [],
                        'searchExpr' => $token['searchExpr'] ?? null,
                        'searchCols' => $token['searchCols'] ?? [],
                        'byExpr'     => $token['byExpr'] ?? null,
                        'groupBy'    => $token['groupBy'] ?? null,
                        'orderBy'    => $token['orderBy'] ?? null,
                        'limit'      => $token['limit'] ?? null,
                        'paginate'   => $token['paginate'] ?? null,
                        'first'      => $token['first'] ?? false,
                        'children'   => $children
                    ];
                    break;

                case 'T_FOREACH_START':
                    $children = $this->parseNodes('T_FOREACH_END');
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_FOREACH_END') {
                        $this->pos++;
                    }
                    $nodes[] = [
                        'type'     => 'ForeachNode',
                        'array'    => $token['array'],
                        'key'      => $token['key'] ?? null,
                        'item'     => $token['item'],
                        'children' => $children
                    ];
                    break;

                case 'T_FORELSE_START':
                    $children = $this->parseNodes(['T_FORELSE_END', 'T_EMPTY']);
                    $emptyChildren = [];
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_EMPTY') {
                        $this->pos++;
                        $emptyChildren = $this->parseNodes('T_FORELSE_END');
                    }
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_FORELSE_END') {
                        $this->pos++;
                    }
                    $nodes[] = [
                        'type'          => 'ForeachNode',
                        'array'         => $token['array'],
                        'key'           => $token['key'] ?? null,
                        'item'          => $token['item'],
                        'children'      => $children,
                        'emptyChildren' => $emptyChildren
                    ];
                    break;

                case 'T_IF_START':
                    $branches = [];
                    $firstChildren = $this->parseNodes(['T_ELSEIF', 'T_ELSE', 'T_IF_END']);
                    $branches[] = [
                        'condition' => $token['condition'],
                        'children'  => $firstChildren
                    ];

                    while ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_ELSEIF') {
                        $elseifCond = $this->tokens[$this->pos]['condition'];
                        $this->pos++;
                        $elseifChildren = $this->parseNodes(['T_ELSEIF', 'T_ELSE', 'T_IF_END']);
                        $branches[] = [
                            'condition' => $elseifCond,
                            'children'  => $elseifChildren
                        ];
                    }

                    $elseChildren = [];
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_ELSE') {
                        $this->pos++;
                        $elseChildren = $this->parseNodes('T_IF_END');
                    }

                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_IF_END') {
                        $this->pos++;
                    }

                    $nodes[] = [
                        'type'         => 'IfNode',
                        'condition'    => $token['condition'],
                        'branches'     => $branches,
                        'ifChildren'   => $firstChildren,
                        'elseChildren' => $elseChildren
                    ];
                    break;

                case 'T_ONE_COMPONENT_SELF':
                    $nodes[] = [
                        'type'       => 'ComponentNode',
                        'name'       => $token['name'],
                        'attributes' => $token['attributes'] ?? [],
                        'children'   => []
                    ];
                    break;

                case 'T_ONE_COMPONENT_START':
                    $compName = $token['name'];
                    $children = $this->parseNodes('T_ONE_COMPONENT_END');
                    if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_ONE_COMPONENT_END') {
                        $this->pos++;
                    }
                    $nodes[] = [
                        'type'       => 'ComponentNode',
                        'name'       => $compName,
                        'attributes' => $token['attributes'] ?? [],
                        'children'   => $children
                    ];
                    break;

                case 'T_INCLUDE':
                    $nodes[] = [
                        'type' => 'IncludeNode',
                        'file' => $token['file'],
                        'with' => $token['with'] ?? []
                    ];
                    break;

                case 'T_FORM_INSERT':
                case 'T_FORM_REGISTER':
                case 'T_FORM_UPDATE':
                case 'T_FORM_UPSERT':
                case 'T_FORM_DELETE':
                case 'T_FORM_LOGIN':
                case 'T_FORM_LOGOUT':
                case 'T_FORM_FORGOT_PASSWORD':
                case 'T_FORM_RESET_PASSWORD':
                case 'T_FORM_PAY':
                case 'T_FORM_CART_ADD':
                case 'T_FORM_CART_UPDATE':
                case 'T_FORM_CART_REMOVE':
                case 'T_FORM_CART_CLEAR':
                case 'T_FORM_CART_COUPON':
                case 'T_FORM_CHECKOUT':
                case 'T_FORM_WISHLIST_TOGGLE':
                case 'T_FORM_BOOKMARK_TOGGLE':
                case 'T_FORM_REACT':
                case 'T_FORM_SUBSCRIBE':
                case 'T_FORM_COMMENT':
                case 'T_FORM_BULK':
                case 'T_FORM_EXPORT_CSV':
                case 'T_FORM_MEDIA_UPLOAD':
                    $actionType = strtolower(str_replace('T_FORM_', '', $type));
                    $tagName = $token['tagName'] ?? 'form';
                    $children = [];
                    if ($tagName === 'button') {
                        $children = $this->parseNodes('T_FORM_BUTTON_END');
                        if ($this->pos < $count && $this->tokens[$this->pos]['type'] === 'T_FORM_BUTTON_END') {
                            $this->pos++;
                        }
                    }
                    $nodes[] = [
                        'type'        => 'FormNode',
                        'tagName'     => $tagName,
                        'actionType'  => $actionType,
                        'table'       => $token['table'] ?? '',
                        'where'       => $token['where'] ?? null,
                        'validate'    => $token['validate'] ?? null,
                        'redirect'    => $token['redirect'] ?? null,
                        'fields'      => $token['fields'] ?? null,
                        'success'     => $token['success'] ?? null,
                        'owner'       => $token['owner'] ?? null,
                        'allow'       => $token['allow'] ?? null,
                        'mail'        => $token['mail'] ?? null,
                        'mailSubject' => $token['mailSubject'] ?? null,
                        'gateway'     => $token['gateway'] ?? null,
                        'amount'      => $token['amount'] ?? null,
                        'currency'    => $token['currency'] ?? null,
                        'slugFrom'    => $token['slugFrom'] ?? null,
                        'ajax'        => $token['ajax'] ?? false,
                        'extra'       => $token['extra'] ?? '',
                        'children'    => $children
                    ];
                    break;

                default:
                    if (isset($token['raw'])) {
                        $nodes[] = ['type' => 'TextNode', 'value' => $token['raw']];
                    }
                    break;
            }
        }

        return $nodes;
    }
}
