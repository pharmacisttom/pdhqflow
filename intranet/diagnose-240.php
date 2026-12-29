<?php

declare(strict_types=1);

// Run from the server terminal only. Never expose diagnostic output over HTTP.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

echo 'PHP: '.PHP_VERSION.(PHP_VERSION_ID >= 80200 ? ' OK' : ' requires 8.2+').PHP_EOL;
foreach (['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'xml'] as $extension) {
    echo $extension.': '.(extension_loaded($extension) ? 'OK' : 'MISSING').PHP_EOL;
}
foreach (['.env', 'vendor/autoload.php', 'bootstrap/app.php'] as $file) {
    echo $file.': '.(is_readable(__DIR__.'/'.$file) ? 'READABLE' : 'MISSING/UNREADABLE').PHP_EOL;
}
foreach (['storage', 'storage/framework', 'storage/logs', 'bootstrap/cache'] as $dir) {
    echo $dir.': '.(is_writable(__DIR__.'/'.$dir) ? 'WRITABLE' : 'NOT WRITABLE').PHP_EOL;
}
if (!is_readable(__DIR__.'/vendor/autoload.php') || !is_readable(__DIR__.'/bootstrap/app.php')) {
    exit(1);
}
try {
    require __DIR__.'/vendor/autoload.php';
    $app = require __DIR__.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    echo 'Laravel bootstrap: OK'.PHP_EOL;
    echo 'APP_KEY: '.(config('app.key') ? 'SET' : 'MISSING').PHP_EOL;
    echo 'Database driver: '.config('database.default').PHP_EOL;
} catch (Throwable $error) {
    $message = $error->getMessage();
    $reason = match (true) {
        str_contains($message, 'Intranet configuration incomplete') => 'Check production flow settings in .env and cached config',
        str_contains($message, 'Unsupported environment') => 'Check APP_ENV and flow settings',
        str_contains($message, 'Deployed intranet requires') => 'Check production database and debug settings',
        str_contains($message, 'Permission denied') => 'Check storage and bootstrap/cache permissions',
        default => 'Check the latest Laravel and Apache error logs locally',
    };
    echo 'Laravel bootstrap: FAILED ('.get_class($error).')'.PHP_EOL;
    echo $reason.PHP_EOL;
    exit(1);
}
