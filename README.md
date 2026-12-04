<p align="center">
  <a href="https://www.adscrawl.net/?utm_source=github&utm_medium=sdk&utm_campaign=adscrawl-php">
    <img src="assets/adscrawl-logo.svg" alt="AdsCrawl" width="360" />
  </a>
</p>

<p align="center"><strong>Real browsers. Structured extraction. Screenshots and automation.</strong></p>

<h1 align="center">PHP SDK</h1>

Turn a URL into rendered HTML, readable Markdown, structured data, or a PNG screenshot. Open remote CDP sessions and manage persistent cloud browsers with the same API as the TypeScript, Python, and Go SDKs.

[Website](https://www.adscrawl.net/?utm_source=github&utm_medium=sdk&utm_campaign=adscrawl-php) · [API documentation](https://www.adscrawl.net/docs/) · [Get an API key](https://app.adscrawl.net/register/?utm_source=packagist&utm_medium=sdk&utm_campaign=adscrawl-php) · [中文](./README.zh-CN.md)

- PHP 8.1+ with only the standard JSON and cURL extensions.
- Explicit HTTP deadlines, checked response shapes, and credential-redacted errors.
- Request arrays use the HTTP API's camelCase field names.
- No automatic retries of metered requests or browser creation.


> This branch targets 0.2.0. Build/install this checkout until the registry release is available. Published 0.1.0 does not support the current screenshot, JSON and cloud-browser contracts. See the [migration guide](./MIGRATION.md).

## Install

```bash
composer require adscrawl/adscrawl
```

## Your first request

[Create an account](https://app.adscrawl.net/register/?utm_source=packagist&utm_medium=sdk&utm_campaign=adscrawl-php), create an API key, and set `ADSCRAWL_API_KEY` in your server environment.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$markdown = $client->markdown([
    'url' => 'https://www.adscrawl.net',
    'waitUntil' => 'domcontentloaded',
]);
echo $markdown;
```

You can also use `new Client(apiKey: '...')`. Keep API keys in server-side code. See the complete runnable examples for [Markdown](./examples/markdown.php), [screenshots](./examples/screenshot.php), [structured extraction](./examples/extract.php), [fingerprints](./examples/fingerprint.php), [CDP](./examples/cdp.php), and [cloud browsers](./examples/cloud-browser.php).

## Rendered content and screenshots

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$html = $client->html(['url' => 'https://www.adscrawl.net']);
$article = $client->json(['url' => 'https://www.adscrawl.net']);
print_r($article);

$png = $client->screenshot([
    'url' => 'https://www.adscrawl.net',
    'viewport' => ['width' => 1440, 'height' => 900],
    'fullPage' => true,
    'waitUntil' => 'load',
]);
file_put_contents('page.png', $png);
```

`html()` returns HTML, `markdown()` returns Markdown, `article()` returns an associative array, and `screenshot()` returns PNG bytes. Page options include viewport, locale, cookies, custom `proxy`, managed `countryCode`, fingerprint, server-side `timeoutMs`, and navigation `waitUntil`. A custom proxy and managed country cannot be combined.

## Proxy and fingerprint: BrowserScan screenshot

AdsCrawl uses real browsers with configurable routing and browser fingerprints. This complete example uses managed `GLOBAL` routing unless proxy environment variables are present, opens [BrowserScan](https://www.browserscan.net/), and saves the returned screenshot. The same browser workflow can access and render [Pixelscan](https://pixelscan.net/) and [IPhey](https://iphey.com/); inspect the returned page for its current result.

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$server = getenv('ADSCRAWL_PROXY_SERVER') ?: null;
$username = getenv('ADSCRAWL_PROXY_USERNAME') ?: null;
$password = getenv('ADSCRAWL_PROXY_PASSWORD') ?: null;
if (($username === null) !== ($password === null)) {
    throw new RuntimeException('Set both proxy username and password, or neither.');
}
if ($server === null && ($username !== null || $password !== null)) {
    throw new RuntimeException('Set ADSCRAWL_PROXY_SERVER with proxy credentials.');
}

$routing = ['countryCode' => 'GLOBAL'];
if ($server !== null) {
    $proxy = ['server' => $server];
    if ($username !== null && $password !== null) {
        $proxy += ['username' => $username, 'password' => $password];
    }
    $routing = ['proxy' => $proxy];
}

$png = $client->screenshot([
    'url' => 'https://www.browserscan.net/',
    ...$routing,
    'viewport' => ['width' => 1440, 'height' => 900],
    'fullPage' => true,
    'waitUntil' => 'networkidle',
    'timeoutMs' => 60_000,
    'userAgentMode' => 'random',
    'userAgentOs' => 'windows',
    'fingerprint' => [
        'webRtc' => 'forward', 'webGl' => 'random', 'webGpu' => 'random',
        'webGlImage' => 'random', 'canvas' => 'random',
        'audioContext' => 'random', 'clientRects' => 'random',
        'speechVoices' => 'random', 'fonts' => 'random',
        'hardware' => 'random', 'doNotTrack' => 'random',
    ],
], timeoutMs: 100_000);
file_put_contents('browserscan.png', $png);
```

Run the included version with `php examples/fingerprint.php`. Pass a detection URL and output path as optional arguments. The example never combines a custom proxy with managed routing.

## Structured extraction

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
print_r($client->spa->templates()['templates']);

$result = $client->spa->extract([
    'url' => 'https://www.adscrawl.net',
    'fields' => [
        'title' => ['source' => 'dom', 'selector' => 'h1', 'value' => 'text', 'required' => true],
    ],
]);
echo $result['data']['title'];

$inspection = $client->spa->inspect(['url' => 'https://www.adscrawl.net']);
print_r($inspection['candidates']);
```

## Remote CDP browsers

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$session = $client->cdp->create([
    'idleTimeoutMs' => 600_000,
    'maxSessionMs' => 3_600_000,
    'browserSettings' => ['viewport' => ['width' => 1440, 'height' => 900]],
]);
try {
    $version = $client->cdp->getVersion($session);
    echo $version['Browser'];
    // Connect a CDP-compatible PHP library to $session['cdpBaseUrl'].
} finally {
    $client->cdp->close($session['sessionId']);
}
```

`$client->cdp->list()` returns active sessions. `getVersion()` validates the session token URL and deliberately omits the API key. CDP connection URLs contain secrets; do not log them.

## Persistent cloud browsers

Create a saved profile, then start it with empty options. Put proxy, cookies and fingerprint settings in `browserSettings` on create/update. The removed `launch` operation now raises a migration error before making a request.

The start response can include both a signed CDP URL and an owner-authenticated Live URL. If `cdpBaseUrl` is null, inspect `cdpErrorCode` and request a new endpoint; do not start another browser. Open Live privately to watch the Agent, complete login or verification, and intervene. Closing Live or CDP does not stop the runtime.

A `stopping` response is pending: poll the profile until `stopped`. Stop retains the profile; delete requires a stopped profile. List and detail responses are summaries and do not guarantee `browserSettings`.

See the [complete create/start/confirmed-stop example](./examples/cloud-browser.php) and [0.2 migration guide](./MIGRATION.md) for filters, CDP endpoint, file leases and multi-format capture.

## Configuration and errors

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AdsCrawl\Client;
use AdsCrawl\Exception\ApiException;
use AdsCrawl\Exception\TimeoutException;

$client = new Client(baseUrl: 'https://api.adscrawl.net', timeoutMs: 160_000);
try {
    echo $client->markdown(
        ['url' => 'https://www.adscrawl.net', 'timeoutMs' => 60_000],
        timeoutMs: 100_000,
    );
} catch (ApiException $error) {
    echo $error->status . ' ' . $error->apiCode . ' ' . $error->traceId;
} catch (TimeoutException) {
    echo 'Inspect remote sessions before retrying.';
}
```

The API key defaults to `ADSCRAWL_API_KEY`; the base URL defaults to `ADSCRAWL_BASE_URL`, then `ADSCRAWL_API_URL`, then `https://api.adscrawl.net`. Errors include `ApiException`, `TimeoutException`, `ConnectionException`, and `ResponseException`. API response bodies are credential-redacted. The HTTP deadline includes response body reading. Requests are not automatically retried.

## Develop and release

```bash
composer validate --strict
composer check
```

Tests use fake responses and consume no AdsCrawl credits. Packagist releases come from immutable Git tags; see [RELEASING.md](./RELEASING.md).

## License

MIT
