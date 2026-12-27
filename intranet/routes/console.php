<?php

use App\Http\Controllers\StaffAuth;
use App\Services\Accounts;
use App\Services\Bus;
use App\Services\PublicQueueBoard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

Artisan::command('staff:init', function () {
    if (DB::table('staff_accounts')->exists()) {
        $this->error('Already initialized');

        return 1;
    }
    $name = trim($this->ask('Administrator username'));
    $password = $this->secret('Password');
    Accounts::create(['username' => $name, 'password' => $password, 'role' => 'admin'], true);
    $this->info('Administrator created');
});
Artisan::command('staff:reset {username}', function () {
    $q = DB::table('staff_accounts')->where('username', strtolower($this->argument('username')));
    $u = $q->first();
    if (! $u) {
        $this->error('Unknown account');

        return 1;
    }
    $pass = $this->secret('New password');
    if (mb_strlen($pass) < 12 || strlen($pass) > 72 || $pass !== $this->secret('Repeat new password')) {
        $this->error('Invalid password');

        return 1;
    }
    $q->update(['password' => Hash::make($pass), 'revision' => DB::raw('revision+1'), 'updated_at' => now()]);
    StaffAuth::log('reset', $u->id);
    $this->info('Password reset. Previous sessions revoked.');
});
Artisan::command('flow:sync', function () {
    try {
        if (app(PublicQueueBoard::class)->publishIfChanged()) {
            $this->line('queue-board: queued');
        }
    } catch (\Throwable $e) {
        $this->warn('queue-board: '.$e->getMessage());
    }
    $this->line(json_encode(Bus::sync()));
});
Artisan::command('flow:board', function () {
    $board = app(PublicQueueBoard::class);
    $snapshot = $board->build();
    $this->line(json_encode([
        'points' => count($snapshot['points']),
        'date' => $snapshot['date'],
        'generated_at' => $snapshot['generated_at'],
        'queued' => $board->publishIfChanged(),
    ]));
});
Artisan::command('flow:retry', function () {
    $this->line(DB::table('outbox')->where('sent', false)->where('attempts', '>=', 10)->update(['attempts' => 0, 'available' => 0]));
});
if (app()->environment('testing') || config('flow.sync_enabled')) {
    Schedule::command('flow:sync')->everyMinute()->withoutOverlapping(3);
}
