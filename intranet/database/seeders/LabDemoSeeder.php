<?php

namespace Database\Seeders;

use App\Services\Accounts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the isolated SQLite lab (QFLOW_LAB_MODE=true, never live):
 * synthetic HIS mappings, opening slots for the next 14 days and one documented
 * local-only staff account so the booking workflow can be demonstrated.
 */
class LabDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || DB::connection()->getDriverName() !== 'sqlite' || ! config('flow.lab')) {
            throw new \RuntimeException('LabDemoSeeder is only for the isolated SQLite lab');
        }

        $points = [
            ['code' => 'REG', 'name' => 'ลงทะเบียน', 'room' => 'ช่อง 1', 'prefix' => 'REG', 'roomcode' => 'REG01', 'clinic' => 'OPD', 'send_scr_room' => 'SCR01'],
            ['code' => 'OPD', 'name' => 'ตรวจโรคทั่วไป', 'room' => 'ห้อง 2', 'prefix' => 'OPD', 'roomcode' => 'EXAM01', 'clinic' => 'OPD', 'send_scr_room' => 'SCR01'],
            ['code' => 'PHA', 'name' => 'ห้องยา', 'room' => 'ช่อง 3', 'prefix' => 'PHA', 'roomcode' => 'PHAR01', 'clinic' => 'OPD', 'send_scr_room' => 'SCR01'],
        ];
        foreach ($points as $point) {
            if (DB::table('service_points')->where('code', $point['code'])->exists()) {
                DB::table('service_points')->where('code', $point['code'])->update($point + ['open' => true]);
            } else {
                DB::table('service_points')->insert($point + ['open' => true, 'version' => 1]);
            }
        }

        $now = now('Asia/Bangkok');
        for ($d = 0; $d < 14; $d++) {
            $date = $now->copy()->addDays($d)->toDateString();
            foreach (['REG', 'OPD'] as $point) {
                foreach (['08:00' => 10, '09:00' => 8, '10:00' => 8, '13:00' => 10, '14:00' => 6] as $start => $capacity) {
                    $exists = DB::table('service_slots')->where(['point' => $point, 'date' => $date, 'start' => $start])->exists();
                    if ($exists) {
                        continue;
                    }
                    DB::table('service_slots')->insert([
                        'point' => $point, 'date' => $date, 'start' => $start,
                        'end' => sprintf('%02d:00', (int) $start + 1), 'capacity' => $capacity, 'open' => true,
                    ]);
                }
            }
        }

        // A 24-hour "walk-in" round for today so the whole booking → receive flow can be
        // demonstrated in the lab at any hour (not a real hospital schedule).
        foreach (['REG', 'OPD'] as $point) {
            if (! DB::table('service_slots')->where(['point' => $point, 'date' => $now->toDateString(), 'start' => '00:00'])->exists()) {
                DB::table('service_slots')->insert([
                    'point' => $point, 'date' => $now->toDateString(), 'start' => '00:00', 'end' => '24:00',
                    'capacity' => 100, 'open' => true,
                ]);
            }
        }

        if (! DB::table('staff_accounts')->where('username', 'lab')->exists()) {
            Accounts::create([
                'username' => 'lab', 'password' => (string) env('QFLOW_LAB_PASSWORD', 'QFlow-Lab-2026'), 'role' => 'admin',
            ]);
        }
    }
}
