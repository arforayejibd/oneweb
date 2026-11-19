<?php

namespace OneWeb\Engine;

class ComponentRegistry
{
    public static function has(string $name): bool
    {
        $clean = strtolower(trim(preg_replace('/^one-/i', '', $name)));
        $known = ['container', 'grid', 'card', 'button', 'badge', 'heading', 'alert', 'input', 'form', 'table', 'toast', 'flash'];
        return in_array($clean, $known, true);
    }

    /**
     * Render a custom <one-component> node to standard HTML with clean, flexible, default light styling.
     */
    public static function render(string $name, array $attributes, string $childrenHtml): string
    {
        $name = strtolower(trim(preg_replace('/^one-/i', '', $name)));
        $customClass = $attributes['class'] ?? '';

        switch ($name) {
            case 'container':
                $maxWidth = $attributes['max-width'] ?? '7xl';
                return "<div class=\"max-w-{$maxWidth} mx-auto px-4 sm:px-6 lg:px-8 py-8 {$customClass}\">\n{$childrenHtml}\n</div>";

            case 'grid':
                $cols = $attributes['cols'] ?? '3';
                $gap = $attributes['gap'] ?? '6';

                $gridColsClass = match ($cols) {
                    '1' => 'grid-cols-1',
                    '2' => 'grid-cols-1 md:grid-cols-2',
                    '3' => 'grid-cols-1 md:grid-cols-2 lg:grid-cols-3',
                    '4' => 'grid-cols-1 md:grid-cols-2 lg:grid-cols-4',
                    default => "grid-cols-1 md:grid-cols-{$cols}"
                };

                return "<div class=\"grid {$gridColsClass} gap-{$gap} {$customClass}\">\n{$childrenHtml}\n</div>";

            case 'card':
                $title = isset($attributes['title']) ? htmlspecialchars($attributes['title'], ENT_QUOTES, 'UTF-8') : null;
                $price = isset($attributes['price']) ? htmlspecialchars($attributes['price'], ENT_QUOTES, 'UTF-8') : null;
                $badge = isset($attributes['badge']) ? htmlspecialchars($attributes['badge'], ENT_QUOTES, 'UTF-8') : null;
                $badgeVariant = $attributes['badge-variant'] ?? 'info';

                $html = "<div class=\"bg-white rounded-xl border border-gray-200 p-6 shadow-sm hover:shadow transition-shadow flex flex-col justify-between {$customClass}\">\n";
                $html .= "  <div>\n";

                if ($badge !== null && $badge !== '') {
                    $html .= "    <div class=\"mb-3\">" . self::render('badge', ['variant' => $badgeVariant], $badge) . "</div>\n";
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
                $type = $attributes['type'] ?? 'button';

                $baseClasses = "inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg font-medium text-sm transition-colors cursor-pointer select-none";

                $variantClasses = match ($variant) {
                    'secondary' => 'bg-gray-100 text-gray-800 hover:bg-gray-200 border border-gray-300',
                    'outline' => 'bg-transparent text-gray-700 border border-gray-300 hover:bg-gray-50',
                    'danger' => 'bg-red-600 text-white hover:bg-red-700 shadow-sm',
                    'success' => 'bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm',
                    default => 'bg-blue-600 text-white hover:bg-blue-700 shadow-sm'
                };

                $classes = trim("{$baseClasses} {$variantClasses} {$customClass}");

                if ($href !== null) {
                    $escapedHref = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
                    return "<a href=\"{$escapedHref}\" class=\"{$classes}\">{$childrenHtml}</a>";
                } else {
                    return "<button type=\"{$type}\" class=\"{$classes}\">{$childrenHtml}</button>";
                }

            case 'badge':
                $variant = $attributes['variant'] ?? 'info';

                $variantClasses = match ($variant) {
                    'success' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                    'warning' => 'bg-amber-50 text-amber-700 border-amber-200',
                    'danger' => 'bg-red-50 text-red-700 border-red-200',
                    'purple' => 'bg-purple-50 text-purple-700 border-purple-200',
                    default => 'bg-blue-50 text-blue-700 border-blue-200'
                };

                return "<span class=\"inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-medium border {$variantClasses} {$customClass}\"><span class=\"w-1.5 h-1.5 rounded-full bg-current\"></span>{$childrenHtml}</span>";

            case 'heading':
                $level = $attributes['level'] ?? '2';
                $level = in_array($level, ['1', '2', '3', '4', '5', '6']) ? $level : '2';

                $sizeClass = match ($level) {
                    '1' => 'text-3xl sm:text-5xl font-extrabold tracking-tight text-gray-900 mb-4 leading-tight',
                    '2' => 'text-2xl sm:text-3xl font-bold tracking-tight text-gray-900 mb-3',
                    '3' => 'text-xl sm:text-2xl font-bold tracking-tight text-gray-900 mb-2',
                    default => 'text-lg font-semibold text-gray-900 mb-2'
                };

                return "<h{$level} class=\"{$sizeClass} {$customClass}\">{$childrenHtml}</h{$level}>";

            case 'alert':
                $type = $attributes['type'] ?? 'info';

                $alertClasses = match ($type) {
                    'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                    'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
                    'danger' => 'bg-red-50 text-red-800 border-red-200',
                    default => 'bg-blue-50 text-blue-800 border-blue-200'
                };

                return "<div class=\"p-4 rounded-xl border {$alertClasses} text-sm font-medium flex items-center gap-3 shadow-sm {$customClass}\">\n{$childrenHtml}\n</div>";

            case 'input':
                $nameAttr = htmlspecialchars($attributes['name'] ?? '', ENT_QUOTES, 'UTF-8');
                $label = isset($attributes['label']) ? htmlspecialchars($attributes['label'], ENT_QUOTES, 'UTF-8') : null;
                $inputType = htmlspecialchars($attributes['type'] ?? 'text', ENT_QUOTES, 'UTF-8');
                $placeholder = isset($attributes['placeholder']) ? htmlspecialchars($attributes['placeholder'], ENT_QUOTES, 'UTF-8') : '';
                $value = isset($attributes['value']) ? htmlspecialchars($attributes['value'], ENT_QUOTES, 'UTF-8') : '';
                $required = isset($attributes['required']) ? 'required' : '';

                $html = "<div class=\"flex flex-col gap-1.5 mb-4\">\n";
                if ($label !== null) {
                    $html .= "  <label class=\"text-sm font-medium text-gray-700\">{$label}</label>\n";
                }
                $html .= "  <input type=\"{$inputType}\" name=\"{$nameAttr}\" value=\"{$value}\" placeholder=\"{$placeholder}\" {$required} class=\"w-full px-3.5 py-2.5 bg-white border border-gray-300 rounded-lg text-sm text-gray-900 placeholder-gray-400 focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500 transition-colors {$customClass}\">\n";
                $html .= "</div>";
                return $html;

            case 'form':
                $attrString = '';
                foreach ($attributes as $k => $v) {
                    if ($k === 'class') continue;
                    $attrString .= ' ' . htmlspecialchars($k, ENT_QUOTES, 'UTF-8') . '="' . htmlspecialchars($v, ENT_QUOTES, 'UTF-8') . '"';
                }
                return "<form class=\"bg-white rounded-xl border border-gray-200 p-6 shadow-sm space-y-4 {$customClass}\"{$attrString}>\n{$childrenHtml}\n</form>";

            case 'table':
                $from = $attributes['from'] ?? null;
                $columns = isset($attributes['columns']) ? array_map('trim', explode(',', $attributes['columns'])) : [];

                if ($from !== null) {
                    $records = Database::query($from, null, 'id desc', 50);
                    if (empty($records)) {
                        return "<div class=\"rounded-xl border border-gray-200 bg-white p-8 text-center text-gray-500 text-sm {$customClass}\">No records found in table '{$from}'.</div>";
                    }

                    $firstRow = (array)$records[0];
                    $displayCols = !empty($columns) ? $columns : array_keys($firstRow);

                    $html = "<div class=\"overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm {$customClass}\">\n";
                    $html .= "  <table class=\"min-w-full divide-y divide-gray-200 text-sm text-left\">\n";
                    $html .= "    <thead class=\"bg-gray-50 text-gray-700 font-semibold uppercase text-xs tracking-wider\">\n";
                    $html .= "      <tr>\n";
                    foreach ($displayCols as $col) {
                        $isNum = in_array(strtolower($col), ['amount', 'price', 'debit', 'credit', 'balance', 'total']);
                        $align = $isNum ? 'text-right' : 'text-left';
                        $html .= "        <th class=\"px-4 py-3 border-b border-gray-200 {$align}\">" . htmlspecialchars(ucfirst($col)) . "</th>\n";
                    }
                    $html .= "      </tr>\n";
                    $html .= "    </thead>\n";
                    $html .= "    <tbody class=\"divide-y divide-gray-100 text-gray-800\">\n";
                    foreach ($records as $row) {
                        $rowArr = (array)$row;
                        $html .= "      <tr class=\"hover:bg-gray-50/80 transition-colors\">\n";
                        foreach ($displayCols as $col) {
                            $val = $rowArr[$col] ?? '';
                            $isNum = in_array(strtolower($col), ['amount', 'price', 'debit', 'credit', 'balance', 'total']);
                            if ($isNum && is_numeric($val)) {
                                $formattedVal = number_format((float)$val, 2, '.', ',');
                                $html .= "        <td class=\"px-4 py-3 text-right font-mono font-medium\">{$formattedVal}</td>\n";
                            } else {
                                $html .= "        <td class=\"px-4 py-3 text-left\">" . htmlspecialchars((string)$val) . "</td>\n";
                            }
                        }
                        $html .= "      </tr>\n";
                    }
                    $html .= "    </tbody>\n";
                    $html .= "  </table>\n";
                    $html .= "</div>\n";
                    return $html;
                }

                return "<div class=\"overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm {$customClass}\">\n<table class=\"min-w-full divide-y divide-gray-200 text-sm text-left\">\n{$childrenHtml}\n</table>\n</div>";

            case 'toast':
                if (session_status() === PHP_SESSION_NONE) {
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
                if (session_status() === PHP_SESSION_NONE) {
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
                $attrString = '';
                foreach ($attributes as $k => $v) {
                    $attrString .= ' ' . htmlspecialchars($k, ENT_QUOTES, 'UTF-8') . '="' . htmlspecialchars($v, ENT_QUOTES, 'UTF-8') . '"';
                }
                if ($childrenHtml === '') {
                    return "<one-{$name}{$attrString} />";
                }
                return "<one-{$name}{$attrString}>{$childrenHtml}</one-{$name}>";
        }
    }
}
