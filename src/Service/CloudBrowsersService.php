<?php

declare(strict_types=1);

namespace AdsCrawl\Service;

use AdsCrawl\Client;

final class CloudBrowsersService
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function list(array $options = [], ?int $timeoutMs = null): array
    {
        $query = [];
        if (isset($options['page'])) {
            $query['page'] = $options['page'];
        }
        if (isset($options['pageSize'])) {
            $query['pageSize'] = $options['pageSize'];
        }
        foreach (['remark', 'status', 'region'] as $key) { if (isset($options[$key])) { $query[$key] = $options[$key]; } }
        $encoded = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        foreach ($options['id'] ?? [] as $id) { $encoded .= ($encoded === '' ? '' : '&') . 'id=' . rawurlencode($id); }
        $path = '/cloud-browsers' . ($encoded === '' ? '' : '?' . $encoded);

        return $this->client->requestJson(
            'GET',
            $path,
            null,
            $timeoutMs,
            true,
            static function (array $value): bool {
                if (!Client::isOk($value) || !Client::hasList($value, 'data') || !Client::hasObject($value, 'pagination')) {
                    return false;
                }
                foreach (['limit', 'runningLimit', 'runningCount'] as $key) {
                    if (!isset($value[$key]) || !is_int($value[$key])) {
                        return false;
                    }
                }
                foreach ($value['data'] as $browser) {
                    if (!is_array($browser) || !Client::hasString($browser, 'id')
                        || !Client::hasRuntime($browser)) {
                        return false;
                    }
                }

                return true;
            },
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function create(array $options = [], ?int $timeoutMs = null): array
    {
        if (is_array($options['browserSettings'] ?? null)) {
            Client::validateRouting($options['browserSettings']);
        }

        return $this->client->requestJson(
            'POST',
            '/cloud-browsers',
            $options,
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::isOk($value) && Client::hasString($value, 'id'),
        );
    }

    /** @return array<string, mixed> */
    public function get(string $browserId, ?int $timeoutMs = null): array
    {
        $id = Client::encodeId($browserId);

        return $this->client->requestJson(
            'GET',
            '/cloud-browsers/' . $id,
            null,
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::hasString($value, 'id')
                && Client::hasRuntime($value),
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function start(string $browserId, array $options = [], ?int $timeoutMs = null): array
    {
        $id = Client::encodeId($browserId);
        if (array_intersect(['proxy', 'cookies', 'fingerprint'], array_keys($options))) {
            throw new \InvalidArgumentException('Save proxy, cookies and fingerprint in browserSettings using create/update before start.');
        }

        return $this->client->requestJson(
            'POST',
            '/cloud-browsers/' . $id . '/start',
            $options,
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::isOk($value) && Client::hasRuntime($value),
        );
    }

    /** @return array<string, mixed> */
    public function stop(string $browserId, ?int $timeoutMs = null): array
    {
        $id = Client::encodeId($browserId);

        return $this->client->requestJson(
            'POST',
            '/cloud-browsers/' . $id . '/stop',
            null,
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::isOk($value) && Client::hasRuntime($value),
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function launch(array $options, ?int $timeoutMs = null): array
    {
        throw new \InvalidArgumentException('Cloud browser launch was removed (CLOUD_BROWSER_LAUNCH_REMOVED). Use create(), then start(id).');
    }

    public function update(string $id, array $options, ?int $timeoutMs = null): array
    {
        if (is_array($options['browserSettings'] ?? null)) { Client::validateRouting($options['browserSettings']); }
        return $this->client->requestJson('PATCH', '/cloud-browsers/' . Client::encodeId($id), $options, $timeoutMs, true, [Client::class, 'isOk']);
    }

    public function delete(string $id, ?int $timeoutMs = null): array
    {
        return $this->client->requestJson('DELETE', '/cloud-browsers/' . Client::encodeId($id), null, $timeoutMs, true, [Client::class, 'isOk']);
    }

    public function cdpEndpoint(string $id, string $sessionId, ?int $timeoutMs = null): array
    {
        return $this->client->requestJson('GET', self::filePath($id, $sessionId) . '/cdp-endpoint', null, $timeoutMs, true,
            static fn (array $v): bool => Client::isOk($v) && Client::hasString($v, 'webSocketDebuggerUrl'));
    }

    public function uploadFile(string $id, string $sessionId, array $lease, string $name, string $bytes, ?int $timeoutMs = null): array
    {
        if (strlen($name) < 1 || strlen($name) > 240 || preg_match('//u', $name) !== 1 || trim($name) !== $name || in_array($name, ['.', '..'], true) || preg_match('~[/\\\\\x00-\x1f\x7f]~', $name)) {
            throw new \InvalidArgumentException('Invalid upload filename.');
        }
        if (strlen($bytes) > 32 * 1024 * 1024) { throw new \InvalidArgumentException('Upload exceeds 32 MiB.'); }
        $headers = [...self::leaseHeaders($lease), 'Content-Type' => 'application/octet-stream', 'Content-Length' => (string) strlen($bytes), 'X-Cloud-File-Name' => rawurlencode($name)];
        return $this->client->requestJson('POST', self::filePath($id, $sessionId) . '/files', null, $timeoutMs, true,
            static fn (array $v): bool => Client::hasString($v, 'fileId') && is_int($v['size'] ?? null), array_values($lease), $headers, $bytes);
    }

    public function listDownloads(string $id, string $sessionId, array $lease, ?int $timeoutMs = null): array
    {
        return $this->client->requestJson('GET', self::filePath($id, $sessionId) . '/downloads', null, $timeoutMs, true,
            static fn (array $v): bool => Client::hasList($v, 'downloads'), array_values($lease), self::leaseHeaders($lease));
    }

    public function downloadFile(string $id, string $sessionId, string $fileId, array $lease, ?int $timeoutMs = null): string
    {
        return $this->client->request('GET', self::filePath($id, $sessionId) . '/downloads/' . Client::encodeId($fileId) . '/content', null, $timeoutMs, true, array_values($lease),
            extraHeaders: self::leaseHeaders($lease), maxBytes: 128 * 1024 * 1024);
    }

    private static function filePath(string $id, string $sessionId): string
    {
        return '/cloud-browsers/' . Client::encodeId($id) . '/sessions/' . Client::encodeId($sessionId);
    }

    private static function leaseHeaders(array $lease): array
    {
        if (empty($lease['cdpToken']) || preg_match('/[\r\n]/', $lease['cdpToken']) || !preg_match('/^[a-f0-9]{32}$/D', $lease['connectionId'] ?? '') || !preg_match('/^[a-f0-9]{32}$/D', $lease['leaseId'] ?? '')) {
            throw new \InvalidArgumentException('Invalid CDP file lease.');
        }
        return ['X-Cloud-CDP-Token' => $lease['cdpToken'], 'X-Cloud-CDP-Connection' => $lease['connectionId'], 'X-Cloud-CDP-Lease' => $lease['leaseId']];
    }
}
