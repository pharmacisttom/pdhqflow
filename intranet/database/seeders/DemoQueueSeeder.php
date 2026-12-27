<?php

namespace Database\Seeders;

use App\Services\QueueEngine;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoQueueSeeder extends Seeder
{
    public function run(QueueEngine $queue): void
    {
        if (! app()->environment(['local', 'testing']) || DB::connection()->getDriverName() !== 'sqlite') {
            throw new \RuntimeException('Synthetic SQLite only');
        }
        $queue->write(function () use ($queue) {
            $date = $queue->now()->toDateString();
            foreach ([
                ['REG', 'ลงทะเบียน', 'ช่อง 1', 'REG01', 'OPD', 'SCREEN1'], ['OPD', 'ตรวจโรคทั่วไป', 'ห้อง 2', 'EXAM01', 'OPD', 'SCREEN1'], ['PHA', 'ห้องยา', 'ช่อง 3', 'PHAR01', 'OPD', 'SCREEN1'],
            ] as [$code,$name,$room,$roomcode,$clinic,$sendScr]) {
                DB::table('service_points')->insertOrIgnore(compact('code', 'name', 'room') + [
                    'open' => true, 'prefix' => $code, 'roomcode' => $roomcode, 'clinic' => $clinic, 'send_scr_room' => $sendScr,
                ]);
                foreach (['00:00', '08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00'] as $start) {
                    $end = match ($start) {
                        '00:00' => '08:00','17:00' => '24:00',default => sprintf('%02d:00', (int) $start + 1)
                    };
                    DB::table('service_slots')->insertOrIgnore([
                        'point' => $code, 'date' => $date, 'start' => $start, 'end' => $end, 'capacity' => 20, 'open' => true,
                    ]);
                }
            }
            if (!app()->environment('testing') || DB::table('queue_tickets')->where('date', $date)->exists()) {
                return;
            }
            foreach (['REG', 'REG', 'REG', 'REG', 'REG', 'REG', 'OPD', 'OPD', 'OPD', 'PHA', 'PHA'] as $index => $point) {
                $row = $queue->issue(['point' => $point, 'hn' => 'DEMO-'.str_replace('-', '', $date).sprintf('%03d', $index), 'name' => 'ผู้ทดสอบ '.($index + 1)]);
                $actions = match ($index) {
                    0 => ['receive', 'call', 'start', 'complete'],1,6 => ['receive', 'call', 'start'],
                    2,9 => ['receive', 'call'],3,4,7,8,10 => ['receive'],default => []
                };
                foreach ($actions as $action) {
                    $row = $action === 'receive'
                        ? $queue->receive($row, ['his_status' => 'manual'])
                        : $queue->change($row, $action, []);
                }
            }
        });
    }
}
