<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$session = $client->cdp->create([
    'idleTimeoutMs' => 600_000,
    'maxSessionMs' => 3_600_000,
    'browserSettings' => ['viewport' => ['width' => 1440, 'height' => 900]],
]);
try {
    $version = $client->cdp->getVersion($session);
    echo ($version['Browser'] ?? 'Unknown browser') . "\n";
    echo "Connect a CDP-compatible PHP library to session['cdpBaseUrl'].\n";
} finally {
    $client->cdp->close($session['sessionId']);
}
