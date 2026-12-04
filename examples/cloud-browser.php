<?php

declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
use AdsCrawl\Client;

$client = new Client();
$browserId = $client->cloudBrowsers->create([
    'remark' => 'Agent workflow', 'browserSettings' => ['countryCode' => 'GLOBAL'],
])['id'];
try {
    $result = $client->cloudBrowsers->start($browserId);
    $runtime = $result['runtime'];
    echo $browserId . ' ' . $runtime['status'] . "\n";
    // Use $runtime['cdpBaseUrl'] when non-null; do not log connection URLs.
    // Open $runtime['connectUrl'] privately as the profile owner to intervene.
} finally {
    $end = microtime(true) + 120;
    $result = $client->cloudBrowsers->stop($browserId, 10_000);
    while ($result['runtime']['status'] !== 'stopped' && microtime(true) < $end) {
        sleep(1);
        $result = $client->cloudBrowsers->get($browserId, 10_000);
    }
    if ($result['runtime']['status'] !== 'stopped') {
        throw new RuntimeException('Stop unconfirmed for ' . $browserId . '; inspect the profile and retry stop.');
    }
}
