<?php

declare(strict_types=1);

use FireflyIII\Support\Property\LegacyPropertyImport;
use FireflyIII\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;

require dirname(__DIR__) . '/vendor/autoload.php';
$app = require dirname(__DIR__) . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (3 !== $argc || '--apply' !== $argv[2]) {
    fwrite(STDERR, "Usage: php bin/hesabdar-import.php <owner-id> --apply < workspace.json\n");
    exit(64);
}
try {
    $raw = stream_get_contents(STDIN, 32 * 1024 * 1024);
    $backup = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
    $owner = User::query()->findOrFail((int) $argv[1]);
    Auth::setUser($owner);
    $result = $app->make(LegacyPropertyImport::class)->import($owner, $backup);
    fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Import aborted: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
