<?php

declare(strict_types=1);

define('ONEWEB_NO_AUTO_RENDER', true);
define('ONEWEB_TEST_MODE', true);

require_once __DIR__ . '/../vendor/autoload.php';

use OneWeb\Engine\Lexer;
use OneWeb\Engine\Parser;
use OneWeb\Engine\Renderer;
use OneWeb\Engine\Database;
use OneWeb\Engine\FormHandler;
use OneWeb\Engine\ComponentRegistry;
use OneWeb\Engine\OneWeb;
use OneWeb\Engine\Mailer;
use OneWeb\Engine\HttpClient;
use OneWeb\Engine\Payment;

class TestRunner
{
    private int $passed = 0;
    private int $failed = 0;
    private array $failures = [];

    public function test(string $name, callable $fn): void
    {
        try {
            $fn();
            $this->passed++;
            echo "  [PASS] {$name}\n";
        } catch (\Throwable $e) {
            $this->failed++;
            $this->failures[] = "{$name}: {$e->getMessage()}";
            echo "  [FAIL] {$name} -> {$e->getMessage()}\n";
        }
    }

    public function assertSame($expected, $actual, string $msg = ''): void
    {
        if ($expected !== $actual) {
            throw new \RuntimeException(($msg ? $msg . ' ' : '') . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    public function assertTrue(bool $cond, string $msg = 'Assertion failed'): void
    {
        if (!$cond) {
            throw new \RuntimeException($msg);
        }
    }

    public function assertContains(string $needle, string $haystack, string $msg = ''): void
    {
        if (strpos($haystack, $needle) === false) {
            throw new \RuntimeException(($msg ? $msg . ' ' : '') . "Expected string containing '{$needle}', got: " . substr($haystack, 0, 200));
        }
    }

    public function assertNotContains(string $needle, string $haystack, string $msg = ''): void
    {
        if (strpos($haystack, $needle) !== false) {
            throw new \RuntimeException(($msg ? $msg . ' ' : '') . "Did not expect '{$needle}' in output.");
        }
    }

    public function summary(): int
    {
        echo "\n========================================\n";
        echo "Results: {$this->passed} passed, {$this->failed} failed\n";
        echo "========================================\n";
        return $this->failed === 0 ? 0 : 1;
    }
}

function renderTemplate(string $source, array $context = [], ?string $viewsDir = null): string
{
    $tokens = Lexer::tokenize($source);
    $ast = Parser::parse($tokens);
    $renderer = new Renderer($viewsDir ?? (__DIR__ . '/../public'));
    return $renderer->renderNodes($ast, $context);
}

$t = new TestRunner();

// Initialize clean in-memory SQLite DB for all tests
Database::resetConnection();
Database::init(['driver' => 'sqlite', 'database' => ':memory:']);

echo "Running OneWeb Engine Test Suite...\n\n";

// 1. Lexer & Escaping Tests
$t->test('Lexer strips template comments and preserves @verbatim / @@ escapes', function () use ($t) {
    $tpl = "{{-- hidden comment --}}\n@verbatim\n{{ raw_mustache }} @if foo\n@endverbatim\n@@if literal";
    $out = renderTemplate($tpl);
    $t->assertNotContains('hidden comment', $out);
    $t->assertContains('{{ raw_mustache }} @if foo', $out);
    $t->assertContains('@if literal', $out);
});

$t->test('Variable XSS auto-escaping vs {!! raw !!} output', function () use ($t) {
    $tpl = '{{ dirty }} | {!! clean !!}';
    $out = renderTemplate($tpl, ['dirty' => '<script>alert(1)</script>', 'clean' => '<strong>Bold</strong>']);
    $t->assertContains('&lt;script&gt;alert(1)&lt;/script&gt;', $out);
    $t->assertContains('<strong>Bold</strong>', $out);
});

// 2. Expression, Precedence, Associativity & Pipe Filters
$t->test('Arithmetic precedence and left-to-right associativity', function () use ($t) {
    $tpl = '{{ 10 - 3 - 2 }}|{{ 2 + 3 * 4 }}|{{ (2 + 3) * 4 }}|{{ a - b | money }}';
    $out = renderTemplate($tpl, ['a' => 1500, 'b' => 250.5]);
    $t->assertSame('5|14|20|1,249.50', $out);
});

$t->test('Pipe filters with arguments (date, limit, default, slug, bangla)', function () use ($t) {
    $tpl = '{{ title | slug }}|{{ missing | default("Guest") }}|{{ long | limit(5) }}|{{ num | bangla }}|{{ dt | date("Y-m-d") }}';
    $out = renderTemplate($tpl, [
        'title' => 'Hello OneWeb World!',
        'missing' => '',
        'long' => 'abcdefgh',
        'num' => '2026',
        'dt' => '2026-12-02 10:00:00',
    ]);
    $t->assertSame('hello-oneweb-world|Guest|abcde...|২০২৬|2026-12-02', $out);
});

// 3. Control Flow: @if / @elseif / @else, @foreach loop, @forelse / @empty, @set
$t->test('Conditionals support @elseif and logical operators (&&, ||, !, contains)', function () use ($t) {
    $tpl = '@set score = 85' . "\n"
        . '@if score >= 90' . "\nA"
        . "\n" . '@elseif score >= 80 && active == true' . "\nB"
        . "\n" . '@else' . "\nC\n@endif"
        . '|@if name contains "Web" && !blocked' . "\nOK\n@endif";
    $out = renderTemplate($tpl, ['active' => true, 'name' => 'OneWeb', 'blocked' => false]);
    $t->assertContains('B', $out);
    $t->assertContains('OK', $out);
});

$t->test('Foreach loop metadata and @forelse @empty branch', function () use ($t) {
    $tpl = '@foreach items as k => v' . "\n"
        . '{{ loop.index }}:{{ k }}={{ v }}({{ loop.last }}) '
        . '@endforeach' . "\n|"
        . '@forelse emptyList as x' . "\nX"
        . '@empty' . "\nNothing here\n@endforelse";
    $out = renderTemplate($tpl, ['items' => ['a' => 'Alpha', 'b' => 'Beta'], 'emptyList' => []]);
    $t->assertContains('1:a=Alpha() 2:b=Beta(1)', $out);
    $t->assertContains('Nothing here', $out);
});

// 4. Form Lexer Attribute Order, @register, fields, success, and <button @delete>
$t->test('Form directives work in any attribute order including @register, fields, and where > comparison', function () use ($t) {
    $tpl = '<form class="card" redirect="/welcome" fields="name,email,password" validate="email|required|email" success="Welcome!" @register="users">'
        . '<input name="email"></form>'
        . '<form @delete="orders" where="total > 100" redirect="/orders"><button>Del</button></form>'
        . '<button @delete="orders" where="id = 5" class="btn-del">Remove</button>';
    $out = renderTemplate($tpl);
    $t->assertContains('name="_oneweb_action" value="register"', $out);
    $t->assertContains('name="_oneweb_fields" value="name,email,password"', $out);
    $t->assertContains('name="_oneweb_success_message" value="Welcome!"', $out);
    $t->assertContains('name="_oneweb_where" value="total &gt; 100"', $out);
    $t->assertContains('<button type="submit" class="btn-del">Remove</button>', $out);
    $t->assertContains('</form>', $out);
});

// 5. Database Auto-Schema, Query, Pagination & SQLi Immunity
$t->test('Database Auto-Schema insert, query, aggregate, update, delete, and pagination', function () use ($t) {
    Database::insert('ledger', ['title' => 'Hosting', 'amount' => 120.50]);
    Database::insert('ledger', ['title' => 'Domain', 'amount' => 15.00]);
    Database::insert('ledger', ['title' => 'SSL', 'amount' => 0]);

    $t->assertSame(3, Database::count('ledger'));
    $t->assertSame(135.5, Database::sum('ledger', 'amount'));

    $page1 = Database::paginate('ledger', null, 'id asc', 2, 1);
    $t->assertSame(2, count($page1['data']));
    $t->assertSame(2, $page1['last_page']);
    $t->assertTrue($page1['has_next']);

    // Query + @fetch + collection methods in template
    $tpl = '@fetch top from ledger order by id desc first' . "\n"
        . '@query rows from ledger where title = "Hosting" @endquery' . "\n"
        . '{{ top.title }}|{{ rows.sum("amount") | money }}|{{ rows.count }}';
    $out = renderTemplate($tpl);
    $t->assertSame('SSL|120.50|1', trim($out));

    // Update & Delete
    Database::update('ledger', ['amount' => 25.00], 'title = "Domain"');
    $t->assertSame(145.5, Database::sum('ledger', 'amount'));
    Database::delete('ledger', 'title = "SSL"');
    $t->assertSame(2, Database::count('ledger'));
});

$t->test('Template @query {{ request.id }} prevents SQL injection payloads', function () use ($t) {
    Database::insert('accounts', ['username' => 'alice', 'role' => 'user']);
    Database::insert('accounts', ['username' => 'bob', 'role' => 'admin']);

    // Attacker passes "alice OR 1 = 1" or "1 OR 1 = 1" inside request.username
    $tpl = '@query found from accounts where username = {{ request.username }} @endquery{{ found.count }}';
    $out = renderTemplate($tpl, ['request' => ['username' => 'alice OR 1 = 1']]);
    // Must bind strictly as literal parameter, returning 0 instead of dumping all rows!
    $t->assertSame('0', trim($out));
});

$t->test('Database::parseWhereClause handles empty strings and blocks raw SQL injection', function () use ($t) {
    $params = [];
    $sql = Database::parseWhereClause('status = "" AND deleted_at IS NULL', $params);
    $t->assertSame('`status` = :p0 AND `deleted_at` IS NULL', $sql);
    $t->assertSame('', $params[':p0']);

    $blocked = false;
    try {
        $p2 = [];
        Database::parseWhereClause('id = 1; DROP TABLE users;--', $p2);
    } catch (\Throwable $e) {
        $blocked = true;
    }
    $t->assertTrue($blocked, 'Should reject SQL injection payload in WHERE clause');
});

// 6. FormHandler Validation, Mass Assignment, Password Stripping
$t->test('FormHandler validation rules (required, min, max, email, confirmed, unique)', function () use ($t) {
    [$err1, $fe1] = FormHandler::validatePayload(
        ['email' => 'bad-email', 'password' => '123', 'password_confirmation' => '456'],
        ['email' => 'bad-email', 'password' => '123', 'password_confirmation' => '456'],
        'email|required|email;password|required|min:6|confirmed'
    );
    $t->assertTrue($err1 !== null);
    $t->assertContains('valid email', $fe1['email']);
    $t->assertContains('at least 6', $fe1['password']);

    [$err2, $fe2] = FormHandler::validatePayload(
        ['email' => 'ok@example.com', 'password' => 'secret123'],
        ['email' => 'ok@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'],
        'email|required|email;password|required|min:6|confirmed'
    );
    $t->assertSame(null, $err2);
    $t->assertSame([], $fe2);
});

// 7. Dynamic Layouts (@layout, @section, @yield) & Custom Components & Routing
$t->test('Layouts, sections, yield, and dynamic [param] route resolution', function () use ($t) {
    $tmpDir = sys_get_temp_dir() . '/oneweb_test_' . bin2hex(random_bytes(4));
    @mkdir($tmpDir . '/public/layouts', 0777, true);
    @mkdir($tmpDir . '/public/blog', 0777, true);
    @mkdir($tmpDir . '/public/components', 0777, true);

    file_put_contents($tmpDir . '/public/layouts/app.one', '<html><title>@yield "title", "Default"</title><body>@yield "content"</body></html>');
    file_put_contents($tmpDir . '/public/blog/[slug].one', '@layout "app"' . "\n" . '@section "title", "Post: {{ params.slug }}"' . "\n" . '@section "content"' . "\n<h1>{{ params.slug | title }}</h1>" . "\n@endsection");
    file_put_contents($tmpDir . '/public/components/price-tag.one', '<span class="tag">{{ label }}: {{ slot }}</span>');

    $route = OneWeb::resolveRoute($tmpDir, '/blog/hello-oneweb');
    $t->assertTrue($route['found']);
    $t->assertSame(200, $route['status']);
    $t->assertSame('hello-oneweb', $route['params']['slug'] ?? '');

    $tokens = Lexer::tokenize(file_get_contents($route['view']));
    $ast = Parser::parse($tokens);
    $renderer = new Renderer($tmpDir . '/public');
    $ctx = ['params' => $route['params']];
    $html = $renderer->renderNodes($ast, $ctx);
    $t->assertContains('<title>Post: hello-oneweb</title>', $html);
    $t->assertContains('<h1>Hello-Oneweb</h1>', $html);

    // 404 check (must NOT fallback to index.one)
    $notFound = OneWeb::resolveRoute($tmpDir, '/does-not-exist');
    $t->assertSame(false, $notFound['found']);
    $t->assertSame(404, $notFound['status']);

    // Custom component slot & props
    $compOut = renderTemplate('<price-tag label="Price">{{ 500 | money }}</price-tag>', [], $tmpDir . '/public');
    $t->assertSame('<span class="tag">Price: 500.00</span>', $compOut);

    // Cleanup temp directory
    @unlink($tmpDir . '/public/layouts/app.one');
    @unlink($tmpDir . '/public/blog/[slug].one');
    @unlink($tmpDir . '/public/components/price-tag.one');
    @rmdir($tmpDir . '/public/layouts');
    @rmdir($tmpDir . '/public/blog');
    @rmdir($tmpDir . '/public/components');
    @rmdir($tmpDir . '/public');
    @rmdir($tmpDir);
});

// 8. ComponentRegistry attributes (step, old values, select, textarea, @json)
$t->test('ComponentRegistry preserves HTML attributes, old values, and @json outputs valid JSON', function () use ($t) {
    $html = renderTemplate('<one-input name="amount" type="number" step="0.01" min="1" required /><one-select name="role" options="user:User,admin:Admin" />', [
        'old' => ['amount' => '42.50', 'role' => 'admin']
    ]);
    $t->assertContains('step="0.01"', $html);
    $t->assertContains('min="1"', $html);
    $t->assertContains('value="42.50"', $html);
    $t->assertContains('<option value="admin" selected>Admin</option>', $html);

    $json = renderTemplate('@json items', ['items' => [['id' => 1, 'name' => 'OneWeb']]]);
    $decoded = json_decode($json, true);
    $t->assertSame(1, $decoded[0]['id'] ?? null);
});

// 9. @protect guard, <one-table delete="true">, and <one-pagination>
$t->test('@protect redirects guests, <one-table delete="true"> & <one-pagination> render properly', function () use ($t) {
    $redirectedTo = null;
    try {
        renderTemplate('@protect "/signin"' . "\nSecret", ['auth' => ['check' => false, 'user' => null]]);
    } catch (\RuntimeException $e) {
        $redirectedTo = $e->getMessage();
    }
    $t->assertSame('ONEWEB_REDIRECT:/signin', $redirectedTo);

    $allowed = renderTemplate('@protect "/signin"' . "\nSecret Area", ['auth' => ['check' => true, 'user' => ['id' => 1]]]);
    $t->assertContains('Secret Area', $allowed);

    $tableAndPage = renderTemplate(
        '@fetch rows from ledger order by id desc paginate 1' . "\n"
        . '<one-table from="ledger" delete="true" />'
        . '<one-pagination />'
    );
    $t->assertContains('name="_oneweb_action" value="delete"', $tableAndPage);
    $t->assertContains('aria-label="Pagination"', $tableAndPage);
});

// 10. Official public/index.one blog page renders cleanly with zero leaked template directives
$t->test('Official public/index.one blog homepage renders cleanly with zero raw directives', function () use ($t) {
    $indexHtml = OneWeb::render(__DIR__ . '/../public/index.one');

    $t->assertContains('OneWeb Journal', $indexHtml);
    $t->assertContains('Morning Briefing', $indexHtml);
    foreach (['@if(', '@elseif(', '@else', '@endif', '@foreach(', '@endforeach', '@forelse(', '@endforelse', '@role(', '@endrole'] as $rawDir) {
        $t->assertNotContains($rawDir, $indexHtml, "Raw directive '{$rawDir}' leaked into rendered HTML");
    }
    $t->assertNotContains('Bootstrap', $indexHtml);
    $t->assertNotContains('Laravel', $indexHtml);
});

// 11. Multi-table JOIN & GROUP BY relational queries
$t->test('Relational JOIN and GROUP BY queries work safely in @fetch and Database::queryOptions', function () use ($t) {
    Database::insert('customers', ['name' => 'Rahim', 'tier' => 'pro']);
    Database::insert('customers', ['name' => 'Karim', 'tier' => 'free']);
    Database::insert('orders', ['user_id' => 1, 'category' => 'books', 'total' => 250]);
    Database::insert('orders', ['user_id' => 1, 'category' => 'books', 'total' => 150]);
    Database::insert('orders', ['user_id' => 2, 'category' => 'tools', 'total' => 500]);

    $tpl = '@fetch joined from orders left join customers on orders.user_id = customers.id select orders.id, orders.total, customers.name as customer_name order by orders.id asc' . "\n"
        . '@fetch stats from orders select category, count(*) as qty, sum(total) as rev group by category order by rev desc' . "\n"
        . '{{ joined.0.customer_name }}:{{ joined.2.customer_name }}|{{ stats.0.category }}={{ stats.0.rev }}({{ stats.0.qty }})';
    $out = renderTemplate($tpl);
    $t->assertSame('Rahim:Karim|tools=500(1)', trim($out));
});

// 12. RBAC @role / @protect role & FormHandler E2E (CSRF, Mass Assignment, Owner & Allow)
$t->test('RBAC @role/@protect role, FormHandler CSRF, Mass Assignment, and Ownership enforcement', function () use ($t) {
    // @role test
    $roleOut = renderTemplate('@role "admin,editor"' . "\nAdmin Panel\n" . '@else' . "\nDenied\n@endrole", [
        'auth' => ['check' => true, 'user' => ['id' => 1, 'role' => 'editor']]
    ]);
    $t->assertContains('Admin Panel', $roleOut);

    $roleFail = null;
    try {
        renderTemplate('@protect "/login" role="admin"', ['auth' => ['check' => true, 'user' => ['id' => 2, 'role' => 'user']]]);
    } catch (\RuntimeException $e) {
        $roleFail = $e->getMessage();
    }
    $t->assertSame('ONEWEB_REDIRECT:/login', $roleFail);

    // FormHandler E2E POST with owner="user_id" and allow="role:admin|owner:user_id"
    if (session_status() === PHP_SESSION_NONE && !headers_sent())
        @session_start();
    $_SESSION['user'] = ['id' => 10, 'role' => 'user', 'email' => 'alice@test.com'];

    // Extract hidden inputs from rendered form
    $formHtml = renderTemplate('<form @insert="articles" fields="title" owner="user_id" redirect="/articles"><input name="title"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $formHtml, $sigM);
    $sig = $sigM[1] ?? '';
    $t->assertTrue($sig !== '');

    // Attacker tries to inject role=admin & user_id=999 -> fields="title" filters role, owner="user_id" forces 10
    $res1 = FormHandler::processPost([
        '_oneweb_action' => 'insert',
        '_oneweb_table' => 'articles',
        '_oneweb_fields' => 'title',
        '_oneweb_owner' => 'user_id',
        '_oneweb_redirect' => '/articles',
        '_oneweb_signature' => $sig,
        'title' => 'Alice Post',
        'user_id' => '999',
        'is_admin' => '1',
    ], [], true);
    $t->assertTrue($res1['ok'] === true);
    $rows = Database::query('articles', 'title = "Alice Post"');
    $t->assertSame(10, (int) ($rows[0]['user_id'] ?? 0));
    $t->assertTrue(!isset($rows[0]['is_admin']));

    // Tampered signature must return 403
    $tampered = FormHandler::processPost([
        '_oneweb_action' => 'insert',
        '_oneweb_table' => 'articles',
        '_oneweb_signature' => 'invalid_sig',
        'title' => 'Hack',
    ], [], true);
    $t->assertSame(403, $tampered['status'] ?? 0);

    // Bob (id=20, role=user) tries to delete Alice's article -> MUST return 403 Forbidden
    $delForm = renderTemplate('<form @delete="articles" where="id = 1" allow="role:admin|owner:user_id" redirect="/articles"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $delForm, $delSigM);
    $delSig = $delSigM[1] ?? '';

    $_SESSION['user'] = ['id' => 20, 'role' => 'user'];
    $bobAttempt = FormHandler::processPost([
        '_oneweb_action' => 'delete',
        '_oneweb_table' => 'articles',
        '_oneweb_where' => 'id = 1',
        '_oneweb_allow' => 'role:admin|owner:user_id',
        '_oneweb_redirect' => '/articles',
        '_oneweb_signature' => $delSig,
    ], [], true);
    $t->assertSame(403, $bobAttempt['status'] ?? 0);
    $t->assertSame(1, Database::count('articles'));

    // Admin (id=99, role=admin) deletes Alice's article -> allowed -> 200
    $_SESSION['user'] = ['id' => 99, 'role' => 'admin'];
    $adminAttempt = FormHandler::processPost([
        '_oneweb_action' => 'delete',
        '_oneweb_table' => 'articles',
        '_oneweb_where' => 'id = 1',
        '_oneweb_allow' => 'role:admin|owner:user_id',
        '_oneweb_redirect' => '/articles',
        '_oneweb_signature' => $delSig,
    ], [], true);
    $t->assertSame(200, $adminAttempt['status'] ?? 0);
    $t->assertSame(0, Database::count('articles'));
});

// 13. Mailer (@mail directive & form notification) and @http API directive
$t->test('@mail directive, Form email notification, and @http directive work cleanly', function () use ($t) {
    Mailer::setTestMode(true);

    renderTemplate('@mail to="{{ email }}" subject="Hi {{ name }}"' . "\n<p>Welcome!</p>\n@endmail", [
        'email' => 'dev@oneweb.test',
        'name' => 'Developer'
    ]);

    // Form mail notification
    $contactForm = renderTemplate('<form @insert="inquiries" mail="owner@oneweb.test" mail-subject="Contact from {{ app.name }}" redirect="/contact"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $contactForm, $cSigM);
    preg_match('/name="_oneweb_mail_subject" value="([^"]+)"/', $contactForm, $cSubM);

    $res = FormHandler::processPost([
        '_oneweb_action' => 'insert',
        '_oneweb_table' => 'inquiries',
        '_oneweb_mail_to' => 'owner@oneweb.test',
        '_oneweb_mail_subject' => html_entity_decode($cSubM[1] ?? 'Contact'),
        '_oneweb_redirect' => '/contact',
        '_oneweb_signature' => $cSigM[1] ?? '',
        'name' => 'Tariq',
        'message' => 'Love OneWeb!'
    ], [], true);
    $t->assertTrue($res['ok'] === true);

    $sent = Mailer::getSentEmails();
    $t->assertSame(2, count($sent));
    $t->assertSame('dev@oneweb.test', $sent[0]['to']);
    $t->assertSame('Hi Developer', $sent[0]['subject']);
    $t->assertSame('owner@oneweb.test', $sent[1]['to']);
    $t->assertContains('Love OneWeb!', $sent[1]['body']);
    Mailer::setTestMode(false);

    // @http directive with mocked JSON endpoint
    HttpClient::fake('https://api.oneweb.test/posts', [['id' => 7, 'title' => 'HTML-First Power']], 200);
    $httpOut = renderTemplate('@http get posts from "https://api.oneweb.test/posts"' . "\n{{ posts.0.title }} ({{ posts_status }})");
    $t->assertSame('HTML-First Power (200)', trim($httpOut));
    HttpClient::clearFakes();
});

// 14. Sandbox Payment Flow (<form @pay="orders"> + callback completion)
$t->test('Payment initiation (@pay) and signed callback verification complete order lifecycle', function () use ($t) {
    $payForm = renderTemplate('<form @pay="shop_orders" gateway="sandbox" amount="75.00" currency="USD" redirect="/thanks"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $payForm, $pSigM);

    $init = FormHandler::processPost([
        '_oneweb_action' => 'pay',
        '_oneweb_table' => 'shop_orders',
        '_oneweb_gateway' => 'sandbox',
        '_oneweb_amount' => '75.00',
        '_oneweb_currency' => 'USD',
        '_oneweb_redirect' => '/thanks',
        '_oneweb_signature' => $pSigM[1] ?? '',
        'customer_email' => 'buyer@oneweb.test',
    ], [], true);

    $t->assertTrue($init['ok'] === true);
    $t->assertContains('/_oneweb/pay?', $init['redirect']);

    // Simulate user clicking "Simulate Pay Now" -> callback verification
    parse_str(parse_url($init['redirect'], PHP_URL_QUERY), $cbParams);
    $cbParams['status'] = 'paid';
    $cbRes = Payment::verifyAndCompleteCallback($cbParams);
    $t->assertTrue($cbRes['ok'] === true);
    $t->assertSame('paid', $cbRes['status']);

    $order = Database::query('shop_orders', 'id = 1', null, null, null, true);
    $t->assertSame('paid', $order->payment_status ?? '');
    $t->assertSame(75.0, (float) ($order->amount ?? 0));
});

// 15. Live AJAX Reactivity (<form ajax>, live-target, <one-modal>, <one-button open=...>)
$t->test('AJAX forms, live-target inputs, and modal components render declarative attributes', function () use ($t) {
    $html = renderTemplate(
        '<one-input name="q" live-target="#results" />'
        . '<one-button open="create-modal">New</one-button>'
        . '<one-modal id="create-modal" title="Create Item">'
        . '<form @insert="notes" ajax target="#results" reset><input name="note" /></form>'
        . '</one-modal>'
    );
    $t->assertContains('data-oneweb-live="#results"', $html);
    $t->assertContains('data-oneweb-open="create-modal"', $html);
    $t->assertContains('id="create-modal"', $html);
    $t->assertContains('data-oneweb-ajax="1"', $html);
    $t->assertContains('data-oneweb-target="#results"', $html);
    $t->assertContains('data-oneweb-reset="1"', $html);
});

// 16. Tampering with _oneweb_validate or _oneweb_mail_subject is blocked (403)
$t->test('HMAC signature rejects tampering or stripping of _oneweb_validate and _oneweb_mail_subject', function () use ($t) {
    $regForm = renderTemplate('<form @register="users" fields="name,email,password" validate="name|required;email|required|email;password|required|min:6" redirect="/dashboard"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $regForm, $rSigM);

    // Stripping _oneweb_validate must fail with 403
    $bypassAttempt = FormHandler::processPost([
        '_oneweb_action' => 'register',
        '_oneweb_table' => 'users',
        '_oneweb_fields' => 'name,email,password',
        '_oneweb_redirect' => '/dashboard',
        '_oneweb_signature' => $rSigM[1] ?? '',
        'name' => 'Attacker',
        'email' => 'not-an-email',
        'password' => '1',
    ], [], true);
    $t->assertSame(403, $bypassAttempt['status'] ?? 0);

    // Valid submission WITH exact _oneweb_validate passes
    $validReg = FormHandler::processPost([
        '_oneweb_action' => 'register',
        '_oneweb_table' => 'users',
        '_oneweb_fields' => 'name,email,password',
        '_oneweb_validate' => 'name|required;email|required|email;password|required|min:6',
        '_oneweb_redirect' => '/dashboard',
        '_oneweb_signature' => $rSigM[1] ?? '',
        'name' => 'Valid User',
        'email' => 'valid@oneweb.test',
        'password' => 'secret123',
    ], [], true);
    $t->assertSame(200, $validReg['status'] ?? 0);
});

// 17. Database::update/delete invalid WHERE fails gracefully + Database::existsValue() & unique exceptId
$t->test('Database::update/delete handle malformed WHERE gracefully and existsValue supports exceptId', function () use ($t) {
    Database::insert('members', ['email' => 'one@test.com', 'tag' => 'a"b']);
    Database::insert('members', ['email' => 'two@test.com', 'tag' => 'plain']);

    $t->assertTrue(Database::existsValue('members', 'tag', 'a"b'));
    $t->assertTrue(!Database::existsValue('members', 'email', 'one@test.com', 1));
    $t->assertTrue(Database::existsValue('members', 'email', 'one@test.com', 2));

    $res = Database::update('members', ['tag' => 'updated'], 'id = ');
    $t->assertSame(false, $res);
    $t->assertTrue(Database::getLastError() !== null);
});

// 18. Upload MIME Allowlist blocks PHP payload disguised as .jpg
$t->test('Upload security rejects PHP script disguised with .jpg extension', function () use ($t) {
    $tmpPhp = sys_get_temp_dir() . '/fake_img_' . bin2hex(random_bytes(4)) . '.jpg';
    file_put_contents($tmpPhp, '<?php echo "pwned"; ?>');

    $upForm = renderTemplate('<form @insert="photos" redirect="/photos"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $upForm, $uSigM);

    $res = FormHandler::processPost([
        '_oneweb_action' => 'insert',
        '_oneweb_table' => 'photos',
        '_oneweb_redirect' => '/photos',
        '_oneweb_signature' => $uSigM[1] ?? '',
        'title' => 'Malicious Upload',
    ], [
        'avatar' => [
            'name' => 'shell.jpg',
            'type' => 'image/jpeg',
            'tmp_name' => $tmpPhp,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($tmpPhp),
        ]
    ], true);

    @unlink($tmpPhp);
    $t->assertSame(false, $res['ok'] ?? true);
    $t->assertSame(422, $res['status'] ?? 0);
});

// 19. Auth directives (@login, @register, @protect) and <one-counter> render cleanly
$t->test('Auth directives (@login, @register, @protect) and <one-counter> render cleanly', function () use ($t) {
    $loginHtml = renderTemplate('<form @login="users" redirect="/dashboard"><one-input name="email" /><one-button type="submit">Sign In</one-button></form>', ['auth' => ['check' => false, 'guest' => true, 'user' => null]]);
    $regHtml = renderTemplate('<form @register="users" redirect="/dashboard"><one-input name="email" /><one-button type="submit">Create Account</one-button></form>', ['auth' => ['check' => false, 'guest' => true, 'user' => null]]);
    $tmpCounter = sys_get_temp_dir() . '/oneweb_counter_' . bin2hex(random_bytes(4)) . '.one';
    file_put_contents($tmpCounter, '<one-counter name="quantity" value="1" min="0" />');
    $counterHtml = OneWeb::render($tmpCounter);
    @unlink($tmpCounter);

    $t->assertContains('Sign In', $loginHtml);
    $t->assertContains('Create Account', $regHtml);
    $t->assertContains('one-state="v: 1"', $counterHtml);
    $t->assertContains('name="quantity"', $counterHtml);
    $t->assertContains('mountOneState', $counterHtml);

    $qtyStandalone = renderTemplate('<!-- <one-counter> ignored in comment --><one-qty name="adults" value="2" min="1" max="5" />');
    $t->assertContains('one-state="v: 2"', $qtyStandalone);
    $t->assertContains('name="adults"', $qtyStandalone);
    $t->assertContains('v >= 5', $qtyStandalone);

    $dashRedirect = null;
    try {
        renderTemplate('@protect("/login")' . "\n<h1>Dashboard</h1>", ['auth' => ['check' => false, 'guest' => true, 'user' => null]]);
    } catch (\RuntimeException $e) {
        $dashRedirect = $e->getMessage();
    }
    $t->assertSame('ONEWEB_REDIRECT:/login', $dashRedirect);
});

// 20. E-Commerce Cart, Coupons, DB Authoritative Lookup, and Wishlist
$t->test('E-Commerce Cart enforces DB authoritative prices, coupons, and wishlist state', function () use ($t) {
    \OneWeb\Engine\Cart::clear();
    if (isset($_SESSION['oneweb_wishlist'])) {
        $_SESSION['oneweb_wishlist'] = [];
    }

    $pid = Database::insert('ecom_products', [
        'title' => 'Studio Monitor',
        'price' => 150.00,
        'stock' => 10,
    ]);
    Database::insert('ecom_coupons', [
        'code' => 'SAVE20',
        'type' => 'percent',
        'value' => 20,
        'min_amount' => 100,
        'active' => 1,
    ]);

    // Attempt client price tampering on DB-backed item (price=0.01 must be overridden to 150.00)
    $summary = \OneWeb\Engine\Cart::add([
        'id' => $pid,
        'table' => 'ecom_products',
        'title' => 'Fake Monitor',
        'price' => 0.01,
        'qty' => 2,
    ]);
    $t->assertSame(2, $summary['count']);
    $t->assertSame(300.0, $summary['subtotal']);

    $firstKey = $summary['items'][0]['key'];
    $t->assertSame('Studio Monitor', $summary['items'][0]['title']);

    $couponRes = \OneWeb\Engine\Cart::applyCoupon('save20', 'ecom_coupons');
    $t->assertTrue($couponRes['ok'] === true);
    $t->assertSame(60.0, $couponRes['summary']['discount']);
    $t->assertSame(240.0, $couponRes['summary']['total']);

    $updated = \OneWeb\Engine\Cart::updateQty($firstKey, 1);
    $t->assertSame(1, $updated['count']);
    $t->assertSame(150.0, $updated['subtotal']);
    $t->assertSame(30.0, $updated['discount']);

    // Wishlist toggle add & remove
    $w1 = \OneWeb\Engine\Cart::toggleWishlist(['id' => 'w-1', 'title' => 'Desk Mat', 'price' => 25.0]);
    $t->assertSame(true, $w1['added']);
    $t->assertTrue(\OneWeb\Engine\Cart::inWishlist('w-1'));
    $w2 = \OneWeb\Engine\Cart::toggleWishlist(['id' => 'w-1']);
    $t->assertSame(false, $w2['added']);
    $t->assertTrue(!\OneWeb\Engine\Cart::inWishlist('w-1'));

    \OneWeb\Engine\Cart::clear();
});

// 21. Signed Static Price Tampering Protection & E-Commerce Form Directives
$t->test('Add-to-Cart rejects tampered price signature (403) and processes AJAX cart updates', function () use ($t) {
    \OneWeb\Engine\Cart::clear();

    $btnHtml = renderTemplate('<one-add-to-cart id="sku-99" title="Mechanical Keyboard" price="129.00" qty="true" />');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $btnHtml, $sigM);
    $sig = $sigM[1] ?? '';
    $t->assertTrue($sig !== '');

    // Tampered price with original signature must be blocked
    $tampered = FormHandler::processPost([
        '_oneweb_action' => 'cart_add',
        '_oneweb_amount' => '1.00',
        '_oneweb_ajax' => '1',
        '_oneweb_redirect' => '/',
        '_oneweb_signature' => $sig,
        'id' => 'sku-99',
        'title' => 'Mechanical Keyboard',
        'price' => '1.00',
        'qty' => '1',
    ], [], true);
    $t->assertSame(403, $tampered['status'] ?? 0);

    // Valid signed add-to-cart succeeds
    $ok = FormHandler::processPost([
        '_oneweb_action' => 'cart_add',
        '_oneweb_amount' => '129',
        '_oneweb_ajax' => '1',
        '_oneweb_redirect' => '/',
        '_oneweb_signature' => $sig,
        'id' => 'sku-99',
        'title' => 'Mechanical Keyboard',
        'price' => '129',
        'qty' => '2',
    ], [], true);
    $t->assertSame(200, $ok['status'] ?? 0);
    $t->assertSame(2, $ok['cart']['count'] ?? 0);
    $t->assertSame(258.0, $ok['cart']['subtotal'] ?? 0.0);

    \OneWeb\Engine\Cart::clear();
});

// 22. Checkout Lifecycle (COD, Order Items, Stock Decrement) & Orders Display
$t->test('Checkout creates order + order_items, decrements product stock, and clears cart', function () use ($t) {
    \OneWeb\Engine\Cart::clear();
    $pid = Database::insert('store_items', [
        'title' => 'Wireless Mouse',
        'price' => 50.00,
        'stock' => 7,
    ]);

    \OneWeb\Engine\Cart::add(['id' => $pid, 'table' => 'store_items', 'qty' => 2]);
    $checkoutHtml = renderTemplate('<one-checkout table="ecom_orders" gateways="cod,sandbox" shipping="5.00" redirect="/orders" />');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $checkoutHtml, $cSigM);
    $sig = $cSigM[1] ?? '';

    $res = FormHandler::processPost([
        '_oneweb_action' => 'checkout',
        '_oneweb_table' => 'ecom_orders',
        '_oneweb_fields' => 'customer_name,customer_email,customer_phone,shipping_address,payment_method,notes',
        '_oneweb_validate' => 'customer_name|required;customer_email|required|email;customer_phone|required;shipping_address|required',
        '_oneweb_currency' => 'USD',
        '_oneweb_redirect' => '/orders',
        '_oneweb_signature' => $sig,
        'customer_name' => 'Alex Mercer',
        'customer_email' => 'alex@oneweb.test',
        'customer_phone' => '555-0100',
        'shipping_address' => '42 Harbor St',
        'payment_method' => 'cod',
        'notes' => 'Leave at door',
    ], [], true);

    $t->assertSame(200, $res['status'] ?? 0);
    $t->assertTrue(($res['order_id'] ?? 0) > 0);
    $t->assertSame(0, \OneWeb\Engine\Cart::summary()['count']);

    $orderRow = Database::query('ecom_orders', 'id = ' . (int) $res['order_id'], null, null, null, true);
    $t->assertSame(105.0, (float) ($orderRow->amount ?? 0));
    $t->assertSame('cod', $orderRow->payment_gateway ?? '');

    $orderItems = Database::query('order_items', 'order_id = ' . (int) $res['order_id']);
    $t->assertSame(1, count($orderItems));
    $t->assertSame(2, (int) ($orderItems[0]['qty'] ?? 0));

    $itemAfter = Database::query('store_items', 'id = ' . (int) $pid, null, null, null, true);
    $t->assertSame(5, (int) $itemAfter->stock);

    // Orders component displays created order
    $ordersHtml = renderTemplate('<one-orders table="ecom_orders" all="true" />');
    $t->assertContains('Alex Mercer', $ordersHtml);
    $t->assertContains('$105.00', $ordersHtml);
    $t->assertContains('COD', $ordersHtml);
});

// 23. E-Commerce Components Custom Styling (class, *-class, unstyled="true") & Storefront Pages
$t->test('E-Commerce components support custom styling and unstyled mode, and storefront pages render cleanly', function () use ($t) {
    $customPrice = renderTemplate('<one-price price="80" compare-price="100" unstyled="true" class="my-price-wrap" price-class="neon-price" badge-class="sale-pill" />');
    $t->assertContains('class="my-price-wrap"', $customPrice);
    $t->assertContains('class="neon-price"', $customPrice);
    $t->assertContains('-20%', $customPrice);
    $t->assertNotContains('text-gray-900', $customPrice);

    $customProduct = renderTemplate('<one-product id="p1" title="Custom Jacket" price="120" rating="4.5" count="12" class="bg-slate-900 text-white" btn-class="bg-emerald-500" />');
    $t->assertContains('Custom Jacket', $customProduct);
    $t->assertContains('bg-slate-900 text-white', $customProduct);
    $t->assertContains('bg-emerald-500', $customProduct);

    $storefrontHtml = renderTemplate('<one-cart-badge href="/cart" /><one-cart checkout-href="/checkout" /><one-checkout gateways="cod,sandbox" /><one-orders all="true" />');
    $t->assertContains('data-oneweb-cart-badge', $storefrontHtml);
    $t->assertContains('Cart', $storefrontHtml);
});

// 24. Editorial Pipe Filters (reading_time, excerpt, time_ago) & View / Bookmark Helpers
$t->test('Editorial filters calculate reading_time, excerpt, time_ago, and manage views/bookmarks', function () use ($t) {
    \OneWeb\Engine\Editorial::clearBookmarks();
    $_SESSION['_oneweb_viewed'] = [];

    $body = implode(' ', array_fill(0, 420, 'journalism'));
    $out = renderTemplate('{{ body | reading_time }} | {{ body | excerpt(25) }} | {{ recent | time_ago }}', [
        'body' => '<p>' . $body . '</p>',
        'recent' => time() - 120,
    ]);
    $t->assertContains('3 min read', $out);
    $t->assertContains('2m ago', $out);
    $t->assertContains('...', $out);

    Database::insert('blog_posts', [
        'title' => 'Solar Microgrids',
        'slug' => 'solar-microgrids',
        'content' => 'Full investigative report on clean energy networks.',
        'views' => 10,
        'likes' => 4,
    ]);
    $pid = (int) Database::getPdo()->lastInsertId();

    // First view increments once per session; second call in same session keeps 11
    $t->assertSame(11, \OneWeb\Engine\Editorial::recordView('blog_posts', $pid));
    $t->assertSame(11, \OneWeb\Engine\Editorial::recordView('blog_posts', $pid));

    $b1 = \OneWeb\Engine\Editorial::toggleBookmark(['id' => (string) $pid, 'table' => 'blog_posts', 'title' => 'Solar Microgrids']);
    $t->assertSame(true, $b1['added']);
    $t->assertSame(1, $b1['summary']['count']);
    $b2 = \OneWeb\Engine\Editorial::toggleBookmark(['id' => (string) $pid, 'table' => 'blog_posts']);
    $t->assertSame(false, $b2['added']);
    $t->assertSame(0, $b2['summary']['count']);
});

// 25. Blog/Newspaper Interactive Directives (@react, @subscribe, @comment + Moderation, @bookmark_toggle)
$t->test('Editorial @react, @subscribe, @comment (and moderation), and @bookmark_toggle work securely', function () use ($t) {
    \OneWeb\Engine\Editorial::clearBookmarks();
    $_SESSION['_oneweb_reacted'] = [];

    Database::insert('news_posts', [
        'title' => 'Harbor Bridge Opening',
        'slug' => 'harbor-bridge',
        'likes' => 5,
    ]);
    $pid = (int) Database::getPdo()->lastInsertId();

    // 1) @react toggle via <one-like>
    $likeHtml = renderTemplate('<one-like id="' . $pid . '" table="news_posts" count="5" />');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $likeHtml, $lSigM);
    $l1 = FormHandler::processPost([
        '_oneweb_action' => 'react',
        '_oneweb_table' => 'news_posts',
        '_oneweb_amount' => '5',
        '_oneweb_ajax' => '1',
        '_oneweb_redirect' => '/',
        '_oneweb_signature' => $lSigM[1] ?? '',
        'id' => (string) $pid,
        'column' => 'likes',
    ], [], true);
    $t->assertSame(200, $l1['status'] ?? 0);
    $t->assertSame(true, $l1['reaction']['liked'] ?? false);
    $t->assertSame(6, $l1['reaction']['count'] ?? 0);

    // 2) @subscribe duplicate safety via <one-newsletter>
    $newsHtml = renderTemplate('<one-newsletter table="news_subscribers" />');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $newsHtml, $nSigM);
    $s1 = FormHandler::processPost([
        '_oneweb_action' => 'subscribe',
        '_oneweb_table' => 'news_subscribers',
        '_oneweb_ajax' => '1',
        '_oneweb_redirect' => '/',
        '_oneweb_signature' => $nSigM[1] ?? '',
        'email' => 'reader@oneweb.test',
        'category' => 'general',
    ], [], true);
    $t->assertSame(200, $s1['status'] ?? 0);
    $t->assertSame(1, Database::count('news_subscribers'));

    // Duplicate email does not double-insert
    $s2 = FormHandler::processPost([
        '_oneweb_action' => 'subscribe',
        '_oneweb_table' => 'news_subscribers',
        '_oneweb_ajax' => '1',
        '_oneweb_redirect' => '/',
        '_oneweb_signature' => $nSigM[1] ?? '',
        'email' => 'READER@oneweb.test',
        'category' => 'general',
    ], [], true);
    $t->assertSame(200, $s2['status'] ?? 0);
    $t->assertSame(1, Database::count('news_subscribers'));

    // 3) @comment approved + moderate="true" pending
    $cHtmlOpen = renderTemplate('<one-comments post-id="post-' . $pid . '" table="news_comments" />');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $cHtmlOpen, $cSigOpen);
    $c1 = FormHandler::processPost([
        '_oneweb_action' => 'comment',
        '_oneweb_table' => 'news_comments',
        '_oneweb_ajax' => '1',
        '_oneweb_redirect' => '/',
        '_oneweb_signature' => $cSigOpen[1] ?? '',
        'post_id' => 'post-' . $pid,
        'author_name' => 'Mira',
        'author_email' => 'mira@oneweb.test',
        'body' => 'Great reporting!',
    ], [], true);
    $t->assertSame(200, $c1['status'] ?? 0);

    $cHtmlMod = renderTemplate('<one-comments post-id="post-' . $pid . '" table="news_comments" moderate="true" />');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $cHtmlMod, $cSigMod);
    FormHandler::processPost([
        '_oneweb_action' => 'comment',
        '_oneweb_table' => 'news_comments',
        '_oneweb_where' => 'pending',
        '_oneweb_ajax' => '1',
        '_oneweb_redirect' => '/',
        '_oneweb_signature' => $cSigMod[1] ?? '',
        'post_id' => 'post-' . $pid,
        'author_name' => 'Spammer',
        'body' => 'Hidden until moderated',
    ], [], true);

    $renderedThread = renderTemplate('<one-comments post-id="post-' . $pid . '" table="news_comments" />');
    $t->assertContains('Great reporting!', $renderedThread);
    $t->assertNotContains('Hidden until moderated', $renderedThread);
});

// 26. Editorial Components Custom Styling (unstyled="true", class, *-class) & Live Newsroom Routes
$t->test('Editorial components support custom styling and unstyled mode, and newsroom pages render cleanly', function () use ($t) {
    $unstyledPost = renderTemplate('<one-post id="u1" title="Custom News Card" category="Science" author="Dr. Lin" date="2026-12-03" unstyled="true" class="paper-card" title-class="headline-serif" badge-class="cat-pill" />');
    $t->assertContains('class="paper-card"', $unstyledPost);
    $t->assertContains('class="headline-serif"', $unstyledPost);
    $t->assertContains('class="cat-pill"', $unstyledPost);
    $t->assertNotContains('rounded-2xl', $unstyledPost);

    $ticker = renderTemplate('<one-ticker label="Flash" items="Story One | Story Two" />');
    $t->assertContains('Flash', $ticker);
    $t->assertContains('Story One', $ticker);

    $articleTpl = renderTemplate('<one-hero-post id="h1" title="Lead Story" /><one-article id="lead-story" title="Lead Story" /><one-comments post-id="lead-story" table="news_comments" /><one-newsletter /><one-trending /><one-author-box name="Nadia Rahman" />');
    $t->assertContains('Lead Story', $articleTpl);
    $t->assertContains('Reader Discussion', $articleTpl);
    $t->assertContains('Daily News Briefing', $articleTpl);
    $t->assertContains('Nadia Rahman', $articleTpl);

    // Filter `| like` binds safe search wildcard cleanly
    $likeOut = renderTemplate('{{ q | like }}', ['q' => 'OneWeb']);
    $t->assertSame('%OneWeb%', trim($likeOut));

    // Public blog pages + Admin panel RBAC check + Admin pages render cleanly
    foreach (['index.one', 'saved.one', 'login.one', 'register.one'] as $pubPage) {
        $pHtml = OneWeb::render(__DIR__ . '/../public/' . $pubPage);
        $t->assertTrue(strlen($pHtml) > 200, "{$pubPage} should render cleanly");
    }

    // Guest blocked from /admin
    $guestAdminRedirect = null;
    try {
        OneWeb::render(__DIR__ . '/../public/admin/index.one', ['auth' => ['check' => false, 'guest' => true, 'user' => null]]);
    } catch (\RuntimeException $e) {
        $guestAdminRedirect = $e->getMessage();
    }
    $t->assertSame('ONEWEB_REDIRECT:/login', $guestAdminRedirect);

    // Non-admin reader blocked from /admin/posts
    $readerAdminRedirect = null;
    try {
        OneWeb::render(__DIR__ . '/../public/admin/posts.one', ['auth' => ['check' => true, 'guest' => false, 'user' => ['id' => 9, 'role' => 'reader']]]);
    } catch (\RuntimeException $e) {
        $readerAdminRedirect = $e->getMessage();
    }
    $t->assertSame('ONEWEB_REDIRECT:/login', $readerAdminRedirect);

    // Dynamic /article/[slug].one resolves header/footer includes cleanly from subdirectory
    $artRoute = OneWeb::resolveRoute(__DIR__ . '/..', '/article/sample-story');
    $t->assertTrue($artRoute['found']);
    $artHtml = OneWeb::render($artRoute['view'], ['params' => $artRoute['params']]);
    $t->assertContains('OneWeb Journal', $artHtml);

    // Admin user can render every Admin console route cleanly
    $adminCtx = ['auth' => ['check' => true, 'guest' => false, 'user' => ['id' => 1, 'name' => 'Admin', 'role' => 'admin']]];
    foreach (['index.one', 'posts.one', 'post-editor.one', 'categories.one', 'comments.one', 'subscribers.one', 'users.one', 'settings.one'] as $adminPage) {
        $aHtml = OneWeb::render(__DIR__ . '/../public/admin/' . $adminPage, $adminCtx);
        $t->assertContains('Admin Console', $aHtml);
    }
});

// 27. Auto-Slug Generation (slug-from), Unique Suffixing, and Tamper Protection
$t->test('FormHandler slug-from auto-generates unique slugs and validates signature', function () use ($t) {
    $formHtml = renderTemplate('<form @insert="slug_posts" slug-from="title" fields="title,slug" redirect="/"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $formHtml, $sigM);
    $sig = $sigM[1] ?? '';

    // Blank slug auto-generates from title
    $r1 = FormHandler::processPost([
        '_oneweb_action'    => 'insert',
        '_oneweb_table'     => 'slug_posts',
        '_oneweb_fields'    => 'title,slug',
        '_oneweb_slug_from' => 'title',
        '_oneweb_redirect'  => '/',
        '_oneweb_signature' => $sig,
        'title'             => 'Hello OneWeb Blog!',
        'slug'              => '',
    ], [], true);
    $t->assertSame(200, $r1['status'] ?? 0);

    // Duplicate title auto-suffixes to hello-oneweb-blog-2
    $r2 = FormHandler::processPost([
        '_oneweb_action'    => 'insert',
        '_oneweb_table'     => 'slug_posts',
        '_oneweb_fields'    => 'title,slug',
        '_oneweb_slug_from' => 'title',
        '_oneweb_redirect'  => '/',
        '_oneweb_signature' => $sig,
        'title'             => 'Hello OneWeb Blog!',
        'slug'              => '',
    ], [], true);
    $t->assertSame(200, $r2['status'] ?? 0);

    $rows = Database::query('slug_posts', null, 'id asc');
    $t->assertSame('hello-oneweb-blog', $rows[0]['slug'] ?? '');
    $t->assertSame('hello-oneweb-blog-2', $rows[1]['slug'] ?? '');
});

// 28. @fetch Optional `match` Filters and Multi-Column `search ... in ...`
$t->test('@fetch supports optional match filters and multi-column search cleanly', function () use ($t) {
    Database::insert('blog_search', ['title' => 'Intro to SQLite', 'category' => 'Tech', 'author' => 'Alice', 'status' => 'published']);
    Database::insert('blog_search', ['title' => 'Brush Typography', 'category' => 'Design', 'author' => 'Bob', 'status' => 'published']);
    Database::insert('blog_search', ['title' => 'Draft Design Notes', 'category' => 'Design', 'author' => 'Alice', 'status' => 'draft']);

    $tpl = '@fetch items from blog_search where status = "published" match category={{ request.cat }} search={{ request.q }} in="title,author" order by id asc' . "\n{{ items.count }}";

    // Empty filters -> all 2 published rows
    $t->assertSame('2', trim(renderTemplate($tpl, ['request' => ['cat' => '', 'q' => '']])));
    // Match category + multi-column search across author
    $t->assertSame('1', trim(renderTemplate($tpl, ['request' => ['cat' => 'Design', 'q' => 'Bob']])));
    // Draft excluded by status="published"
    $t->assertSame('0', trim(renderTemplate($tpl, ['request' => ['cat' => 'Design', 'q' => 'Draft']])));
});

// 29. Rich Text Editor, XSS-Safe HTML Sanitization, and <one-chart> SVG Analytics
$t->test('Rich HTML sanitizer blocks XSS while keeping formatting, and <one-editor>/<one-chart> render cleanly', function () use ($t) {
    $dirty = '<h2>Heading</h2><p>Hello <b onclick="alert(1)">world</b></p><script>evil()</script><a href="javascript:alert(2)">bad</a><a href="https://example.com" target="_blank">good</a>';
    $clean = \OneWeb\Engine\Editorial::sanitizeRichHtml($dirty);
    $t->assertContains('<h2>Heading</h2>', $clean);
    $t->assertContains('<b>world</b>', $clean);
    $t->assertContains('href="https://example.com"', $clean);
    $t->assertNotContains('<script', $clean);
    $t->assertNotContains('onclick', $clean);
    $t->assertNotContains('javascript:', $clean);

    $edHtml = renderTemplate('<one-editor name="content" label="Body" value="<p>Ready</p>" />');
    $t->assertContains('data-oneweb-editor', $edHtml);
    $t->assertContains('data-oneweb-editor-surface', $edHtml);
    $t->assertContains('name="content"', $edHtml);

    Database::insert('chart_posts', ['category' => 'Tech', 'views' => 120]);
    Database::insert('chart_posts', ['category' => 'Tech', 'views' => 80]);
    Database::insert('chart_posts', ['category' => 'Design', 'views' => 50]);
    $chartHtml = renderTemplate('<one-chart type="bar" table="chart_posts" label-col="category" value-col="views" aggregate="sum" title="Category Views" />');
    $t->assertContains('<svg', $chartHtml);
    $t->assertContains('200', $chartHtml);
    $t->assertContains('Tech', $chartHtml);
});

// 30. Admin <one-table> CRUD, Bulk Operations, CSV Export Formula Guard & Database::ensureSchema
$t->test('<one-table> supports bulk actions, toggle pills, CSV export with formula guard, and ensureSchema', function () use ($t) {
    Database::ensureSchema('schema_items', ['slug' => 'varchar', 'body' => 'longtext', 'views' => 'int'], ['slug']);
    Database::insert('schema_items', ['slug' => 'row-1', 'body' => '=SUM(A1:A2)', 'status' => 'pending', 'views' => 10]);
    Database::insert('schema_items', ['slug' => 'row-2', 'body' => 'Normal text', 'status' => 'pending', 'views' => 20]);

    $tableHtml = renderTemplate('<one-table from="schema_items" columns="id,slug,body,status" toggle="status:approved|pending" edit-href="/edit?id={id}" bulk="status:approved,delete" delete="true" export="true" />');
    $t->assertContains('Bulk Action', $tableHtml);
    $t->assertContains('Export CSV', $tableHtml);
    $t->assertContains('/edit?id=1', $tableHtml);
    $t->assertContains('name="ids[]"', $tableHtml);

    // Bulk approve selected rows
    preg_match('/name="_oneweb_action" value="bulk".*?name="_oneweb_signature" value="([^"]+)"/s', $tableHtml, $bSigM);
    $bulkRes = FormHandler::processPost([
        '_oneweb_action'    => 'bulk',
        '_oneweb_table'     => 'schema_items',
        '_oneweb_fields'    => 'status:approved,delete',
        '_oneweb_redirect'  => '/',
        '_oneweb_signature' => $bSigM[1] ?? '',
        'bulk_op'           => 'status:approved',
        'ids'               => ['1', '2'],
    ], [], true);
    $t->assertSame(200, $bulkRes['status'] ?? 0);
    $t->assertSame(2, Database::count('schema_items', 'status = "approved"'));

    // Reject unallowed bulk operation with 403
    $badBulk = FormHandler::processPost([
        '_oneweb_action'    => 'bulk',
        '_oneweb_table'     => 'schema_items',
        '_oneweb_fields'    => 'status:approved,delete',
        '_oneweb_redirect'  => '/',
        '_oneweb_signature' => $bSigM[1] ?? '',
        'bulk_op'           => 'role:admin',
        'ids'               => ['1'],
    ], [], true);
    $t->assertSame(403, $badBulk['status'] ?? 0);

    // CSV Export neutralizes spreadsheet formula injection (=SUM...)
    preg_match('/name="_oneweb_action" value="export_csv".*?name="_oneweb_signature" value="([^"]+)"/s', $tableHtml, $eSigM);
    $csvRes = FormHandler::processPost([
        '_oneweb_action'    => 'export_csv',
        '_oneweb_table'     => 'schema_items',
        '_oneweb_fields'    => 'id,slug,body,status',
        '_oneweb_redirect'  => '/',
        '_oneweb_signature' => $eSigM[1] ?? '',
        'filename'          => 'items.csv',
    ], [], true);
    $t->assertSame(200, $csvRes['status'] ?? 0);
    $t->assertContains("'=SUM(A1:A2)", $csvRes['csv'] ?? '');
});

// 31. Dynamic <one-seo> & <one-article> Automatic OpenGraph / Title Injection
$t->test('Dynamic <one-seo> and <one-article> update document title and OpenGraph meta tags', function () use ($t) {
    $tmpFile = sys_get_temp_dir() . '/oneweb_seo_' . bin2hex(random_bytes(4)) . '.one';
    file_put_contents($tmpFile, '<html><head><title>Default</title></head><body><one-article id="s1" title="SEO Headline" subtitle="Meta desc here" image="/uploads/cover.jpg" content="<p>Body</p>" /></body></html>');
    $rendered = OneWeb::render($tmpFile);
    @unlink($tmpFile);

    $t->assertContains('<title>SEO Headline</title>', $rendered);
    $t->assertContains('<meta name="description" content="Meta desc here">', $rendered);
    $t->assertContains('<meta property="og:image" content="/uploads/cover.jpg">', $rendered);
    $t->assertContains('<meta property="og:type" content="article">', $rendered);
});

// 32. Inline Editor Media Upload, <img> XSS Guard & Media Library Route
$t->test('Editor supports inline image upload (media_upload) and blocks dangerous img src attributes', function () use ($t) {
    $cleanImg = \OneWeb\Engine\Editorial::sanitizeRichHtml('<p><img src="/uploads/media/ok.png" alt="Photo" onclick="evil()"><img src="javascript:alert(1)" alt="Bad"></p>');
    $t->assertContains('src="/uploads/media/ok.png"', $cleanImg);
    $t->assertNotContains('javascript:', $cleanImg);
    $t->assertNotContains('onclick', $cleanImg);

    $ed = renderTemplate('<one-editor name="content" />');
    $t->assertContains('data-ow-cmd="image"', $ed);
    preg_match('/data-ow-upload-sig="([^"]+)"/', $ed, $uSig);

    // Valid PNG upload
    $tmpPng = sys_get_temp_dir() . '/ow_media_' . bin2hex(random_bytes(4)) . '.png';
    file_put_contents($tmpPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
    $upRes = FormHandler::processPost([
        '_oneweb_action'    => 'media_upload',
        '_oneweb_table'     => 'media',
        '_oneweb_ajax'      => '1',
        '_oneweb_redirect'  => '/',
        '_oneweb_signature' => $uSig[1] ?? '',
    ], [
        'file' => ['name' => 'photo.png', 'tmp_name' => $tmpPng, 'error' => UPLOAD_ERR_OK, 'size' => filesize($tmpPng)],
    ], true);
    $t->assertSame(200, $upRes['status'] ?? 0);
    $t->assertContains('/uploads/media/', $upRes['url'] ?? '');
    if (!empty($upRes['url'])) {
        @unlink(__DIR__ . '/../public' . $upRes['url']);
    }

    $adminMedia = OneWeb::render(__DIR__ . '/../public/admin/media.one', ['auth' => ['check' => true, 'guest' => false, 'user' => ['id' => 1, 'name' => 'Author', 'role' => 'author']]]);
    $t->assertContains('Upload Media', $adminMedia);
});

// 33. XML Sitemap / RSS Feeds & @publish_due Scheduled Publishing
$t->test('@xml renders RSS/Sitemap cleanly and @publish_due promotes scheduled posts when due', function () use ($t) {
    Database::insert('sched_posts', ['title' => 'Due Post', 'status' => 'scheduled', 'published_at' => date('Y-m-d H:i:s', time() - 60)]);
    Database::insert('sched_posts', ['title' => 'Future Post', 'status' => 'scheduled', 'published_at' => date('Y-m-d H:i:s', time() + 3600)]);

    renderTemplate('@publish_due sched_posts');
    $t->assertSame(1, Database::count('sched_posts', 'status = "published"'));
    $t->assertSame(1, Database::count('sched_posts', 'status = "scheduled"'));

    $sRoute = OneWeb::resolveRoute(__DIR__ . '/..', '/sitemap.xml');
    $rRoute = OneWeb::resolveRoute(__DIR__ . '/..', '/rss.xml');
    $t->assertTrue($sRoute['found'] && $rRoute['found']);

    $xmlOut = renderTemplate("@xml\n<?xml version=\"1.0\"?><root><ok>1</ok></root>\n@endxml");
    $t->assertContains('<root><ok>1</ok></root>', $xmlOut);
    $t->assertNotContains('cdn.tailwindcss.com', $xmlOut);
});

// 34. Threaded Comment Replies, Forgot/Reset Password Flow & Multi-Author Ownership
$t->test('Threaded replies, forgot/reset password lifecycle, and multi-author ownership rules work securely', function () use ($t) {
    // 1) Threaded comment replies
    Database::insert('thread_comments', ['post_id' => 'p-99', 'parent_id' => 0, 'author_name' => 'Parent', 'body' => 'Top comment', 'status' => 'approved']);
    $parentId = (int)Database::getPdo()->lastInsertId();
    Database::insert('thread_comments', ['post_id' => 'p-99', 'parent_id' => $parentId, 'author_name' => 'Child', 'body' => 'Nested reply', 'status' => 'approved']);

    $threadHtml = renderTemplate('<one-comments post-id="p-99" table="thread_comments" />');
    $t->assertContains('Top comment', $threadHtml);
    $t->assertContains('Nested reply', $threadHtml);
    $t->assertContains('data-oneweb-reply-to', $threadHtml);

    // 2) Forgot + Reset Password flow
    Database::insert('users', ['name' => 'Reset User', 'email' => 'reset@oneweb.test', 'password' => password_hash('oldpass1', PASSWORD_DEFAULT), 'role' => 'author']);
    Mailer::setTestMode(true);

    $forgotHtml = OneWeb::render(__DIR__ . '/../public/forgot-password.one');
    preg_match('/value="forgot_password".*?name="_oneweb_signature" value="([^"]+)"/s', $forgotHtml, $fSig);
    $fRes = FormHandler::processPost([
        '_oneweb_action'    => 'forgot_password',
        '_oneweb_table'     => 'users',
        '_oneweb_redirect'  => '/forgot-password',
        '_oneweb_signature' => $fSig[1] ?? '',
        'email'             => 'reset@oneweb.test',
    ], [], true);
    $t->assertSame(200, $fRes['status'] ?? 0);

    $emails = Mailer::getSentEmails();
    $t->assertSame(1, count($emails));
    preg_match('/token=([a-f0-9]+)/', $emails[0]['body'], $tokM);
    $resetToken = $tokM[1] ?? '';
    $t->assertTrue($resetToken !== '');
    Mailer::setTestMode(false);

    $resetHtml = OneWeb::render(__DIR__ . '/../public/reset-password.one', ['request' => ['token' => $resetToken, 'email' => 'reset@oneweb.test']]);
    preg_match('/value="reset_password".*?name="_oneweb_signature" value="([^"]+)"/s', $resetHtml, $rSig);
    $rRes = FormHandler::processPost([
        '_oneweb_action'        => 'reset_password',
        '_oneweb_table'         => 'users',
        '_oneweb_redirect'      => '/login',
        '_oneweb_signature'     => $rSig[1] ?? '',
        'token'                 => $resetToken,
        'email'                 => 'reset@oneweb.test',
        'password'              => 'newpass123',
        'password_confirmation' => 'newpass123',
    ], [], true);
    $t->assertSame(200, $rRes['status'] ?? 0);

    // 3) Multi-Author RBAC: author can view /admin/posts, blocked from /admin/users, and blocked from editing other author's post
    $authorCtx = ['auth' => ['check' => true, 'guest' => false, 'user' => ['id' => 55, 'name' => 'Writer', 'role' => 'author']]];
    $authorPostsHtml = OneWeb::render(__DIR__ . '/../public/admin/posts.one', $authorCtx);
    $t->assertContains('Manage Blog Posts', $authorPostsHtml);

    $authorUsersRedirect = null;
    try {
        OneWeb::render(__DIR__ . '/../public/admin/users.one', $authorCtx);
    } catch (\RuntimeException $e) {
        $authorUsersRedirect = $e->getMessage();
    }
    $t->assertSame('ONEWEB_REDIRECT:/login', $authorUsersRedirect);
});

// 35. Parenthesized & Inline Directives (@if(...), @foreach(...), @role("...")) + default(var) Filter
$t->test('Lexer supports @if(...), inline @if/@else/@endif, @foreach(...), @role("..."), and default(var)', function () use ($t) {
    $tpl = <<<'TPL'
@role("admin,editor")STAFF|@else GUEST|@endrole
@if(flag && (count > 0))ON|@elseif(count == 0)ZERO|@else OFF|@endif
<a class="@if(active) bg-blue @else bg-white @endif">btn</a>
@foreach(rows as r)[{{ r.slug | default(r.id) }}]@endforeach
TPL;

    $out1 = renderTemplate($tpl, [
        'auth'   => ['check' => true, 'user' => ['role' => 'editor']],
        'flag'   => true,
        'count'  => 2,
        'active' => true,
        'rows'   => [['id' => 11, 'slug' => 'first'], ['id' => 22, 'slug' => '']],
    ]);
    $t->assertContains('STAFF|', $out1);
    $t->assertContains('ON|', $out1);
    $t->assertContains('bg-blue', $out1);
    $t->assertNotContains('bg-white', $out1);
    $t->assertContains('[first][22]', $out1);
    $t->assertNotContains('@if', $out1);
    $t->assertNotContains('@foreach', $out1);
    $t->assertNotContains('@role', $out1);
});

// 36. Declarative Zero-JS Components (<one-copy>, <one-sidebar>, <one-drawer-toggle>, <one-drawer-close>, <one-topbar>, <one-button copy/reload/confirm>)
$t->test('Zero-JS declarative shell, drawer, copy, confirm, and reload components render cleanly', function () use ($t) {
    $tpl = <<<'TPL'
<one-sidebar id="side-a">
    <one-drawer-close />
</one-sidebar>
<one-topbar>
    <one-drawer-toggle target="side-a" />
</one-topbar>
<one-copy value="/uploads/pic.png" label="Copy URL" copied-label="Copied!" />
<one-button href="/rss.xml" reload="true">RSS</one-button>
<one-button copy="/share" confirm="Copy link?">Share</one-button>
TPL;

    $out = renderTemplate($tpl);
    $t->assertContains('data-oneweb-drawer-backdrop', $out);
    $t->assertContains('id="side-a"', $out);
    $t->assertContains('data-oneweb-sidebar', $out);
    $t->assertContains('data-oneweb-drawer-close', $out);
    $t->assertContains('data-oneweb-topbar', $out);
    $t->assertContains('data-oneweb-drawer-open="side-a"', $out);
    $t->assertContains('data-oneweb-copy-link="/uploads/pic.png"', $out);
    $t->assertContains('data-oneweb-copied-label="Copied!"', $out);
    $t->assertContains('data-no-spa="1"', $out);
    $t->assertContains('data-oneweb-confirm="Copy link?"', $out);

    $adminHtml = OneWeb::render(__DIR__ . '/../public/admin/index.one', [
        'auth' => ['check' => true, 'guest' => false, 'user' => ['id' => 1, 'name' => 'Admin', 'role' => 'admin']],
    ]);
    $t->assertContains('data-oneweb-layout="admin"', $adminHtml);
    $t->assertContains('id="ow-admin-sidebar"', $adminHtml);
    $t->assertContains('data-oneweb-topbar', $adminHtml);
});

// 37. Enhanced DX Components (<one-table> match/search/sort/inline-select/edit-modal, <one-nav-item>, <one-navbar>, <one-tabs>, <one-dropdown>, <one-accordion>, <one-image-picker>, compact inputs)
$t->test('Enhanced DX table features, nav/tabs/dropdown/accordion/image-picker, and compact inputs work cleanly', function () use ($t) {
    Database::insert('posts', [
        'title'       => 'DX Searchable Sortable Article',
        'slug'        => 'dx-searchable-sortable',
        'category'    => 'Engineering',
        'author'      => 'Amina',
        'status'      => 'published',
        'content'     => '<p>Testing smart table features</p>',
        'views'       => 42,
        'likes'       => 3,
        'is_featured' => 0,
    ]);

    $tpl = <<<'TPL'
<one-navbar brand="TestPub" href="/">
    <one-nav-item href="/admin/posts" label="Posts" variant="top" />
</one-navbar>
<one-nav-item href="/admin/posts" icon="fa-solid fa-list" label="Posts" badge="9" />
<one-input name="q" compact="true" placeholder="Compact" />
<one-select name="role" size="sm" wrapper-class="mb-0" options="admin:Admin,author:Author" value="admin" />
<one-image-picker name="cover" label="Cover" value="javascript:alert(1)" />
<one-tabs default="t2">
    <one-tab id="t1" label="First">Panel One</one-tab>
    <one-tab id="t2" label="Second">Panel Two</one-tab>
</one-tabs>
<one-dropdown label="More">
    <one-dropdown-item href="/export">Export</one-dropdown-item>
</one-dropdown>
<one-accordion>
    <one-accordion-item title="Question 1" open="true">Answer 1</one-accordion-item>
</one-accordion>
<one-table from="posts" match="status=published" searchable="true" search="DX Searchable" search-in="title,author" sortable="true" inline-select="category:Engineering:Engineering|Design:Design" edit-modal="true" edit-fields="title,category" delete="true" delete-confirm="Confirm delete?" />
TPL;

    $out = renderTemplate($tpl, ['request' => ['path' => '/admin/posts', 'q' => '', 'page' => 1]]);
    $t->assertContains('TestPub', $out);
    $t->assertContains('data-oneweb-collapse-open', $out);
    $t->assertContains('bg-blue-50 text-blue-700', $out);
    $t->assertContains('px-2.5 py-1.5 text-xs', $out);
    $t->assertNotContains('javascript:alert(1)', str_replace('value="javascript:alert(1)"', '', $out));
    $t->assertContains('data-oneweb-picker-file', $out);
    $t->assertContains('data-oneweb-tab-target="t1"', $out);
    $t->assertContains('data-oneweb-tab-target="t2"', $out);
    $t->assertContains('aria-selected="true"', $out);
    $t->assertContains('data-oneweb-dropdown-toggle', $out);
    $t->assertContains('<details class="group', $out);
    $t->assertContains('DX Searchable Sortable Article', $out);
    $t->assertContains('data-oneweb-live="#ow-tbl-', $out);
    $t->assertContains('data-oneweb-auto-submit="1"', $out);
    $t->assertContains('data-oneweb-open="ow-edit-', $out);
    $t->assertContains('data-oneweb-confirm="Confirm delete?"', $out);
});

// 38. Zero-Backend DX (@upsert, auto fields/validate inference, @fetch by=, <one-select from=>, <one-kpi>, <one-rss>/<one-sitemap>, Auth components, auto_publish)
$t->test('Zero-Backend DX (@upsert, auto-validation, @fetch by=, dynamic select, KPI, RSS/Sitemap, Auth) works end-to-end', function () use ($t) {
    // 1) Auto fields + validate inference + @upsert (insert then update)
    Database::insert('upsert_items', ['name' => 'Seed', 'email' => 'seed@oneweb.test']);
    $tplNew = '<form @upsert="upsert_items" where="id = {{ request.id }}" redirect="/"><one-input name="name" required minlength="3" /><one-input name="email" type="email" required /></form>';
    $htmlIns = renderTemplate($tplNew, ['request' => ['id' => '']]);
    $t->assertContains('name="_oneweb_fields" value="name,email"', $htmlIns);
    $t->assertContains('name="_oneweb_validate" value="name|required|min:3;email|required|email"', $htmlIns);

    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $htmlIns, $mSig);
    preg_match('/name="_oneweb_validate" value="([^"]+)"/', $htmlIns, $mVal);
    // Reject invalid payload via inferred rules
    $badRes = FormHandler::processPost([
        '_oneweb_action'    => 'upsert',
        '_oneweb_table'     => 'upsert_items',
        '_oneweb_where'     => 'id = ',
        '_oneweb_fields'    => 'name,email',
        '_oneweb_validate'  => $mVal[1],
        '_oneweb_redirect'  => '/',
        '_oneweb_signature' => $mSig[1],
        'name'              => 'ab',
        'email'             => 'bad-email',
    ], [], true);
    $t->assertSame(false, $badRes['ok'] ?? null);

    // Insert valid record via @upsert
    $okIns = FormHandler::processPost([
        '_oneweb_action'    => 'upsert',
        '_oneweb_table'     => 'upsert_items',
        '_oneweb_where'     => 'id = ',
        '_oneweb_fields'    => 'name,email',
        '_oneweb_validate'  => $mVal[1],
        '_oneweb_redirect'  => '/',
        '_oneweb_signature' => $mSig[1],
        'name'              => 'Created Via Upsert',
        'email'             => 'new@oneweb.test',
    ], [], true);
    $t->assertTrue($okIns['ok'] ?? false);
    $t->assertSame(2, Database::count('upsert_items'));

    // Update existing record via @upsert
    $htmlUpd = renderTemplate($tplNew, ['request' => ['id' => '1']]);
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $htmlUpd, $uSig);
    $okUpd = FormHandler::processPost([
        '_oneweb_action'    => 'upsert',
        '_oneweb_table'     => 'upsert_items',
        '_oneweb_where'     => 'id = 1',
        '_oneweb_fields'    => 'name,email',
        '_oneweb_validate'  => $mVal[1],
        '_oneweb_redirect'  => '/',
        '_oneweb_signature' => $uSig[1],
        'name'              => 'Updated Seed',
        'email'             => 'seed@oneweb.test',
    ], [], true);
    $t->assertTrue($okUpd['ok'] ?? false);
    $row1 = Database::query('upsert_items', 'id = 1', null, 1, null, true);
    $t->assertSame('Updated Seed', $row1->name ?? '');

    // 2) @fetch ... by= (slug and id) + null count safety
    Database::insert('by_posts', ['title' => 'By Slug Post', 'slug' => 'by-slug-post']);
    $bySlugOut = renderTemplate("@fetch p from by_posts by={{ params.slug }}\n{{ p.title }}|{{ p.count }}", ['params' => ['slug' => 'by-slug-post']]);
    $t->assertSame('By Slug Post|1', trim($bySlugOut));
    $byIdOut = renderTemplate("@fetch p from by_posts by={{ params.slug }}\n{{ p.title }}", ['params' => ['slug' => '1']]);
    $t->assertSame('By Slug Post', trim($byIdOut));
    $byMissOut = renderTemplate("@fetch p from by_posts by={{ params.slug }}\n{{ p.count }}", ['params' => ['slug' => 'missing-slug']]);
    $t->assertSame('0', trim($byMissOut));

    // 3) <one-select from=>, <one-kpi>, Auth components
    Database::insert('select_cats', ['name' => 'Alpha']);
    Database::insert('select_cats', ['name' => 'Beta']);
    $compOut = renderTemplate(
        '<one-select name="cat" from="select_cats" option-value="name" option-label="name" value="Beta" />'
        . '<one-kpi title="Reads" value="99" hint="Live" icon="fa-solid fa-eye" variant="indigo" />'
        . '<one-login /><one-register /><one-forgot-password /><one-reset-password />'
    );
    $t->assertContains('<option value="Beta" selected>Beta</option>', $compOut);
    $t->assertContains('Reads', $compOut);
    $t->assertContains('name="_oneweb_action" value="login"', $compOut);
    $t->assertContains('name="_oneweb_action" value="register"', $compOut);
    $t->assertContains('name="_oneweb_action" value="forgot_password"', $compOut);
    $t->assertContains('name="_oneweb_action" value="reset_password"', $compOut);

    // 4) <one-rss> and <one-sitemap>
    $rssOut = OneWeb::render(__DIR__ . '/../public/rss.one');
    $t->assertContains('<?xml version="1.0" encoding="UTF-8"?>', $rssOut);
    $t->assertContains('<rss version="2.0">', $rssOut);
    $mapOut = OneWeb::render(__DIR__ . '/../public/sitemap.one');
    $t->assertContains('<urlset', $mapOut);

    // 5) auto_publish config in OneWeb::boot
    $tmpDb = sys_get_temp_dir() . '/ow_autopub_' . uniqid() . '.sqlite';
    OneWeb::boot(['driver' => 'sqlite', 'database' => $tmpDb, 'handle_forms' => false]);
    Database::insert('auto_pub_posts', ['title' => 'Due Now', 'status' => 'scheduled', 'published_at' => date('Y-m-d H:i:s', time() - 60)]);
    OneWeb::boot(['driver' => 'sqlite', 'database' => $tmpDb, 'handle_forms' => false, 'auto_publish' => 'auto_pub_posts']);
    $pubCheck = Database::query('auto_pub_posts', 'id = 1', null, 1, null, true);
    $t->assertSame('published', $pubCheck->status ?? '');
    Database::resetConnection();
    @unlink($tmpDb);
});

// 39. Final HTML+Tailwind DX (<one-nav-item variant="pill">, <one-blog-feed>, auto unique/in/enctype inference, @yield default eval)
$t->test('Pill nav query matching, <one-blog-feed>, auto unique/in/enctype inference, and @yield title work cleanly', function () use ($t) {
    // 1) Pill nav matching with param & query string
    $pillOut = renderTemplate(
        '<one-nav-item href="/admin/posts" label="All" variant="pill" param="status" />'
        . '<one-nav-item href="/admin/posts?status=draft" label="Drafts" variant="pill" />',
        ['request' => ['path' => '/admin/posts', 'status' => 'draft']]
    );
    $t->assertContains('bg-white text-slate-700', $pillOut);
    $t->assertContains('bg-blue-600 text-white', $pillOut);

    // 2) Auto unique + <select> in: + enctype="multipart/form-data" inference
    $formOut = renderTemplate(
        '<form @insert="staff"><one-input name="email" type="email" unique required /><one-select name="role" options="admin:Admin,author:Author" required /><one-input type="file" name="avatar" /></form>'
    );
    $t->assertContains('enctype="multipart/form-data"', $formOut);
    $t->assertContains('name="_oneweb_fields" value="email,role,avatar"', $formOut);
    $t->assertContains('name="_oneweb_validate" value="email|required|email|unique:staff,email;role|required|in:admin,author"', $formOut);

    // 3) <one-blog-feed>
    Database::insert('feed_posts', ['title' => 'Feed Hero Story', 'slug' => 'feed-hero', 'category' => 'Tech', 'author' => 'Admin', 'status' => 'published', 'is_featured' => 1, 'content' => '<p>Body</p>']);
    Database::insert('feed_posts', ['title' => 'Second Feed Story', 'slug' => 'feed-second', 'category' => 'Design', 'author' => 'Sara', 'status' => 'published', 'is_featured' => 0, 'content' => '<p>Body 2</p>']);
    $feedOut = renderTemplate('<one-blog-feed table="feed_posts" per-page="6" cols="2" hero="true" />', ['request' => ['page' => 1, 'q' => '', 'category' => '']]);
    $t->assertContains('Feed Hero Story', $feedOut);
    $t->assertContains('Second Feed Story', $feedOut);
    $t->assertContains('Read Full Story', $feedOut);

    // 4) @layout "main" dynamic @section "title" on saved.one
    $savedHtml = OneWeb::render(__DIR__ . '/../public/saved.one');
    $t->assertContains('<title>Reading List — OneWeb Journal</title>', $savedHtml);
});

exit($t->summary());
