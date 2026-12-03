<?php

namespace OneWeb\Engine;

class Cart {
    private static function ensureSession(): void {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
    }

    public static function add(array $item): array {
        self::ensureSession();
        if (!isset($_SESSION['_oneweb_cart']) || !is_array($_SESSION['_oneweb_cart'])) {
            $_SESSION['_oneweb_cart'] = [];
        }

        $id = trim((string)($item['id'] ?? ''));
        if ($id === '') {
            $id = md5((string)($item['title'] ?? uniqid('item_', true)));
        }
        $variant = trim((string)($item['variant'] ?? ''));
        $qty = max(1, (int)($item['qty'] ?? $item['quantity'] ?? 1));
        $title = trim((string)($item['title'] ?? 'Product'));
        $price = (float)($item['price'] ?? 0);
        $image = trim((string)($item['image'] ?? ''));
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($item['table'] ?? ''));

        // Authoritative DB lookup when product table is provided to prevent client price spoofing
        if ($table !== '' && is_numeric($id)) {
            $dbProduct = Database::query($table, 'id = ' . (int)$id, null, null, null, true);
            if ($dbProduct) {
                $row = (array)$dbProduct;
                $title = (string)($row['title'] ?? $row['name'] ?? $title);
                if (isset($row['price']) && is_numeric($row['price'])) {
                    $price = (float)$row['price'];
                }
                if ($image === '' && !empty($row['image'])) {
                    $image = (string)$row['image'];
                } elseif ($image === '' && !empty($row['photo'])) {
                    $image = (string)$row['photo'];
                }
            }
        }

        $price = max(0.0, $price);
        $cartKey = ($table !== '' ? $table . ':' : 'i:') . $id . ($variant !== '' ? '::' . $variant : '');

        if (isset($_SESSION['_oneweb_cart'][$cartKey])) {
            $_SESSION['_oneweb_cart'][$cartKey]['qty'] += $qty;
            $_SESSION['_oneweb_cart'][$cartKey]['price'] = $price;
        } else {
            $_SESSION['_oneweb_cart'][$cartKey] = [
                'key'     => $cartKey,
                'id'      => $id,
                'table'   => $table,
                'title'   => $title,
                'price'   => $price,
                'qty'     => $qty,
                'image'   => $image,
                'variant' => $variant,
            ];
        }

        return self::summary();
    }

    public static function updateQty(string $key, int $qty): array {
        self::ensureSession();
        if (!isset($_SESSION['_oneweb_cart'][$key])) {
            return self::summary();
        }
        if ($qty <= 0) {
            unset($_SESSION['_oneweb_cart'][$key]);
        } else {
            $_SESSION['_oneweb_cart'][$key]['qty'] = min(999, $qty);
        }
        return self::summary();
    }

    public static function remove(string $key): array {
        self::ensureSession();
        unset($_SESSION['_oneweb_cart'][$key]);
        return self::summary();
    }

    public static function clear(): void {
        self::ensureSession();
        unset($_SESSION['_oneweb_cart'], $_SESSION['_oneweb_cart_coupon'], $_SESSION['_oneweb_cart_shipping']);
    }

    public static function setShipping(float $shipping): void {
        self::ensureSession();
        $_SESSION['_oneweb_cart_shipping'] = max(0.0, $shipping);
    }

    public static function applyCoupon(string $code, string $table = 'coupons'): array {
        self::ensureSession();
        $codeClean = strtoupper(trim($code));
        if ($codeClean === '') {
            return ['ok' => false, 'message' => 'Please enter a coupon code.'];
        }

        $tableClean = preg_replace('/[^a-zA-Z0-9_]/', '', $table) ?: 'coupons';
        $couponRow = null;
        try {
            $pdo = Database::getPdo();
            $stmt = $pdo->prepare("SELECT * FROM `{$tableClean}` WHERE UPPER(`code`) = :c LIMIT 1");
            $stmt->execute([':c' => $codeClean]);
            $couponRow = $stmt->fetch();
        } catch (\Throwable $e) {
            $couponRow = null;
        }

        if (!$couponRow) {
            return ['ok' => false, 'message' => "Coupon '{$codeClean}' is invalid or expired."];
        }

        if (isset($couponRow['active']) && !$couponRow['active']) {
            return ['ok' => false, 'message' => "Coupon '{$codeClean}' is inactive."];
        }

        $summary = self::summary();
        $minAmount = (float)($couponRow['min_amount'] ?? 0);
        if ($minAmount > 0 && $summary['subtotal'] < $minAmount) {
            return ['ok' => false, 'message' => "Minimum order of " . number_format($minAmount, 2) . " required for this coupon."];
        }

        $_SESSION['_oneweb_cart_coupon'] = [
            'code'  => $codeClean,
            'type'  => strtolower((string)($couponRow['type'] ?? 'fixed')),
            'value' => (float)($couponRow['value'] ?? 0),
        ];

        return ['ok' => true, 'message' => "Coupon '{$codeClean}' applied!", 'summary' => self::summary()];
    }

    public static function removeCoupon(): void {
        self::ensureSession();
        unset($_SESSION['_oneweb_cart_coupon']);
    }

    public static function summary(): array {
        self::ensureSession();
        $rawItems = $_SESSION['_oneweb_cart'] ?? [];
        $items = [];
        $count = 0;
        $subtotal = 0.0;

        foreach ($rawItems as $key => $item) {
            $qty = max(1, (int)($item['qty'] ?? 1));
            $price = max(0.0, (float)($item['price'] ?? 0));
            $lineTotal = round($qty * $price, 2);
            $item['key'] = (string)$key;
            $item['qty'] = $qty;
            $item['price'] = $price;
            $item['subtotal'] = $lineTotal;
            $items[] = $item;
            $count += $qty;
            $subtotal += $lineTotal;
        }

        $subtotal = round($subtotal, 2);
        $coupon = $_SESSION['_oneweb_cart_coupon'] ?? null;
        $discount = 0.0;

        if (is_array($coupon) && $subtotal > 0) {
            if (($coupon['type'] ?? 'fixed') === 'percent') {
                $discount = round($subtotal * min(100.0, max(0.0, (float)$coupon['value'])) / 100.0, 2);
            } else {
                $discount = round(min($subtotal, max(0.0, (float)($coupon['value'] ?? 0))), 2);
            }
        }

        $shipping = $subtotal > 0 ? (float)($_SESSION['_oneweb_cart_shipping'] ?? 0.0) : 0.0;
        $total = round(max(0.0, $subtotal - $discount + $shipping), 2);

        return [
            'items'        => $items,
            'count'        => $count,
            'unique_count' => count($items),
            'subtotal'     => $subtotal,
            'discount'     => $discount,
            'shipping'     => $shipping,
            'total'        => $total,
            'coupon'       => $coupon,
            'empty'        => empty($items),
        ];
    }

    public static function toggleWishlist(array $item): array {
        self::ensureSession();
        if (!isset($_SESSION['_oneweb_wishlist']) || !is_array($_SESSION['_oneweb_wishlist'])) {
            $_SESSION['_oneweb_wishlist'] = [];
        }

        $id = trim((string)($item['id'] ?? ''));
        if ($id === '') {
            $id = md5((string)($item['title'] ?? 'wish'));
        }

        if (isset($_SESSION['_oneweb_wishlist'][$id])) {
            unset($_SESSION['_oneweb_wishlist'][$id]);
            $added = false;
        } else {
            $_SESSION['_oneweb_wishlist'][$id] = [
                'id'    => $id,
                'title' => (string)($item['title'] ?? 'Product'),
                'price' => (float)($item['price'] ?? 0),
                'image' => (string)($item['image'] ?? ''),
            ];
            $added = true;
        }

        $summary = self::wishlistSummary();
        $summary['added'] = $added;
        return $summary;
    }

    public static function wishlistSummary(): array {
        self::ensureSession();
        $items = $_SESSION['_oneweb_wishlist'] ?? [];
        return [
            'items' => array_values($items),
            'ids'   => array_keys($items),
            'count' => count($items),
        ];
    }

    public static function inWishlist(string|int $id): bool {
        self::ensureSession();
        return isset($_SESSION['_oneweb_wishlist'][(string)$id]);
    }
}
