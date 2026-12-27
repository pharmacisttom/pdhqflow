<?php

namespace App\Providers;

use App\Services\Hospital;
use App\Services\OpdVisitWriter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Built lazily: the PDO to HIMPRO 254 is only opened when a confirmed write runs.
        $this->app->bind(OpdVisitWriter::class, fn () => OpdVisitWriter::fromConfig());

        // Synthetic lab mode is only valid on the isolated local SQLite database.
        if (config('flow.lab') && ! app()->environment('testing') && (config('flow.live') || config('database.default') !== 'sqlite')) {
            throw new \RuntimeException('Lab mode requires SQLite and must not be combined with live HIMPRO');
        }
        if (app()->environment('testing')) {
            config(['flow.live' => false]);

            return;
        }
        if (config('flow.live')) {
            if (!config('flow.read') || config('app.debug') || config('flow.mock') || config('flow.blocked') || config('database.default') !== 'mysql' ||
               config('database.connections.mysql.database') !== 'qflow' || ! preg_match('/^[0-9]{5,10}$/D', config('flow.facility') ?? '')) {
                throw new \RuntimeException('Intranet configuration incomplete');
            }
            $mysql = array_replace(config('database.connections.mysql'), Hospital::profile('240'), [
                'url' => null, 'unix_socket' => '', 'database' => 'qflow', 'engine' => 'InnoDB', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
            ]);
            config(['database.connections.mysql' => $mysql, 'flow.portal' => null]);
        }
    }

    public function boot(): void
    {
        $db = config('database.default');
        $isolated = $db === 'mysql' && config('database.connections.mysql.host') === '127.0.0.1'
            && (int) config('database.connections.mysql.port') === 43841
            && config('database.connections.mysql.database') === 'qflow_intranet_test'
            && ! config('database.connections.mysql.url') && ! config('database.connections.mysql.unix_socket');
        $local = app()->environment(['local', 'testing']);
        if (! $local && ! config('flow.live')) {
            throw new \RuntimeException('Unsupported environment');
        }
        if (config('flow.blocked') || ($db !== 'sqlite' && ! $isolated && ! config('flow.live'))) {
            throw new \RuntimeException('Unsupported environment');
        }
        // Deployed intranet on 240 (APP_ENV=production/staging): must be live on MySQL qflow,
        // never debug. register() already validated read/MySQL/facility and switched to profile 240.
        if (! $local && config('flow.live') && (config('app.debug') || $db !== 'mysql')) {
            throw new \RuntimeException('Deployed intranet requires MySQL qflow with APP_DEBUG=false');
        }
    }
}
