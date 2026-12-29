<?php

namespace Tests\Feature;

use App\Services\PublicQueueBoard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicQueueBoardTest extends TestCase
{
    use RefreshDatabase;

    private function point(string $code, bool $public, string $name = 'จุดทดสอบ'): void
    {
        DB::table('service_points')->insert([
            'code' => $code, 'name' => $name, 'room' => 'ห้อง 1', 'open' => true, 'prefix' => $code,
            'building' => 'ตึก OPD', 'floor' => '1', 'english' => 'Test point', 'version' => 1, 'public_board' => $public,
        ]);
    }

    private function ticket(string $point, string $state, string $number, array $extra = []): void
    {
        $journey = (string) Str::uuid();
        DB::table('patient_journeys')->insert([
            'id' => $journey, 'date' => now('Asia/Bangkok')->toDateString(), 'hn' => 'TESTSECRET-HN',
            'name' => 'Tests Secret Name', 'hash' => hash('sha256', Str::uuid()), 'token' => 'x',
            'expires' => time() + 3600, 'revoked' => false, 'version' => 1, 'created_at' => now(),
        ]);
        DB::table('queue_tickets')->insert($extra + [
            'journey' => $journey, 'point' => $point, 'date' => now('Asia/Bangkok')->toDateString(),
            'number' => $number, 'step' => 1, 'version' => 1, 'state' => $state, 'priority' => false, 'created_at' => now(),
        ]);
    }

    public function test_snapshot_contains_only_opted_in_points_and_no_personal_data(): void
    {
        $this->point('REG', true, 'ลงทะเบียน');
        $this->point('LAB', false, 'คลินิกพิเศษ');
        $this->ticket('REG', 'WAITING', 'REG-101', ['his_queue' => 7]);
        $this->ticket('REG', 'WAITING', 'REG-102');
        $this->ticket('REG', 'CALLED', 'REG-103');
        $this->ticket('REG', 'IN_SERVICE', 'REG-104');
        $this->ticket('REG', 'COMPLETED', 'REG-105');
        $this->ticket('REG', 'CANCELLED', 'REG-106');
        $slot = DB::table('service_slots')->insertGetId([
            'point' => 'REG', 'date' => now('Asia/Bangkok')->toDateString(),
            'start' => '09:00', 'end' => '10:00', 'capacity' => 5, 'reserved' => 0,
            'used' => 1, 'open' => true, 'version' => 1,
        ]);
        $this->ticket('REG', 'ISSUED', 'REG-107', ['slot' => $slot, 'his_queue' => 9]);
        $this->ticket('LAB', 'WAITING', 'LAB-001');

        $board = (new PublicQueueBoard)->build();

        $this->assertCount(1, $board['points']);
        $point = $board['points'][0];
        $this->assertSame('REG', $point['code']);
        $this->assertSame(['waiting' => 2, 'called' => 1, 'serving' => 1, 'completed' => 1], $point['counts']);
        $this->assertSame(['REG-101', 'REG-102'], array_column($point['waiting'], 'number'));
        $this->assertSame(7, $point['waiting'][0]['his_queue']);
        $this->assertSame(['REG-103'], array_column($point['called'], 'number'));
        $this->assertSame(['REG-104'], array_column($point['serving'], 'number'));
        $this->assertSame([
            'CALLED' => 1, 'IN_SERVICE' => 1, 'WAITING' => 2, 'WAITING_FOR_SLOT' => 0,
            'BOOKED' => 0, 'ISSUED' => 1, 'ON_HOLD' => 0, 'SKIPPED' => 0,
            'TRANSFERRED' => 0, 'COMPLETED' => 1, 'NO_SHOW' => 0, 'CANCELLED' => 1,
        ], $point['state_counts']);
        $this->assertCount(7, $point['tickets']);
        $issued = collect($point['tickets'])->firstWhere('state', 'ISSUED');
        $this->assertSame('REG-107', $issued['number']);
        $this->assertSame('09:00', $issued['start']);
        $this->assertSame('10:00', $issued['end']);
        $this->assertSame(9, $issued['his_queue']);
        $this->assertContains('CANCELLED', array_column($point['tickets'], 'state'));

        $json = json_encode($board, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('TESTSECRET-HN', $json);
        $this->assertStringNotContainsString('Tests Secret Name', $json);
        $this->assertStringNotContainsString('LAB-001', $json);
    }

    public function test_publish_only_when_snapshot_changes_and_event_is_sanitised(): void
    {
        config(['flow.sync_enabled' => true, 'flow.facility' => '10832']);
        $this->point('REG', true, 'ลงทะเบียน');
        $this->ticket('REG', 'WAITING', 'REG-101');

        $board = app(PublicQueueBoard::class);
        $this->assertTrue($board->publishIfChanged());
        $this->assertFalse($board->publishIfChanged());
        $this->assertDatabaseCount('outbox', 1);

        $event = decrypt(DB::table('outbox')->value('body'));
        $this->assertSame('PUBLIC_QUEUE_BOARD_UPDATED', $event['type']);
        $this->assertSame(PublicQueueBoard::aggregate(), $event['aggregate']);
        $this->assertTrue(Str::isUuid($event['aggregate']));
        $this->assertSame('10832', $event['payload']['facility']);
        $this->assertSame('REG-101', $event['payload']['points'][0]['waiting'][0]['number']);
        $this->assertStringNotContainsString('TESTSECRET-HN', json_encode($event));
        $firstVersion = $event['version'];

        DB::table('queue_tickets')->where('number', 'REG-101')->update(['state' => 'CALLED']);
        $this->assertTrue($board->publishIfChanged());
        $this->assertDatabaseCount('outbox', 2);
        $latest = decrypt(DB::table('outbox')->orderByDesc('id')->value('body'));
        $this->assertGreaterThan($firstVersion, $latest['version']);
        $this->assertSame(['REG-101'], array_column($latest['payload']['points'][0]['called'], 'number'));
    }

    public function test_publish_is_disabled_without_cloud_sync(): void
    {
        config(['flow.sync_enabled' => false]);
        $this->point('REG', true, 'ลงทะเบียน');
        $this->assertFalse(app(PublicQueueBoard::class)->publishIfChanged());
        $this->assertDatabaseCount('outbox', 0);
    }
}
