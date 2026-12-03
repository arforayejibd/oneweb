<?php

namespace OneWeb\Engine;

class ComponentRegistry
{
    public static function has(string $name): bool
    {
        $clean = strtolower(trim(preg_replace('/^one-/i', '', $name)));
        $known = [
            'container', 'grid', 'card', 'kpi', 'button', 'copy', 'badge',
            'heading', 'alert', 'input', 'textarea', 'select',
            'form', 'table', 'pagination', 'modal', 'counter', 'qty', 'toast', 'flash',
            'sidebar', 'drawer-toggle', 'drawer-close', 'topbar',
            'nav-item', 'navbar', 'tabs', 'tab', 'dropdown', 'dropdown-item',
            'accordion', 'accordion-item',
            'login', 'register', 'forgot-password', 'reset-password'
        ];
        return in_array($clean, $known, true)
            || EcommerceComponents::has($clean)
            || EditorialComponents::has($clean);
    }

    /**
     * Render a built-in <one-component> node to standard HTML with clean, flexible light styling.
     */
    public static function render(string $name, array $attributes, string $childrenHtml, array $context = []): string
    {
        $name = strtolower(trim(preg_replace('/^one-/i', '', $name)));
        if (EcommerceComponents::has($name)) {
            return EcommerceComponents::render($name, $attributes, $childrenHtml, $context);
        }
        if (EditorialComponents::has($name)) {
            return EditorialComponents::render($name, $attributes, $childrenHtml, $context);
        }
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

            case 'kpi':
                $title = htmlspecialchars((string)($attributes['title'] ?? 'Metric'), ENT_QUOTES, 'UTF-8');
                $value = htmlspecialchars((string)($attributes['value'] ?? '0'), ENT_QUOTES, 'UTF-8');
                $hint = isset($attributes['hint']) ? (string)$attributes['hint'] : '';
                $icon = trim((string)($attributes['icon'] ?? 'fa-solid fa-chart-simple'));
                $variant = strtolower((string)($attributes['variant'] ?? 'blue'));
                $href = isset($attributes['href']) ? (string)$attributes['href'] : '';
                $hrefLabel = htmlspecialchars((string)($attributes['href-label'] ?? 'View details'), ENT_QUOTES, 'UTF-8');
                $extra = self::buildExtraAttrs($attributes, ['title', 'value', 'hint', 'icon', 'variant', 'href', 'href-label', 'class']);

                [$valColor, $iconBg] = match ($variant) {
                    'indigo'  => ['text-indigo-600', 'bg-indigo-50 text-indigo-600'],
                    'amber'   => ['text-amber-600', 'bg-amber-50 text-amber-600'],
                    'emerald' => ['text-emerald-600', 'bg-emerald-50 text-emerald-600'],
                    'rose'    => ['text-rose-600', 'bg-rose-50 text-rose-600'],
                    'slate'   => ['text-slate-900', 'bg-blue-50 text-blue-600'],
                    default   => ['text-blue-600', 'bg-blue-50 text-blue-600'],
                };

                $subHtml = '';
                if ($href !== '') {
                    $subHtml = "<div class=\"text-xs mt-2\"><a href=\"" . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . "\" class=\"font-semibold text-blue-600 hover:underline\">{$hrefLabel} &rarr;</a></div>";
                } elseif (trim($childrenHtml) !== '') {
                    $subHtml = "<div class=\"text-xs text-slate-500 mt-2\">{$childrenHtml}</div>";
                } elseif ($hint !== '') {
                    $subHtml = "<div class=\"text-xs text-slate-500 mt-2\">" . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . "</div>";
                }

                return "<div class=\"bg-white rounded-2xl border border-slate-200/90 p-5 shadow-2xs flex items-start justify-between {$customClass}\"{$extra}>\n"
                     . "  <div>\n"
                     . "    <div class=\"text-xs font-semibold text-slate-500\">{$title}</div>\n"
                     . "    <div class=\"text-3xl font-extrabold {$valColor} mt-1\">{$value}</div>\n"
                     . ($subHtml !== '' ? "    {$subHtml}\n" : '')
                     . "  </div>\n"
                     . "  <span class=\"w-10 h-10 rounded-xl {$iconBg} flex items-center justify-center text-sm shrink-0\">\n"
                     . "    <i class=\"" . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . "\"></i>\n"
                     . "  </span>\n"
                     . "</div>";

            case 'login':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirect = htmlspecialchars((string)($attributes['redirect'] ?? '/'), ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Sign In');
                $subtitle = (string)($attributes['subtitle'] ?? 'Sign in with your email and password.');
                $forgotHref = (string)($attributes['forgot-href'] ?? '/forgot-password');
                $regHref = (string)($attributes['register-href'] ?? '/register');
                $sig = FormHandler::generateSignature('login', $table, '', '', (string)($attributes['redirect'] ?? '/'));

                $body = ($subtitle !== '' ? "<p class=\"text-xs text-neutral-500 mb-5\">" . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . "</p>\n" : '')
                      . "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"login\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'Password', 'placeholder' => 'Enter your password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Sign In', $context) . "\n"
                      . "</form>\n"
                      . "<div class=\"mt-6 pt-4 border-t border-neutral-100 flex items-center justify-between text-xs text-neutral-500\">\n"
                      . ($forgotHref !== '' ? "  <a href=\"" . htmlspecialchars($forgotHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-neutral-600 hover:text-blue-600 hover:underline\">Forgot password?</a>\n" : '<span></span>')
                      . ($regHref !== '' ? "  <a href=\"" . htmlspecialchars($regHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">Create an account</a>\n" : '')
                      . "</div>";
                return self::render('card', ['title' => $title, 'badge' => 'Account', 'badge-variant' => 'info', 'class' => $customClass], $body, $context);

            case 'register':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Create Account');
                $loginHref = (string)($attributes['login-href'] ?? '/login');
                $fields = 'name,email,password';
                $validate = 'name|required|min:2;email|required|email;password|required|min:6|confirmed';
                $sigExtra = FormHandler::buildSignatureExtra('', '', '', '', '', '', '', $validate);
                $sig = FormHandler::generateSignature('register', $table, '', $fields, $redirectRaw, $sigExtra);

                $body = "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"register\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_fields\" value=\"{$fields}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_validate\" value=\"{$validate}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'name', 'label' => 'Full Name', 'placeholder' => 'Your name', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'Password', 'placeholder' => 'Minimum 6 characters', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password_confirmation', 'type' => 'password', 'label' => 'Confirm Password', 'placeholder' => 'Repeat password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Create Account', $context) . "\n"
                      . "</form>\n"
                      . ($loginHref !== '' ? "<div class=\"mt-6 pt-4 border-t border-neutral-100 flex items-center justify-between text-xs text-neutral-500\"><span>Already registered?</span><a href=\"" . htmlspecialchars($loginHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">Sign In</a></div>" : '');
                return self::render('card', ['title' => $title, 'badge' => 'Register', 'badge-variant' => 'success', 'class' => $customClass], $body, $context);

            case 'forgot-password':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/forgot-password');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Reset Your Password');
                $subtitle = (string)($attributes['subtitle'] ?? 'Enter your account email address and we will send a password reset link.');
                $loginHref = (string)($attributes['login-href'] ?? '/login');
                $sig = FormHandler::generateSignature('forgot_password', $table, '', '', $redirectRaw);

                $body = ($subtitle !== '' ? "<p class=\"text-xs text-neutral-500 mb-5\">" . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . "</p>\n" : '')
                      . "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"forgot_password\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Send Reset Link', $context) . "\n"
                      . "</form>\n"
                      . ($loginHref !== '' ? "<div class=\"mt-6 pt-4 border-t border-neutral-100 text-center text-xs text-neutral-500\"><a href=\"" . htmlspecialchars($loginHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">&larr; Back to Sign In</a></div>" : '');
                return self::render('card', ['title' => $title, 'badge' => 'Recovery', 'badge-variant' => 'info', 'class' => $customClass], $body, $context);

            case 'reset-password':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/login');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Set a New Password');
                $tokenVal = htmlspecialchars((string)($context['request']['token'] ?? $_GET['token'] ?? ''), ENT_QUOTES, 'UTF-8');
                $emailVal = (string)($context['request']['email'] ?? $_GET['email'] ?? '');
                $sig = FormHandler::generateSignature('reset_password', $table, '', '', $redirectRaw);

                $body = "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"reset_password\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . "  <input type=\"hidden\" name=\"token\" value=\"{$tokenVal}\" />\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'value' => $emailVal, 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'New Password', 'placeholder' => 'Minimum 6 characters', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password_confirmation', 'type' => 'password', 'label' => 'Confirm New Password', 'placeholder' => 'Repeat new password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Update Password', $context) . "\n"
                      . "</form>";
                return self::render('card', ['title' => $title, 'badge' => 'Security', 'badge-variant' => 'success', 'class' => $customClass], $body, $context);

            case 'button':
                $href = $attributes['href'] ?? null;
                $variant = $attributes['variant'] ?? 'primary';
                $type = htmlspecialchars((string)($attributes['type'] ?? 'button'), ENT_QUOTES, 'UTF-8');
                $openModal = $attributes['open'] ?? null;
                if ($openModal !== null) {
                    $attributes['data-oneweb-open'] = $openModal;
                }
                if (isset($attributes['copy'])) {
                    $attributes['data-oneweb-copy-link'] = (string)$attributes['copy'];
                }
                if (isset($attributes['copied-label'])) {
                    $attributes['data-oneweb-copied-label'] = (string)$attributes['copied-label'];
                }
                if (isset($attributes['confirm'])) {
                    $attributes['data-oneweb-confirm'] = (string)$attributes['confirm'];
                }
                if (!empty($attributes['reload']) || !empty($attributes['external'])) {
                    $attributes['data-no-spa'] = '1';
                }
                $extra = self::buildExtraAttrs($attributes, ['href', 'variant', 'type', 'open', 'copy', 'copied-label', 'confirm', 'reload', 'external', 'class']);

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

            case 'copy':
                $val = htmlspecialchars((string)($attributes['value'] ?? ''), ENT_QUOTES, 'UTF-8');
                $label = trim($childrenHtml) !== '' ? $childrenHtml : htmlspecialchars((string)($attributes['label'] ?? 'Copy'), ENT_QUOTES, 'UTF-8');
                $copiedLabel = htmlspecialchars((string)($attributes['copied-label'] ?? 'Copied!'), ENT_QUOTES, 'UTF-8');
                $variant = $attributes['variant'] ?? 'subtle';
                $extra = self::buildExtraAttrs($attributes, ['value', 'label', 'copied-label', 'variant', 'class']);
                $variantClasses = match ($variant) {
                    'primary'   => 'px-3 py-1.5 rounded-lg bg-blue-600 text-white hover:bg-blue-700 text-xs font-semibold',
                    'secondary' => 'px-3 py-1.5 rounded-lg bg-slate-100 text-slate-800 hover:bg-slate-200 border border-slate-200 text-xs font-semibold',
                    'outline'   => 'px-3 py-1.5 rounded-lg bg-white text-slate-700 hover:bg-slate-50 border border-slate-300 text-xs font-semibold',
                    default     => 'px-2 py-1 rounded bg-white border border-slate-200 text-[11px] font-semibold text-blue-700 hover:bg-blue-50'
                };
                return "<button type=\"button\" data-oneweb-copy-link=\"{$val}\" data-oneweb-copied-label=\"{$copiedLabel}\" class=\"inline-flex items-center gap-1.5 cursor-pointer transition-colors {$variantClasses} {$customClass}\"{$extra}>{$label}</button>";

            case 'sidebar':
                $sidebarId = htmlspecialchars((string)($attributes['id'] ?? 'oneweb-sidebar'), ENT_QUOTES, 'UTF-8');
                $extra = self::buildExtraAttrs($attributes, ['id', 'class']);
                return "<div data-oneweb-drawer-backdrop class=\"hidden fixed inset-0 bg-slate-900/40 backdrop-blur-xs z-40 lg:hidden\"></div>\n"
                     . "<aside id=\"{$sidebarId}\" data-oneweb-sidebar class=\"fixed inset-y-0 left-0 z-50 w-64 bg-white border-r border-slate-200/90 flex flex-col justify-between transform -translate-x-full lg:translate-x-0 lg:sticky lg:top-0 lg:h-screen transition-transform duration-200 shrink-0 {$customClass}\"{$extra}>\n{$childrenHtml}\n</aside>";

            case 'drawer-toggle':
                $target = htmlspecialchars((string)($attributes['target'] ?? $attributes['for'] ?? 'oneweb-sidebar'), ENT_QUOTES, 'UTF-8');
                $ariaLabel = htmlspecialchars((string)($attributes['label'] ?? 'Open menu'), ENT_QUOTES, 'UTF-8');
                $extra = self::buildExtraAttrs($attributes, ['target', 'for', 'label', 'class']);
                $inner = trim($childrenHtml) !== '' ? $childrenHtml : '<i class="fa-solid fa-bars"></i>';
                return "<button type=\"button\" data-oneweb-drawer-open=\"{$target}\" aria-label=\"{$ariaLabel}\" class=\"lg:hidden p-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50 cursor-pointer {$customClass}\"{$extra}>{$inner}</button>";

            case 'drawer-close':
                $ariaLabel = htmlspecialchars((string)($attributes['label'] ?? 'Close sidebar'), ENT_QUOTES, 'UTF-8');
                $extra = self::buildExtraAttrs($attributes, ['label', 'class']);
                $inner = trim($childrenHtml) !== '' ? $childrenHtml : '<i class="fa-solid fa-xmark"></i>';
                return "<button type=\"button\" data-oneweb-drawer-close aria-label=\"{$ariaLabel}\" class=\"lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer {$customClass}\"{$extra}>{$inner}</button>";

            case 'topbar':
                $extra = self::buildExtraAttrs($attributes, ['class']);
                return "<header data-oneweb-topbar class=\"sticky top-0 z-30 h-16 bg-white/90 backdrop-blur border-b border-slate-200/80 px-4 sm:px-8 flex items-center justify-between gap-4 {$customClass}\"{$extra}>\n{$childrenHtml}\n</header>";

            case 'nav-item':
                $href = (string)($attributes['href'] ?? '#');
                $escapedHref = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
                $label = trim($childrenHtml) !== '' ? $childrenHtml : htmlspecialchars((string)($attributes['label'] ?? 'Link'), ENT_QUOTES, 'UTF-8');
                $icon = trim((string)($attributes['icon'] ?? ''));
                $badge = $attributes['badge'] ?? null;
                $badgeVariant = strtolower((string)($attributes['badge-variant'] ?? 'neutral'));
                $variant = strtolower((string)($attributes['variant'] ?? 'sidebar'));
                $matchMode = strtolower((string)($attributes['match'] ?? 'exact'));
                $filterParam = trim((string)($attributes['param'] ?? ''));

                $curPath = (string)($context['request']['path'] ?? parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
                $hrefPath = parse_url($href, PHP_URL_PATH) ?: $href;
                $hrefQueryStr = (string)(parse_url($href, PHP_URL_QUERY) ?? '');
                $hrefQuery = [];
                if ($hrefQueryStr !== '') {
                    parse_str($hrefQueryStr, $hrefQuery);
                }
                $curQuery = array_merge($_GET, is_array($context['request'] ?? null) ? $context['request'] : []);
                $normCur = rtrim($curPath, '/') ?: '/';
                $normHref = rtrim($hrefPath, '/') ?: '/';

                if (isset($attributes['active'])) {
                    $isActive = in_array(strtolower((string)$attributes['active']), ['1', 'true', 'yes', 'on'], true);
                } elseif (!empty($hrefQuery)) {
                    $isActive = ($normCur === $normHref);
                    if ($isActive) {
                        foreach ($hrefQuery as $qk => $qv) {
                            if ((string)($curQuery[$qk] ?? '') !== (string)$qv) {
                                $isActive = false;
                                break;
                            }
                        }
                    }
                } elseif ($filterParam !== '') {
                    $isActive = ($normCur === $normHref) && trim((string)($curQuery[$filterParam] ?? '')) === '';
                } elseif ($matchMode === 'prefix' && $normHref !== '/') {
                    $isActive = ($normCur === $normHref || str_starts_with($normCur, $normHref . '/'));
                } else {
                    $isActive = ($normCur === $normHref);
                }

                $extra = self::buildExtraAttrs($attributes, ['href', 'label', 'icon', 'badge', 'badge-variant', 'variant', 'match', 'param', 'active', 'class']);

                if ($variant === 'pill') {
                    $cls = $isActive
                        ? 'bg-blue-600 text-white border-blue-600'
                        : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50';
                    $iconHtml = $icon !== '' ? '<i class="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . ' text-[11px] mr-1"></i>' : '';
                    return "<a href=\"{$escapedHref}\" class=\"px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors {$cls} {$customClass}\"{$extra}>{$iconHtml}{$label}</a>";
                }

                if ($variant === 'top') {
                    $cls = $isActive ? 'text-blue-600 font-semibold' : 'text-neutral-600 hover:text-blue-600 font-semibold';
                    $iconHtml = $icon !== '' ? '<i class="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . ' text-[11px] mr-1"></i>' : '';
                    return "<a href=\"{$escapedHref}\" class=\"inline-flex items-center transition-colors {$cls} {$customClass}\"{$extra}>{$iconHtml}{$label}</a>";
                }

                $rowCls = $isActive
                    ? 'bg-blue-50 text-blue-700 font-semibold'
                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900';
                $iconCls = $isActive ? 'text-blue-600' : 'text-slate-400';
                $iconHtml = $icon !== '' ? '<i class="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . ' w-4 text-center ' . $iconCls . '"></i>' : '';

                $badgeHtml = '';
                if ($badge !== null && (string)$badge !== '' && (string)$badge !== '0' || ($badge === '0' && $badgeVariant === 'neutral')) {
                    $badgeCls = match ($badgeVariant) {
                        'warning' => 'bg-amber-100 text-amber-800',
                        'danger'  => 'bg-red-100 text-red-700',
                        'success' => 'bg-emerald-100 text-emerald-700',
                        'info'    => 'bg-blue-100 text-blue-700',
                        default   => $isActive ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-500'
                    };
                    $badgeHtml = "<span class=\"px-2 py-0.5 rounded-full text-[10px] font-bold {$badgeCls}\">" . htmlspecialchars((string)$badge, ENT_QUOTES, 'UTF-8') . "</span>";
                }

                return "<a href=\"{$escapedHref}\" class=\"flex items-center justify-between px-3 py-2.5 rounded-xl transition-colors {$rowCls} {$customClass}\"{$extra}>\n"
                     . "  <span class=\"flex items-center gap-2.5\">{$iconHtml}<span>{$label}</span></span>\n"
                     . ($badgeHtml !== '' ? "  {$badgeHtml}\n" : '')
                     . "</a>";

            case 'navbar':
                $brand = htmlspecialchars((string)($attributes['brand'] ?? 'OneWeb'), ENT_QUOTES, 'UTF-8');
                $brandHref = htmlspecialchars((string)($attributes['href'] ?? '/'), ENT_QUOTES, 'UTF-8');
                $maxWidth = htmlspecialchars((string)($attributes['max-width'] ?? '6xl'), ENT_QUOTES, 'UTF-8');
                $navId = 'ow-nav-' . substr(md5($brand . $childrenHtml), 0, 6);
                $extra = self::buildExtraAttrs($attributes, ['brand', 'href', 'max-width', 'class']);

                return "<header class=\"sticky top-0 z-30 bg-white/85 backdrop-blur-md border-b border-neutral-200/80 {$customClass}\"{$extra}>\n"
                     . "  <div class=\"max-w-{$maxWidth} mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4\">\n"
                     . "    <a href=\"{$brandHref}\" class=\"inline-flex items-center gap-2.5 group shrink-0\">\n"
                     . "      <span class=\"w-8 h-8 rounded-xl bg-blue-50 border border-blue-200/80 text-blue-600 flex items-center justify-center shadow-2xs group-hover:scale-105 transition-transform\">\n"
                     . "        <svg class=\"w-4 h-4\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2.2\">\n"
                     . "          <path d=\"M12 2L20.5 7v10L12 22l-8.5-5V7L12 2z\" />\n"
                     . "          <circle cx=\"12\" cy=\"12\" r=\"2.8\" fill=\"currentColor\" />\n"
                     . "        </svg>\n"
                     . "      </span>\n"
                     . "      <span class=\"font-extrabold text-base tracking-tight text-neutral-900\">{$brand}</span>\n"
                     . "    </a>\n"
                     . "    <div class=\"hidden md:flex items-center justify-end gap-5 flex-1 min-w-0\">{$childrenHtml}</div>\n"
                     . "    <button type=\"button\" data-oneweb-collapse-open=\"{$navId}\" aria-label=\"Toggle menu\" class=\"md:hidden p-2 rounded-lg border border-neutral-200 text-neutral-700 hover:bg-neutral-50 cursor-pointer\"><i class=\"fa-solid fa-bars\"></i></button>\n"
                     . "  </div>\n"
                     . "  <div id=\"{$navId}\" data-oneweb-collapse-panel class=\"hidden md:hidden border-t border-neutral-200/80 bg-white px-4 py-3 space-y-2\">{$childrenHtml}</div>\n"
                     . "</header>";

            case 'tab':
                $tabId = htmlspecialchars((string)($attributes['id'] ?? ('tab-' . substr(md5($childrenHtml . ($attributes['label'] ?? '')), 0, 6))), ENT_QUOTES, 'UTF-8');
                $label = (string)($attributes['label'] ?? ucfirst($tabId));
                $icon = (string)($attributes['icon'] ?? '');
                $isActive = isset($attributes['active']) && in_array(strtolower((string)$attributes['active']), ['1', 'true', 'yes', 'on'], true);
                $meta = base64_encode(json_encode([
                    'id'     => $tabId,
                    'label'  => $label,
                    'icon'   => $icon,
                    'active' => $isActive,
                ], JSON_UNESCAPED_UNICODE) ?: '{}');
                return "<!--OW_TAB:{$meta}--><div data-oneweb-tab-panel=\"{$tabId}\" class=\"ow-tab-panel {$customClass}\">{$childrenHtml}</div><!--/OW_TAB-->";

            case 'tabs':
                $defaultId = (string)($attributes['default'] ?? '');
                $tabsId = 'ow-tabs-' . substr(md5($childrenHtml . $defaultId), 0, 6);
                $parsedTabs = [];
                if (preg_match_all('/<!--OW_TAB:([A-Za-z0-9+\/=]+)-->.*?<!--\/OW_TAB-->/s', $childrenHtml, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $m) {
                        $metaArr = json_decode(base64_decode($m[1]) ?: '{}', true) ?: [];
                        $panelHtml = preg_replace('/^<!--OW_TAB:[A-Za-z0-9+\/=]+-->|<!--\/OW_TAB-->$/', '', $m[0]);
                        $parsedTabs[] = ['meta' => $metaArr, 'html' => $panelHtml];
                    }
                }
                if (empty($parsedTabs)) {
                    return "<div class=\"{$customClass}\">{$childrenHtml}</div>";
                }
                $activeId = $defaultId;
                foreach ($parsedTabs as $pt) {
                    if (!empty($pt['meta']['active'])) {
                        $activeId = (string)$pt['meta']['id'];
                        break;
                    }
                }
                if ($activeId === '') {
                    $activeId = (string)($parsedTabs[0]['meta']['id'] ?? '');
                }

                $barHtml = "<div class=\"flex flex-wrap items-center gap-1.5 border-b border-slate-200 pb-2 mb-4\" role=\"tablist\">\n";
                $panelsHtml = '';
                foreach ($parsedTabs as $pt) {
                    $tid = (string)($pt['meta']['id'] ?? '');
                    $tlbl = htmlspecialchars((string)($pt['meta']['label'] ?? $tid), ENT_QUOTES, 'UTF-8');
                    $ticon = trim((string)($pt['meta']['icon'] ?? ''));
                    $isCur = ($tid === $activeId);
                    $btnCls = $isCur
                        ? 'bg-blue-600 text-white shadow-xs'
                        : 'bg-slate-100 text-slate-700 hover:bg-slate-200';
                    $iconTag = $ticon !== '' ? '<i class="' . htmlspecialchars($ticon, ENT_QUOTES, 'UTF-8') . ' text-xs"></i> ' : '';
                    $barHtml .= "  <button type=\"button\" role=\"tab\" data-oneweb-tab-group=\"{$tabsId}\" data-oneweb-tab-target=\"{$tid}\" aria-selected=\"" . ($isCur ? 'true' : 'false') . "\" class=\"inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-semibold transition-colors cursor-pointer {$btnCls}\">{$iconTag}{$tlbl}</button>\n";

                    $pHtml = (string)$pt['html'];
                    if (!$isCur) {
                        $pHtml = preg_replace('/class="([^"]*)"/', 'class="$1 hidden"', $pHtml, 1) ?? $pHtml;
                    }
                    $panelsHtml .= $pHtml . "\n";
                }
                $barHtml .= "</div>\n";
                return "<div id=\"{$tabsId}\" data-oneweb-tabs class=\"{$customClass}\">\n{$barHtml}{$panelsHtml}</div>";

            case 'dropdown':
                $label = htmlspecialchars((string)($attributes['label'] ?? 'Menu'), ENT_QUOTES, 'UTF-8');
                $variant = strtolower((string)($attributes['variant'] ?? 'outline'));
                $align = strtolower((string)($attributes['align'] ?? 'right')) === 'left' ? 'left-0' : 'right-0';
                $dropId = 'ow-dd-' . substr(md5($label . $childrenHtml), 0, 6);
                $btnCls = match ($variant) {
                    'primary' => 'bg-blue-600 text-white hover:bg-blue-700 border-blue-600',
                    'subtle'  => 'bg-slate-100 text-slate-700 hover:bg-slate-200 border-slate-200',
                    default   => 'bg-white text-slate-700 hover:bg-slate-50 border-slate-200'
                };
                return "<div class=\"relative inline-block text-left {$customClass}\" data-oneweb-dropdown>\n"
                     . "  <button type=\"button\" data-oneweb-dropdown-toggle=\"{$dropId}\" class=\"inline-flex items-center gap-2 px-3.5 py-2 rounded-lg border text-xs font-semibold transition-colors cursor-pointer {$btnCls}\">\n"
                     . "    <span>{$label}</span><i class=\"fa-solid fa-chevron-down text-[10px] opacity-70\"></i>\n"
                     . "  </button>\n"
                     . "  <div id=\"{$dropId}\" data-oneweb-dropdown-menu class=\"hidden absolute {$align} mt-2 w-48 rounded-xl bg-white border border-slate-200 shadow-lg py-1.5 z-40 text-xs\">\n"
                     . "    {$childrenHtml}\n"
                     . "  </div>\n"
                     . "</div>";

            case 'dropdown-item':
                $href = $attributes['href'] ?? null;
                $icon = trim((string)($attributes['icon'] ?? ''));
                $iconTag = $icon !== '' ? '<i class="' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . ' w-4 text-center text-slate-400"></i> ' : '';
                $extra = self::buildExtraAttrs($attributes, ['href', 'icon', 'class']);
                $itemCls = "w-full flex items-center gap-2 px-3.5 py-2 text-left text-slate-700 hover:bg-slate-50 hover:text-blue-700 font-medium transition-colors cursor-pointer {$customClass}";
                if ($href !== null) {
                    return "<a href=\"" . htmlspecialchars((string)$href, ENT_QUOTES, 'UTF-8') . "\" class=\"{$itemCls}\"{$extra}>{$iconTag}{$childrenHtml}</a>";
                }
                return "<button type=\"button\" class=\"{$itemCls}\"{$extra}>{$iconTag}{$childrenHtml}</button>";

            case 'accordion-item':
                $title = htmlspecialchars((string)($attributes['title'] ?? 'Details'), ENT_QUOTES, 'UTF-8');
                $openAttr = (!empty($attributes['open']) && in_array(strtolower((string)$attributes['open']), ['1', 'true', 'yes', 'on'], true)) ? ' open' : '';
                return "<details class=\"group rounded-xl border border-slate-200 bg-white overflow-hidden {$customClass}\"{$openAttr}>\n"
                     . "  <summary class=\"flex items-center justify-between gap-3 px-4 py-3 text-sm font-semibold text-slate-900 cursor-pointer select-none list-none hover:bg-slate-50 transition-colors\">\n"
                     . "    <span>{$title}</span>\n"
                     . "    <i class=\"fa-solid fa-chevron-down text-xs text-slate-400 transition-transform duration-150 group-open:rotate-180\"></i>\n"
                     . "  </summary>\n"
                     . "  <div class=\"px-4 pb-4 pt-1 text-sm text-slate-600 border-t border-slate-100 leading-relaxed\">{$childrenHtml}</div>\n"
                     . "</details>";

            case 'accordion':
                if (!empty($attributes['title'])) {
                    return self::render('accordion-item', $attributes, $childrenHtml, $context);
                }
                return "<div class=\"space-y-2.5 {$customClass}\">\n{$childrenHtml}\n</div>";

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
                $isCompact = (!empty($attributes['compact']) && $attributes['compact'] !== 'false') || (($attributes['size'] ?? '') === 'sm');
                $wrapperCustom = trim((string)($attributes['wrapper-class'] ?? ''));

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
                $extra = self::buildExtraAttrs($attributes, ['name', 'label', 'type', 'placeholder', 'value', 'live-target', 'compact', 'size', 'wrapper-class', 'class']);

                $wrapCls = $wrapperCustom !== '' ? $wrapperCustom : ('flex flex-col gap-1.5 ' . ($isCompact ? 'mb-0' : 'mb-4'));
                $padCls = $isCompact ? 'px-2.5 py-1.5 text-xs' : 'px-3.5 py-2.5 text-sm';

                $html = "<div class=\"{$wrapCls}\">\n";
                if ($label !== null) {
                    $lblCls = $isCompact ? 'text-xs font-medium text-gray-700' : 'text-sm font-medium text-gray-700';
                    $html .= "  <label class=\"{$lblCls}\">{$label}</label>\n";
                }
                if ($inputType === 'textarea') {
                    $html .= "  <textarea name=\"{$nameAttr}\" placeholder=\"{$placeholder}\"{$extra} class=\"w-full {$padCls} bg-white border {$borderClass} rounded-lg text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-1 transition-colors {$customClass}\">{$value}</textarea>\n";
                } else {
                    $escapedType = htmlspecialchars($inputType, ENT_QUOTES, 'UTF-8');
                    $html .= "  <input type=\"{$escapedType}\" name=\"{$nameAttr}\" value=\"{$value}\" placeholder=\"{$placeholder}\"{$extra} class=\"w-full {$padCls} bg-white border {$borderClass} rounded-lg text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-1 transition-colors {$customClass}\">\n";
                }
                if ($fieldErr) {
                    $html .= "  <p class=\"text-xs text-red-600 font-medium\">" . htmlspecialchars($fieldErr, ENT_QUOTES, 'UTF-8') . "</p>\n";
                }
                $html .= "</div>";
                return $html;

            case 'kpi':
                $title = htmlspecialchars((string)($attributes['title'] ?? 'Metric'), ENT_QUOTES, 'UTF-8');
                $value = htmlspecialchars((string)($attributes['value'] ?? '0'), ENT_QUOTES, 'UTF-8');
                $hint = isset($attributes['hint']) ? (string)$attributes['hint'] : '';
                $icon = trim((string)($attributes['icon'] ?? 'fa-solid fa-chart-simple'));
                $variant = strtolower((string)($attributes['variant'] ?? 'blue'));
                $href = isset($attributes['href']) ? (string)$attributes['href'] : '';
                $hrefLabel = htmlspecialchars((string)($attributes['href-label'] ?? 'View details'), ENT_QUOTES, 'UTF-8');
                $extra = self::buildExtraAttrs($attributes, ['title', 'value', 'hint', 'icon', 'variant', 'href', 'href-label', 'class']);

                [$valColor, $iconBg] = match ($variant) {
                    'indigo'  => ['text-indigo-600', 'bg-indigo-50 text-indigo-600'],
                    'amber'   => ['text-amber-600', 'bg-amber-50 text-amber-600'],
                    'emerald' => ['text-emerald-600', 'bg-emerald-50 text-emerald-600'],
                    'rose'    => ['text-rose-600', 'bg-rose-50 text-rose-600'],
                    'slate'   => ['text-slate-900', 'bg-blue-50 text-blue-600'],
                    default   => ['text-blue-600', 'bg-blue-50 text-blue-600'],
                };

                $subHtml = '';
                if ($href !== '') {
                    $subHtml = "<div class=\"text-xs mt-2\"><a href=\"" . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . "\" class=\"font-semibold text-blue-600 hover:underline\">{$hrefLabel} &rarr;</a></div>";
                } elseif (trim($childrenHtml) !== '') {
                    $subHtml = "<div class=\"text-xs text-slate-500 mt-2\">{$childrenHtml}</div>";
                } elseif ($hint !== '') {
                    $subHtml = "<div class=\"text-xs text-slate-500 mt-2\">" . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . "</div>";
                }

                return "<div class=\"bg-white rounded-2xl border border-slate-200/90 p-5 shadow-2xs flex items-start justify-between {$customClass}\"{$extra}>\n"
                     . "  <div>\n"
                     . "    <div class=\"text-xs font-semibold text-slate-500\">{$title}</div>\n"
                     . "    <div class=\"text-3xl font-extrabold {$valColor} mt-1\">{$value}</div>\n"
                     . ($subHtml !== '' ? "    {$subHtml}\n" : '')
                     . "  </div>\n"
                     . "  <span class=\"w-10 h-10 rounded-xl {$iconBg} flex items-center justify-center text-sm shrink-0\">\n"
                     . "    <i class=\"" . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . "\"></i>\n"
                     . "  </span>\n"
                     . "</div>";

            case 'login':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirect = htmlspecialchars((string)($attributes['redirect'] ?? '/'), ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Sign In');
                $subtitle = (string)($attributes['subtitle'] ?? 'Sign in with your email and password.');
                $forgotHref = (string)($attributes['forgot-href'] ?? '/forgot-password');
                $regHref = (string)($attributes['register-href'] ?? '/register');
                $sig = FormHandler::generateSignature('login', $table, '', '', (string)($attributes['redirect'] ?? '/'));

                $body = ($subtitle !== '' ? "<p class=\"text-xs text-neutral-500 mb-5\">" . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . "</p>\n" : '')
                      . "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"login\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'Password', 'placeholder' => 'Enter your password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Sign In', $context) . "\n"
                      . "</form>\n"
                      . "<div class=\"mt-6 pt-4 border-t border-neutral-100 flex items-center justify-between text-xs text-neutral-500\">\n"
                      . ($forgotHref !== '' ? "  <a href=\"" . htmlspecialchars($forgotHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-neutral-600 hover:text-blue-600 hover:underline\">Forgot password?</a>\n" : '<span></span>')
                      . ($regHref !== '' ? "  <a href=\"" . htmlspecialchars($regHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">Create an account</a>\n" : '')
                      . "</div>";
                return self::render('card', ['title' => $title, 'badge' => 'Account', 'badge-variant' => 'info', 'class' => $customClass], $body, $context);

            case 'register':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Create Account');
                $loginHref = (string)($attributes['login-href'] ?? '/login');
                $fields = 'name,email,password';
                $validate = 'name|required|min:2;email|required|email;password|required|min:6|confirmed';
                $sigExtra = FormHandler::buildSignatureExtra('', '', '', '', '', '', '', $validate);
                $sig = FormHandler::generateSignature('register', $table, '', $fields, $redirectRaw, $sigExtra);

                $body = "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"register\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_fields\" value=\"{$fields}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_validate\" value=\"{$validate}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'name', 'label' => 'Full Name', 'placeholder' => 'Your name', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'Password', 'placeholder' => 'Minimum 6 characters', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password_confirmation', 'type' => 'password', 'label' => 'Confirm Password', 'placeholder' => 'Repeat password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Create Account', $context) . "\n"
                      . "</form>\n"
                      . ($loginHref !== '' ? "<div class=\"mt-6 pt-4 border-t border-neutral-100 flex items-center justify-between text-xs text-neutral-500\"><span>Already registered?</span><a href=\"" . htmlspecialchars($loginHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">Sign In</a></div>" : '');
                return self::render('card', ['title' => $title, 'badge' => 'Register', 'badge-variant' => 'success', 'class' => $customClass], $body, $context);

            case 'forgot-password':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/forgot-password');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Reset Your Password');
                $subtitle = (string)($attributes['subtitle'] ?? 'Enter your account email address and we will send a password reset link.');
                $loginHref = (string)($attributes['login-href'] ?? '/login');
                $sig = FormHandler::generateSignature('forgot_password', $table, '', '', $redirectRaw);

                $body = ($subtitle !== '' ? "<p class=\"text-xs text-neutral-500 mb-5\">" . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . "</p>\n" : '')
                      . "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"forgot_password\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Send Reset Link', $context) . "\n"
                      . "</form>\n"
                      . ($loginHref !== '' ? "<div class=\"mt-6 pt-4 border-t border-neutral-100 text-center text-xs text-neutral-500\"><a href=\"" . htmlspecialchars($loginHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">&larr; Back to Sign In</a></div>" : '');
                return self::render('card', ['title' => $title, 'badge' => 'Recovery', 'badge-variant' => 'info', 'class' => $customClass], $body, $context);

            case 'reset-password':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/login');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Set a New Password');
                $tokenVal = htmlspecialchars((string)($context['request']['token'] ?? $_GET['token'] ?? ''), ENT_QUOTES, 'UTF-8');
                $emailVal = (string)($context['request']['email'] ?? $_GET['email'] ?? '');
                $sig = FormHandler::generateSignature('reset_password', $table, '', '', $redirectRaw);

                $body = "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"reset_password\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . "  <input type=\"hidden\" name=\"token\" value=\"{$tokenVal}\" />\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'value' => $emailVal, 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'New Password', 'placeholder' => 'Minimum 6 characters', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password_confirmation', 'type' => 'password', 'label' => 'Confirm New Password', 'placeholder' => 'Repeat new password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Update Password', $context) . "\n"
                      . "</form>";
                return self::render('card', ['title' => $title, 'badge' => 'Security', 'badge-variant' => 'success', 'class' => $customClass], $body, $context);

            case 'textarea':
                $rawName = (string)($attributes['name'] ?? '');
                $nameAttr = htmlspecialchars($rawName, ENT_QUOTES, 'UTF-8');
                $label = isset($attributes['label']) ? htmlspecialchars((string)$attributes['label'], ENT_QUOTES, 'UTF-8') : null;
                $placeholder = isset($attributes['placeholder']) ? htmlspecialchars((string)$attributes['placeholder'], ENT_QUOTES, 'UTF-8') : '';
                $rows = htmlspecialchars((string)($attributes['rows'] ?? '4'), ENT_QUOTES, 'UTF-8');
                $isCompact = (!empty($attributes['compact']) && $attributes['compact'] !== 'false') || (($attributes['size'] ?? '') === 'sm');
                $wrapperCustom = trim((string)($attributes['wrapper-class'] ?? ''));
                $rawVal = $attributes['value'] ?? ($rawName !== '' ? ($context['old'][$rawName] ?? '') : '');
                if (trim($childrenHtml) !== '' && $rawVal === '') {
                    $valText = $childrenHtml;
                } else {
                    $valText = htmlspecialchars((string)$rawVal, ENT_QUOTES, 'UTF-8');
                }
                $fieldErr = ($rawName !== '' && !empty($context['errors'][$rawName])) ? $context['errors'][$rawName] : null;
                $borderClass = $fieldErr ? 'border-red-400 focus:border-red-500 focus:ring-red-500' : 'border-gray-300 focus:border-blue-500 focus:ring-blue-500';
                $extra = self::buildExtraAttrs($attributes, ['name', 'label', 'placeholder', 'rows', 'value', 'compact', 'size', 'wrapper-class', 'class']);

                $wrapCls = $wrapperCustom !== '' ? $wrapperCustom : ('flex flex-col gap-1.5 ' . ($isCompact ? 'mb-0' : 'mb-4'));
                $padCls = $isCompact ? 'px-2.5 py-1.5 text-xs' : 'px-3.5 py-2.5 text-sm';

                $html = "<div class=\"{$wrapCls}\">\n";
                if ($label !== null) {
                    $lblCls = $isCompact ? 'text-xs font-medium text-gray-700' : 'text-sm font-medium text-gray-700';
                    $html .= "  <label class=\"{$lblCls}\">{$label}</label>\n";
                }
                $html .= "  <textarea name=\"{$nameAttr}\" rows=\"{$rows}\" placeholder=\"{$placeholder}\"{$extra} class=\"w-full {$padCls} bg-white border {$borderClass} rounded-lg text-gray-900 placeholder-gray-400 focus:outline-none focus:ring-1 transition-colors {$customClass}\">{$valText}</textarea>\n";
                if ($fieldErr) {
                    $html .= "  <p class=\"text-xs text-red-600 font-medium\">" . htmlspecialchars($fieldErr, ENT_QUOTES, 'UTF-8') . "</p>\n";
                }
                $html .= "</div>";
                return $html;

            case 'kpi':
                $title = htmlspecialchars((string)($attributes['title'] ?? 'Metric'), ENT_QUOTES, 'UTF-8');
                $value = htmlspecialchars((string)($attributes['value'] ?? '0'), ENT_QUOTES, 'UTF-8');
                $hint = isset($attributes['hint']) ? (string)$attributes['hint'] : '';
                $icon = trim((string)($attributes['icon'] ?? 'fa-solid fa-chart-simple'));
                $variant = strtolower((string)($attributes['variant'] ?? 'blue'));
                $href = isset($attributes['href']) ? (string)$attributes['href'] : '';
                $hrefLabel = htmlspecialchars((string)($attributes['href-label'] ?? 'View details'), ENT_QUOTES, 'UTF-8');
                $extra = self::buildExtraAttrs($attributes, ['title', 'value', 'hint', 'icon', 'variant', 'href', 'href-label', 'class']);

                [$valColor, $iconBg] = match ($variant) {
                    'indigo'  => ['text-indigo-600', 'bg-indigo-50 text-indigo-600'],
                    'amber'   => ['text-amber-600', 'bg-amber-50 text-amber-600'],
                    'emerald' => ['text-emerald-600', 'bg-emerald-50 text-emerald-600'],
                    'rose'    => ['text-rose-600', 'bg-rose-50 text-rose-600'],
                    'slate'   => ['text-slate-900', 'bg-blue-50 text-blue-600'],
                    default   => ['text-blue-600', 'bg-blue-50 text-blue-600'],
                };

                $subHtml = '';
                if ($href !== '') {
                    $subHtml = "<div class=\"text-xs mt-2\"><a href=\"" . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . "\" class=\"font-semibold text-blue-600 hover:underline\">{$hrefLabel} &rarr;</a></div>";
                } elseif (trim($childrenHtml) !== '') {
                    $subHtml = "<div class=\"text-xs text-slate-500 mt-2\">{$childrenHtml}</div>";
                } elseif ($hint !== '') {
                    $subHtml = "<div class=\"text-xs text-slate-500 mt-2\">" . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . "</div>";
                }

                return "<div class=\"bg-white rounded-2xl border border-slate-200/90 p-5 shadow-2xs flex items-start justify-between {$customClass}\"{$extra}>\n"
                     . "  <div>\n"
                     . "    <div class=\"text-xs font-semibold text-slate-500\">{$title}</div>\n"
                     . "    <div class=\"text-3xl font-extrabold {$valColor} mt-1\">{$value}</div>\n"
                     . ($subHtml !== '' ? "    {$subHtml}\n" : '')
                     . "  </div>\n"
                     . "  <span class=\"w-10 h-10 rounded-xl {$iconBg} flex items-center justify-center text-sm shrink-0\">\n"
                     . "    <i class=\"" . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . "\"></i>\n"
                     . "  </span>\n"
                     . "</div>";

            case 'login':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirect = htmlspecialchars((string)($attributes['redirect'] ?? '/'), ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Sign In');
                $subtitle = (string)($attributes['subtitle'] ?? 'Sign in with your email and password.');
                $forgotHref = (string)($attributes['forgot-href'] ?? '/forgot-password');
                $regHref = (string)($attributes['register-href'] ?? '/register');
                $sig = FormHandler::generateSignature('login', $table, '', '', (string)($attributes['redirect'] ?? '/'));

                $body = ($subtitle !== '' ? "<p class=\"text-xs text-neutral-500 mb-5\">" . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . "</p>\n" : '')
                      . "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"login\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'Password', 'placeholder' => 'Enter your password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Sign In', $context) . "\n"
                      . "</form>\n"
                      . "<div class=\"mt-6 pt-4 border-t border-neutral-100 flex items-center justify-between text-xs text-neutral-500\">\n"
                      . ($forgotHref !== '' ? "  <a href=\"" . htmlspecialchars($forgotHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-neutral-600 hover:text-blue-600 hover:underline\">Forgot password?</a>\n" : '<span></span>')
                      . ($regHref !== '' ? "  <a href=\"" . htmlspecialchars($regHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">Create an account</a>\n" : '')
                      . "</div>";
                return self::render('card', ['title' => $title, 'badge' => 'Account', 'badge-variant' => 'info', 'class' => $customClass], $body, $context);

            case 'register':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Create Account');
                $loginHref = (string)($attributes['login-href'] ?? '/login');
                $fields = 'name,email,password';
                $validate = 'name|required|min:2;email|required|email;password|required|min:6|confirmed';
                $sigExtra = FormHandler::buildSignatureExtra('', '', '', '', '', '', '', $validate);
                $sig = FormHandler::generateSignature('register', $table, '', $fields, $redirectRaw, $sigExtra);

                $body = "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"register\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_fields\" value=\"{$fields}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_validate\" value=\"{$validate}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'name', 'label' => 'Full Name', 'placeholder' => 'Your name', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'Password', 'placeholder' => 'Minimum 6 characters', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password_confirmation', 'type' => 'password', 'label' => 'Confirm Password', 'placeholder' => 'Repeat password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Create Account', $context) . "\n"
                      . "</form>\n"
                      . ($loginHref !== '' ? "<div class=\"mt-6 pt-4 border-t border-neutral-100 flex items-center justify-between text-xs text-neutral-500\"><span>Already registered?</span><a href=\"" . htmlspecialchars($loginHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">Sign In</a></div>" : '');
                return self::render('card', ['title' => $title, 'badge' => 'Register', 'badge-variant' => 'success', 'class' => $customClass], $body, $context);

            case 'forgot-password':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/forgot-password');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Reset Your Password');
                $subtitle = (string)($attributes['subtitle'] ?? 'Enter your account email address and we will send a password reset link.');
                $loginHref = (string)($attributes['login-href'] ?? '/login');
                $sig = FormHandler::generateSignature('forgot_password', $table, '', '', $redirectRaw);

                $body = ($subtitle !== '' ? "<p class=\"text-xs text-neutral-500 mb-5\">" . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . "</p>\n" : '')
                      . "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"forgot_password\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Send Reset Link', $context) . "\n"
                      . "</form>\n"
                      . ($loginHref !== '' ? "<div class=\"mt-6 pt-4 border-t border-neutral-100 text-center text-xs text-neutral-500\"><a href=\"" . htmlspecialchars($loginHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">&larr; Back to Sign In</a></div>" : '');
                return self::render('card', ['title' => $title, 'badge' => 'Recovery', 'badge-variant' => 'info', 'class' => $customClass], $body, $context);

            case 'reset-password':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/login');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Set a New Password');
                $tokenVal = htmlspecialchars((string)($context['request']['token'] ?? $_GET['token'] ?? ''), ENT_QUOTES, 'UTF-8');
                $emailVal = (string)($context['request']['email'] ?? $_GET['email'] ?? '');
                $sig = FormHandler::generateSignature('reset_password', $table, '', '', $redirectRaw);

                $body = "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"reset_password\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . "  <input type=\"hidden\" name=\"token\" value=\"{$tokenVal}\" />\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'value' => $emailVal, 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'New Password', 'placeholder' => 'Minimum 6 characters', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password_confirmation', 'type' => 'password', 'label' => 'Confirm New Password', 'placeholder' => 'Repeat new password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Update Password', $context) . "\n"
                      . "</form>";
                return self::render('card', ['title' => $title, 'badge' => 'Security', 'badge-variant' => 'success', 'class' => $customClass], $body, $context);

            case 'select':
                $rawName = (string)($attributes['name'] ?? '');
                $nameAttr = htmlspecialchars($rawName, ENT_QUOTES, 'UTF-8');
                $label = isset($attributes['label']) ? htmlspecialchars((string)$attributes['label'], ENT_QUOTES, 'UTF-8') : null;
                $selectedVal = (string)($attributes['value'] ?? ($rawName !== '' ? ($context['old'][$rawName] ?? '') : ''));
                $isCompact = (!empty($attributes['compact']) && $attributes['compact'] !== 'false') || (($attributes['size'] ?? '') === 'sm');
                $wrapperCustom = trim((string)($attributes['wrapper-class'] ?? ''));
                $fieldErr = ($rawName !== '' && !empty($context['errors'][$rawName])) ? $context['errors'][$rawName] : null;
                $borderClass = $fieldErr ? 'border-red-400 focus:border-red-500 focus:ring-red-500' : 'border-gray-300 focus:border-blue-500 focus:ring-blue-500';
                $extra = self::buildExtraAttrs($attributes, ['name', 'label', 'options', 'from', 'where', 'order', 'option-value', 'option-label', 'empty-option', 'value', 'compact', 'size', 'wrapper-class', 'class']);

                $optionsHtml = $childrenHtml;
                if (!empty($attributes['from']) && is_string($attributes['from'])) {
                    $optionsHtml = '';
                    if (!empty($attributes['empty-option'])) {
                        $optionsHtml .= '<option value="">' . htmlspecialchars((string)$attributes['empty-option'], ENT_QUOTES, 'UTF-8') . '</option>';
                    }
                    $fromTbl = preg_replace('/[^a-zA-Z0-9_]/', '', $attributes['from']);
                    $valCol = (string)($attributes['option-value'] ?? 'id');
                    $lblCol = (string)($attributes['option-label'] ?? 'name');
                    $whereStr = isset($attributes['where']) && trim((string)$attributes['where']) !== '' ? (string)$attributes['where'] : null;
                    $orderStr = isset($attributes['order']) && trim((string)$attributes['order']) !== '' ? (string)$attributes['order'] : ($lblCol . ' asc');
                    try {
                        $dbRows = Database::queryOptions($fromTbl, ['where' => $whereStr, 'orderBy' => $orderStr]) ?: [];
                        foreach ($dbRows as $dbRow) {
                            $rArr = (array)$dbRow;
                            $oVal = (string)($rArr[$valCol] ?? '');
                            $oLabel = (string)($rArr[$lblCol] ?? $rArr['title'] ?? $oVal);
                            $isSel = ($selectedVal !== '' && $selectedVal === $oVal) ? ' selected' : '';
                            $optionsHtml .= '<option value="' . htmlspecialchars($oVal, ENT_QUOTES, 'UTF-8') . '"' . $isSel . '>' . htmlspecialchars($oLabel, ENT_QUOTES, 'UTF-8') . '</option>';
                        }
                    } catch (\Throwable $e) {
                    }
                } elseif (!empty($attributes['options']) && is_string($attributes['options'])) {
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

                $wrapCls = $wrapperCustom !== '' ? $wrapperCustom : ('flex flex-col gap-1.5 ' . ($isCompact ? 'mb-0' : 'mb-4'));
                $padCls = $isCompact ? 'px-2.5 py-1.5 text-xs' : 'px-3.5 py-2.5 text-sm';

                $html = "<div class=\"{$wrapCls}\">\n";
                if ($label !== null) {
                    $lblCls = $isCompact ? 'text-xs font-medium text-gray-700' : 'text-sm font-medium text-gray-700';
                    $html .= "  <label class=\"{$lblCls}\">{$label}</label>\n";
                }
                $html .= "  <select name=\"{$nameAttr}\"{$extra} class=\"w-full {$padCls} bg-white border {$borderClass} rounded-lg text-gray-900 focus:outline-none focus:ring-1 transition-colors {$customClass}\">\n{$optionsHtml}\n  </select>\n";
                if ($fieldErr) {
                    $html .= "  <p class=\"text-xs text-red-600 font-medium\">" . htmlspecialchars($fieldErr, ENT_QUOTES, 'UTF-8') . "</p>\n";
                }
                $html .= "</div>";
                return $html;

            case 'kpi':
                $title = htmlspecialchars((string)($attributes['title'] ?? 'Metric'), ENT_QUOTES, 'UTF-8');
                $value = htmlspecialchars((string)($attributes['value'] ?? '0'), ENT_QUOTES, 'UTF-8');
                $hint = isset($attributes['hint']) ? (string)$attributes['hint'] : '';
                $icon = trim((string)($attributes['icon'] ?? 'fa-solid fa-chart-simple'));
                $variant = strtolower((string)($attributes['variant'] ?? 'blue'));
                $href = isset($attributes['href']) ? (string)$attributes['href'] : '';
                $hrefLabel = htmlspecialchars((string)($attributes['href-label'] ?? 'View details'), ENT_QUOTES, 'UTF-8');
                $extra = self::buildExtraAttrs($attributes, ['title', 'value', 'hint', 'icon', 'variant', 'href', 'href-label', 'class']);

                [$valColor, $iconBg] = match ($variant) {
                    'indigo'  => ['text-indigo-600', 'bg-indigo-50 text-indigo-600'],
                    'amber'   => ['text-amber-600', 'bg-amber-50 text-amber-600'],
                    'emerald' => ['text-emerald-600', 'bg-emerald-50 text-emerald-600'],
                    'rose'    => ['text-rose-600', 'bg-rose-50 text-rose-600'],
                    'slate'   => ['text-slate-900', 'bg-blue-50 text-blue-600'],
                    default   => ['text-blue-600', 'bg-blue-50 text-blue-600'],
                };

                $subHtml = '';
                if ($href !== '') {
                    $subHtml = "<div class=\"text-xs mt-2\"><a href=\"" . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . "\" class=\"font-semibold text-blue-600 hover:underline\">{$hrefLabel} &rarr;</a></div>";
                } elseif (trim($childrenHtml) !== '') {
                    $subHtml = "<div class=\"text-xs text-slate-500 mt-2\">{$childrenHtml}</div>";
                } elseif ($hint !== '') {
                    $subHtml = "<div class=\"text-xs text-slate-500 mt-2\">" . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . "</div>";
                }

                return "<div class=\"bg-white rounded-2xl border border-slate-200/90 p-5 shadow-2xs flex items-start justify-between {$customClass}\"{$extra}>\n"
                     . "  <div>\n"
                     . "    <div class=\"text-xs font-semibold text-slate-500\">{$title}</div>\n"
                     . "    <div class=\"text-3xl font-extrabold {$valColor} mt-1\">{$value}</div>\n"
                     . ($subHtml !== '' ? "    {$subHtml}\n" : '')
                     . "  </div>\n"
                     . "  <span class=\"w-10 h-10 rounded-xl {$iconBg} flex items-center justify-center text-sm shrink-0\">\n"
                     . "    <i class=\"" . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . "\"></i>\n"
                     . "  </span>\n"
                     . "</div>";

            case 'login':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirect = htmlspecialchars((string)($attributes['redirect'] ?? '/'), ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Sign In');
                $subtitle = (string)($attributes['subtitle'] ?? 'Sign in with your email and password.');
                $forgotHref = (string)($attributes['forgot-href'] ?? '/forgot-password');
                $regHref = (string)($attributes['register-href'] ?? '/register');
                $sig = FormHandler::generateSignature('login', $table, '', '', (string)($attributes['redirect'] ?? '/'));

                $body = ($subtitle !== '' ? "<p class=\"text-xs text-neutral-500 mb-5\">" . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . "</p>\n" : '')
                      . "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"login\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'Password', 'placeholder' => 'Enter your password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Sign In', $context) . "\n"
                      . "</form>\n"
                      . "<div class=\"mt-6 pt-4 border-t border-neutral-100 flex items-center justify-between text-xs text-neutral-500\">\n"
                      . ($forgotHref !== '' ? "  <a href=\"" . htmlspecialchars($forgotHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-neutral-600 hover:text-blue-600 hover:underline\">Forgot password?</a>\n" : '<span></span>')
                      . ($regHref !== '' ? "  <a href=\"" . htmlspecialchars($regHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">Create an account</a>\n" : '')
                      . "</div>";
                return self::render('card', ['title' => $title, 'badge' => 'Account', 'badge-variant' => 'info', 'class' => $customClass], $body, $context);

            case 'register':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Create Account');
                $loginHref = (string)($attributes['login-href'] ?? '/login');
                $fields = 'name,email,password';
                $validate = 'name|required|min:2;email|required|email;password|required|min:6|confirmed';
                $sigExtra = FormHandler::buildSignatureExtra('', '', '', '', '', '', '', $validate);
                $sig = FormHandler::generateSignature('register', $table, '', $fields, $redirectRaw, $sigExtra);

                $body = "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"register\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_fields\" value=\"{$fields}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_validate\" value=\"{$validate}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'name', 'label' => 'Full Name', 'placeholder' => 'Your name', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'Password', 'placeholder' => 'Minimum 6 characters', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password_confirmation', 'type' => 'password', 'label' => 'Confirm Password', 'placeholder' => 'Repeat password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Create Account', $context) . "\n"
                      . "</form>\n"
                      . ($loginHref !== '' ? "<div class=\"mt-6 pt-4 border-t border-neutral-100 flex items-center justify-between text-xs text-neutral-500\"><span>Already registered?</span><a href=\"" . htmlspecialchars($loginHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">Sign In</a></div>" : '');
                return self::render('card', ['title' => $title, 'badge' => 'Register', 'badge-variant' => 'success', 'class' => $customClass], $body, $context);

            case 'forgot-password':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/forgot-password');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Reset Your Password');
                $subtitle = (string)($attributes['subtitle'] ?? 'Enter your account email address and we will send a password reset link.');
                $loginHref = (string)($attributes['login-href'] ?? '/login');
                $sig = FormHandler::generateSignature('forgot_password', $table, '', '', $redirectRaw);

                $body = ($subtitle !== '' ? "<p class=\"text-xs text-neutral-500 mb-5\">" . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . "</p>\n" : '')
                      . "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"forgot_password\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'placeholder' => 'you@example.com', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Send Reset Link', $context) . "\n"
                      . "</form>\n"
                      . ($loginHref !== '' ? "<div class=\"mt-6 pt-4 border-t border-neutral-100 text-center text-xs text-neutral-500\"><a href=\"" . htmlspecialchars($loginHref, ENT_QUOTES, 'UTF-8') . "\" class=\"text-blue-600 font-semibold hover:underline\">&larr; Back to Sign In</a></div>" : '');
                return self::render('card', ['title' => $title, 'badge' => 'Recovery', 'badge-variant' => 'info', 'class' => $customClass], $body, $context);

            case 'reset-password':
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($attributes['table'] ?? 'users')) ?: 'users';
                $redirectRaw = (string)($attributes['redirect'] ?? '/login');
                $redirect = htmlspecialchars($redirectRaw, ENT_QUOTES, 'UTF-8');
                $title = (string)($attributes['title'] ?? 'Set a New Password');
                $tokenVal = htmlspecialchars((string)($context['request']['token'] ?? $_GET['token'] ?? ''), ENT_QUOTES, 'UTF-8');
                $emailVal = (string)($context['request']['email'] ?? $_GET['email'] ?? '');
                $sig = FormHandler::generateSignature('reset_password', $table, '', '', $redirectRaw);

                $body = "<form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"reset_password\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"{$table}\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
                      . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"{$redirect}\">\n"
                      . "  <input type=\"hidden\" name=\"token\" value=\"{$tokenVal}\" />\n"
                      . self::render('input', ['name' => 'email', 'type' => 'email', 'label' => 'Email Address', 'value' => $emailVal, 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password', 'type' => 'password', 'label' => 'New Password', 'placeholder' => 'Minimum 6 characters', 'required' => true], '', $context) . "\n"
                      . self::render('input', ['name' => 'password_confirmation', 'type' => 'password', 'label' => 'Confirm New Password', 'placeholder' => 'Repeat new password', 'required' => true], '', $context) . "\n"
                      . self::render('button', ['type' => 'submit', 'variant' => 'primary', 'class' => 'w-full rounded-full'], 'Update Password', $context) . "\n"
                      . "</form>";
                return self::render('card', ['title' => $title, 'badge' => 'Security', 'badge-variant' => 'success', 'class' => $customClass], $body, $context);

            case 'form':
                $extra = self::buildExtraAttrs($attributes, ['class']);
                return "<form class=\"bg-white rounded-xl border border-gray-200 p-6 shadow-sm space-y-4 {$customClass}\"{$extra}>\n{$childrenHtml}\n</form>";

            case 'table':
                $from = $attributes['from'] ?? null;
                if ($from !== null) {
                    return EditorialComponents::renderDataTable($attributes, $customClass, $context);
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
