<?php

declare(strict_types=1);

namespace AdsCrawl;

use AdsCrawl\Exception\ApiException;
use AdsCrawl\Exception\ConnectionException;
use AdsCrawl\Exception\ResponseException;
use AdsCrawl\Exception\TimeoutException;
use AdsCrawl\Service\CDPService;
use AdsCrawl\Service\CloudBrowsersService;
use AdsCrawl\Service\SPAService;

final class Client
{
    private const DEFAULT_BASE_URL = 'https://api.adscrawl.net';
    private const DEFAULT_TIMEOUT_MS = 160_000;
    private const MAX_BODY_BYTES = 67_108_864;

    private string $apiKey;
    private string $baseUrl;
    private int $timeoutMs;

    /** @var null|callable(string, string, array<string, string>, ?string, int): HttpResponse */
    private $transport;

    public readonly SPAService $spa;
    public readonly CDPService $cdp;
    public readonly CloudBrowsersService $cloudBrowsers;

    /**
     * Construction never performs a network request.
     *
     * @param null|callable(string, string, array<string, string>, ?string, int): HttpResponse $transport
     */
    public function __construct(
        ?string $apiKey = null,
        ?string $baseUrl = null,
        ?int $timeoutMs = null,
        ?callable $transport = null,
    ) {
        $key = trim($apiKey ?? (string) getenv('ADSCRAWL_API_KEY'));
        if ($key === '') {
            throw new \InvalidArgumentException('Set ADSCRAWL_API_KEY or pass apiKey to Client.');
        }
        if (str_contains($key, "\r") || str_contains($key, "\n")) {
            throw new \InvalidArgumentException('API key must not contain line breaks.');
        }

        $resolvedBaseUrl = $baseUrl;
        if ($resolvedBaseUrl === null || $resolvedBaseUrl === '') {
            $resolvedBaseUrl = getenv('ADSCRAWL_BASE_URL') ?: getenv('ADSCRAWL_API_URL') ?: self::DEFAULT_BASE_URL;
        }
        $this->baseUrl = self::validateBaseUrl($resolvedBaseUrl);

        if ($timeoutMs !== null && $timeoutMs <= 0) {
            throw new \InvalidArgumentException('timeoutMs must be positive.');
        }

        $this->apiKey = $key;
        $this->timeoutMs = $timeoutMs ?? self::DEFAULT_TIMEOUT_MS;
        $this->transport = $transport;
        $this->spa = new SPAService($this);
        $this->cdp = new CDPService($this);
        $this->cloudBrowsers = new CloudBrowsersService($this);
    }

    /** @param array<string, mixed> $options */
    public function html(array $options, ?int $timeoutMs = null): string|array
    {
        self::validateRouting($options);
        if (array_key_exists('formats', $options) && array_key_exists('contentMode', $options)) {
            throw new \InvalidArgumentException('formats and contentMode cannot be combined.');
        }
        if (array_key_exists('formats', $options) || ($options['contentMode'] ?? '') === 'json') {
            return $this->requestJson('POST', '/html', $options, $timeoutMs);
        }
        $body = $this->request('POST', '/html', $options, $timeoutMs);
        if (trim($body) === '') { throw new ResponseException('AdsCrawl returned empty page content.'); }
        return $body;
    }

    public function capture(array $options, ?int $timeoutMs = null): array
    {
        if (empty($options['formats'])) { throw new \InvalidArgumentException('capture requires a nonempty formats list.'); }
        return $this->html($options, $timeoutMs);
    }

    public function markdown(array $options, ?int $timeoutMs = null): string
    {
        return $this->html([...$options, 'contentMode' => 'markdown'], $timeoutMs);
    }

    public function json(array $options, ?int $timeoutMs = null): array
    {
        return $this->html([...$options, 'contentMode' => 'json'], $timeoutMs);
    }

    /** @deprecated Use json(); extracted fields have no fixed article schema. */
    public function article(array $options, ?int $timeoutMs = null): array
    {
        return $this->json($options, $timeoutMs);
    }

    public function screenshotUrl(array $options, ?int $timeoutMs = null): array
    {
        self::validateRouting($options);
        return $this->requestJson('POST', '/screenshot', $options, $timeoutMs, true,
            static fn (array $value): bool => self::hasString($value, 'screenshot'));
    }

    public function screenshot(array $options, ?int $timeoutMs = null): string
    {
        $url = $this->screenshotUrl($options, $timeoutMs)['screenshot'];
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new ResponseException('Invalid screenshot URL.');
        }
        $body = $this->request('GET', '', null, $timeoutMs, false, [$url], absoluteUrl: $url, maxBytes: 8 * 1024 * 1024);
        if (!str_starts_with($body, "\x89PNG\r\n\x1a\n")) { throw new ResponseException('AdsCrawl returned an invalid PNG screenshot.'); }
        return $body;
    }

    public function similarSites(array $options, ?int $timeoutMs = null): array
    {
        $limit = $options['limit'] ?? 10;
        if (!is_int($limit) || $limit < 1 || $limit > 20) { throw new \InvalidArgumentException('limit must be an integer from 1 to 20.'); }
        return $this->requestJson('POST', '/similar-sites', $options, $timeoutMs, true,
            static fn (array $value): bool => self::hasObject($value, 'target') && self::hasList($value, 'candidates'));
    }

    /**
     * @internal Used by service classes.
     * @param null|array<string, mixed> $body
     * @param list<string> $extraSecrets
     */
    public function request(
        string $method,
        string $path,
        ?array $body = null,
        ?int $timeoutMs = null,
        bool $authenticate = true,
        array $extraSecrets = [],
        ?string $absoluteUrl = null,
        array $extraHeaders = [],
        ?string $rawBody = null,
        int $maxBytes = self::MAX_BODY_BYTES,
    ): string {
        $deadline = $timeoutMs ?? $this->timeoutMs;
        if ($deadline <= 0) {
            throw new \InvalidArgumentException('timeoutMs must be positive.');
        }

        $secrets = [$this->apiKey, ...$extraSecrets];
        $payload = null;
        if ($body !== null) {
            self::collectSecrets($body, $secrets);
            try {
                $payload = json_encode((object) $body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            } catch (\JsonException $error) {
                throw new \InvalidArgumentException('Unable to encode the AdsCrawl request as JSON.', 0, $error);
            }
        }

        $headers = [
            'Accept' => '*/*',
            'User-Agent' => 'adscrawl-php/0.2.0',
        ];
        if ($authenticate) {
            $headers['X-API-Key'] = $this->apiKey;
        }
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
        }

        $headers = [...$headers, ...$extraHeaders];
        if ($rawBody !== null) { $payload = $rawBody; }
        $url = $absoluteUrl ?? $this->baseUrl . $path;
        if ($absoluteUrl !== null && $authenticate) { throw new \InvalidArgumentException("External downloads cannot use API authentication."); }
        $transport = $this->transport;
        $response = $transport !== null
            ? $transport($method, $url, $headers, $payload, $deadline)
            : $this->curlRequest($method, $url, $headers, $payload, $deadline, $maxBytes);

        if (!$response instanceof HttpResponse) {
            throw new ResponseException('The custom transport must return an AdsCrawl\\HttpResponse.');
        }
        if (strlen($response->body) > $maxBytes) {
            throw new ResponseException('AdsCrawl response exceeds the size limit.');
        }
        if ($response->status >= 200 && $response->status < 300) {
            return $response->body;
        }

        $decoded = json_decode($response->body, true);
        $errorBody = is_array($decoded) ? $decoded : $response->body;
        $errorBody = self::redactValue($errorBody, $secrets);
        $message = sprintf('AdsCrawl API returned HTTP %d', $response->status);
        $code = $resourceId = $traceId = null;
        if (is_array($errorBody)) {
            $message = is_string($errorBody['error'] ?? null) ? $errorBody['error'] : $message;
            $code = is_string($errorBody['code'] ?? null) ? $errorBody['code'] : null;
            $resourceId = is_string($errorBody['id'] ?? null) ? $errorBody['id'] : null;
            $traceId = is_string($errorBody['traceId'] ?? null) ? $errorBody['traceId'] : null;
        }
        $traceHeader = self::header($response->headers, 'x-trace-id');
        if ($traceHeader !== null && $traceHeader !== '') {
            $traceId = self::redactString($traceHeader, $secrets);
        }
        $requestId = self::header($response->headers, 'x-request-id');

        throw new ApiException(
            substr($message, 0, 2_048),
            $response->status,
            $code,
            $resourceId,
            $traceId,
            $requestId === null ? null : self::redactString($requestId, $secrets),
            $errorBody,
        );
    }

    /**
     * @internal Used by service classes.
     * @param null|array<string, mixed> $body
     * @param null|callable(array<string, mixed>): bool $validate
     * @param list<string> $extraSecrets
     * @return array<string, mixed>
     */
    public function requestJson(
        string $method,
        string $path,
        ?array $body = null,
        ?int $timeoutMs = null,
        bool $authenticate = true,
        ?callable $validate = null,
        array $extraSecrets = [],
        array $extraHeaders = [],
        ?string $rawBody = null,
    ): array {
        $raw = $this->request($method, $path, $body, $timeoutMs, $authenticate, $extraSecrets, extraHeaders: $extraHeaders, rawBody: $rawBody);
        try {
            $value = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ResponseException('AdsCrawl returned invalid or unexpected JSON.');
        }
        if (!is_array($value) || !str_starts_with(ltrim($raw), '{')) {
            throw new ResponseException('AdsCrawl returned invalid or unexpected JSON.');
        }
        if ($validate !== null && !$validate($value)) {
            throw new ResponseException('AdsCrawl returned an unexpected JSON response shape.');
        }

        return $value;
    }

    /** @param array<string, mixed> $settings */
    public static function validateRouting(array $settings): void
    {
        if (array_key_exists('proxy', $settings) && $settings['proxy'] !== null
            && isset($settings['countryCode']) && $settings['countryCode'] !== '') {
            throw new \InvalidArgumentException('proxy and countryCode cannot be combined.');
        }
    }

    public static function encodeId(string $id): string
    {
        if (trim($id) === '' || $id === '.' || $id === '..') {
            throw new \InvalidArgumentException('A non-empty resource id is required.');
        }

        return rawurlencode($id);
    }

    /** @param array<string, mixed> $value */
    public static function hasString(array $value, string $key): bool
    {
        return array_key_exists($key, $value) && is_string($value[$key]);
    }

    /** @param array<string, mixed> $value */
    public static function hasObject(array $value, string $key): bool
    {
        return isset($value[$key]) && is_array($value[$key]) && ($value[$key] === [] || !array_is_list($value[$key]));
    }

    /** @param array<string, mixed> $value */
    public static function hasList(array $value, string $key): bool
    {
        return isset($value[$key]) && is_array($value[$key]) && array_is_list($value[$key]);
    }

    /** @param array<string, mixed> $value */
    public static function isOk(array $value): bool
    {
        return ($value['ok'] ?? false) === true;
    }

    /** @param array<string, mixed> $value */
    public static function hasRuntime(array $value): bool
    {
        $status = is_array($value['runtime'] ?? null) ? ($value['runtime']['status'] ?? null) : null;

        return in_array($status, ['starting', 'running', 'stopping', 'stopped'], true);
    }

    /** @param array<string, mixed> $value */
    public static function isSession(array $value): bool
    {
        return self::hasString($value, 'sessionId')
            && self::hasString($value, 'expiresAt')
            && self::hasString($value, 'cdpBaseUrl');
    }

    /** @return array{scheme: string, host: string, port: ?int, path: string} */
    public function baseUrlParts(): array
    {
        $parts = parse_url($this->baseUrl);

        return [
            'scheme' => (string) $parts['scheme'],
            'host' => (string) $parts['host'],
            'port' => isset($parts['port']) ? (int) $parts['port'] : null,
            'path' => rtrim((string) ($parts['path'] ?? ''), '/'),
        ];
    }

    private static function validateBaseUrl(string $baseUrl): string
    {
        $parts = parse_url($baseUrl);
        if ($parts === false
            || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || ($parts['host'] ?? '') === ''
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('baseUrl must be an HTTP(S) URL without credentials, query, or fragment.');
        }

        return rtrim($baseUrl, '/');
    }

    /**
     * @param array<string, string> $headers
     */
    private function curlRequest(
        string $method,
        string $url,
        array $headers,
        ?string $body,
        int $timeoutMs,
        int $maxBytes,
    ): HttpResponse {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new ConnectionException();
        }

        $responseHeaders = [];
        $responseBody = '';
        $tooLarge = false;
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_CONNECTTIMEOUT_MS => min($timeoutMs, 10_000),
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $length = strlen($line);
                $trimmed = trim($line);
                if ($trimmed === '' || str_starts_with($trimmed, 'HTTP/')) {
                    return $length;
                }
                $parts = explode(':', $trimmed, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return $length;
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$responseBody, &$tooLarge, $maxBytes): int {
                if (strlen($responseBody) + strlen($chunk) > $maxBytes) {
                    $tooLarge = true;
                    return 0;
                }
                $responseBody .= $chunk;

                return strlen($chunk);
            },
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        try {
            $result = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $errno = curl_errno($handle);
            if ($tooLarge) {
                throw new ResponseException('AdsCrawl response exceeds the size limit.');
            }
            if ($result === false) {
                if ($errno === CURLE_OPERATION_TIMEDOUT) {
                    throw new TimeoutException($timeoutMs);
                }
                throw new ConnectionException();
            }

            return new HttpResponse($status, $responseHeaders, $responseBody);
        } finally {
            curl_close($handle);
        }
    }

    /** @param array<string, string> $headers */
    private static function header(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (strtolower($key) === strtolower($name)) {
                return $value;
            }
        }

        return null;
    }

    /** @param list<string> $secrets */
    private static function redactString(string $value, array $secrets): string
    {
        foreach ($secrets as $secret) {
            if ($secret !== '') {
                $value = str_replace($secret, '[REDACTED]', $value);
            }
        }
        $value = preg_replace('/([?&](?:token|controlToken|cdpToken|leaseId|apiKey|api_key)=)[^&#\\s"<>]+/i', '$1[REDACTED]', $value) ?? $value;

        return preg_replace('/(\\b(?:https?|socks5):\\/\\/)[^\\s\\/@]+:[^\\s\\/@]+@/i', '$1[REDACTED]@', $value) ?? $value;
    }

    /** @param list<string> $secrets */
    private static function redactValue(mixed $value, array $secrets): mixed
    {
        if (is_string($value)) {
            return self::redactString($value, $secrets);
        }
        if (!is_array($value)) {
            return $value;
        }

        $result = [];
        foreach ($value as $key => $item) {
            $normalized = is_string($key) ? strtolower(str_replace(['-', '_'], '', $key)) : '';
            if (in_array($normalized, [
                'apikey', 'xapikey', 'authorization', 'password', 'username', 'cookie', 'cookies',
                'token', 'controltoken', 'cdptoken', 'leaseid', 'connectionid', 'websocketdebuggerurl', 'cdpbaseurl', 'controlurl', 'connecturl',
            ], true)) {
                $result[$key] = '[REDACTED]';
            } else {
                $result[$key] = self::redactValue($item, $secrets);
            }
        }

        return $result;
    }

    /**
     * @param array<mixed> $value
     * @param list<string> $secrets
     */
    private static function collectSecrets(array $value, array &$secrets): void
    {
        foreach ($value as $key => $item) {
            if ($key === 'cookies' && is_array($item)) {
                foreach ($item as $cookie) {
                    if (is_array($cookie) && is_string($cookie['value'] ?? null) && $cookie['value'] !== '') {
                        $secrets[] = $cookie['value'];
                    }
                }
            }
            if (is_string($key)
                && in_array(strtolower($key), ['password', 'username', 'token', 'controltoken', 'cdptoken', 'leaseid'], true)
                && is_string($item) && $item !== '') {
                $secrets[] = $item;
            }
            if (is_array($item)) {
                self::collectSecrets($item, $secrets);
            }
        }
    }
}
