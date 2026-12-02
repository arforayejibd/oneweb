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

class TestRunner {
    private int $passed = 0;
    private int $failed = 0;
    private array $failures = [];

    public function test(string $name, callable $fn): void {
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

    public function assertSame($expected, $actual, string $msg = ''): void {
        if ($expected !== $actual) {
            throw new \RuntimeException(($msg ? $msg . ' ' : '') . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    public function assertTrue(bool $cond, string $msg = 'Assertion failed'): void {
        if (!$cond) {
            throw new \RuntimeException($msg);
        }
    }

    public function assertContains(string $needle, string $haystack, string $msg = ''): void {
        if (strpos($haystack, $needle) === false) {
            throw new \RuntimeException(($msg ? $msg . ' ' : '') . "Expected string containing '{$needle}', got: " . substr($haystack, 0, 200));
        }
    }

    public function assertNotContains(string $needle, string $haystack, string $msg = ''): void {
        if (strpos($haystack, $needle) !== false) {
            throw new \RuntimeException(($msg ? $msg . ' ' : '') . "Did not expect '{$needle}' in output.");
        }
    }

    public function summary(): int {
        echo "\n========================================\n";
        echo "Results: {$this->passed} passed, {$this->failed} failed\n";
        echo "========================================\n";
        return $this->failed === 0 ? 0 : 1;
    }
}

function renderTemplate(string $source, array $context = [], ?string $viewsDir = null): string {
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
$t->test('Lexer strips template comments and preserves @verbatim / @@ escapes', function() use ($t) {
    $tpl = "{{-- hidden comment --}}\n@verbatim\n{{ raw_mustache }} @if foo\n@endverbatim\n@@if literal";
    $out = renderTemplate($tpl);
    $t->assertNotContains('hidden comment', $out);
    $t->assertContains('{{ raw_mustache }} @if foo', $out);
    $t->assertContains('@if literal', $out);
});

$t->test('Variable XSS auto-escaping vs {!! raw !!} output', function() use ($t) {
    $tpl = '{{ dirty }} | {!! clean !!}';
    $out = renderTemplate($tpl, ['dirty' => '<script>alert(1)</script>', 'clean' => '<strong>Bold</strong>']);
    $t->assertContains('&lt;script&gt;alert(1)&lt;/script&gt;', $out);
    $t->assertContains('<strong>Bold</strong>', $out);
});

// 2. Expression, Precedence, Associativity & Pipe Filters
$t->test('Arithmetic precedence and left-to-right associativity', function() use ($t) {
    $tpl = '{{ 10 - 3 - 2 }}|{{ 2 + 3 * 4 }}|{{ (2 + 3) * 4 }}|{{ a - b | money }}';
    $out = renderTemplate($tpl, ['a' => 1500, 'b' => 250.5]);
    $t->assertSame('5|14|20|1,249.50', $out);
});

$t->test('Pipe filters with arguments (date, limit, default, slug, bangla)', function() use ($t) {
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
$t->test('Conditionals support @elseif and logical operators (&&, ||, !, contains)', function() use ($t) {
    $tpl = '@set score = 85' . "\n"
         . '@if score >= 90' . "\nA"
         . "\n" . '@elseif score >= 80 && active == true' . "\nB"
         . "\n" . '@else' . "\nC\n@endif"
         . '|@if name contains "Web" && !blocked' . "\nOK\n@endif";
    $out = renderTemplate($tpl, ['active' => true, 'name' => 'OneWeb', 'blocked' => false]);
    $t->assertContains('B', $out);
    $t->assertContains('OK', $out);
});

$t->test('Foreach loop metadata and @forelse @empty branch', function() use ($t) {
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
$t->test('Form directives work in any attribute order including @register, fields, and where > comparison', function() use ($t) {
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
$t->test('Database Auto-Schema insert, query, aggregate, update, delete, and pagination', function() use ($t) {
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

$t->test('Template @query {{ request.id }} prevents SQL injection payloads', function() use ($t) {
    Database::insert('accounts', ['username' => 'alice', 'role' => 'user']);
    Database::insert('accounts', ['username' => 'bob', 'role' => 'admin']);

    // Attacker passes "alice OR 1 = 1" or "1 OR 1 = 1" inside request.username
    $tpl = '@query found from accounts where username = {{ request.username }} @endquery{{ found.count }}';
    $out = renderTemplate($tpl, ['request' => ['username' => 'alice OR 1 = 1']]);
    // Must bind strictly as literal parameter, returning 0 instead of dumping all rows!
    $t->assertSame('0', trim($out));
});

$t->test('Database::parseWhereClause handles empty strings and blocks raw SQL injection', function() use ($t) {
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
$t->test('FormHandler validation rules (required, min, max, email, confirmed, unique)', function() use ($t) {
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
$t->test('Layouts, sections, yield, and dynamic [param] route resolution', function() use ($t) {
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
$t->test('ComponentRegistry preserves HTML attributes, old values, and @json outputs valid JSON', function() use ($t) {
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
$t->test('@protect redirects guests, <one-table delete="true"> & <one-pagination> render properly', function() use ($t) {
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

// 10. Official public site templates render cleanly without errors
$t->test('Official public/index.one and public/docs.one render cleanly with v2.0 engine', function() use ($t) {
    $indexHtml = OneWeb::render(__DIR__ . '/../public/index.one');
    $docsHtml = OneWeb::render(__DIR__ . '/../public/docs.one');

    $t->assertContains('Build Dynamic Database Apps', $indexHtml);
    $t->assertContains('step="0.01"', $indexHtml);
    $t->assertContains('OneWeb Developer Reference Guide', $docsHtml);
    $t->assertContains('v2.0', $docsHtml);
    $t->assertNotContains('Bootstrap', $indexHtml);
    $t->assertNotContains('Bootstrap', $docsHtml);
});

// 11. Multi-table JOIN & GROUP BY relational queries
$t->test('Relational JOIN and GROUP BY queries work safely in @fetch and Database::queryOptions', function() use ($t) {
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
$t->test('RBAC @role/@protect role, FormHandler CSRF, Mass Assignment, and Ownership enforcement', function() use ($t) {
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
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) @session_start();
    $_SESSION['user'] = ['id' => 10, 'role' => 'user', 'email' => 'alice@test.com'];

    // Extract hidden inputs from rendered form
    $formHtml = renderTemplate('<form @insert="articles" fields="title" owner="user_id" redirect="/articles"><input name="title"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $formHtml, $sigM);
    $sig = $sigM[1] ?? '';
    $t->assertTrue($sig !== '');

    // Attacker tries to inject role=admin & user_id=999 -> fields="title" filters role, owner="user_id" forces 10
    $res1 = FormHandler::processPost([
        '_oneweb_action'    => 'insert',
        '_oneweb_table'     => 'articles',
        '_oneweb_fields'    => 'title',
        '_oneweb_owner'     => 'user_id',
        '_oneweb_redirect'  => '/articles',
        '_oneweb_signature' => $sig,
        'title'             => 'Alice Post',
        'user_id'           => '999',
        'is_admin'          => '1',
    ], [], true);
    $t->assertTrue($res1['ok'] === true);
    $rows = Database::query('articles', 'title = "Alice Post"');
    $t->assertSame(10, (int)($rows[0]['user_id'] ?? 0));
    $t->assertTrue(!isset($rows[0]['is_admin']));

    // Tampered signature must return 403
    $tampered = FormHandler::processPost([
        '_oneweb_action'    => 'insert',
        '_oneweb_table'     => 'articles',
        '_oneweb_signature' => 'invalid_sig',
        'title'             => 'Hack',
    ], [], true);
    $t->assertSame(403, $tampered['status'] ?? 0);

    // Bob (id=20, role=user) tries to delete Alice's article -> MUST return 403 Forbidden
    $delForm = renderTemplate('<form @delete="articles" where="id = 1" allow="role:admin|owner:user_id" redirect="/articles"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $delForm, $delSigM);
    $delSig = $delSigM[1] ?? '';

    $_SESSION['user'] = ['id' => 20, 'role' => 'user'];
    $bobAttempt = FormHandler::processPost([
        '_oneweb_action'    => 'delete',
        '_oneweb_table'     => 'articles',
        '_oneweb_where'     => 'id = 1',
        '_oneweb_allow'     => 'role:admin|owner:user_id',
        '_oneweb_redirect'  => '/articles',
        '_oneweb_signature' => $delSig,
    ], [], true);
    $t->assertSame(403, $bobAttempt['status'] ?? 0);
    $t->assertSame(1, Database::count('articles'));

    // Admin (id=99, role=admin) deletes Alice's article -> allowed -> 200
    $_SESSION['user'] = ['id' => 99, 'role' => 'admin'];
    $adminAttempt = FormHandler::processPost([
        '_oneweb_action'    => 'delete',
        '_oneweb_table'     => 'articles',
        '_oneweb_where'     => 'id = 1',
        '_oneweb_allow'     => 'role:admin|owner:user_id',
        '_oneweb_redirect'  => '/articles',
        '_oneweb_signature' => $delSig,
    ], [], true);
    $t->assertSame(200, $adminAttempt['status'] ?? 0);
    $t->assertSame(0, Database::count('articles'));
});

// 13. Mailer (@mail directive & form notification) and @http API directive
$t->test('@mail directive, Form email notification, and @http directive work cleanly', function() use ($t) {
    Mailer::setTestMode(true);

    renderTemplate('@mail to="{{ email }}" subject="Hi {{ name }}"' . "\n<p>Welcome!</p>\n@endmail", [
        'email' => 'dev@oneweb.test',
        'name'  => 'Developer'
    ]);

    // Form mail notification
    $contactForm = renderTemplate('<form @insert="inquiries" mail="owner@oneweb.test" mail-subject="Contact from {{ app.name }}" redirect="/contact"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $contactForm, $cSigM);
    preg_match('/name="_oneweb_mail_subject" value="([^"]+)"/', $contactForm, $cSubM);

    $res = FormHandler::processPost([
        '_oneweb_action'       => 'insert',
        '_oneweb_table'        => 'inquiries',
        '_oneweb_mail_to'      => 'owner@oneweb.test',
        '_oneweb_mail_subject' => html_entity_decode($cSubM[1] ?? 'Contact'),
        '_oneweb_redirect'     => '/contact',
        '_oneweb_signature'    => $cSigM[1] ?? '',
        'name'                 => 'Tariq',
        'message'              => 'Love OneWeb!'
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
$t->test('Payment initiation (@pay) and signed callback verification complete order lifecycle', function() use ($t) {
    $payForm = renderTemplate('<form @pay="shop_orders" gateway="sandbox" amount="75.00" currency="USD" redirect="/thanks"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $payForm, $pSigM);

    $init = FormHandler::processPost([
        '_oneweb_action'    => 'pay',
        '_oneweb_table'     => 'shop_orders',
        '_oneweb_gateway'   => 'sandbox',
        '_oneweb_amount'    => '75.00',
        '_oneweb_currency'  => 'USD',
        '_oneweb_redirect'  => '/thanks',
        '_oneweb_signature' => $pSigM[1] ?? '',
        'customer_email'    => 'buyer@oneweb.test',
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
    $t->assertSame(75.0, (float)($order->amount ?? 0));
});

// 15. Live AJAX Reactivity (<form ajax>, live-target, <one-modal>, <one-button open=...>)
$t->test('AJAX forms, live-target inputs, and modal components render declarative attributes', function() use ($t) {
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
$t->test('HMAC signature rejects tampering or stripping of _oneweb_validate and _oneweb_mail_subject', function() use ($t) {
    $regForm = renderTemplate('<form @register="users" fields="name,email,password" validate="name|required;email|required|email;password|required|min:6" redirect="/dashboard"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $regForm, $rSigM);

    // Stripping _oneweb_validate must fail with 403
    $bypassAttempt = FormHandler::processPost([
        '_oneweb_action'    => 'register',
        '_oneweb_table'     => 'users',
        '_oneweb_fields'    => 'name,email,password',
        '_oneweb_redirect'  => '/dashboard',
        '_oneweb_signature' => $rSigM[1] ?? '',
        'name'              => 'Attacker',
        'email'             => 'not-an-email',
        'password'          => '1',
    ], [], true);
    $t->assertSame(403, $bypassAttempt['status'] ?? 0);

    // Valid submission WITH exact _oneweb_validate passes
    $validReg = FormHandler::processPost([
        '_oneweb_action'    => 'register',
        '_oneweb_table'     => 'users',
        '_oneweb_fields'    => 'name,email,password',
        '_oneweb_validate'  => 'name|required;email|required|email;password|required|min:6',
        '_oneweb_redirect'  => '/dashboard',
        '_oneweb_signature' => $rSigM[1] ?? '',
        'name'              => 'Valid User',
        'email'             => 'valid@oneweb.test',
        'password'          => 'secret123',
    ], [], true);
    $t->assertSame(200, $validReg['status'] ?? 0);
});

// 17. Database::update/delete invalid WHERE fails gracefully + Database::existsValue() & unique exceptId
$t->test('Database::update/delete handle malformed WHERE gracefully and existsValue supports exceptId', function() use ($t) {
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
$t->test('Upload security rejects PHP script disguised with .jpg extension', function() use ($t) {
    $tmpPhp = sys_get_temp_dir() . '/fake_img_' . bin2hex(random_bytes(4)) . '.jpg';
    file_put_contents($tmpPhp, '<?php echo "pwned"; ?>');

    $upForm = renderTemplate('<form @insert="photos" redirect="/photos"></form>');
    preg_match('/name="_oneweb_signature" value="([^"]+)"/', $upForm, $uSigM);

    $res = FormHandler::processPost([
        '_oneweb_action'    => 'insert',
        '_oneweb_table'     => 'photos',
        '_oneweb_redirect'  => '/photos',
        '_oneweb_signature' => $uSigM[1] ?? '',
        'title'             => 'Malicious Upload',
    ], [
        'avatar' => [
            'name'     => 'shell.jpg',
            'type'     => 'image/jpeg',
            'tmp_name' => $tmpPhp,
            'error'    => UPLOAD_ERR_OK,
            'size'     => filesize($tmpPhp),
        ]
    ], true);

    @unlink($tmpPhp);
    $t->assertSame(false, $res['ok'] ?? true);
    $t->assertSame(422, $res['status'] ?? 0);
});

// 19. Auth pages (/login, /register, /dashboard) and /counter render cleanly
$t->test('Auth pages (/login, /register, /dashboard) and /counter render cleanly', function() use ($t) {
    $loginHtml = OneWeb::render(__DIR__ . '/../public/login.one', ['auth' => ['check' => false, 'guest' => true, 'user' => null]]);
    $regHtml = OneWeb::render(__DIR__ . '/../public/register.one', ['auth' => ['check' => false, 'guest' => true, 'user' => null]]);
    $counterHtml = OneWeb::render(__DIR__ . '/../public/counter.one');

    $t->assertContains('Sign In', $loginHtml);
    $t->assertContains('Create Account', $regHtml);
    $t->assertContains('one-state="v: 1"', $counterHtml);
    $t->assertContains('name="quantity"', $counterHtml);
    $t->assertContains('mountOneState', $counterHtml);
    $t->assertNotContains('<script>', file_get_contents(__DIR__ . '/../public/counter.one'));

    $qtyStandalone = renderTemplate('<!-- <one-counter> ignored in comment --><one-qty name="adults" value="2" min="1" max="5" />');
    $t->assertContains('one-state="v: 2"', $qtyStandalone);
    $t->assertContains('name="adults"', $qtyStandalone);
    $t->assertContains('v >= 5', $qtyStandalone);

    $dashRedirect = null;
    try {
        OneWeb::render(__DIR__ . '/../public/dashboard.one', ['auth' => ['check' => false, 'guest' => true, 'user' => null]]);
    } catch (\RuntimeException $e) {
        $dashRedirect = $e->getMessage();
    }
    $t->assertSame('ONEWEB_REDIRECT:/login', $dashRedirect);
});

exit($t->summary());
