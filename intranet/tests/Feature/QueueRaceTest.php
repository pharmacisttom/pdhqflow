<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class QueueRaceTest extends TestCase
{
    public function test_two_processes_contend_for_final_slot(): void
    {
        $directory = storage_path('framework/testing');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        $db = $directory.DIRECTORY_SEPARATOR.'race-'.bin2hex(random_bytes(12)).'.sqlite';
        touch($db);
        $workers = [];
        try {
            config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => $db, 'database.connections.sqlite.url' => null]);
            DB::purge('sqlite');
            $this->assertSame(realpath($db), realpath(DB::connection()->getDatabaseName()));
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]));
            DB::table('service_points')->insert(['code' => 'REG', 'prefix' => 'REG', 'name' => 'Synthetic', 'room' => '1', 'open' => true]);
            DB::table('service_slots')->insert([
                'point' => 'REG', 'date' => now('Asia/Bangkok')->toDateString(), 'start' => '00:00', 'end' => '24:00', 'capacity' => 1, 'open' => true,
            ]);
            $env = ['APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $db];
            foreach ([1, 2] as $i) {
                $worker = new Process([PHP_BINARY, base_path('tests/queue-worker.php'), $db, $i], base_path(), $env);
                $worker->start();
                $workers[] = $worker;
            }
            $until = microtime(true) + 8;
            while ((! file_exists($db.'.1') || ! file_exists($db.'.2')) && microtime(true) < $until) {
                usleep(5000);
            }
            touch($db.'.ready');
            $outcomes = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());
                $outcomes[] = trim($worker->getOutput());
            }
            $this->assertEqualsCanonicalizing(['full', 'allocated'], $outcomes);
            $this->assertDatabaseCount('queue_tickets', 1);
            $this->assertDatabaseCount('outbox', 1);
            $this->assertSame(1, DB::table('service_slots')->value('used'));
        } finally {
            foreach ($workers as $worker) {
                $worker->stop();
            }
            DB::purge('sqlite');
            foreach (['.1', '.2', '.ready', ''] as $suffix) {
                if (file_exists($db.$suffix)) {
                    unlink($db.$suffix);
                }
            }
        }
    }
}
