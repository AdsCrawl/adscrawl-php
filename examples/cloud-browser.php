<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use AdsCrawl\Client;

$proxyServer = getenv('ADSCRAWL_PROXY_SERVER');
if ($proxyServer === false || $proxyServer === '') {
    throw new RuntimeException('Set ADSCRAWL_PROXY_SERVER before running this example.');
}

$client = new Client();
$launched = $client->cloudBrowsers->launch([
    'proxy' => ['server' => $proxyServer],
    'tabs' => ['https://www.adscrawl.net'],
]);
$browserId = $launched['id'];
try {
    $profile = $client->cloudBrowsers->get($browserId);
    echo $profile['id'] . ' ' . $profile['runtime']['status'] . "\n";
} finally {
    $client->cloudBrowsers->stop($browserId);
}
