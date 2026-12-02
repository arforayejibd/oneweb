<?php

namespace OneWeb\Engine;

class ComponentRegistry
{
    public static function has(string $name): bool
    {
        $clean = strtolower(trim(preg_replace('/^one-/i', '', $name)));
        $known = [
            'container', 'grid', 'card', 'button', 'badge',
            'heading', 'alert', 'input', 'textarea', 'select',
            'form', 'table', 'pagination', 'modal', 'counter', 'qty', 'toast', 'flash'
        ];
        return in_array($clean, $known, true);
    }

    /**
     * Render a built-in <one-component> node to standard HTML with clean, flexible light styling.
     */
    public static function render(string $name, array $attributes, string $childrenHtml, array $context = []): string
    {
        $name = strtolower(trim(preg_replace('/^one-/i', '', $name)));
        $customClass = $attributes['class'] ?? '';

        switch ($name) {
            case 'container':
                $maxWidth = $attributes['max-width'] ?? '7xl';
                $extra = self::buildExtraAttrs($attributes, ['max-width', 'class']);
                return "<div class=\"max-w-{$maxWidth} mx-auto px-4 sm:px-6 lg:px-8 py-8 {$customClass}\"{$extra}>\n{$childrenHtml}\n</div>";

            case 'grid':
                $cols = $attributes['cols'] ?? '3';
                $gap = $attributes['gap'] ?? '6';
                $extra = self::buildExtraAttrs($attributes, ['cols', 'gap', 'class']);

                $gridColsClass = match ($cols) {
                    '1' => 'grid-cols-1',
                    '2' => 'grid-cols-1 md:grid-cols-2',
                    '3' => 'grid-cols-1 md:grid-cols-2 lg:grid-cols-3',
                    '4' => 'grid-cols-1 md:grid-cols-2 lg:grid-cols-4',
                    default => "grid-cols-1 md:grid-cols-{$cols}"
                };

                return "<div class=\"grid {$gridColsClass} gap-{$gap} {$customClass}\"{$extra}>\n{$childrenHtml}\n</div>";

            case 'card':
                $title = isset($attributes['title']) ? htmlspecialchars((string)$attributes['title'], ENT_QUOTES, 'UTF-8') : null;
                $price = isset($attributes['price']) ? htmlspecialchars((string)$attributes['price'], ENT_QUOTES, 'UTF-8') : null;
                $badge = isset($attributes['badge']) ? htmlspecialchars((string)$attributes['badge'], ENT_QUOTES, 'UTF-8') : null;
                $badgeVariant = $attributes['badge-variant'] ?? 'info';
                $extra = self::buildExtraAttrs($attributes, ['title', 'price', 'badge', 'badge-variant', 'class']);

                $html = "<div class=\"bg-white rounded-xl border border-gray-200 p-6 shadow-sm hover:shadow transition-shadow flex flex-col justify-between {$customClass}\"{$extra}>\n";
                $html .= "  <div>\n";

                if ($badge !== null && $badge !== '') {
                    $html .= "    <div class=\"mb-3\">" . self::render('badge', ['variant' => $badgeVariant], $badge, $context) . "</div>\n";
                }

                if ($title !== null && $title !== '') {
                    $html .= "    <h3 class=\"text-lg font-bold text-gray-900 tracking-tight\">{$title}</h3>\n";
                }

                if (!empty(trim($childrenHtml))) {
                    $html .= "    <div class=\"text-gray-600 text-sm leading-relaxed mt-2.5\">\n{$childrenHtml}\n    </div>\n";
                }

                $html .= "  </div>\n";

                if ($price !== null && $price !== '') {
                    $html .= "  <div class=\"mt-6 pt-4 border-t border-gray-100 flex items-center justify-between\">\n";
                    $html .= "    <span class=\"text-xs font-semibold text-gray-500 uppercase tracking-wider\">Price</span>\n";
                    $html .= "    <span class=\"text-2xl font-extrabold text-gray-900\">{$price}</span>\n";
                    $html .= "  </div>\n";
                }

                $html .= "</div>";
                return $html;

            case 'button':
                $href = $attributes['href'] ?? null;
                $variant = $attributes['variant'] ?? 'primary';
                $type = htmlspecialchars((string)($attributes['type'] ?? 'button'), ENT_QUOTES, 'UTF-8');
                $openModal = $attributes['open'] ?? null;
                if ($openModal !== null) {
                    $attributes['data-oneweb-open'] = $openModal;
                }
                $extra = self::buildExtraAttrs($attributes, ['href', 'variant', 'type', 'open', 'class']);

                $baseClasses = "inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg font-medium text-sm transition-colors cursor-pointer select-none";

                $variantClasses = match ($variant) {
                    'secondary' => 'bg-gray-100 text-gray-800 hover:bg-gray-200 border border-gray-300',
                    'outline'   => 'bg-transparent text-gray-700 border border-gray-300 hover:bg-gray-50',
                    'danger'    => 'bg-red-600 text-white hover:bg-red-700 shadow-sm',
                    'success'   => 'bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm',
                    default     => 'bg-blue-600 text-white hover:bg-blue-700 shadow-sm'
                };

                $classes = trim("{$baseClasses} {$variantClasses} {$customClass}");

                if ($href !== null) {
                    $escapedHref = htmlspecialchars((string)$href, ENT_QUOTES, 'UTF-8');
                    return "<a href=\"{$escapedHref}\" class=\"{$classes}\"{$extra}>{$childrenHtml}</a>";
                }
                return "<button type=\"{$type}\" class=\"{$classes}\"{$extra}>{$childrenHtml}</button>";

            case 'badge':
                $variant = $attributes['variant'] ?? 'info';
                $extra = self::buildExtraAttrs($attributes, ['variant', 'class']);

                $variantClasses = match ($variant) {
                    'success' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                    'warning' => 'bg-amber-50 text-amber-700 border-amber-200',
                    'danger'  => 'bg-red-50 text-red-700 border-red-200',
                    'purple'  => 'bg-purple-50 text-purple-700 border-purple-200',
                    default   => 'bg-blue-50 text-blue-700 border-blue-200'
                };

                return "<span class=\"inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium border {$variantClasses} {$customClass}\"{$extra}><span class=\"w-1.5 h-1.5 rounded-full bg-current\"></span>{$childrenHtml}</span>";

            case 'heading':
                $level = (string)($attributes['level'] ?? '2');
                $level = in_array($level, ['1', '2', '3', '4', '5', '6'], true) ? $level : '2';
                $extra = self::buildExtraAttrs($attributes, ['level', 'class']);

                $sizeClass = match ($level) {
                    '1'     => 'text-3xl sm:text-5xl font-extrabold tracking-tight text-gray-900 mb-4 leading-tight',
                    '2'     => 'text-2xl sm:text-3xl font-bold tracking-tight text-gray-900 mb-3',
                    '3'     => 'text-xl sm:text-2xl font-bold tracking-tight text-gray-900 mb-2',
                    default => 'text-lg font-semibold text-gray-900 mb-2'
                };

                return "<h{$level} class=\"{$sizeClass} {$customClass}\"{$extra}>{$childrenHtml}</h{$level}>";

            case 'alert':
                $type = $attributes['type'] ?? 'info';
                $extra = self::buildExtraAttrs($attributes, ['type', 'class']);

                $alertClasses = match ($type) {
                    'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                    'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
                    'danger'  => 'bg-red-50 text-red-800 border-red-200',
                    default   => 'bg-blue-50 text-blue-800 border-blue-200'
                };

                return "<div class=\"p-4 rounded-xl border {$alertClasses} text-sm font-medium flex items-center gap-3 shadow-sm {$customClass}\"{$extra}>\n{$childrenHtml}\n</div>";

            case 'input':
                $rawName = (string)($attributes['name'] ?? '');
                $nameAttr = htmlspecialchars($rawName, ENT_QUOTES, 'UTF-8');
                $label = isset($attributes['label']) ? htmlspecialchars((string)$attributes['label'], ENT_QUOTES, 'UTF-8') : null;
                $inputType = strtolower((string)($attributes['type'] ?? 'text'));
                $placeholder = isset($attributes['placeholder']) ? htmlspecialchars((string)$attributes['placeholder'], ENT_QUOTES, 'UTF-8') : '';

                // Resolve value, falling back to old input on validation failure (never repopulate password/file)
                $rawVal = $attributes['value'] ?? null;
                if ($rawVal === null && $rawName !== '' && !in_array($inputType, ['password', 'file'], true)) {
                    $rawVal = $context['old'][$rawName] ?? '';
                }
                $value = htmlspecialchars((string)($rawVal ?? ''), ENT_QUOTES, 'UTF-8');

                $fieldErr = ($rawName !== '' && !empty($context['errors'][$rawName])) ? $context['errors'][$rawName] : null;
                $borderClass = $fieldErr ? 'border-red-400 focus:border-red-500 focus:ring-red-500' : 'border-gray-300 focus:border-blue-500 focus:ring-blue-500';
                if (!empty($attributes['live-target'])) {
                    $attributes['data-oneweb-live'] = $attributes['live-target'];
                    if ($rawVal === '' && $rawName !== '' && isset($context['request'][$rawName])) {
                        $value = htmlspecialchars((string)$context['request'][$rawName], ENT_QUOTES, 'UTF-8');
                    }
                }
                $extra = self::buildExtraAttrs($attributes, ['name', 'label', 'type', 'placeholder', 'value', 'live-target', 'class']);

                $html = "<div class=\"flex flex-col gap-1.5 mb-4\">\n";
                if ($label !== null) {
                    $html .= "  <label class=\"text-sm font-medium text-gray-700\">{$label}</label>\n";
                }
                if ($inputType === 'textarea') {
                    $html .= "  <textarea name=\"{$nameAttr}\" placeholder=\"{$placeholder}\"{$extra} class=\"w-full px-3.5 py-2.5 bg-white border {$borderClass} rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-1 transition-colors {$customClass}\">{$value}</textarea>\n";
                } else {
                    $escapedType = htmlspecialchars($inputType, ENT_QUOTES, 'UTF-8');
                    $html .= "  <input type=\"{$escapedType}\" name=\"{$nameAttr}\" value=\"{$value}\" placeholder=\"{$placeholder}\"{$extra} class=\"w-full px-3.5 py-2.5 bg-white border {$borderClass} rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-1 transition-colors {$customClass}\">\n";
                }
                if ($fieldErr) {
                    $html .= "  <p class=\"text-xs text-red-600 font-medium\">" . htmlspecialchars($fieldErr, ENT_QUOTES, 'UTF-8') . "</p>\n";
                }
                $html .= "</div>";
                return $html;

            case 'textarea':
                $rawName = (string)($attributes['name'] ?? '');
                $nameAttr = htmlspecialchars($rawName, ENT_QUOTES, 'UTF-8');
                $label = isset($attributes['label']) ? htmlspecialchars((string)$attributes['label'], ENT_QUOTES, 'UTF-8') : null;
                $placeholder = isset($attributes['placeholder']) ? htmlspecialchars((string)$attributes['placeholder'], ENT_QUOTES, 'UTF-8') : '';
                $rows = htmlspecialchars((string)($attributes['rows'] ?? '4'), ENT_QUOTES, 'UTF-8');
                $rawVal = $attributes['value'] ?? ($rawName !== '' ? ($context['old'][$rawName] ?? '') : '');
                if (trim($childrenHtml) !== '' && $rawVal === '') {
                    $valText = $childrenHtml;
                } else {
                    $valText = htmlspecialchars((string)$rawVal, ENT_QUOTES, 'UTF-8');
                }
                $fieldErr = ($rawName !== '' && !empty($context['errors'][$rawName])) ? $context['errors'][$rawName] : null;
                $borderClass = $fieldErr ? 'border-red-400 focus:border-red-500 focus:ring-red-500' : 'border-gray-300 focus:border-blue-500 focus:ring-blue-500';
                $extra = self::buildExtraAttrs($attributes, ['name', 'label', 'placeholder', 'rows', 'value', 'class']);

                $html = "<div class=\"flex flex-col gap-1.5 mb-4\">\n";
                if ($label !== null) {
                    $html .= "  <label class=\"text-sm font-medium text-gray-700\">{$label}</label>\n";
                }
                $html .= "  <textarea name=\"{$nameAttr}\" rows=\"{$rows}\" placeholder=\"{$placeholder}\"{$extra} class=\"w-full px-3.5 py-2.5 bg-white border {$borderClass} rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-1 transition-colors {$customClass}\">{$valText}</textarea>\n";
                if ($fieldErr) {
                    $html .= "  <p class=\"text-xs text-red-600 font-medium\">" . htmlspecialchars($fieldErr, ENT_QUOTES, 'UTF-8') . "</p>\n";
                }
                $html .= "</div>";
                return $html;

            case 'select':
                $rawName = (string)($attributes['name'] ?? '');
                $nameAttr = htmlspecialchars($rawName, ENT_QUOTES, 'UTF-8');
                $label = isset($attributes['label']) ? htmlspecialchars((string)$attributes['label'], ENT_QUOTES, 'UTF-8') : null;
                $selectedVal = (string)($attributes['value'] ?? ($rawName !== '' ? ($context['old'][$rawName] ?? '') : ''));
                $fieldErr = ($rawName !== '' && !empty($context['errors'][$rawName])) ? $context['errors'][$rawName] : null;
                $borderClass = $fieldErr ? 'border-red-400 focus:border-red-500 focus:ring-red-500' : 'border-gray-300 focus:border-blue-500 focus:ring-blue-500';
                $extra = self::buildExtraAttrs($attributes, ['name', 'label', 'options', 'value', 'class']);

                $optionsHtml = $childrenHtml;
                if (!empty($attributes['options']) && is_string($attributes['options'])) {
                    $optionsHtml = '';
                    foreach (explode(',', $attributes['options']) as $optRaw) {
                        $optRaw = trim($optRaw);
                        if ($optRaw === '') continue;
                        if (strpos($optRaw, ':') !== false) {
                            [$oVal, $oLabel] = array_map('trim', explode(':', $optRaw, 2));
                        } else {
                            $oVal = $optRaw;
                            $oLabel = $optRaw;
                        }
                        $isSel = ($selectedVal !== '' && $selectedVal === $oVal) ? ' selected' : '';
                        $optionsHtml .= '<option value="' . htmlspecialchars($oVal, ENT_QUOTES, 'UTF-8') . '"' . $isSel . '>' . htmlspecialchars($oLabel, ENT_QUOTES, 'UTF-8') . '</option>';
                    }
                }

                $html = "<div class=\"flex flex-col gap-1.5 mb-4\">\n";
                if ($label !== null) {
                    $html .= "  <label class=\"text-sm font-medium text-gray-700\">{$label}</label>\n";
                }
                $html .= "  <select name=\"{$nameAttr}\"{$extra} class=\"w-full px-3.5 py-2.5 bg-white border {$borderClass} rounded-lg text-sm text-gray-900 focus:outline-none focus:ring-1 transition-colors {$customClass}\">\n{$optionsHtml}\n  </select>\n";
                if ($fieldErr) {
                    $html .= "  <p class=\"text-xs text-red-600 font-medium\">" . htmlspecialchars($fieldErr, ENT_QUOTES, 'UTF-8') . "</p>\n";
                }
                $html .= "</div>";
                return $html;

            case 'form':
                $extra = self::buildExtraAttrs($attributes, ['class']);
                return "<form class=\"bg-white rounded-xl border border-gray-200 p-6 shadow-sm space-y-4 {$customClass}\"{$extra}>\n{$childrenHtml}\n</form>";

            case 'table':
                $from = $attributes['from'] ?? null;
                $where = $attributes['where'] ?? null;
                $order = $attributes['order'] ?? 'id desc';
                $limit = isset($attributes['limit']) ? (int)$attributes['limit'] : 50;
                $allowDelete = isset($attributes['delete']) && ($attributes['delete'] === true || $attributes['delete'] === 'true' || $attributes['delete'] === '1');
                $emptyText = htmlspecialchars((string)($attributes['empty'] ?? "No records found in table '{$from}'."), ENT_QUOTES, 'UTF-8');
                $columns = isset($attributes['columns']) ? array_map('trim', explode(',', $attributes['columns'])) : [];

                if ($from !== null) {
                    $records = Database::query($from, $where, $order, $limit);
                    if (empty($records)) {
                        return "<div class=\"rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-500 text-sm {$customClass}\">{$emptyText}</div>";
                    }

                    $firstRow = (array)$records[0];
                    $displayCols = !empty($columns) ? $columns : array_keys($firstRow);

                    $html = "<div class=\"overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm {$customClass}\">\n";
                    $html .= "  <table class=\"min-w-full divide-y divide-gray-200 text-sm text-left\">\n";
                    $html .= "    <thead class=\"bg-gray-50 text-gray-700 font-semibold uppercase text-xs tracking-wider\">\n";
                    $html .= "      <tr>\n";
                    foreach ($displayCols as $col) {
                        $isNum = in_array(strtolower($col), ['amount', 'price', 'debit', 'credit', 'balance', 'total'], true);
                        $align = $isNum ? 'text-right' : 'text-left';
                        $html .= "        <th class=\"px-4 py-3 border-b border-gray-200 {$align}\">" . htmlspecialchars(ucfirst(str_replace('_', ' ', $col))) . "</th>\n";
                    }
                    if ($allowDelete) {
                        $html .= "        <th class=\"px-4 py-3 border-b border-gray-200 text-right\">Action</th>\n";
                    }
                    $html .= "      </tr>\n";
                    $html .= "    </thead>\n";
                    $html .= "    <tbody class=\"divide-y divide-gray-100 text-gray-800\">\n";
                    foreach ($records as $row) {
                        $rowArr = (array)$row;
                        $html .= "      <tr class=\"hover:bg-gray-50/80 transition-colors\">\n";
                        foreach ($displayCols as $col) {
                            $val = $rowArr[$col] ?? '';
                            $isNum = in_array(strtolower($col), ['amount', 'price', 'debit', 'credit', 'balance', 'total'], true);
                            if ($isNum && is_numeric($val)) {
                                $formattedVal = number_format((float)$val, 2, '.', ',');
                                $html .= "        <td class=\"px-4 py-3 text-right font-mono font-medium\">{$formattedVal}</td>\n";
                            } else {
                                $html .= "        <td class=\"px-4 py-3 text-left\">" . htmlspecialchars((string)$val) . "</td>\n";
                            }
                        }
                        if ($allowDelete && isset($rowArr['id'])) {
                            $rowWhere = 'id = ' . (int)$rowArr['id'];
                            $redirectUrl = $_SERVER['REQUEST_URI'] ?? '/';
                            $sig = FormHandler::generateSignature('delete', $from, $rowWhere, '', $redirectUrl);
                            $html .= "        <td class=\"px-4 py-3 text-right\">\n";
                            $html .= "          <form method=\"POST\" action=\"\" class=\"inline-block\">\n";
                            $html .= "            <input type=\"hidden\" name=\"_oneweb_action\" value=\"delete\">\n";
                            $html .= "            <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . htmlspecialchars($from, ENT_QUOTES, 'UTF-8') . "\">\n";
                            $html .= "            <input type=\"hidden\" name=\"_oneweb_where\" value=\"" . htmlspecialchars($rowWhere, ENT_QUOTES, 'UTF-8') . "\">\n";
                            $html .= "            <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n";
                            $html .= "            <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirectUrl, ENT_QUOTES, 'UTF-8') . "\">\n";
                            $html .= "            <button type=\"submit\" class=\"text-xs font-medium text-red-600 hover:text-red-800 px-2.5 py-1 rounded border border-red-200 hover:bg-red-50 transition-colors cursor-pointer\">Delete</button>\n";
                            $html .= "          </form>\n";
                            $html .= "        </td>\n";
                        }
                        $html .= "      </tr>\n";
                    }
                    $html .= "    </tbody>\n";
                    $html .= "  </table>\n";
                    $html .= "</div>\n";
                    return $html;
                }

                return "<div class=\"overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm {$customClass}\">\n<table class=\"min-w-full divide-y divide-gray-200 text-sm text-left\">\n{$childrenHtml}\n</table>\n</div>";

            case 'pagination':
                $for = $attributes['for'] ?? null;
                $meta = ($for && isset($context[$for . '_pagination']))
                    ? $context[$for . '_pagination']
                    : ($context['pagination'] ?? null);

                if (!is_array($meta) || ($meta['last_page'] ?? 1) <= 1) {
                    return '';
                }

                $curr = (int)$meta['current_page'];
                $last = (int)$meta['last_page'];
                $queryBase = $_GET;
                $ajaxTargetAttr = '';
                if (!empty($attributes['ajax'])) {
                    $targetSel = is_string($attributes['target'] ?? null) ? $attributes['target'] : 'main';
                    $ajaxTargetAttr = ' data-oneweb-page-target="' . htmlspecialchars($targetSel, ENT_QUOTES, 'UTF-8') . '"';
                }

                $buildUrl = function(int $p) use ($queryBase): string {
                    $q = array_merge($queryBase, ['page' => $p]);
                    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
                    return htmlspecialchars($path . '?' . http_build_query($q), ENT_QUOTES, 'UTF-8');
                };

                $html = "<nav class=\"flex items-center justify-between pt-4 {$customClass}\" aria-label=\"Pagination\">\n";
                $html .= "  <span class=\"text-xs text-gray-500\">Showing {$meta['from']}–{$meta['to']} of {$meta['total']}</span>\n";
                $html .= "  <div class=\"inline-flex items-center gap-1\">\n";

                if ($curr > 1) {
                    $html .= "    <a href=\"" . $buildUrl($curr - 1) . "\"{$ajaxTargetAttr} class=\"px-3 py-1.5 rounded-lg border border-gray-200 bg-white text-xs font-medium text-gray-700 hover:bg-gray-50\">Prev</a>\n";
                }
                for ($p = 1; $p <= $last; $p++) {
                    if ($p === $curr) {
                        $html .= "    <span class=\"px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-semibold\">{$p}</span>\n";
                    } elseif ($p === 1 || $p === $last || abs($p - $curr) <= 2) {
                        $html .= "    <a href=\"" . $buildUrl($p) . "\"{$ajaxTargetAttr} class=\"px-3 py-1.5 rounded-lg border border-gray-200 bg-white text-xs font-medium text-gray-700 hover:bg-gray-50\">{$p}</a>\n";
                    }
                }
                if ($curr < $last) {
                    $html .= "    <a href=\"" . $buildUrl($curr + 1) . "\"{$ajaxTargetAttr} class=\"px-3 py-1.5 rounded-lg border border-gray-200 bg-white text-xs font-medium text-gray-700 hover:bg-gray-50\">Next</a>\n";
                }

                $html .= "  </div>\n</nav>";
                return $html;

            case 'modal':
                $modalId = htmlspecialchars((string)($attributes['id'] ?? ('one-modal-' . substr(md5($childrenHtml), 0, 6))), ENT_QUOTES, 'UTF-8');
                $title = htmlspecialchars((string)($attributes['title'] ?? ''), ENT_QUOTES, 'UTF-8');
                $maxW = htmlspecialchars((string)($attributes['max-width'] ?? 'lg'), ENT_QUOTES, 'UTF-8');
                return "<div id=\"{$modalId}\" class=\"hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-xs\" data-oneweb-modal>\n"
                     . "  <div class=\"bg-white rounded-2xl border border-gray-200 shadow-xl w-full max-w-{$maxW} p-6 relative {$customClass}\">\n"
                     . "    <div class=\"flex items-center justify-between pb-3 mb-4 border-b border-gray-100\">\n"
                     . "      <h3 class=\"text-lg font-bold text-gray-900\">{$title}</h3>\n"
                     . "      <button type=\"button\" data-oneweb-close=\"{$modalId}\" class=\"text-gray-400 hover:text-gray-700 p-1 cursor-pointer\"><i class=\"fa-solid fa-xmark\"></i></button>\n"
                     . "    </div>\n"
                     . "    <div>{$childrenHtml}</div>\n"
                     . "  </div>\n"
                     . "</div>";

            case 'counter':
            case 'qty':
                $rawName = (string)($attributes['name'] ?? '');
                $label = isset($attributes['label']) ? htmlspecialchars((string)$attributes['label'], ENT_QUOTES, 'UTF-8') : null;
                $minVal = is_numeric($attributes['min'] ?? null) ? ($attributes['min'] + 0) : 0;
                $maxVal = is_numeric($attributes['max'] ?? null) ? ($attributes['max'] + 0) : null;
                $stepVal = is_numeric($attributes['step'] ?? null) ? max(0.01, ($attributes['step'] + 0)) : 1;

                $rawInit = $attributes['value'] ?? ($rawName !== '' ? ($context['old'][$rawName] ?? 1) : 1);
                $initVal = is_numeric($rawInit) ? ($rawInit + 0) : 1;

                $bindVar = !empty($attributes['bind']) ? preg_replace('/[^a-zA-Z0-9_]/', '', (string)$attributes['bind']) : '';
                $var = $bindVar !== '' ? $bindVar : 'v';
                $stateAttr = $bindVar !== '' ? '' : " one-state=\"{$var}: {$initVal}\"";

                $decClick = "{$var} = Math.max({$minVal}, Number(({$var} - {$stepVal}).toFixed(4)))";
                $incClick = $maxVal !== null
                    ? "{$var} = Math.min({$maxVal}, Number(({$var} + {$stepVal}).toFixed(4)))"
                    : "{$var} = Number(({$var} + {$stepVal}).toFixed(4))";
                $maxDisabledAttr = $maxVal !== null ? " one-disabled=\"{$var} >= {$maxVal}\"" : '';

                $stepper = "<div class=\"inline-flex items-center rounded-xl border border-gray-300 bg-white shadow-sm overflow-hidden select-none {$customClass}\"{$stateAttr} role=\"group\" aria-label=\"Quantity selector\">\n"
                         . "  <button type=\"button\" one-click=\"{$decClick}\" one-disabled=\"{$var} <= {$minVal}\" aria-label=\"Decrease quantity\" class=\"w-12 h-11 flex items-center justify-center text-lg font-bold text-gray-700 bg-gray-50 hover:bg-gray-100 border-r border-gray-300 transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed\">&minus;</button>\n"
                         . "  <span one-text=\"{$var}\" aria-live=\"polite\" class=\"min-w-[3.5rem] h-11 px-3 flex items-center justify-center text-base font-extrabold font-mono text-gray-900 bg-white\">{$initVal}</span>\n"
                         . "  <button type=\"button\" one-click=\"{$incClick}\"{$maxDisabledAttr} aria-label=\"Increase quantity\" class=\"w-12 h-11 flex items-center justify-center text-lg font-bold text-white bg-blue-600 hover:bg-blue-700 border-l border-blue-600 transition-colors cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed\">+</button>\n";

                if ($rawName !== '') {
                    $escapedName = htmlspecialchars($rawName, ENT_QUOTES, 'UTF-8');
                    $stepper .= "  <input type=\"hidden\" name=\"{$escapedName}\" one-value=\"{$var}\" value=\"{$initVal}\">\n";
                }
                $stepper .= "</div>";

                if ($label !== null) {
                    return "<div class=\"flex flex-col gap-1.5 mb-4\">\n"
                         . "  <label class=\"text-sm font-medium text-gray-700\">{$label}</label>\n"
                         . "  <div>{$stepper}</div>\n"
                         . "</div>";
                }
                return $stepper;

            case 'toast':
                if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                    @session_start();
                }
                $successMsg = $_SESSION['_oneweb_flash_success'] ?? null;
                $errorMsg = $_SESSION['_oneweb_flash_error'] ?? null;
                unset($_SESSION['_oneweb_flash_success'], $_SESSION['_oneweb_flash_error']);

                if (!$successMsg && !$errorMsg) {
                    return '';
                }

                $msg = $successMsg ?: $errorMsg;
                $isSuccess = (bool)$successMsg;
                $borderClass = $isSuccess ? 'border-emerald-200 bg-emerald-50 text-emerald-900' : 'border-red-200 bg-red-50 text-red-900';
                $icon = $isSuccess ? '<i class="fa-solid fa-circle-check text-emerald-600 text-base"></i>' : '<i class="fa-solid fa-triangle-exclamation text-red-500 text-base"></i>';

                return "<div id=\"oneweb-toast\" class=\"fixed top-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl border shadow-lg transition-all duration-300 {$borderClass} text-sm font-medium {$customClass}\">\n"
                     . "  {$icon} <span>" . htmlspecialchars($msg) . "</span>\n"
                     . "  <button type=\"button\" onclick=\"document.getElementById('oneweb-toast').remove()\" class=\"ml-3 text-gray-400 hover:text-gray-700 cursor-pointer\"><i class=\"fa-solid fa-xmark\"></i></button>\n"
                     . "</div>\n"
                     . "<script>setTimeout(() => { const t = document.getElementById('oneweb-toast'); if (t) { t.style.opacity = '0'; setTimeout(() => t.remove(), 300); } }, 4000);</script>";

            case 'flash':
                if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
                    @session_start();
                }
                $successMsg = $_SESSION['_oneweb_flash_success'] ?? null;
                $errorMsg = $_SESSION['_oneweb_flash_error'] ?? null;
                unset($_SESSION['_oneweb_flash_success'], $_SESSION['_oneweb_flash_error']);

                if (!$successMsg && !$errorMsg) return '';
                $msg = $successMsg ?: $errorMsg;
                $isSuccess = (bool)$successMsg;
                $classes = $isSuccess ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-red-50 text-red-800 border-red-200';
                $icon = $isSuccess ? 'fa-circle-check text-emerald-600' : 'fa-triangle-exclamation text-red-500';

                return "<div class=\"p-3.5 rounded-xl border {$classes} text-sm font-medium flex items-center gap-2.5 mb-4 shadow-sm {$customClass}\">\n"
                     . "  <i class=\"fa-solid {$icon}\"></i> <span>" . htmlspecialchars($msg) . "</span>\n"
                     . "</div>";

            default:
                $attrString = self::buildExtraAttrs($attributes, []);
                if ($childrenHtml === '') {
                    return "<one-{$name}{$attrString} />";
                }
                return "<one-{$name}{$attrString}>{$childrenHtml}</one-{$name}>";
        }
    }

    private static function buildExtraAttrs(array $attributes, array $exclude): string
    {
        $parts = [];
        foreach ($attributes as $k => $v) {
            if (in_array(strtolower((string)$k), $exclude, true)) {
                continue;
            }
            $escapedKey = htmlspecialchars((string)$k, ENT_QUOTES, 'UTF-8');
            if ($v === true) {
                $parts[] = $escapedKey;
            } else {
                $parts[] = $escapedKey . '="' . htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8') . '"';
            }
        }
        return !empty($parts) ? ' ' . implode(' ', $parts) : '';
    }
}
