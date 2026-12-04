<?php

declare(strict_types=1);

use AdsCrawl\Client;
use AdsCrawl\Exception\ResponseException;
use AdsCrawl\HttpResponse;

test('generic JSON, multi-format envelopes and explicit false values', static function (): void {
    $calls = [];
    $client = new Client(apiKey: 'test-key', transport: static function ($method, $url, $headers, $body) use (&$calls): HttpResponse {
        $payload = json_decode($body, true);
        $calls[] = $payload;
        return new HttpResponse(200, [], isset($payload['formats']) ? '{"markdown":"# Example","json":{"products":[]}}' : '{}');
    });
    assertSameValue([], $client->json(['url' => 'https://example.com']));
    $formats = ['markdown', ['type' => 'json', 'prompt' => 'Extract products', 'schema' => ['type' => 'object']]];
    assertSameValue(['markdown' => '# Example', 'json' => ['products' => []]], $client->capture([
        'url' => 'https://example.com', 'formats' => $formats, 'fullPage' => false, 'maxAge' => 0, 'storeInCache' => false,
    ]));
    assertTrue(!isset($calls[1]['contentMode']));
    assertSameValue(false, $calls[1]['storeInCache']);
    assertThrows(InvalidArgumentException::class, static fn () => $client->html(['url' => 'https://example.com', 'formats' => $formats, 'contentMode' => 'json']));
});

test('cloud summaries, filters, saved-profile start and file leases', static function (): void {
    $calls = [];
    $client = new Client(apiKey: 'test-key', transport: static function ($method, $url, $headers, $body) use (&$calls): HttpResponse {
        $calls[] = compact('method', 'url', 'headers', 'body');
        $path = parse_url($url, PHP_URL_PATH);
        $json = match (true) {
            $path === '/cloud-browsers' => '{"ok":true,"data":[{"id":"p","runtime":{"status":"stopped"}}],"pagination":{},"limit":10,"runningLimit":2,"runningCount":0}',
            $path === '/cloud-browsers/p' && $method === 'GET' => '{"id":"p","runtime":{"status":"stopped"}}',
            str_ends_with($path, '/start') => '{"ok":true,"runtime":{"status":"running","cdpBaseUrl":null},"cdpErrorCode":"CLOUD_CDP_UNAVAILABLE"}',
            str_ends_with($path, '/stop') => '{"ok":true,"runtime":{"status":"stopping"}}',
            str_ends_with($path, '/cdp-endpoint') => '{"ok":true,"webSocketDebuggerUrl":"wss://example/cdp?cdpToken=secret"}',
            str_ends_with($path, '/files') => '{"fileId":"f","name":"report Q3.pdf","size":0}',
            str_ends_with($path, '/downloads') => '{"downloads":[]}',
            str_ends_with($path, '/content') => 'download',
            default => '{"ok":true}',
        };
        return new HttpResponse(str_ends_with($path, '/stop') ? 202 : 200, [], $json);
    });
    $cloud = $client->cloudBrowsers;
    assertSameValue(1, count($cloud->list(['id' => ['a', 'b'], 'remark' => 'A B', 'status' => 'stopped', 'region' => 'US'])['data']));
    assertTrue(str_contains($calls[0]['url'], 'id=a&id=b'));
    assertTrue(str_contains($calls[0]['url'], 'remark=A%20B'));
    assertSameValue('p', $cloud->get('p')['id']);
    assertSameValue(null, $cloud->start('p')['runtime']['cdpBaseUrl']);
    assertSameValue('{}', $calls[2]['body']);
    $cloud->update('p', ['browserSettings' => ['countryCode' => 'US'], 'accounts' => []]);
    $cloud->delete('p');
    $cloud->cdpEndpoint('p', 's');
    $lease = ['cdpToken' => 'secret', 'connectionId' => str_repeat('a', 32), 'leaseId' => str_repeat('b', 32)];
    $cloud->uploadFile('p', 's', $lease, 'report Q3.pdf', '');
    $cloud->listDownloads('p', 's', $lease);
    assertSameValue('download', $cloud->downloadFile('p', 's', 'f/1', $lease));
    assertSameValue('0', $calls[6]['headers']['Content-Length']);
    assertSameValue('', $calls[6]['body']);
    assertSameValue('report%20Q3.pdf', $calls[6]['headers']['X-Cloud-File-Name']);
    assertSameValue($lease['leaseId'], $calls[7]['headers']['X-Cloud-CDP-Lease']);
    assertTrue(str_ends_with($calls[8]['url'], '/downloads/f%2F1/content'));
    assertSameValue('stopping', $cloud->stop('p')['runtime']['status']);
    assertThrows(InvalidArgumentException::class, static fn () => $cloud->start('p', ['proxy' => []]));
    assertThrows(InvalidArgumentException::class, static fn () => $cloud->uploadFile('p', 's', $lease, '../file', ''));
});

test('screenshot download rejects invalid URLs, PNG and oversized payloads', static function (): void {
    foreach (['http://images.example/x', 'https://user:pass@images.example/x', 'file:///tmp/x'] as $url) {
        $client = new Client(apiKey: 'test-key', transport: static fn (): HttpResponse => new HttpResponse(200, [], json_encode(['screenshot' => $url])));
        assertThrows(ResponseException::class, static fn () => $client->screenshot(['url' => 'https://example.com']));
    }
    foreach (['invalid PNG', str_repeat('x', 8 * 1024 * 1024 + 1)] as $payload) {
        $client = new Client(apiKey: 'test-key', transport: static fn ($method): HttpResponse => new HttpResponse(200, [], $method === 'POST' ? '{"screenshot":"https://images.example/x"}' : $payload));
        assertThrows(ResponseException::class, static fn () => $client->screenshot(['url' => 'https://example.com']));
    }
});

test('similar sites accepts twenty results and preserves special URLs', static function (): void {
    $result = ['target' => (object) [], 'candidates' => array_fill(0, 20, ['url' => 'https://github.com/AdsCrawl/skills?tab=readme#install', 'score' => 85])];
    $client = new Client(apiKey: 'test-key', transport: static fn (): HttpResponse => new HttpResponse(200, [], json_encode($result)));
    $value = $client->similarSites(['url' => 'https://example.com', 'limit' => 20]);
    assertSameValue(20, count($value['candidates']));
    assertSameValue($result['candidates'][0]['url'], $value['candidates'][0]['url']);
    assertThrows(InvalidArgumentException::class, static fn () => $client->similarSites(['url' => 'https://example.com', 'limit' => 21]));
});
