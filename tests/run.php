<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use AdsCrawl\Client;
use AdsCrawl\Exception\ApiException;
use AdsCrawl\Exception\ResponseException;
use AdsCrawl\HttpResponse;

$tests = [];

function test(string $name, callable $run): void
{
    global $tests;
    $tests[$name] = $run;
}

function assertSameValue(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message !== '' ? $message : sprintf(
            "Expected %s, got %s",
            var_export($expected, true),
            var_export($actual, true),
        ));
    }
}

function assertTrue(bool $value, string $message = 'Expected true'): void
{
    if (!$value) {
        throw new RuntimeException($message);
    }
}

function assertThrows(string $class, callable $run, ?string $contains = null): Throwable
{
    try {
        $run();
    } catch (Throwable $error) {
        if (!$error instanceof $class) {
            throw new RuntimeException(sprintf('Expected %s, got %s: %s', $class, $error::class, $error->getMessage()));
        }
        if ($contains !== null && !str_contains($error->getMessage(), $contains)) {
            throw new RuntimeException(sprintf('Expected error containing %s, got %s', $contains, $error->getMessage()));
        }
        return $error;
    }
    throw new RuntimeException(sprintf('Expected %s to be thrown', $class));
}

test('content, article, and screenshot requests', static function (): void {
    $requests = [];
    $transport = static function (string $method, string $url, array $headers, ?string $body, int $timeoutMs) use (&$requests): HttpResponse {
        $payload = $body === null ? null : json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        $requests[] = compact('method', 'url', 'headers', 'payload', 'timeoutMs');
        $path = parse_url($url, PHP_URL_PATH);
        if ($path === '/html' && $payload['contentMode'] === 'markdown') {
            return new HttpResponse(200, [], '# AdsCrawl');
        }
        if ($path === '/html' && $payload['contentMode'] === 'json') {
            return new HttpResponse(200, [], '{"title":"AdsCrawl","content":"<p>x</p>","textContent":"x","length":1}');
        }
        if ($path === '/screenshot') { return new HttpResponse(200, [], '{"screenshot":"https://images.example/page.png"}'); }
        if ($path === '/page.png') {
            assertTrue(!isset($headers['X-API-Key']));
            return new HttpResponse(200, [], "\x89PNG\r\n\x1a\nbody");
        }
        throw new RuntimeException('Unexpected request: ' . $url);
    };

    $client = new Client(apiKey: 'test-key', baseUrl: 'https://api.example.test', transport: $transport);
    assertSameValue('# AdsCrawl', $client->markdown(['url' => 'https://www.adscrawl.net']));
    assertSameValue('AdsCrawl', $client->article(['url' => 'https://www.adscrawl.net'])['title']);
    assertTrue(str_starts_with($client->screenshot(['url' => 'https://www.adscrawl.net']), "\x89PNG"));
    assertSameValue(4, count($requests));
    assertSameValue('test-key', $requests[0]['headers']['X-API-Key']);
    assertSameValue('https://www.adscrawl.net', $requests[0]['payload']['url']);
    assertSameValue(160_000, $requests[0]['timeoutMs']);
});

test('routing, cloud proxy, and resource id validation', static function (): void {
    $client = new Client(
        apiKey: 'test-key',
        transport: static fn (): HttpResponse => throw new RuntimeException('Unexpected network request'),
    );
    assertThrows(
        InvalidArgumentException::class,
        static fn () => $client->markdown([
            'url' => 'https://www.adscrawl.net',
            'proxy' => ['server' => 'http://proxy.test:8080'],
            'countryCode' => 'US',
        ]),
        'cannot be combined',
    );
    assertThrows(InvalidArgumentException::class, static fn () => $client->cloudBrowsers->launch([]), 'launch was removed');
    assertThrows(InvalidArgumentException::class, static fn () => $client->cdp->close('..'));
});

test('CDP discovery validates the token URL and omits the API key', static function (): void {
    $calls = [];
    $session = [
        'sessionId' => 'session/1',
        'expiresAt' => '2026-09-28T12:00:00Z',
        'cdpBaseUrl' => 'https://api.example.test/cdp/sessions/session%2F1?token=secret-token',
    ];
    $transport = static function (string $method, string $url, array $headers, ?string $body, int $timeoutMs) use (&$calls, $session): HttpResponse {
        $calls[] = compact('method', 'url', 'headers');
        $path = parse_url($url, PHP_URL_PATH);
        if ($path === '/cdp/sessions' && $method === 'POST') {
            return new HttpResponse(200, [], json_encode($session, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        }
        if ($path === '/cdp/sessions/session%2F1/json/version') {
            assertTrue(!isset($headers['X-API-Key']), 'API key reached the data-token endpoint');
            assertSameValue('secret-token', parse_url($url, PHP_URL_QUERY) === null ? null : 'secret-token');
            return new HttpResponse(200, [], '{"Browser":"Chrome/136","webSocketDebuggerUrl":"wss://example.test/devtools"}');
        }
        if ($path === '/cdp/sessions/session%2F1' && $method === 'DELETE') {
            return new HttpResponse(200, [], '{"ok":true}');
        }
        throw new RuntimeException('Unexpected request: ' . $url);
    };

    $client = new Client(apiKey: 'test-key', baseUrl: 'https://api.example.test', transport: $transport);
    $created = $client->cdp->create();
    assertSameValue('Chrome/136', $client->cdp->getVersion($created)['Browser']);
    assertSameValue(true, $client->cdp->close($created['sessionId'])['ok']);
    $created['cdpBaseUrl'] = 'https://other.test/cdp/sessions/session%2F1?token=secret-token';
    assertThrows(InvalidArgumentException::class, static fn () => $client->cdp->getVersion($created), 'must belong');
});

test('API errors redact API, proxy, and response secrets', static function (): void {
    $transport = static fn (): HttpResponse => new HttpResponse(
        400,
        ['X-Trace-Id' => 'trace-test-key'],
        '{"error":"bad test-key password-secret","code":"BAD_REQUEST","id":"browser-1","password":"password-secret","url":"https://x.test/?token=token-secret"}',
    );
    $client = new Client(apiKey: 'test-key', transport: $transport);
    $error = assertThrows(ApiException::class, static fn () => $client->html([
        'url' => 'https://example.com', 'proxy' => [
            'server' => 'http://proxy.test:8080',
            'username' => 'user-secret',
            'password' => 'password-secret',
        ],
    ]));
    assertSameValue(400, $error->status);
    assertSameValue('BAD_REQUEST', $error->apiCode);
    assertSameValue('browser-1', $error->resourceId);
    assertSameValue('trace-[REDACTED]', $error->traceId);
    $serialized = json_encode($error->body, JSON_THROW_ON_ERROR);
    foreach (['test-key', 'password-secret', 'token-secret'] as $secret) {
        assertTrue(!str_contains($error->getMessage() . $serialized . $error->traceId, $secret), 'Leaked ' . $secret);
    }
});

test('SPA and cloud endpoints validate expected response shapes', static function (): void {
    $launchTimeout = null;
    $transport = static function (string $method, string $url, array $headers, ?string $body, int $timeoutMs) use (&$launchTimeout): HttpResponse {
        $path = parse_url($url, PHP_URL_PATH);
        if ($path === '/spa-extract/templates') {
            return new HttpResponse(200, [], '{"templates":[{"id":"x","name":"X"}]}');
        }
        if ($path === '/spa-extract') {
            return new HttpResponse(200, [], '{"mode":"extract","page":{"url":"https://www.adscrawl.net","title":"AdsCrawl"},"data":{"title":"AdsCrawl"},"missingFields":[]}');
        }
        if ($path === '/cloud-browsers/browser-1/start') {
            $launchTimeout = $timeoutMs;
            return new HttpResponse(200, [], '{"ok":true,"id":"browser-1","source":"launch","deleteOnStop":false,"runtime":{"status":"running"}}');
        }
        throw new RuntimeException('Unexpected request: ' . $url);
    };
    $client = new Client(apiKey: 'test-key', transport: $transport);
    assertSameValue('x', $client->spa->templates()['templates'][0]['id']);
    assertSameValue('AdsCrawl', $client->spa->extract([
        'url' => 'https://www.adscrawl.net',
        'fields' => ['title' => ['source' => 'dom', 'selector' => 'h1', 'value' => 'text']],
    ])['data']['title']);
    assertSameValue('running', $client->cloudBrowsers->start('browser-1')['runtime']['status']);
    assertSameValue(160_000, $launchTimeout);
});

test('unexpected JSON response shapes fail closed', static function (): void {
    $client = new Client(
        apiKey: 'test-key',
        transport: static fn (): HttpResponse => new HttpResponse(200, [], '[]'),
    );
    assertThrows(ResponseException::class, static fn () => $client->article(['url' => 'https://www.adscrawl.net']), 'JSON');
});

require __DIR__ . '/contracts.php';

$failures = 0;
foreach ($tests as $name => $run) {
    try {
        $run();
        fwrite(STDOUT, "PASS {$name}\n");
    } catch (Throwable $error) {
        ++$failures;
        fwrite(STDERR, "FAIL {$name}\n{$error}\n");
    }
}

if ($failures > 0) {
    fwrite(STDERR, sprintf("%d test(s) failed.\n", $failures));
    exit(1);
}

fwrite(STDOUT, sprintf("%d tests passed.\n", count($tests)));
