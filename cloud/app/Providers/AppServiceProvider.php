<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $db = config('database.default');

        if (app()->environment(['local', 'testing'])) {
            $isolated = $db === 'mysql' && config('database.connections.mysql.host') === '127.0.0.1'
                && (int) config('database.connections.mysql.port') === 43841
                && config('database.connections.mysql.database') === 'qflow_cloud_test'
                && ! config('database.connections.mysql.url') && ! config('database.connections.mysql.unix_socket');
            if (config('flow.blocked') || ($db !== 'sqlite' && ! $isolated && ! config('flow.public'))) {
                throw new \RuntimeException('Release locked. Local simulation only.');
            }

            return;
        }

        // Staging / production on the internet-facing VPS. Every requirement below must hold:
        // explicit public switch, HTTPS public URL, debug off, MySQL database and a sync secret.
        if (! config('flow.public')) {
            throw new \RuntimeException('CLOUD_PUBLIC_ENABLED is not set for this environment.');
        }
        if (config('app.debug')) {
            throw new \RuntimeException('APP_DEBUG must be false on the public cloud.');
        }
        if ($db === 'sqlite') {
            throw new \RuntimeException('The public cloud needs the MySQL database (pdhhn_cloud_db).');
        }
        if (! str_starts_with((string) config('app.url'), 'https://')) {
            throw new \RuntimeException('APP_URL must be the HTTPS internet address.');
        }
        if (strlen((string) config('flow.key')) < 32) {
            throw new \RuntimeException('SYNC_SHARED_KEY is missing or shorter than 32 characters.');
        }
    }
}
