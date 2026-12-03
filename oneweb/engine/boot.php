<?php
/**
 * OneWeb Core Bootloader Engine
 */

spl_autoload_register(function ($class) {
    $prefix = 'OneWeb\\Engine\\';
    $baseDir = __DIR__ . '/';

    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require $file;
    }
});

use OneWeb\Engine\OneWeb;
use OneWeb\Engine\Database;

$rootDir = OneWeb::getRootDir();

// Auto-create VS Code settings for HTML association
$vscodeDir = $rootDir . '/.vscode';
if (!is_dir($vscodeDir)) {
    @mkdir($vscodeDir, 0777, true);
}
$vscodeSettingsFile = $vscodeDir . '/settings.json';
if (!file_exists($vscodeSettingsFile)) {
    $vscodeSettings = [
        "files.associations" => [
            "*.one" => "html"
        ]
    ];
    @file_put_contents($vscodeSettingsFile, json_encode($vscodeSettings, JSON_PRETTY_PRINT));
}

// Auto-create public directory and default index.one template
$publicDir = $rootDir . '/public';
if (!is_dir($publicDir)) {
    @mkdir($publicDir, 0777, true);
}
$indexOne = $publicDir . '/index.one';
if (!file_exists($indexOne)) {
    $defaultIndexContent = <<<'EOT'
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to OneWeb</title>
    <style>
        .ow-canvas {
            background-color: #fcfcfd;
            background-image:
                radial-gradient(680px circle at 12% 54%, rgba(59, 130, 246, 0.22), rgba(99, 102, 241, 0.09) 38%, transparent 65%),
                radial-gradient(560px circle at 88% 22%, rgba(56, 189, 248, 0.15), transparent 58%),
                radial-gradient(500px circle at 78% 78%, rgba(129, 140, 248, 0.12), transparent 60%);
        }
        .ow-pipeline-track {
            position: relative;
        }
        .ow-pipeline-line {
            flex: 1;
            height: 1px;
            border-top: 1.5px dashed #93c5fd;
            position: relative;
            margin: 0 8px;
        }
        .ow-pipeline-line::after {
            content: '';
            position: absolute;
            top: -3.5px;
            left: 50%;
            transform: translateX(-50%);
            width: 6px;
            height: 6px;
            border-radius: 9999px;
            background: #2563eb;
        }
    </style>
</head>
<body class="ow-canvas min-h-screen text-neutral-900 antialiased selection:bg-blue-100 selection:text-blue-700">
    <header class="w-full max-w-6xl mx-auto px-6 py-6 flex items-center justify-between">
        <a href="/" class="inline-flex items-center gap-2.5 group">
            <span class="w-8 h-8 rounded-xl bg-blue-50 border border-blue-200/80 text-blue-600 flex items-center justify-center shadow-2xs group-hover:scale-105 transition-transform">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <path d="M12 2L20.5 7v10L12 22l-8.5-5V7L12 2z" />
                    <circle cx="12" cy="12" r="2.8" fill="currentColor" />
                </svg>
            </span>
            <span class="font-extrabold text-base tracking-tight text-neutral-900">
                One<span class="text-blue-600">Web</span>
            </span>
        </a>

        <nav class="hidden sm:flex items-center gap-8 text-xs font-medium text-neutral-500">
            <a href="#pipeline" class="hover:text-neutral-900 transition-colors">How It Works</a>
            <a href="#routing" class="hover:text-neutral-900 transition-colors">Auto Routing</a>
        </nav>

        <a href="#pipeline" class="inline-flex items-center gap-1.5 px-5 py-2 rounded-full bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold shadow-md shadow-blue-600/20 transition-all">
            Start Building
            <span aria-hidden="true">&rsaquo;</span>
        </a>
    </header>

    <main class="max-w-5xl mx-auto px-6 pt-10 pb-20 text-center">
        <div class="mb-7">
            <span class="inline-flex items-center gap-2.5 px-5 py-2 rounded-full bg-blue-50/90 border border-blue-200/80 text-blue-700 text-sm sm:text-base font-bold shadow-xs">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                <span>Ready</span>
                <span class="text-xs font-medium text-blue-600/80 border-l border-blue-200 pl-2.5">v2.0 &mdash; Engine Active</span>
            </span>
        </div>

        <h1 class="text-5xl sm:text-7xl font-extrabold tracking-tight text-neutral-950 leading-[1.03] mb-6">
            Welcome to<br>
            <span class="text-blue-600">OneWeb.</span>
        </h1>

        <p class="text-neutral-500 text-sm sm:text-base max-w-md mx-auto leading-relaxed mb-9">
            Your HTML-first dynamic web template engine is ready to go. Edit
            <code class="font-mono text-neutral-800 font-semibold">public/index.one</code>
            and start building at full speed.
        </p>

        <div class="flex flex-wrap items-center justify-center gap-3.5 mb-14">
            <a href="#pipeline" class="inline-flex items-center gap-2 px-7 py-3 rounded-full bg-blue-600 hover:bg-blue-700 text-white text-xs sm:text-sm font-semibold shadow-lg shadow-blue-600/25 transition-all">
                Start Building
                <span aria-hidden="true">&rarr;</span>
            </a>
            <a href="#routing" class="inline-flex items-center gap-2 px-7 py-3 rounded-full bg-white hover:bg-neutral-50 text-neutral-800 border border-neutral-200/90 text-xs sm:text-sm font-semibold shadow-sm transition-all">
                See How It Works
            </a>
        </div>

        <section id="pipeline" class="max-w-3xl mx-auto mb-3">
            <div class="bg-white/95 backdrop-blur rounded-2xl border border-neutral-200/80 shadow-[0_20px_50px_-15px_rgba(15,23,42,0.08)] px-5 sm:px-8 py-6">
                <div class="ow-pipeline-track flex flex-wrap sm:flex-nowrap items-center justify-between gap-4 sm:gap-0">
                    <div class="flex flex-col items-center gap-2 shrink-0 min-w-[70px]">
                        <span class="w-10 h-10 rounded-full bg-blue-50/90 border border-blue-200/80 text-blue-600 flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-bolt"></i>
                        </span>
                        <span class="text-[11px] font-medium text-neutral-500">public/*.one</span>
                    </div>

                    <div class="hidden sm:block ow-pipeline-line"></div>

                    <div class="flex flex-col items-center gap-2 shrink-0 min-w-[70px]">
                        <span class="w-10 h-10 rounded-full bg-blue-50/90 border border-blue-200/80 text-blue-600 flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-microchip"></i>
                        </span>
                        <span class="text-[11px] font-medium text-neutral-500">AST Compile</span>
                    </div>

                    <div class="hidden sm:block ow-pipeline-line"></div>

                    <div class="flex flex-col items-center gap-2 shrink-0 min-w-[70px]">
                        <span class="w-10 h-10 rounded-full bg-blue-50/90 border border-blue-200/80 text-blue-600 flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-database"></i>
                        </span>
                        <span class="text-[11px] font-medium text-neutral-500">Auto-Schema</span>
                    </div>

                    <div class="hidden sm:block ow-pipeline-line"></div>

                    <div class="flex flex-col items-center gap-2 shrink-0 min-w-[70px]">
                        <span class="w-10 h-10 rounded-full bg-blue-50/90 border border-blue-200/80 text-blue-600 flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-shield-halved"></i>
                        </span>
                        <span class="text-[11px] font-medium text-neutral-500">HMAC Guard</span>
                    </div>

                    <div class="hidden sm:block ow-pipeline-line"></div>

                    <div class="flex flex-col items-center gap-2 shrink-0 min-w-[70px]">
                        <span class="w-10 h-10 rounded-full bg-blue-50/90 border border-blue-200/80 text-blue-600 flex items-center justify-center text-xs shadow-2xs">
                            <i class="fa-solid fa-arrow-trend-up"></i>
                        </span>
                        <span class="text-[11px] font-medium text-neutral-500">HTML Ready</span>
                    </div>
                </div>
            </div>
        </section>

        <p class="text-[10px] font-semibold tracking-[0.18em] text-neutral-400 uppercase mb-8">
            OneWeb Architecture &middot; End-to-End Request Pipeline
        </p>

        <div id="routing" class="flex flex-wrap items-center justify-center gap-3">
            <span class="px-5 py-2.5 rounded-full bg-white border border-neutral-200/80 text-xs font-semibold text-neutral-800 shadow-[0_8px_24px_-8px_rgba(15,23,42,0.08)]">
                public/index.one &rarr; /
            </span>
            <span class="px-5 py-2.5 rounded-full bg-white border border-neutral-200/80 text-xs font-semibold text-neutral-800 shadow-[0_8px_24px_-8px_rgba(15,23,42,0.08)]">
                public/about.one &rarr; /about
            </span>
            <span class="px-5 py-2.5 rounded-full bg-white border border-neutral-200/80 text-xs font-semibold text-neutral-800 shadow-[0_8px_24px_-8px_rgba(15,23,42,0.08)]">
                Zero Boilerplate
            </span>
            <span class="px-5 py-2.5 rounded-full bg-white border border-neutral-200/80 text-xs font-semibold text-neutral-800 shadow-[0_8px_24px_-8px_rgba(15,23,42,0.08)]">
                1-Line Components
            </span>
        </div>
    </main>
</body>
</html>
EOT;
    @file_put_contents($indexOne, $defaultIndexContent);
}

$requestUri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = ltrim($requestUri, '/');

// Security Shield BEFORE handling forms: Block direct HTTP access to internal partials, configs, databases, or engine files
if (
    !defined('ONEWEB_NO_AUTO_RENDER') && (
        strpos($path, '..') !== false ||
        preg_match('/^(includes\/|layouts\/|components\/|oneweb\/|vendor\/|\.env|\.git|config\.one|composer\.(json|lock)|db\.json)/i', $path) ||
        preg_match('/\.(sqlite|db|env|log)$/i', $path)
    )
) {
    http_response_code(404);
    echo "<div style='font-family:sans-serif; background:#ffffff; color:#dc2626; padding:4rem; text-align:center;'>
        <h2 style='font-size:2rem; font-weight:bold;'>404 Not Found</h2>
        <p style='color:#64748b; margin-top:1rem;'>Direct access to internal templates, configs, or engine files is prohibited.</p>
    </div>";
    exit;
}

$dbConfig = Database::loadConfigFromOneFile();

OneWeb::boot([
    'db' => $dbConfig,
    'views_dir' => $rootDir . '/public',
    'debug' => $dbConfig['debug'] ?? true,
    'timezone' => $dbConfig['timezone'] ?? 'UTC',
    'handle_forms' => !defined('ONEWEB_NO_AUTO_RENDER'),
]);

if (defined('ONEWEB_NO_AUTO_RENDER')) {
    return;
}

// Built-in OneWeb Sandbox Payment Checkout & Callback Routes
if ($path === '_oneweb/pay') {
    $q = $_GET;
    $validSig = !empty($q['table']) && !empty($q['id']) && !empty($q['tx']) && !empty($q['sig'])
        && hash_equals(\OneWeb\Engine\Payment::signCallback((string) $q['table'], (string) $q['id'], (string) $q['tx'], (string) ($q['redirect'] ?? '/')), (string) $q['sig']);
    if (!$validSig) {
        http_response_code(403);
        echo "Invalid payment session signature.";
        exit;
    }
    $cbQuery = http_build_query([
        'table' => $q['table'],
        'id' => $q['id'],
        'tx' => $q['tx'],
        'redirect' => $q['redirect'] ?? '/',
        'sig' => $q['sig'],
    ]);
    $amt = htmlspecialchars((string) ($q['amount'] ?? '0.00'));
    $cur = htmlspecialchars((string) ($q['currency'] ?? 'USD'));
    $tx = htmlspecialchars((string) $q['tx']);
    echo "<!DOCTYPE html><html lang='en'><head><meta charset='UTF-8'><title>OneWeb Sandbox Checkout</title>"
        . "<script src='https://cdn.tailwindcss.com'></script></head>"
        . "<body class='bg-gray-50 min-h-screen flex items-center justify-center p-4 font-sans'>"
        . "<div class='max-w-md w-full bg-white rounded-2xl border border-gray-200 p-8 shadow-sm text-center space-y-5'>"
        . "<span class='inline-block px-3 py-1 rounded-full bg-blue-50 text-blue-700 text-xs font-semibold border border-blue-200'>OneWeb Sandbox Gateway</span>"
        . "<h1 class='text-2xl font-extrabold text-gray-900'>Complete Payment</h1>"
        . "<div class='p-4 rounded-xl bg-gray-50 border border-gray-200 space-y-1'>"
        . "<div class='text-xs text-gray-500'>Transaction ID: <span class='font-mono font-semibold text-gray-800'>{$tx}</span></div>"
        . "<div class='text-3xl font-extrabold text-emerald-600 font-mono'>{$cur} {$amt}</div>"
        . "</div>"
        . "<div class='flex gap-3 pt-2'>"
        . "<a href='/_oneweb/pay/callback?{$cbQuery}&status=paid' class='flex-1 py-2.5 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-sm'>Simulate Pay Now</a>"
        . "<a href='/_oneweb/pay/callback?{$cbQuery}&status=cancelled' class='py-2.5 px-4 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-100 font-medium text-sm'>Cancel</a>"
        . "</div></div></body></html>";
    exit;
}

if ($path === '_oneweb/pay/callback') {
    $res = \OneWeb\Engine\Payment::verifyAndCompleteCallback($_GET);
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @session_start();
    }
    if (!empty($res['ok']) && $res['status'] === 'paid') {
        $_SESSION['_oneweb_flash_success'] = 'Payment completed! Ref: ' . ($res['tx'] ?? '');
    } else {
        $_SESSION['_oneweb_flash_error'] = 'Payment was cancelled or could not be verified.';
    }
    $target = (string) ($res['redirect'] ?? '/');
    if ($target === '' || !str_starts_with($target, '/'))
        $target = '/';
    header("Location: " . $target);
    exit;
}

// 1. Serve static assets (CSS, JS, images, fonts, uploads) from public/ directly
$publicAsset = $rootDir . '/public/' . $path;
if (!empty($path) && file_exists($publicAsset) && !is_dir($publicAsset) && !preg_match('/\.one$/i', $path)) {
    $ext = strtolower(pathinfo($publicAsset, PATHINFO_EXTENSION));
    $mimeTypes = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'pdf' => 'application/pdf',
        'txt' => 'text/plain; charset=utf-8',
        'csv' => 'text/csv; charset=utf-8',
        'zip' => 'application/zip',
    ];

    if (isset($mimeTypes[$ext])) {
        header('Content-Type: ' . $mimeTypes[$ext]);
    }
    readfile($publicAsset);
    exit;
}

// 2. Resolve static, nested, or dynamic [param] .one route
$route = OneWeb::resolveRoute($rootDir, $requestUri);

if (!$route['found']) {
    http_response_code(404);
    if (!empty($route['view'])) {
        echo OneWeb::render($route['view'], ['params' => $route['params']]);
        exit;
    }
    echo "<div style='font-family:sans-serif; background:#ffffff; color:#0f172a; padding:4rem 1.5rem; text-align:center; max-width:560px; margin:0 auto;'>
        <div style='display:inline-block; padding:0.25rem 0.75rem; border-radius:9999px; background:#fef2f2; color:#dc2626; font-size:0.75rem; font-weight:700; border:1px solid #fecaca;'>404 NOT FOUND</div>
        <h1 style='font-size:2rem; font-weight:800; margin:1rem 0 0.5rem;'>Page Not Found</h1>
        <p style='color:#64748b; font-size:0.95rem; line-height:1.6;'>No <code>.one</code> template matched <code>" . htmlspecialchars('/' . $path) . "</code>. Create <code>public/" . htmlspecialchars($path ?: 'index') . ".one</code> to build this route.</p>
        <a href='/' style='display:inline-block; margin-top:1.5rem; padding:0.6rem 1.25rem; background:#2563eb; color:#fff; border-radius:0.5rem; text-decoration:none; font-size:0.875rem; font-weight:600;'>Return Home</a>
    </div>";
    exit;
}

$output = OneWeb::render($route['view'], ['params' => $route['params']]);
echo $output;
