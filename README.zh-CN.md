<p align="center">
  <a href="https://www.adscrawl.net/?utm_source=github&utm_medium=sdk&utm_campaign=adscrawl-php">
    <img src="assets/adscrawl-logo.svg" alt="AdsCrawl" width="360" />
  </a>
</p>

<p align="center"><strong>真实浏览器、结构化提取、截图与自动化。</strong></p>

<h1 align="center">PHP SDK</h1>

把 URL 转换为浏览器渲染后的 HTML、Markdown、结构化数据或 PNG 截图；也可以创建远程 CDP 会话和管理持久云浏览器。

[官网](https://www.adscrawl.net/?utm_source=github&utm_medium=sdk&utm_campaign=adscrawl-php) · [API 文档](https://www.adscrawl.net/docs/) · [获取 API Key](https://app.adscrawl.net/register/?utm_source=packagist&utm_medium=sdk&utm_campaign=adscrawl-php) · [English](./README.md)

- 支持 PHP 8.1+，运行时只依赖标准 JSON 与 cURL 扩展。
- 支持 HTTP 超时、响应结构校验和错误信息凭据脱敏。
- 参数数组与 HTTP API、TypeScript SDK 使用相同的 camelCase 字段。
- 对计费请求和浏览器创建请求不会自动重试。

## 安装

```bash
composer require adscrawl/adscrawl
```

## 第一个请求

[注册账号](https://app.adscrawl.net/register/?utm_source=packagist&utm_medium=sdk&utm_campaign=adscrawl-php)，创建 API Key，并在服务端环境变量中设置 `ADSCRAWL_API_KEY`。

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

也可以使用 `new Client(apiKey: '...')`。API Key 应只保存在服务端。仓库中有完整可运行的 [Markdown](./examples/markdown.php)、[截图](./examples/screenshot.php)、[结构化提取](./examples/extract.php)、[指纹检测](./examples/fingerprint.php)、[CDP](./examples/cdp.php) 和 [云浏览器](./examples/cloud-browser.php) 示例。

## 渲染内容与截图

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$html = $client->html(['url' => 'https://www.adscrawl.net']);
$article = $client->article(['url' => 'https://www.adscrawl.net']);
echo $article['title'] . "\n" . $article['textContent'];

$png = $client->screenshot([
    'url' => 'https://www.adscrawl.net',
    'viewport' => ['width' => 1440, 'height' => 900],
    'fullPage' => true,
    'waitUntil' => 'load',
]);
file_put_contents('page.png', $png);
```

`html()` 返回 HTML，`markdown()` 返回 Markdown，`article()` 返回关联数组，`screenshot()` 返回 PNG 字节。页面参数支持视口、语言、Cookie、自定义 `proxy`、托管 `countryCode`、浏览器指纹、服务端 `timeoutMs` 与导航 `waitUntil`。自定义代理和托管国家线路不能同时使用。

## 代理与指纹：BrowserScan 截图

AdsCrawl 使用真实浏览器，并支持配置线路和浏览器指纹。以下完整示例默认使用 `GLOBAL` 托管线路；设置代理环境变量后则使用自定义代理。示例访问 [BrowserScan](https://www.browserscan.net/) 并保存返回截图。同一套浏览器流程也可访问和渲染 [Pixelscan](https://pixelscan.net/) 与 [IPhey](https://iphey.com/)，可从返回页面查看网站当前的检测结果。

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$server = getenv('ADSCRAWL_PROXY_SERVER') ?: null;
$username = getenv('ADSCRAWL_PROXY_USERNAME') ?: null;
$password = getenv('ADSCRAWL_PROXY_PASSWORD') ?: null;
if (($username === null) !== ($password === null)) {
    throw new RuntimeException('代理用户名和密码必须同时设置。');
}
if ($server === null && ($username !== null || $password !== null)) {
    throw new RuntimeException('使用代理凭据时必须设置 ADSCRAWL_PROXY_SERVER。');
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
], timeoutMs: 75_000);
file_put_contents('browserscan.png', $png);
```

可运行 `php examples/fingerprint.php`。也可以把检测网站 URL 和输出路径作为参数传入。示例不会把自定义代理和托管线路组合使用。

## 结构化提取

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

## 远程 CDP 浏览器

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
    // 使用兼容 CDP 的 PHP 库连接 $session['cdpBaseUrl']。
} finally {
    $client->cdp->close($session['sessionId']);
}
```

`$client->cdp->list()` 返回活动会话。`getVersion()` 会校验会话 Token URL，并且不会把 API Key 转发到数据端点。CDP 连接 URL 含有密钥，请勿写入日志。

## 持久云浏览器

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$launched = $client->cloudBrowsers->launch([
    'proxy' => ['server' => getenv('ADSCRAWL_PROXY_SERVER')],
    'tabs' => ['https://www.adscrawl.net'],
]);
$browserId = $launched['id'];
try {
    $profile = $client->cloudBrowsers->get($browserId);
    echo $profile['runtime']['status'];
} finally {
    $client->cloudBrowsers->stop($browserId);
}
```

使用 API Key 启动或快速创建云浏览器时，每次都必须传顶层自定义代理。返回 `stopping` 表示仍在关闭，需要轮询 `get()` 直到状态为 `stopped`。快速创建失败时，`ApiException::$resourceId` 可能包含需要清理的浏览器 ID。

## 配置与错误处理

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use AdsCrawl\Client;
use AdsCrawl\Exception\ApiException;
use AdsCrawl\Exception\TimeoutException;

$client = new Client(baseUrl: 'https://api.adscrawl.net', timeoutMs: 90_000);
try {
    echo $client->markdown(
        ['url' => 'https://www.adscrawl.net', 'timeoutMs' => 60_000],
        timeoutMs: 75_000,
    );
} catch (ApiException $error) {
    echo $error->status . ' ' . $error->apiCode . ' ' . $error->traceId;
} catch (TimeoutException) {
    echo '重试前请先检查远程会话。';
}
```

API Key 默认读取 `ADSCRAWL_API_KEY`。基础 URL 依次读取 `ADSCRAWL_BASE_URL`、`ADSCRAWL_API_URL`，最后使用 `https://api.adscrawl.net`。错误类型包括 `ApiException`、`TimeoutException`、`ConnectionException` 和 `ResponseException`。API 错误响应会进行凭据脱敏。HTTP 超时包含读取响应体的时间。SDK 不会自动重试请求。

## 开发与发布

```bash
composer validate --strict
composer check
```

测试使用本地模拟响应，不消耗 AdsCrawl 额度。Packagist 版本来自不可变 Git 标签，发布说明见 [RELEASING.md](./RELEASING.md)。

## 许可证

MIT
