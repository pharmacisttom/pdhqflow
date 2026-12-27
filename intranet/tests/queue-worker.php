<?php

use App\Services\QueueEngine;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing') {
    exit(1);
}
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$database = realpath($argv[1]);
if (! $database || dirname($database) !== realpath(storage_path('framework/testing')) || ! str_starts_with(basename($database), 'race-')) {
    exit(2);
}
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $database, 'database.connections.sqlite.url' => null, 'session.driver' => 'array']);
DB::purge('sqlite');
$queue = app(QueueEngine::class);
$until = microtime(true) + 8;
touch($database.'.'.$argv[2]);
while (! file_exists($database.'.ready')) {
    if (microtime(true) > $until) {
        exit(3);
    }
    usleep(5000);
}
try {
    $queue->write(fn () => $queue->issue(['hn' => 'TEST-'.$argv[2], 'name' => 'Synthetic', 'point' => 'REG']));
    echo 'allocated';
} catch (HttpException $e) {
    if ($e->getStatusCode() !== 409) {
        throw $e;
    }
    echo 'full';
}
