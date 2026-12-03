<?php

namespace OneWeb\Engine;

class EcommerceComponents
{
    public static function has(string $cleanName): bool
    {
        return in_array($cleanName, [
            'price', 'rating', 'wishlist', 'add-to-cart',
            'cart-badge', 'cart', 'checkout', 'product', 'orders'
        ], true);
    }

    public static function render(string $name, array $attributes, string $childrenHtml, array $context = []): string
    {
        $customClass = trim((string)($attributes['class'] ?? ''));
        $unstyled = self::isTruthy($attributes['unstyled'] ?? false);

        return match ($name) {
            'price'       => self::renderPrice($attributes, $customClass, $unstyled),
            'rating'      => self::renderRating($attributes, $customClass, $unstyled),
            'wishlist'    => self::renderWishlist($attributes, $customClass, $unstyled),
            'add-to-cart' => self::renderAddToCart($attributes, $childrenHtml, $customClass, $unstyled),
            'cart-badge'  => self::renderCartBadge($attributes, $customClass, $unstyled),
            'product'     => self::renderProduct($attributes, $childrenHtml, $customClass, $unstyled),
            'cart'        => self::renderCart($attributes, $customClass, $unstyled),
            'checkout'    => self::renderCheckout($attributes, $childrenHtml, $customClass, $unstyled, $context),
            'orders'      => self::renderOrders($attributes, $customClass, $unstyled, $context),
            default       => '',
        };
    }

    private static function renderPrice(array $attrs, string $customClass, bool $unstyled): string
    {
        $currency = htmlspecialchars((string)($attrs['currency'] ?? '$'), ENT_QUOTES, 'UTF-8');
        $price = is_numeric($attrs['price'] ?? null) ? (float)$attrs['price'] : 0.0;
        $compare = is_numeric($attrs['compare-price'] ?? null) ? (float)$attrs['compare-price'] : null;

        $wrapCls = $unstyled ? $customClass : trim("inline-flex items-baseline flex-wrap gap-2 {$customClass}");
        $mainCls = htmlspecialchars((string)($attrs['price-class'] ?? ($unstyled ? '' : 'text-xl font-extrabold font-mono text-gray-900')), ENT_QUOTES, 'UTF-8');
        $oldCls = htmlspecialchars((string)($attrs['compare-class'] ?? ($unstyled ? '' : 'text-sm font-mono text-gray-400 line-through')), ENT_QUOTES, 'UTF-8');
        $discCls = htmlspecialchars((string)($attrs['badge-class'] ?? ($unstyled ? '' : 'px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-600 border border-rose-200')), ENT_QUOTES, 'UTF-8');

        $html = "<div class=\"{$wrapCls}\">";
        $html .= "<span class=\"{$mainCls}\">{$currency}" . number_format($price, 2, '.', ',') . "</span>";

        if ($compare !== null && $compare > $price) {
            $pct = (int)round((($compare - $price) / $compare) * 100);
            $html .= "<span class=\"{$oldCls}\">{$currency}" . number_format($compare, 2, '.', ',') . "</span>";
            if ($pct > 0) {
                $html .= "<span class=\"{$discCls}\">-{$pct}%</span>";
            }
        }
        $html .= "</div>";
        return $html;
    }

    private static function renderRating(array $attrs, string $customClass, bool $unstyled): string
    {
        $value = is_numeric($attrs['value'] ?? null) ? max(0.0, min(5.0, (float)$attrs['value'])) : 5.0;
        $count = isset($attrs['count']) && is_numeric($attrs['count']) ? (int)$attrs['count'] : null;

        $wrapCls = $unstyled ? $customClass : trim("inline-flex items-center gap-1.5 text-sm {$customClass}");
        $starColor = htmlspecialchars((string)($attrs['star-class'] ?? ($unstyled ? '' : 'text-amber-400')), ENT_QUOTES, 'UTF-8');
        $emptyColor = $unstyled ? '' : 'text-gray-300';

        $stars = '';
        for ($i = 1; $i <= 5; $i++) {
            if ($value >= $i) {
                $stars .= "<i class=\"fa-solid fa-star {$starColor}\"></i>";
            } elseif ($value >= ($i - 0.5)) {
                $stars .= "<i class=\"fa-solid fa-star-half-stroke {$starColor}\"></i>";
            } else {
                $stars .= "<i class=\"fa-regular fa-star {$emptyColor}\"></i>";
            }
        }

        $html = "<div class=\"{$wrapCls}\" aria-label=\"Rated {$value} out of 5\">";
        $html .= "<span class=\"inline-flex items-center gap-0.5\">{$stars}</span>";
        if ($count !== null) {
            $countCls = $unstyled ? '' : 'text-xs text-gray-500 font-medium';
            $html .= "<span class=\"{$countCls}\">({$count})</span>";
        }
        $html .= "</div>";
        return $html;
    }

    private static function renderWishlist(array $attrs, string $customClass, bool $unstyled): string
    {
        $id = (string)($attrs['id'] ?? '');
        $title = (string)($attrs['title'] ?? 'Product');
        $price = is_numeric($attrs['price'] ?? null) ? (string)(float)$attrs['price'] : '0';
        $image = (string)($attrs['image'] ?? '');
        $redirect = (string)($attrs['redirect'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
        $isAjax = !isset($attrs['ajax']) || self::isTruthy($attrs['ajax']);
        $isSaved = $id !== '' && Cart::inWishlist($id);

        $sigExtra = FormHandler::buildSignatureExtra('', '', '', '', '', $price, '', '', '', $isAjax ? '1' : '');
        $sig = FormHandler::generateSignature('wishlist_toggle', '', '', '', $redirect, $sigExtra);

        $btnCls = $unstyled
            ? $customClass
            : trim("inline-flex items-center justify-center w-9 h-9 rounded-full border border-gray-200 bg-white hover:bg-rose-50 transition-colors cursor-pointer shadow-xs {$customClass}");
        $iconCls = $isSaved ? 'fa-solid fa-heart text-rose-500' : 'fa-regular fa-heart text-gray-500';
        $ajaxAttrs = $isAjax ? ' data-oneweb-ajax="1"' : '';

        return "<form method=\"POST\" action=\"\" class=\"inline-block\"{$ajaxAttrs}>\n"
             . "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"wishlist_toggle\">\n"
             . "  <input type=\"hidden\" name=\"_oneweb_amount\" value=\"" . htmlspecialchars($price, ENT_QUOTES, 'UTF-8') . "\">\n"
             . ($isAjax ? "  <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n" : '')
             . "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
             . "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') . "\">\n"
             . "  <input type=\"hidden\" name=\"id\" value=\"" . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . "\">\n"
             . "  <input type=\"hidden\" name=\"title\" value=\"" . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . "\">\n"
             . "  <input type=\"hidden\" name=\"price\" value=\"" . htmlspecialchars($price, ENT_QUOTES, 'UTF-8') . "\">\n"
             . "  <input type=\"hidden\" name=\"image\" value=\"" . htmlspecialchars($image, ENT_QUOTES, 'UTF-8') . "\">\n"
             . "  <button type=\"submit\" data-oneweb-wishlist-btn aria-label=\"Toggle wishlist\" class=\"{$btnCls}\"><i class=\"{$iconCls}\"></i></button>\n"
             . "</form>";
    }

    private static function renderAddToCart(array $attrs, string $childrenHtml, string $customClass, bool $unstyled): string
    {
        $id = (string)($attrs['id'] ?? '');
        $title = (string)($attrs['title'] ?? 'Product');
        $price = is_numeric($attrs['price'] ?? null) ? (string)(float)$attrs['price'] : '0';
        $image = (string)($attrs['image'] ?? '');
        $variant = (string)($attrs['variant'] ?? '');
        $table = (string)($attrs['table'] ?? '');
        $redirect = (string)($attrs['redirect'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
        $isAjax = !isset($attrs['ajax']) || self::isTruthy($attrs['ajax']);
        $showQty = self::isTruthy($attrs['qty'] ?? false);
        $disabled = self::isTruthy($attrs['disabled'] ?? false);
        $label = trim($childrenHtml) !== '' ? $childrenHtml : htmlspecialchars((string)($attrs['label'] ?? 'Add to Cart'), ENT_QUOTES, 'UTF-8');

        $sigExtra = FormHandler::buildSignatureExtra('', '', '', '', '', $price, '', '', '', $isAjax ? '1' : '');
        $sig = FormHandler::generateSignature('cart_add', $table, '', '', $redirect, $sigExtra);

        $defaultBtn = $disabled
            ? 'inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg text-sm font-semibold bg-gray-200 text-gray-500 cursor-not-allowed'
            : 'inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white transition-colors cursor-pointer shadow-sm';
        $btnCls = htmlspecialchars((string)($attrs['btn-class'] ?? ($unstyled ? $customClass : trim("{$defaultBtn} {$customClass}"))), ENT_QUOTES, 'UTF-8');
        $ajaxAttrs = $isAjax ? ' data-oneweb-ajax="1"' : '';
        $targetAttr = !empty($attrs['target']) ? ' data-oneweb-target="' . htmlspecialchars((string)$attrs['target'], ENT_QUOTES, 'UTF-8') . '"' : '';

        $html = "<form method=\"POST\" action=\"\" class=\"flex items-center gap-2\"{$ajaxAttrs}{$targetAttr}>\n";
        $html .= "  <input type=\"hidden\" name=\"_oneweb_action\" value=\"cart_add\">\n";
        if ($table !== '') {
            $html .= "  <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . htmlspecialchars($table, ENT_QUOTES, 'UTF-8') . "\">\n";
        }
        $html .= "  <input type=\"hidden\" name=\"_oneweb_amount\" value=\"" . htmlspecialchars($price, ENT_QUOTES, 'UTF-8') . "\">\n";
        if ($isAjax) {
            $html .= "  <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n";
        }
        $html .= "  <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n";
        $html .= "  <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') . "\">\n";
        $html .= "  <input type=\"hidden\" name=\"id\" value=\"" . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . "\">\n";
        $html .= "  <input type=\"hidden\" name=\"title\" value=\"" . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . "\">\n";
        $html .= "  <input type=\"hidden\" name=\"price\" value=\"" . htmlspecialchars($price, ENT_QUOTES, 'UTF-8') . "\">\n";
        $html .= "  <input type=\"hidden\" name=\"image\" value=\"" . htmlspecialchars($image, ENT_QUOTES, 'UTF-8') . "\">\n";
        if ($variant !== '') {
            $html .= "  <input type=\"hidden\" name=\"variant\" value=\"" . htmlspecialchars($variant, ENT_QUOTES, 'UTF-8') . "\">\n";
        }
        if ($showQty) {
            $html .= ComponentRegistry::render('counter', ['name' => 'qty', 'value' => '1', 'min' => '1'], '');
        }
        $disabledAttr = $disabled ? ' disabled' : '';
        $iconHtml = $disabled ? '' : '<i class="fa-solid fa-cart-plus text-xs"></i> ';
        $html .= "  <button type=\"submit\"{$disabledAttr} class=\"flex-1 {$btnCls}\">{$iconHtml}{$label}</button>\n";
        $html .= "</form>";

        return $html;
    }

    private static function renderCartBadge(array $attrs, string $customClass, bool $unstyled): string
    {
        $href = htmlspecialchars((string)($attrs['href'] ?? '/cart'), ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars((string)($attrs['label'] ?? 'Cart'), ENT_QUOTES, 'UTF-8');
        $summary = Cart::summary();
        $count = (int)$summary['count'];

        $wrapCls = $unstyled
            ? $customClass
            : trim("inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 transition-colors {$customClass}");
        $pillCls = $unstyled
            ? ''
            : 'inline-flex items-center justify-center min-w-[1.25rem] h-5 px-1.5 rounded-full text-xs font-bold bg-blue-600 text-white';

        return "<a href=\"{$href}\" class=\"{$wrapCls}\">"
             . "<i class=\"fa-solid fa-cart-shopping text-sm\"></i>"
             . ($label !== '' ? "<span>{$label}</span>" : '')
             . "<span data-oneweb-cart-badge class=\"{$pillCls}\">{$count}</span>"
             . "</a>";
    }

    private static function renderProduct(array $attrs, string $childrenHtml, string $customClass, bool $unstyled): string
    {
        $id = (string)($attrs['id'] ?? '');
        $title = htmlspecialchars((string)($attrs['title'] ?? 'Product'), ENT_QUOTES, 'UTF-8');
        $image = (string)($attrs['image'] ?? '');
        $badge = isset($attrs['badge']) ? htmlspecialchars((string)$attrs['badge'], ENT_QUOTES, 'UTF-8') : '';
        $href = isset($attrs['href']) ? htmlspecialchars((string)$attrs['href'], ENT_QUOTES, 'UTF-8') : null;
        $currency = (string)($attrs['currency'] ?? '$');
        $stock = isset($attrs['stock']) && is_numeric($attrs['stock']) ? (int)$attrs['stock'] : null;
        $outOfStock = ($stock !== null && $stock <= 0);
        $showWishlist = !isset($attrs['wishlist']) || self::isTruthy($attrs['wishlist']);

        $cardCls = $unstyled
            ? $customClass
            : trim("bg-white rounded-2xl border border-gray-200 overflow-hidden shadow-sm hover:shadow-md transition-shadow flex flex-col justify-between {$customClass}");
        $imgCls = htmlspecialchars((string)($attrs['img-class'] ?? ($unstyled ? '' : 'w-full h-52 object-cover bg-gray-100')), ENT_QUOTES, 'UTF-8');
        $titleCls = htmlspecialchars((string)($attrs['title-class'] ?? ($unstyled ? '' : 'text-base font-bold text-gray-900 leading-snug')), ENT_QUOTES, 'UTF-8');

        $html = "<div class=\"{$cardCls}\">\n";

        if ($image !== '' || $badge !== '' || $showWishlist) {
            $html .= "  <div class=\"relative\">\n";
            if ($image !== '') {
                $escapedImg = htmlspecialchars($image, ENT_QUOTES, 'UTF-8');
                $imgTag = "<img src=\"{$escapedImg}\" alt=\"{$title}\" class=\"{$imgCls}\" loading=\"lazy\">";
                $html .= $href ? "    <a href=\"{$href}\">{$imgTag}</a>\n" : "    {$imgTag}\n";
            }
            if ($badge !== '') {
                $badgeCls = htmlspecialchars((string)($attrs['badge-class'] ?? ($unstyled ? '' : 'absolute top-3 left-3 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-600 text-white shadow-xs')), ENT_QUOTES, 'UTF-8');
                $html .= "    <span class=\"{$badgeCls}\">{$badge}</span>\n";
            }
            if ($showWishlist) {
                $html .= "    <div class=\"absolute top-3 right-3\">" . self::renderWishlist($attrs, '', $unstyled) . "</div>\n";
            }
            $html .= "  </div>\n";
        }

        $html .= "  <div class=\"p-5 flex-1 flex flex-col justify-between space-y-4\">\n";
        $html .= "    <div class=\"space-y-2\">\n";
        $html .= $href
            ? "      <a href=\"{$href}\" class=\"block hover:text-blue-600 transition-colors\"><h3 class=\"{$titleCls}\">{$title}</h3></a>\n"
            : "      <h3 class=\"{$titleCls}\">{$title}</h3>\n";

        if (isset($attrs['rating'])) {
            $html .= "      " . self::renderRating($attrs, '', $unstyled) . "\n";
        }

        $html .= "      " . self::renderPrice($attrs, '', $unstyled) . "\n";

        if (trim($childrenHtml) !== '') {
            $html .= "      <div class=\"text-xs text-gray-600 leading-relaxed\">{$childrenHtml}</div>\n";
        }

        if ($stock !== null) {
            $stockBadge = $outOfStock
                ? "<span class=\"inline-block text-[11px] font-semibold text-red-600\">Out of Stock</span>"
                : "<span class=\"inline-block text-[11px] font-semibold text-emerald-600\">In Stock ({$stock})</span>";
            $html .= "      <div>{$stockBadge}</div>\n";
        }
        $html .= "    </div>\n";

        $addAttrs = $attrs;
        $addAttrs['class'] = '';
        if ($outOfStock) {
            $addAttrs['disabled'] = true;
            $addAttrs['label'] = 'Sold Out';
        }
        $html .= "    <div class=\"pt-2\">\n      " . self::renderAddToCart($addAttrs, '', '', $unstyled) . "\n    </div>\n";
        $html .= "  </div>\n";
        $html .= "</div>";

        return $html;
    }

    private static function renderCart(array $attrs, string $customClass, bool $unstyled): string
    {
        $summary = Cart::summary();
        $currency = htmlspecialchars((string)($attrs['currency'] ?? '$'), ENT_QUOTES, 'UTF-8');
        $checkoutHref = htmlspecialchars((string)($attrs['checkout-href'] ?? '/checkout'), ENT_QUOTES, 'UTF-8');
        $shopHref = htmlspecialchars((string)($attrs['shop-href'] ?? '/shop'), ENT_QUOTES, 'UTF-8');
        $showCoupon = !isset($attrs['coupon']) || self::isTruthy($attrs['coupon']);
        $isAjax = !isset($attrs['ajax']) || self::isTruthy($attrs['ajax']);
        $redirect = (string)($attrs['redirect'] ?? ($_SERVER['REQUEST_URI'] ?? '/cart'));
        $emptyText = htmlspecialchars((string)($attrs['empty-text'] ?? 'Your shopping cart is empty.'), ENT_QUOTES, 'UTF-8');

        $wrapCls = $unstyled ? $customClass : trim("bg-white rounded-2xl border border-gray-200 p-6 shadow-sm space-y-6 {$customClass}");
        $btnCls = htmlspecialchars((string)($attrs['btn-class'] ?? ($unstyled ? '' : 'w-full inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-sm font-semibold bg-blue-600 hover:bg-blue-700 text-white transition-colors shadow-sm')), ENT_QUOTES, 'UTF-8');
        $ajaxAttr = $isAjax ? ' data-oneweb-ajax="1"' : '';

        $html = "<div data-oneweb-cart-container class=\"{$wrapCls}\">\n";

        if ($summary['empty']) {
            $html .= "  <div class=\"text-center py-10 space-y-4\">\n"
                   . "    <div class=\"text-4xl text-gray-300\"><i class=\"fa-solid fa-cart-shopping\"></i></div>\n"
                   . "    <p class=\"text-sm text-gray-500\">{$emptyText}</p>\n"
                   . "    <a href=\"{$shopHref}\" class=\"inline-flex items-center gap-2 px-4 py-2 rounded-lg text-sm font-semibold bg-blue-600 text-white hover:bg-blue-700\">Browse Products</a>\n"
                   . "  </div>\n</div>";
            return $html;
        }

        // Clear cart signature
        $sigExtraAjax = FormHandler::buildSignatureExtra('', '', '', '', '', '', '', '', '', $isAjax ? '1' : '');
        $clearSig = FormHandler::generateSignature('cart_clear', '', '', '', $redirect, $sigExtraAjax);

        $html .= "  <div class=\"flex items-center justify-between border-b border-gray-100 pb-4\">\n"
               . "    <h3 class=\"text-lg font-bold text-gray-900\">Shopping Cart ({$summary['count']} items)</h3>\n"
               . "    <form method=\"POST\" action=\"\"{$ajaxAttr}>\n"
               . "      <input type=\"hidden\" name=\"_oneweb_action\" value=\"cart_clear\">\n"
               . ($isAjax ? "      <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n" : '')
               . "      <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($clearSig, ENT_QUOTES, 'UTF-8') . "\">\n"
               . "      <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') . "\">\n"
               . "      <button type=\"submit\" class=\"text-xs font-semibold text-red-600 hover:underline cursor-pointer\">Clear Cart</button>\n"
               . "    </form>\n"
               . "  </div>\n";

        $html .= "  <div class=\"divide-y divide-gray-100\">\n";
        $updSig = FormHandler::generateSignature('cart_update', '', '', '', $redirect, $sigExtraAjax);
        $remSig = FormHandler::generateSignature('cart_remove', '', '', '', $redirect, $sigExtraAjax);

        foreach ($summary['items'] as $item) {
            $kEsc = htmlspecialchars((string)$item['key'], ENT_QUOTES, 'UTF-8');
            $tEsc = htmlspecialchars((string)$item['title'], ENT_QUOTES, 'UTF-8');
            $vEsc = htmlspecialchars((string)($item['variant'] ?? ''), ENT_QUOTES, 'UTF-8');
            $imgEsc = htmlspecialchars((string)($item['image'] ?? ''), ENT_QUOTES, 'UTF-8');

            $html .= "    <div class=\"py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4\">\n"
                   . "      <div class=\"flex items-center gap-4\">\n";
            if ($imgEsc !== '') {
                $html .= "        <img src=\"{$imgEsc}\" alt=\"{$tEsc}\" class=\"w-16 h-16 rounded-xl object-cover border border-gray-200 bg-gray-50\">\n";
            }
            $html .= "        <div>\n"
                   . "          <div class=\"font-bold text-gray-900 text-sm\">{$tEsc}</div>\n"
                   . ($vEsc !== '' ? "          <div class=\"text-xs text-gray-500\">{$vEsc}</div>\n" : '')
                   . "          <div class=\"text-xs font-mono text-gray-500 mt-0.5\">{$currency}" . number_format((float)$item['price'], 2, '.', ',') . " each</div>\n"
                   . "        </div>\n"
                   . "      </div>\n"
                   . "      <div class=\"flex items-center gap-4 justify-between sm:justify-end\">\n"
                   . "        <div class=\"inline-flex items-center rounded-lg border border-gray-200 overflow-hidden\">\n"
                   . "          <form method=\"POST\" action=\"\" class=\"inline\"{$ajaxAttr}>\n"
                   . "            <input type=\"hidden\" name=\"_oneweb_action\" value=\"cart_update\">\n"
                   . ($isAjax ? "            <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n" : '')
                   . "            <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($updSig, ENT_QUOTES, 'UTF-8') . "\">\n"
                   . "            <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') . "\">\n"
                   . "            <input type=\"hidden\" name=\"key\" value=\"{$kEsc}\">\n"
                   . "            <input type=\"hidden\" name=\"delta\" value=\"-1\">\n"
                   . "            <button type=\"submit\" class=\"w-8 h-8 bg-gray-50 hover:bg-gray-100 text-gray-700 font-bold cursor-pointer\">&minus;</button>\n"
                   . "          </form>\n"
                   . "          <span class=\"px-3 text-sm font-bold font-mono\">{$item['qty']}</span>\n"
                   . "          <form method=\"POST\" action=\"\" class=\"inline\"{$ajaxAttr}>\n"
                   . "            <input type=\"hidden\" name=\"_oneweb_action\" value=\"cart_update\">\n"
                   . ($isAjax ? "            <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n" : '')
                   . "            <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($updSig, ENT_QUOTES, 'UTF-8') . "\">\n"
                   . "            <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') . "\">\n"
                   . "            <input type=\"hidden\" name=\"key\" value=\"{$kEsc}\">\n"
                   . "            <input type=\"hidden\" name=\"delta\" value=\"1\">\n"
                   . "            <button type=\"submit\" class=\"w-8 h-8 bg-gray-50 hover:bg-gray-100 text-gray-700 font-bold cursor-pointer\">+</button>\n"
                   . "          </form>\n"
                   . "        </div>\n"
                   . "        <div class=\"font-mono font-bold text-gray-900 min-w-[5rem] text-right\">{$currency}" . number_format((float)$item['subtotal'], 2, '.', ',') . "</div>\n"
                   . "        <form method=\"POST\" action=\"\" class=\"inline\"{$ajaxAttr}>\n"
                   . "          <input type=\"hidden\" name=\"_oneweb_action\" value=\"cart_remove\">\n"
                   . ($isAjax ? "          <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n" : '')
                   . "          <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($remSig, ENT_QUOTES, 'UTF-8') . "\">\n"
                   . "          <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') . "\">\n"
                   . "          <input type=\"hidden\" name=\"key\" value=\"{$kEsc}\">\n"
                   . "          <button type=\"submit\" aria-label=\"Remove item\" class=\"text-gray-400 hover:text-red-600 p-1 cursor-pointer\"><i class=\"fa-solid fa-trash-can\"></i></button>\n"
                   . "        </form>\n"
                   . "      </div>\n"
                   . "    </div>\n";
        }
        $html .= "  </div>\n";

        if ($showCoupon) {
            $couponTable = (string)($attrs['coupon-table'] ?? 'coupons');
            $cSig = FormHandler::generateSignature('cart_coupon', $couponTable, '', '', $redirect, $sigExtraAjax);
            $html .= "  <form method=\"POST\" action=\"\" class=\"flex gap-2 pt-2\"{$ajaxAttr}>\n"
                   . "    <input type=\"hidden\" name=\"_oneweb_action\" value=\"cart_coupon\">\n"
                   . "    <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . htmlspecialchars($couponTable, ENT_QUOTES, 'UTF-8') . "\">\n"
                   . ($isAjax ? "    <input type=\"hidden\" name=\"_oneweb_ajax\" value=\"1\">\n" : '')
                   . "    <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($cSig, ENT_QUOTES, 'UTF-8') . "\">\n"
                   . "    <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') . "\">\n"
                   . "    <input type=\"text\" name=\"code\" placeholder=\"Coupon code\" class=\"flex-1 px-3.5 py-2 border border-gray-300 rounded-lg text-sm\">\n"
                   . "    <button type=\"submit\" class=\"px-4 py-2 rounded-lg text-sm font-semibold bg-gray-900 text-white hover:bg-gray-800 cursor-pointer\">Apply</button>\n"
                   . "  </form>\n";
        }

        $html .= "  <div class=\"pt-4 border-t border-gray-100 space-y-2 text-sm\">\n"
               . "    <div class=\"flex justify-between text-gray-600\"><span>Subtotal</span><span class=\"font-mono\">{$currency}" . number_format($summary['subtotal'], 2, '.', ',') . "</span></div>\n";
        if ($summary['discount'] > 0) {
            $cCode = htmlspecialchars((string)($summary['coupon']['code'] ?? ''), ENT_QUOTES, 'UTF-8');
            $html .= "    <div class=\"flex justify-between text-emerald-600 font-medium\"><span>Discount ({$cCode})</span><span class=\"font-mono\">-{$currency}" . number_format($summary['discount'], 2, '.', ',') . "</span></div>\n";
        }
        if ($summary['shipping'] > 0) {
            $html .= "    <div class=\"flex justify-between text-gray-600\"><span>Shipping</span><span class=\"font-mono\">{$currency}" . number_format($summary['shipping'], 2, '.', ',') . "</span></div>\n";
        }
        $html .= "    <div class=\"flex justify-between text-base font-extrabold text-gray-900 pt-2 border-t border-gray-100\"><span>Total</span><span class=\"font-mono\">{$currency}" . number_format($summary['total'], 2, '.', ',') . "</span></div>\n"
               . "  </div>\n";

        if ($checkoutHref !== '') {
            $html .= "  <div class=\"pt-2\">\n"
                   . "    <a href=\"{$checkoutHref}\" class=\"{$btnCls}\">Proceed to Checkout <i class=\"fa-solid fa-arrow-right text-xs\"></i></a>\n"
                   . "  </div>\n";
        }

        $html .= "</div>";
        return $html;
    }

    private static function renderCheckout(array $attrs, string $childrenHtml, string $customClass, bool $unstyled, array $context): string
    {
        $summary = Cart::summary();
        $table = (string)($attrs['table'] ?? 'orders');
        $currency = htmlspecialchars((string)($attrs['currency'] ?? '$'), ENT_QUOTES, 'UTF-8');
        $currencyCode = (string)($attrs['currency-code'] ?? 'USD');
        $redirect = (string)($attrs['redirect'] ?? '/orders');
        $mailTo = (string)($attrs['mail'] ?? '');
        $gateways = array_filter(array_map('trim', explode(',', (string)($attrs['gateways'] ?? 'cod,sandbox'))));
        $shipping = is_numeric($attrs['shipping'] ?? null) ? (float)$attrs['shipping'] : null;
        if ($shipping !== null) {
            Cart::setShipping($shipping);
            $summary = Cart::summary();
        }

        $wrapCls = $unstyled ? $customClass : trim("bg-white rounded-2xl border border-gray-200 p-6 sm:p-8 shadow-sm space-y-6 {$customClass}");
        $btnCls = htmlspecialchars((string)($attrs['btn-class'] ?? ($unstyled ? '' : 'w-full inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl text-sm font-bold bg-blue-600 hover:bg-blue-700 text-white transition-colors cursor-pointer shadow-sm')), ENT_QUOTES, 'UTF-8');

        if ($summary['empty']) {
            return "<div class=\"{$wrapCls} text-center py-10 text-sm text-gray-500\">Your cart is empty. Add items before checking out.</div>";
        }

        $user = $context['auth']['user'] ?? ($_SESSION['user'] ?? null);
        $defName = htmlspecialchars((string)($context['old']['customer_name'] ?? (is_array($user) ? ($user['name'] ?? '') : '')), ENT_QUOTES, 'UTF-8');
        $defEmail = htmlspecialchars((string)($context['old']['customer_email'] ?? (is_array($user) ? ($user['email'] ?? '') : '')), ENT_QUOTES, 'UTF-8');
        $defPhone = htmlspecialchars((string)($context['old']['customer_phone'] ?? ''), ENT_QUOTES, 'UTF-8');
        $defAddr = htmlspecialchars((string)($context['old']['shipping_address'] ?? ''), ENT_QUOTES, 'UTF-8');

        $fields = 'customer_name,customer_email,customer_phone,shipping_address,payment_method,notes';
        $validate = 'customer_name|required;customer_email|required|email;customer_phone|required;shipping_address|required';
        $sigExtra = FormHandler::buildSignatureExtra('', '', $mailTo, '', '', '', $currencyCode, $validate, '', '');
        $sig = FormHandler::generateSignature('checkout', $table, '', $fields, $redirect, $sigExtra);

        $html = "<div class=\"{$wrapCls}\">\n"
              . "  <h3 class=\"text-xl font-extrabold text-gray-900\">Checkout</h3>\n"
              . "  <form method=\"POST\" action=\"\" class=\"space-y-4\">\n"
              . "    <input type=\"hidden\" name=\"_oneweb_action\" value=\"checkout\">\n"
              . "    <input type=\"hidden\" name=\"_oneweb_table\" value=\"" . htmlspecialchars($table, ENT_QUOTES, 'UTF-8') . "\">\n"
              . "    <input type=\"hidden\" name=\"_oneweb_fields\" value=\"{$fields}\">\n"
              . "    <input type=\"hidden\" name=\"_oneweb_validate\" value=\"{$validate}\">\n"
              . ($mailTo !== '' ? "    <input type=\"hidden\" name=\"_oneweb_mail_to\" value=\"" . htmlspecialchars($mailTo, ENT_QUOTES, 'UTF-8') . "\">\n" : '')
              . "    <input type=\"hidden\" name=\"_oneweb_currency\" value=\"" . htmlspecialchars($currencyCode, ENT_QUOTES, 'UTF-8') . "\">\n"
              . "    <input type=\"hidden\" name=\"_oneweb_signature\" value=\"" . htmlspecialchars($sig, ENT_QUOTES, 'UTF-8') . "\">\n"
              . "    <input type=\"hidden\" name=\"_oneweb_redirect\" value=\"" . htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8') . "\">\n"
              . "    <div class=\"grid grid-cols-1 sm:grid-cols-2 gap-4\">\n"
              . "      <div><label class=\"block text-sm font-medium text-gray-700 mb-1\">Full Name</label><input type=\"text\" name=\"customer_name\" value=\"{$defName}\" required class=\"w-full px-3.5 py-2.5 border border-gray-300 rounded-lg text-sm\"></div>\n"
              . "      <div><label class=\"block text-sm font-medium text-gray-700 mb-1\">Email</label><input type=\"email\" name=\"customer_email\" value=\"{$defEmail}\" required class=\"w-full px-3.5 py-2.5 border border-gray-300 rounded-lg text-sm\"></div>\n"
              . "    </div>\n"
              . "    <div class=\"grid grid-cols-1 sm:grid-cols-2 gap-4\">\n"
              . "      <div><label class=\"block text-sm font-medium text-gray-700 mb-1\">Phone Number</label><input type=\"text\" name=\"customer_phone\" value=\"{$defPhone}\" required class=\"w-full px-3.5 py-2.5 border border-gray-300 rounded-lg text-sm\"></div>\n"
              . "      <div><label class=\"block text-sm font-medium text-gray-700 mb-1\">Payment Method</label><select name=\"payment_method\" class=\"w-full px-3.5 py-2.5 border border-gray-300 rounded-lg text-sm bg-white\">\n";

        $gwLabels = [
            'cod'        => 'Cash on Delivery (COD)',
            'sandbox'    => 'Instant Online Pay (Sandbox)',
            'stripe'     => 'Credit / Debit Card (Stripe)',
            'sslcommerz' => 'SSLCommerz (Cards / Mobile Banking)',
        ];
        foreach ($gateways as $gw) {
            $gwLow = strtolower($gw);
            $gwLbl = $gwLabels[$gwLow] ?? strtoupper($gwLow);
            $html .= "        <option value=\"" . htmlspecialchars($gwLow, ENT_QUOTES, 'UTF-8') . "\">" . htmlspecialchars($gwLbl, ENT_QUOTES, 'UTF-8') . "</option>\n";
        }

        $html .= "      </select></div>\n"
               . "    </div>\n"
               . "    <div><label class=\"block text-sm font-medium text-gray-700 mb-1\">Shipping Address</label><textarea name=\"shipping_address\" rows=\"2\" required class=\"w-full px-3.5 py-2.5 border border-gray-300 rounded-lg text-sm\">{$defAddr}</textarea></div>\n"
               . $childrenHtml
               . "    <div class=\"p-4 rounded-xl bg-gray-50 border border-gray-200 flex items-center justify-between text-sm\">\n"
               . "      <span class=\"font-medium text-gray-700\">Order Total ({$summary['count']} items)</span>\n"
               . "      <span class=\"text-xl font-extrabold font-mono text-gray-900\">{$currency}" . number_format($summary['total'], 2, '.', ',') . "</span>\n"
               . "    </div>\n"
               . "    <button type=\"submit\" class=\"{$btnCls}\"><i class=\"fa-solid fa-lock text-xs\"></i> Place Order</button>\n"
               . "  </form>\n"
               . "</div>";

        return $html;
    }

    private static function renderOrders(array $attrs, string $customClass, bool $unstyled, array $context): string
    {
        $table = (string)($attrs['table'] ?? 'orders');
        $currency = htmlspecialchars((string)($attrs['currency'] ?? '$'), ENT_QUOTES, 'UTF-8');
        $limit = isset($attrs['limit']) ? (int)$attrs['limit'] : 20;
        $showAll = self::isTruthy($attrs['all'] ?? false);
        $where = $attrs['where'] ?? null;
        $emptyMsg = htmlspecialchars((string)($attrs['empty'] ?? 'No orders placed yet.'), ENT_QUOTES, 'UTF-8');

        $user = $context['auth']['user'] ?? ($_SESSION['user'] ?? null);
        if (!$where && !$showAll && is_array($user) && !empty($user['id'])) {
            $where = 'user_id = ' . (int)$user['id'];
        }

        $orders = Database::query($table, $where, 'id desc', $limit);
        $wrapCls = $unstyled ? $customClass : trim("overflow-x-auto rounded-2xl border border-gray-200 bg-white shadow-sm {$customClass}");

        if (empty($orders)) {
            return "<div class=\"rounded-2xl border border-gray-200 bg-white p-8 text-center text-sm text-gray-500 {$customClass}\">{$emptyMsg}</div>";
        }

        $html = "<div class=\"{$wrapCls}\">\n"
              . "  <table class=\"min-w-full divide-y divide-gray-200 text-sm text-left\">\n"
              . "    <thead class=\"bg-gray-50 text-gray-700 font-semibold uppercase text-xs tracking-wider\">\n"
              . "      <tr>\n"
              . "        <th class=\"px-4 py-3\">Order / Ref</th>\n"
              . "        <th class=\"px-4 py-3\">Customer</th>\n"
              . "        <th class=\"px-4 py-3 text-right\">Items</th>\n"
              . "        <th class=\"px-4 py-3 text-right\">Total</th>\n"
              . "        <th class=\"px-4 py-3\">Payment</th>\n"
              . "        <th class=\"px-4 py-3\">Status</th>\n"
              . "        <th class=\"px-4 py-3 text-right\">Date</th>\n"
              . "      </tr>\n"
              . "    </thead>\n"
              . "    <tbody class=\"divide-y divide-gray-100 text-gray-800\">\n";

        foreach ($orders as $row) {
            $r = (array)$row;
            $ref = htmlspecialchars((string)($r['transaction_id'] ?? ('#' . ($r['id'] ?? ''))), ENT_QUOTES, 'UTF-8');
            $cust = htmlspecialchars((string)($r['customer_name'] ?? $r['customer_email'] ?? 'Guest'), ENT_QUOTES, 'UTF-8');
            $cnt = (int)($r['item_count'] ?? 1);
            $amt = number_format((float)($r['amount'] ?? 0), 2, '.', ',');
            $payStat = strtolower((string)($r['payment_status'] ?? 'pending'));
            $ordStat = strtolower((string)($r['order_status'] ?? 'pending'));
            $dateStr = !empty($r['created_at']) ? date('d M, Y', strtotime((string)$r['created_at'])) : '';

            $payBadge = match ($payStat) {
                'paid'      => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'cod'       => 'bg-blue-50 text-blue-700 border-blue-200',
                'cancelled', 'failed' => 'bg-red-50 text-red-700 border-red-200',
                default     => 'bg-amber-50 text-amber-700 border-amber-200',
            };

            $html .= "      <tr class=\"hover:bg-gray-50/80\">\n"
                   . "        <td class=\"px-4 py-3 font-mono font-semibold text-gray-900\">{$ref}</td>\n"
                   . "        <td class=\"px-4 py-3\">{$cust}</td>\n"
                   . "        <td class=\"px-4 py-3 text-right font-mono\">{$cnt}</td>\n"
                   . "        <td class=\"px-4 py-3 text-right font-mono font-bold text-gray-900\">{$currency}{$amt}</td>\n"
                   . "        <td class=\"px-4 py-3\"><span class=\"px-2 py-0.5 rounded-full text-xs font-semibold border {$payBadge}\">" . htmlspecialchars(strtoupper($payStat)) . "</span></td>\n"
                   . "        <td class=\"px-4 py-3 text-xs font-semibold text-gray-700 uppercase\">" . htmlspecialchars($ordStat) . "</td>\n"
                   . "        <td class=\"px-4 py-3 text-right text-xs text-gray-400\">{$dateStr}</td>\n"
                   . "      </tr>\n";
        }

        $html .= "    </tbody>\n  </table>\n</div>";
        return $html;
    }

    private static function isTruthy(mixed $val): bool
    {
        if (is_bool($val)) return $val;
        $s = strtolower(trim((string)$val));
        return in_array($s, ['1', 'true', 'yes', 'on'], true);
    }
}
