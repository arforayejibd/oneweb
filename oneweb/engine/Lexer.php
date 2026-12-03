<?php

namespace OneWeb\Engine;

class Lexer {
    public static function tokenize(string $source): array {
        $tokens = [];
        $length = strlen($source);
        $cursor = 0;
        $pendingFormButtonClose = false;

        while ($cursor < $length) {
            // 1. Template Comments: {{-- ... --}}
            if (substr($source, $cursor, 4) === '{{--') {
                $end = strpos($source, '--}}', $cursor + 4);
                if ($end !== false) {
                    $cursor = $end + 4;
                    continue;
                }
            }

            // 2. Escaped Blade-style @{{ ... }}
            if (substr($source, $cursor, 3) === '@{{') {
                $end = strpos($source, '}}', $cursor + 3);
                if ($end !== false) {
                    $literal = substr($source, $cursor + 1, ($end + 2) - ($cursor + 1));
                    $tokens[] = ['type' => 'T_TEXT', 'value' => $literal];
                    $cursor = $end + 2;
                    continue;
                }
            }

            // 3. Raw HTML Output: {!! expr !!}
            if (substr($source, $cursor, 3) === '{!!') {
                $end = strpos($source, '!!}', $cursor + 3);
                if ($end !== false) {
                    $expr = trim(substr($source, $cursor + 3, $end - ($cursor + 3)));
                    $tokens[] = [
                        'type' => 'T_RAW_VAR',
                        'value' => $expr,
                        'raw' => substr($source, $cursor, $end + 3 - $cursor)
                    ];
                    $cursor = $end + 3;
                    continue;
                }
            }

            // 4. Escaped Variable Output: {{ expr }}
            if (substr($source, $cursor, 2) === '{{') {
                $end = strpos($source, '}}', $cursor + 2);
                if ($end !== false) {
                    $expr = trim(substr($source, $cursor + 2, $end - ($cursor + 2)));
                    $tokens[] = [
                        'type' => 'T_VAR',
                        'value' => $expr,
                        'raw' => substr($source, $cursor, $end + 2 - $cursor)
                    ];
                    $cursor = $end + 2;
                    continue;
                }
            }

            // 5. Directives starting with @
            if ($source[$cursor] === '@') {
                // Escaped @@directive -> literal @directive
                if ($cursor + 1 < $length && $source[$cursor + 1] === '@') {
                    $tokens[] = ['type' => 'T_TEXT', 'value' => '@'];
                    $cursor += 2;
                    continue;
                }

                $rest = substr($source, $cursor);

                // @verbatim ... @endverbatim
                if (preg_match('/^@verbatim\b\s*(?:\r?\n)?/i', $rest, $m)) {
                    $startContent = $cursor + strlen($m[0]);
                    $endPos = stripos($source, '@endverbatim', $startContent);
                    if ($endPos !== false) {
                        $rawBlock = substr($source, $startContent, $endPos - $startContent);
                        $tokens[] = ['type' => 'T_TEXT', 'value' => $rawBlock];
                        $cursor = $endPos + strlen('@endverbatim');
                        // Consume optional trailing newline after @endverbatim
                        if ($cursor < $length && $source[$cursor] === "\r") $cursor++;
                        if ($cursor < $length && $source[$cursor] === "\n") $cursor++;
                        continue;
                    }
                }

                // @auth / @endauth / @guest / @endguest / @try / @endtry
                if (preg_match('/^@auth(?:\s+|$)/i', $rest)) {
                    $tokens[] = ['type' => 'T_AUTH_START', 'raw' => '@auth'];
                    $cursor += strlen('@auth');
                    continue;
                }
                if (preg_match('/^@endauth(?:\s+|$)/i', $rest)) {
                    $tokens[] = ['type' => 'T_AUTH_END', 'raw' => '@endauth'];
                    $cursor += strlen('@endauth');
                    continue;
                }
                if (preg_match('/^@guest(?:\s+|$)/i', $rest)) {
                    $tokens[] = ['type' => 'T_GUEST_START', 'raw' => '@guest'];
                    $cursor += strlen('@guest');
                    continue;
                }
                if (preg_match('/^@endguest(?:\s+|$)/i', $rest)) {
                    $tokens[] = ['type' => 'T_GUEST_END', 'raw' => '@endguest'];
                    $cursor += strlen('@endguest');
                    continue;
                }
                // @protect ["/login"] [role="admin,editor"] [redirect="/login"] OR @protect("admin", "/login")
                if (preg_match('/^@protect(?![a-zA-Z0-9_])([^\r\n]*)(?:\r?\n|$)/i', $rest, $m)) {
                    $argStr = trim($m[1]);
                    $redirect = '/login';
                    $role = null;
                    if (preg_match('/^\((.*)\)$/', $argStr, $parenM)) {
                        $argStr = trim($parenM[1]);
                    }
                    if (preg_match('/role\s*=\s*["\']([^"\']+)["\']/i', $argStr, $rm)) {
                        $role = trim($rm[1]);
                        $argStr = trim(str_replace($rm[0], '', $argStr));
                    }
                    if (preg_match('/redirect\s*=\s*["\']([^"\']+)["\']/i', $argStr, $rdm)) {
                        $redirect = trim($rdm[1]);
                        $argStr = trim(str_replace($rdm[0], '', $argStr));
                    }
                    if (preg_match('/^["\']([^"\']+)["\']\s*,\s*["\']([^"\']+)["\']$/', $argStr, $twoM)) {
                        $role = $role ?? trim($twoM[1]);
                        $redirect = trim($twoM[2]);
                    } elseif (preg_match('/^["\']([^"\']+)["\']$/', $argStr, $pm)) {
                        $redirect = trim($pm[1]);
                    }
                    $tokens[] = [
                        'type'     => 'T_PROTECT',
                        'redirect' => $redirect,
                        'role'     => $role,
                        'raw'      => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @role "admin,editor" OR @role("admin,editor") ... @else ... @endrole
                if (preg_match('/^@role\s*(?:\(\s*["\']([^"\']+)["\']\s*\)|["\']([^"\']+)["\'])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $rolesStr = $m[1] !== '' ? $m[1] : ($m[2] ?? '');
                    $tokens[] = [
                        'type'  => 'T_ROLE_START',
                        'roles' => trim($rolesStr),
                        'raw'   => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }
                if (preg_match('/^@endrole(?![a-zA-Z0-9_])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_ROLE_END', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @mail to="..." subject="..." ... @endmail
                if (preg_match('/^@mail\s+([^\r\n]+)(?:\r?\n|$)/i', $rest, $m)) {
                    $attrs = self::parseAttributes($m[1]);
                    $tokens[] = [
                        'type'    => 'T_MAIL_START',
                        'to'      => (string)($attrs['to'] ?? ''),
                        'subject' => (string)($attrs['subject'] ?? 'Notification'),
                        'raw'     => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }
                if (preg_match('/^@endmail(?![a-zA-Z0-9_])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_MAIL_END', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @http get|post|put|delete <var> (from|to) "<url>" [body="..."]
                if (preg_match('/^@http\s+(get|post|put|patch|delete)\s+([a-zA-Z_][a-zA-Z0-9_]*)\s+(?:from|to)\s+["\']([^"\']+)["\'](?:\s+body\s*=\s*["\']([^"\']*)["\'])?\s*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type'   => 'T_HTTP',
                        'method' => strtoupper($m[1]),
                        'var'    => $m[2],
                        'url'    => $m[3],
                        'body'   => $m[4] ?? null,
                        'raw'    => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }
                if (preg_match('/^@try(?:\s+|$)/i', $rest)) {
                    $tokens[] = ['type' => 'T_TRY_START', 'raw' => '@try'];
                    $cursor += strlen('@try');
                    continue;
                }
                if (preg_match('/^@catch(?:\s+([a-zA-Z0-9_]+))?(?:\s+|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type' => 'T_CATCH_START',
                        'var' => !empty($m[1]) ? $m[1] : 'error',
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }
                if (preg_match('/^@endtry(?:\s+|$)/i', $rest)) {
                    $tokens[] = ['type' => 'T_TRY_END', 'raw' => '@endtry'];
                    $cursor += strlen('@endtry');
                    continue;
                }

                // @layout "name"
                if (preg_match('/^@layout\s+["\']([^"\']+)["\']\s*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type' => 'T_LAYOUT',
                        'file' => trim($m[1]),
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @section "name", "inline value"  OR  @section "name" = "inline value"
                if (preg_match('/^@section\s+["\']([^"\']+)["\']\s*[,=]\s*(?:"(?<dq>[^"]*)"|\'(?<sq>[^\']*)\')\s*(?:\r?\n|$)/i', $rest, $m, PREG_UNMATCHED_AS_NULL)) {
                    $tokens[] = [
                        'type' => 'T_SECTION_INLINE',
                        'name' => trim($m[1]),
                        'value' => $m['dq'] ?? $m['sq'] ?? '',
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @section "name"
                if (preg_match('/^@section\s+["\']([^"\']+)["\']\s*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type' => 'T_SECTION_START',
                        'name' => trim($m[1]),
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @endsection
                if (preg_match('/^@endsection\s*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_SECTION_END', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @yield "name" [, "default"] (can appear inline e.g. inside <title>@yield "title"</title>)
                if (preg_match('/^@yield\s+["\']([^"\']+)["\'](?:\s*,\s*(?:"(?<dq>[^"]*)"|\'(?<sq>[^\']*)\'))?[ \t]*(?:\r?\n)?/i', $rest, $m, PREG_UNMATCHED_AS_NULL)) {
                    $tokens[] = [
                        'type' => 'T_YIELD',
                        'name' => trim($m[1]),
                        'default' => $m['dq'] ?? $m['sq'] ?? '',
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @set var = expr
                if (preg_match('/^@set\s+([a-zA-Z_][a-zA-Z0-9_]*)\s*=\s*(.+?)\s*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type' => 'T_SET',
                        'name' => $m[1],
                        'expression' => trim($m[2]),
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @json expr
                if (preg_match('/^@json\s+(.+?)\s*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type' => 'T_JSON',
                        'expression' => trim($m[1]),
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @xml ... @endxml
                if (preg_match('/^@xml(?![a-zA-Z0-9_])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_XML_START', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }
                if (preg_match('/^@endxml(?![a-zA-Z0-9_])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_XML_END', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @publish_due table
                if (preg_match('/^@publish_due\s+([a-zA-Z0-9_]+)[ \t]*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type'  => 'T_PUBLISH_DUE',
                        'table' => trim($m[1]),
                        'raw'   => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @fetch (single-line query) or @query (block query, supports inline @endquery on same line)
                if (preg_match('/^@(query|fetch)\s+([^\r\n]+)(?:\r?\n|$)/i', $rest, $m)) {
                    $directive = strtolower($m[1]);
                    $rawLine = $m[2];
                    $hasInlineEndQuery = false;
                    $tailAfterEndQuery = 0;

                    if ($directive === 'query' && preg_match('/^(.*?)\s*@endquery(.*)$/i', $rawLine, $eqm)) {
                        $rawLine = trim($eqm[1]);
                        $hasInlineEndQuery = true;
                        $tailAfterEndQuery = strlen($eqm[2]);
                    }

                    $parsedQuery = self::parseQueryDirective($rawLine);
                    if ($parsedQuery !== null) {
                        $parsedQuery['type'] = $directive === 'fetch' ? 'T_FETCH' : 'T_QUERY_START';
                        $parsedQuery['raw'] = $m[0];
                        $tokens[] = $parsedQuery;
                        if ($hasInlineEndQuery) {
                            $tokens[] = ['type' => 'T_QUERY_END', 'raw' => '@endquery'];
                            $cursor += strlen($m[0]) - $tailAfterEndQuery;
                            // Rewind only if there's trailing code on same line; if just EOL, advance past full match
                            if (trim($eqm[2]) === '') {
                                $cursor = $cursor + $tailAfterEndQuery;
                            }
                        } else {
                            $cursor += strlen($m[0]);
                        }
                        continue;
                    }
                }

                // @endquery
                if (preg_match('/^@endquery(?![a-zA-Z0-9_])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_QUERY_END', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @forelse (<array> as [<key> =>] <item>) OR @forelse <array> as [<key> =>] <item>
                if (preg_match('/^@forelse\s*\(\s*([a-zA-Z0-9_\.]+)\s+as\s+(?:([a-zA-Z0-9_]+)\s*=>\s*)?([a-zA-Z0-9_]+)\s*\)[ \t]*(?:\r?\n)?/i', $rest, $m)
                    || preg_match('/^@forelse\s+([a-zA-Z0-9_\.]+)\s+as\s+(?:([a-zA-Z0-9_]+)\s*=>\s*)?([a-zA-Z0-9_]+)[ \t]*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type'  => 'T_FORELSE_START',
                        'array' => $m[1],
                        'key'   => !empty($m[2]) ? $m[2] : null,
                        'item'  => $m[3],
                        'raw'   => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @empty
                if (preg_match('/^@empty(?![a-zA-Z0-9_])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_EMPTY', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @endforelse
                if (preg_match('/^@endforelse(?![a-zA-Z0-9_])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_FORELSE_END', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @foreach (<array> as [<key> =>] <item>) OR @foreach <array> as [<key> =>] <item>
                if (preg_match('/^@foreach\s*\(\s*([a-zA-Z0-9_\.]+)\s+as\s+(?:([a-zA-Z0-9_]+)\s*=>\s*)?([a-zA-Z0-9_]+)\s*\)[ \t]*(?:\r?\n)?/i', $rest, $m)
                    || preg_match('/^@foreach\s+([a-zA-Z0-9_\.]+)\s+as\s+(?:([a-zA-Z0-9_]+)\s*=>\s*)?([a-zA-Z0-9_]+)[ \t]*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type'  => 'T_FOREACH_START',
                        'array' => $m[1],
                        'key'   => !empty($m[2]) ? $m[2] : null,
                        'item'  => $m[3],
                        'raw'   => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @endforeach
                if (preg_match('/^@endforeach(?![a-zA-Z0-9_])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_FOREACH_END', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @if (<condition>) (supports inline e.g. inside class="...") OR @if <condition>
                if (preg_match('/^@if\s*\(/i', $rest, $m)) {
                    $openPos = strlen($m[0]) - 1;
                    $closePos = self::scanBalancedParen($rest, $openPos);
                    if ($closePos !== null) {
                        $cond = trim(substr($rest, $openPos + 1, $closePos - $openPos - 1));
                        $adv = $closePos + 1;
                        if (preg_match('/^[ \t]*\r?\n/', substr($rest, $adv), $eolM)) {
                            $adv += strlen($eolM[0]);
                        }
                        $tokens[] = [
                            'type'      => 'T_IF_START',
                            'condition' => $cond,
                            'raw'       => substr($rest, 0, $adv)
                        ];
                        $cursor += $adv;
                        continue;
                    }
                }
                if (preg_match('/^@if\s+(.+?)\s*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type' => 'T_IF_START',
                        'condition' => trim($m[1]),
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @elseif (<condition>) OR @elseif <condition>
                if (preg_match('/^@elseif\s*\(/i', $rest, $m)) {
                    $openPos = strlen($m[0]) - 1;
                    $closePos = self::scanBalancedParen($rest, $openPos);
                    if ($closePos !== null) {
                        $cond = trim(substr($rest, $openPos + 1, $closePos - $openPos - 1));
                        $adv = $closePos + 1;
                        if (preg_match('/^[ \t]*\r?\n/', substr($rest, $adv), $eolM)) {
                            $adv += strlen($eolM[0]);
                        }
                        $tokens[] = [
                            'type'      => 'T_ELSEIF',
                            'condition' => $cond,
                            'raw'       => substr($rest, 0, $adv)
                        ];
                        $cursor += $adv;
                        continue;
                    }
                }
                if (preg_match('/^@elseif\s+(.+?)\s*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type' => 'T_ELSEIF',
                        'condition' => trim($m[1]),
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @else
                if (preg_match('/^@else(?![a-zA-Z0-9_])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_ELSE', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @endif
                if (preg_match('/^@endif(?![a-zA-Z0-9_])[ \t]*(?:\r?\n)?/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_IF_END', 'raw' => $m[0]];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // @include "filename" [with attr="val" ...]
                if (preg_match('/^@include\s+["\']([^"\']+)["\'](?:\s+with\s+([^\r\n]+))?\s*(?:\r?\n|$)/i', $rest, $m)) {
                    $tokens[] = [
                        'type' => 'T_INCLUDE',
                        'file' => $m[1],
                        'with' => !empty($m[2]) ? self::parseAttributes($m[2]) : [],
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }
            }

            // 6. HTML Comments & Tags: Form Directives & Custom Hyphenated Components
            if ($source[$cursor] === '<') {
                // Skip HTML comments <!-- ... --> as raw text so commented-out tags never open component/form blocks
                if (substr($source, $cursor, 4) === '<!--') {
                    $commentEnd = strpos($source, '-->', $cursor + 4);
                    if ($commentEnd !== false) {
                        $tokens[] = ['type' => 'T_TEXT', 'value' => substr($source, $cursor, ($commentEnd + 3) - $cursor)];
                        $cursor = $commentEnd + 3;
                        continue;
                    }
                }

                $rest = substr($source, $cursor);

                // 6.0 Closing </button> for <button @delete|@logout>
                if ($pendingFormButtonClose && preg_match('/^<\/button\s*>/i', $rest, $m)) {
                    $tokens[] = ['type' => 'T_FORM_BUTTON_END', 'raw' => $m[0]];
                    $pendingFormButtonClose = false;
                    $cursor += strlen($m[0]);
                    continue;
                }

                // 6A. Closing custom component tag: </one-card> or </product-card>
                if (preg_match('/^<\/([a-zA-Z0-9]+-[a-zA-Z0-9-]+)\s*>/i', $rest, $m)) {
                    $tokens[] = [
                        'type' => 'T_ONE_COMPONENT_END',
                        'name' => strtolower(preg_replace('/^one-/i', '', $m[1])),
                        'raw' => $m[0]
                    ];
                    $cursor += strlen($m[0]);
                    continue;
                }

                // 6B. Form / Button Directive (<form ... @insert="table" ...> or <button @delete="table" ...>)
                if (preg_match('/^<(form|button)\s/i', $rest, $tagTypeMatch)) {
                    $tagEnd = self::scanTagEnd($source, $cursor);
                    if ($tagEnd !== null) {
                        $fullTag = substr($source, $cursor, $tagEnd - $cursor + 1);
                        $formToken = self::parseFormDirectiveTag($fullTag, strtolower($tagTypeMatch[1]));
                        if ($formToken !== null) {
                            if ($formToken['tagName'] === 'button') {
                                $pendingFormButtonClose = true;
                            }
                            $tokens[] = $formToken;
                            $cursor = $tagEnd + 1;
                            continue;
                        }
                    }
                }

                // 6C. Opening or Self-closing custom component tag (<one-card ...>, <my-widget ... />)
                if (preg_match('/^<([a-zA-Z0-9]+-[a-zA-Z0-9-]+)(?=[\s\/>])/i', $rest, $compMatch)) {
                    $tagEnd = self::scanTagEnd($source, $cursor);
                    if ($tagEnd !== null) {
                        $fullTag = substr($source, $cursor, $tagEnd - $cursor + 1);
                        $innerStart = 1 + strlen($compMatch[1]);
                        $innerLen = ($tagEnd - $cursor) - $innerStart;
                        $rawInner = substr($fullTag, $innerStart, $innerLen);
                        $isSelfClosing = str_ends_with(rtrim($rawInner), '/');
                        if ($isSelfClosing) {
                            $rawInner = substr(rtrim($rawInner), 0, -1);
                        }

                        $tokens[] = [
                            'type' => $isSelfClosing ? 'T_ONE_COMPONENT_SELF' : 'T_ONE_COMPONENT_START',
                            'name' => strtolower(preg_replace('/^one-/i', '', $compMatch[1])),
                            'attributes' => self::parseAttributes($rawInner),
                            'raw' => $fullTag
                        ];
                        $cursor = $tagEnd + 1;
                        continue;
                    }
                }
            }

            // 7. Plain text scan up to next candidate marker
            $nextSpecial = $length;

            $nextVar = strpos($source, '{{', $cursor);
            if ($nextVar !== false && $nextVar < $nextSpecial) $nextSpecial = $nextVar;

            $nextRawVar = strpos($source, '{!!', $cursor);
            if ($nextRawVar !== false && $nextRawVar < $nextSpecial) $nextSpecial = $nextRawVar;

            $nextAt = strpos($source, '@', $cursor);
            if ($nextAt !== false && $nextAt < $nextSpecial) $nextSpecial = $nextAt;

            $nextHtmlComment = strpos($source, '<!--', $cursor);
            if ($nextHtmlComment !== false && $nextHtmlComment < $nextSpecial) $nextSpecial = $nextHtmlComment;

            // Next hyphenated tag <something-tag or </something-tag
            if (preg_match('/<\/?[a-zA-Z0-9]+-[a-zA-Z0-9-]+/i', $source, $m, PREG_OFFSET_CAPTURE, $cursor)) {
                if ($m[0][1] < $nextSpecial) $nextSpecial = $m[0][1];
            }

            // Next <form, <button, or </button> tag
            if (preg_match('/<(?:form|button)\s|<\/button\s*>/i', $source, $m, PREG_OFFSET_CAPTURE, $cursor)) {
                if ($m[0][1] < $nextSpecial) $nextSpecial = $m[0][1];
            }

            if ($nextSpecial === $cursor) {
                $tokens[] = ['type' => 'T_TEXT', 'value' => $source[$cursor]];
                $cursor++;
            } else {
                $textChunk = substr($source, $cursor, $nextSpecial - $cursor);
                $tokens[] = ['type' => 'T_TEXT', 'value' => $textChunk];
                $cursor = $nextSpecial;
            }
        }

        return self::mergeTextTokens($tokens);
    }

    /**
     * Scan until closing '>' while respecting single/double quotes and {{ ... }} blocks.
     */
    private static function scanTagEnd(string $source, int $startCursor): ?int {
        $len = strlen($source);
        $i = $startCursor + 1;
        $quote = null;

        while ($i < $len) {
            $ch = $source[$i];
            if ($quote !== null) {
                if ($ch === $quote) {
                    $quote = null;
                }
            } else {
                if ($ch === '"' || $ch === "'") {
                    $quote = $ch;
                } elseif ($ch === '{' && $i + 1 < $len && $source[$i + 1] === '{') {
                    $close = strpos($source, '}}', $i + 2);
                    if ($close !== false) {
                        $i = $close + 2;
                        continue;
                    }
                } elseif ($ch === '>') {
                    return $i;
                }
            }
            $i++;
        }

        return null;
    }

    /**
     * Parse any <form ...> or <button ...> containing @insert/@register/@update/@delete/@login/@logout
     * regardless of attribute ordering.
     */
    private static function parseFormDirectiveTag(string $fullTag, string $tagName): ?array {
        $inner = trim(substr($fullTag, 1 + strlen($tagName), -1));
        $attrs = self::parseAttributes($inner);

        $directiveMap = [
            '@insert'          => 'T_FORM_INSERT',
            '@register'        => 'T_FORM_REGISTER',
            '@update'          => 'T_FORM_UPDATE',
            '@upsert'          => 'T_FORM_UPSERT',
            '@delete'          => 'T_FORM_DELETE',
            '@login'           => 'T_FORM_LOGIN',
            '@logout'          => 'T_FORM_LOGOUT',
            '@forgot_password' => 'T_FORM_FORGOT_PASSWORD',
            '@reset_password'  => 'T_FORM_RESET_PASSWORD',
            '@pay'             => 'T_FORM_PAY',
            '@cart_add'        => 'T_FORM_CART_ADD',
            '@cart_update'     => 'T_FORM_CART_UPDATE',
            '@cart_remove'     => 'T_FORM_CART_REMOVE',
            '@cart_clear'      => 'T_FORM_CART_CLEAR',
            '@cart_coupon'     => 'T_FORM_CART_COUPON',
            '@checkout'        => 'T_FORM_CHECKOUT',
            '@wishlist_toggle' => 'T_FORM_WISHLIST_TOGGLE',
            '@bookmark_toggle' => 'T_FORM_BOOKMARK_TOGGLE',
            '@react'           => 'T_FORM_REACT',
            '@subscribe'       => 'T_FORM_SUBSCRIBE',
            '@comment'         => 'T_FORM_COMMENT',
            '@bulk'            => 'T_FORM_BULK',
            '@export'          => 'T_FORM_EXPORT_CSV',
            '@media_upload'    => 'T_FORM_MEDIA_UPLOAD',
        ];

        $foundType = null;
        $table = '';
        foreach ($directiveMap as $dirAttr => $tokType) {
            if (array_key_exists($dirAttr, $attrs)) {
                $foundType = $tokType;
                $table = is_string($attrs[$dirAttr]) ? $attrs[$dirAttr] : '';
                unset($attrs[$dirAttr]);
                break;
            }
        }

        if ($foundType === null) {
            return null;
        }

        $where = isset($attrs['where']) && is_string($attrs['where']) ? $attrs['where'] : null;
        $validate = isset($attrs['validate']) && is_string($attrs['validate']) ? $attrs['validate'] : null;
        $redirect = isset($attrs['redirect']) && is_string($attrs['redirect']) ? $attrs['redirect'] : null;
        $fields = isset($attrs['fields']) && is_string($attrs['fields']) ? $attrs['fields'] : null;
        $success = isset($attrs['success']) && is_string($attrs['success']) ? $attrs['success'] : null;
        $owner = isset($attrs['owner']) && is_string($attrs['owner']) ? $attrs['owner'] : null;
        $allow = isset($attrs['allow']) && is_string($attrs['allow']) ? $attrs['allow'] : null;
        $mail = isset($attrs['mail']) && is_string($attrs['mail']) ? $attrs['mail'] : null;
        $mailSubject = isset($attrs['mail-subject']) && is_string($attrs['mail-subject']) ? $attrs['mail-subject'] : null;
        $gateway = isset($attrs['gateway']) && is_string($attrs['gateway']) ? $attrs['gateway'] : null;
        $amount = isset($attrs['amount']) && is_string($attrs['amount']) ? $attrs['amount'] : null;
        $currency = isset($attrs['currency']) && is_string($attrs['currency']) ? $attrs['currency'] : null;
        $slugFrom = isset($attrs['slug-from']) && is_string($attrs['slug-from']) ? $attrs['slug-from'] : null;

        $isAjax = !empty($attrs['ajax']);
        $ajaxTarget = isset($attrs['target']) && is_string($attrs['target']) ? $attrs['target'] : null;
        $isReset = !empty($attrs['reset']);

        unset(
            $attrs['where'], $attrs['validate'], $attrs['redirect'], $attrs['fields'], $attrs['success'],
            $attrs['owner'], $attrs['allow'], $attrs['mail'], $attrs['mail-subject'],
            $attrs['gateway'], $attrs['amount'], $attrs['currency'], $attrs['slug-from'],
            $attrs['ajax'], $attrs['target'], $attrs['reset']
        );

        if ($isAjax) {
            $attrs['data-oneweb-ajax'] = '1';
            if ($ajaxTarget !== null) $attrs['data-oneweb-target'] = $ajaxTarget;
            if ($isReset) $attrs['data-oneweb-reset'] = '1';
        }

        // Rebuild remaining HTML attributes cleanly
        $extraParts = [];
        foreach ($attrs as $k => $v) {
            if ($v === true) {
                $extraParts[] = $k;
            } else {
                $quote = strpos((string)$v, '"') !== false ? "'" : '"';
                $extraParts[] = $k . '=' . $quote . $v . $quote;
            }
        }
        $extra = !empty($extraParts) ? ' ' . implode(' ', $extraParts) : '';

        return [
            'type'        => $foundType,
            'tagName'     => $tagName,
            'table'       => $table,
            'where'       => $where,
            'validate'    => $validate,
            'redirect'    => $redirect,
            'fields'      => $fields,
            'success'     => $success,
            'owner'       => $owner,
            'allow'       => $allow,
            'mail'        => $mail,
            'mailSubject' => $mailSubject,
            'gateway'     => $gateway,
            'amount'      => $amount,
            'currency'    => $currency,
            'slugFrom'    => $slugFrom,
            'ajax'        => $isAjax,
            'extra'       => $extra,
            'raw'         => $fullTag
        ];
    }

    /**
     * Parse @query / @fetch body:
     *   [var from] table [(left|inner) join t2 on a = b] [select cols] [where ...] [group by cols] [order by ...] [limit N | paginate N] [first]
     */
    private static function parseQueryDirective(string $body): ?array {
        $body = trim($body);
        if ($body === '') return null;

        $first = false;
        if (preg_match('/\s+first$/i', $body)) {
            $first = true;
            $body = trim(preg_replace('/\s+first$/i', '', $body));
        }

        $paginate = null;
        if (preg_match('/\s+paginate\s+([0-9]+)$/i', $body, $pm)) {
            $paginate = (int)$pm[1];
            $body = trim(substr($body, 0, -strlen($pm[0])));
        }

        $limit = null;
        if (preg_match('/\s+limit\s+([0-9]+)$/i', $body, $lm)) {
            $limit = (int)$lm[1];
            $body = trim(substr($body, 0, -strlen($lm[0])));
        }

        $orderBy = null;
        if (preg_match('/\s+order\s+by\s+([a-zA-Z0-9_.\s,]+)$/i', $body, $om)) {
            $orderBy = trim($om[1]);
            $body = trim(substr($body, 0, -strlen($om[0])));
        }

        $groupBy = null;
        if (preg_match('/\s+group\s+by\s+([a-zA-Z0-9_.\s,]+)$/i', $body, $gm)) {
            $groupBy = trim($gm[1]);
            $body = trim(substr($body, 0, -strlen($gm[0])));
        }

        // Extract optional `search={{ expr }} in="col1,col2"` (or `search {{ expr }} in col1,col2`) and `match col1={{ expr1 }}, col2={{ expr2 }}`
        $searchExpr = null;
        $searchCols = [];
        if (preg_match('/\s+search(?:\s*=\s*|\s+)(\{\{.+?\}\}|["\'][^"\']*["\']|[a-zA-Z0-9_.]+)\s+in(?:\s*=\s*|\s+)["\']?([a-zA-Z0-9_.,\s]+)["\']?/i', $body, $srm)) {
            $searchExpr = trim($srm[1]);
            $searchCols = array_values(array_filter(array_map('trim', explode(',', $srm[2]))));
            $body = trim(str_replace($srm[0], '', $body));
        }

        $matches = [];
        if (preg_match('/\s+match\s+((?:[a-zA-Z0-9_.]+=\{\{.+?\}\}|[a-zA-Z0-9_.]+=["\'][^"\']*["\'])(?:\s*,\s*(?:[a-zA-Z0-9_.]+=\{\{.+?\}\}|[a-zA-Z0-9_.]+=["\'][^"\']*["\']))*)/i', $body, $mm)) {
            if (preg_match_all('/([a-zA-Z0-9_.]+)\s*=\s*(\{\{.+?\}\}|["\'][^"\']*["\'])/', $mm[1], $pairM, PREG_SET_ORDER)) {
                foreach ($pairM as $pair) {
                    $matches[] = ['col' => trim($pair[1]), 'expr' => trim($pair[2])];
                }
            }
            $body = trim(str_replace($mm[0], '', $body));
        }

        $byExpr = null;
        if (preg_match('/\s+by(?:\s*=\s*|\s+)(\{\{.+?\}\}|["\'][^"\']*["\']|[a-zA-Z0-9_.]+)/i', $body, $bm)) {
            $byExpr = trim($bm[1]);
            $body = trim(str_replace($bm[0], '', $body));
            $first = true;
        }

        $where = null;
        if (preg_match('/^(.+?)\s+where\s+(.+)$/i', $body, $wm)) {
            $where = trim($wm[2]);
            $body = trim($wm[1]);
        }

        $joins = [];
        $body = preg_replace_callback('/\s+((?:left|inner)\s+)?join\s+([a-zA-Z0-9_]+)\s+on\s+([a-zA-Z0-9_.]+)\s*=\s*([a-zA-Z0-9_.]+)/i', function($jm) use (&$joins) {
            $joinKind = !empty(trim($jm[1])) ? strtoupper(trim($jm[1])) . ' JOIN' : 'INNER JOIN';
            $joins[] = [
                'type'  => $joinKind,
                'table' => $jm[2],
                'left'  => $jm[3],
                'right' => $jm[4],
            ];
            return '';
        }, $body);
        $body = trim((string)$body);

        $select = null;
        if (preg_match('/^(.+?)\s+select\s+(.+)$/i', $body, $sm)) {
            $select = trim($sm[2]);
            $body = trim($sm[1]);
        }

        // Remaining $body is either "<var> from <table>" or "<table>"
        if (preg_match('/^([a-zA-Z0-9_]+)\s+from\s+([a-zA-Z0-9_]+)$/i', $body, $hm)) {
            $variable = $hm[1];
            $table = $hm[2];
        } elseif (preg_match('/^([a-zA-Z0-9_]+)$/i', $body, $hm)) {
            $variable = $hm[1];
            $table = $hm[1];
        } else {
            return null;
        }

        return [
            'variable'   => $variable,
            'table'      => $table,
            'select'     => $select,
            'joins'      => $joins,
            'where'      => $where,
            'matches'    => $matches,
            'searchExpr' => $searchExpr,
            'searchCols' => $searchCols,
            'byExpr'     => $byExpr,
            'groupBy'    => $groupBy,
            'orderBy'    => $orderBy,
            'limit'      => $limit,
            'paginate'   => $paginate,
            'first'      => $first,
        ];
    }

    private static function mergeTextTokens(array $tokens): array {
        $merged = [];
        $currentText = '';

        foreach ($tokens as $token) {
            if ($token['type'] === 'T_TEXT') {
                $currentText .= $token['value'];
            } else {
                if ($currentText !== '') {
                    $merged[] = ['type' => 'T_TEXT', 'value' => $currentText];
                    $currentText = '';
                }
                $merged[] = $token;
            }
        }

        if ($currentText !== '') {
            $merged[] = ['type' => 'T_TEXT', 'value' => $currentText];
        }

        return $merged;
    }

    private static function scanBalancedParen(string $str, int $openOffset): ?int {
        $len = strlen($str);
        if ($openOffset < 0 || $openOffset >= $len || $str[$openOffset] !== '(') {
            return null;
        }
        $depth = 0;
        $quote = null;
        for ($i = $openOffset; $i < $len; $i++) {
            $ch = $str[$i];
            if ($quote !== null) {
                if ($ch === $quote && ($i === 0 || $str[$i - 1] !== '\\')) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === '(') {
                $depth++;
            } elseif ($ch === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return null;
    }

    public static function parseAttributes(string $attrString): array {
        $attributes = [];
        $pattern = '/([@a-zA-Z0-9_:-]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?/';
        if (preg_match_all($pattern, trim($attrString), $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $key = strtolower($match[1]);
                if (isset($match[2]) && $match[2] !== '') {
                    $attributes[$key] = $match[2];
                } elseif (isset($match[3]) && $match[3] !== '') {
                    $attributes[$key] = $match[3];
                } elseif (isset($match[4]) && $match[4] !== '') {
                    $attributes[$key] = $match[4];
                } else {
                    // Explicit empty quoted attribute like value="" vs boolean attribute
                    if (strpos($match[0], '=') !== false) {
                        $attributes[$key] = '';
                    } else {
                        $attributes[$key] = true;
                    }
                }
            }
        }
        return $attributes;
    }
}
