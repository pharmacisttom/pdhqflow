<?php

namespace Tests\Feature;

use Database\Seeders\DemoQueueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QueueTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->travelTo(now('Asia/Bangkok')->setTime(8, 0));
        $this->withSession(['actor' => 'test', 'role' => 'admin']);
        foreach (['REG', 'OPD'] as $code) {
            $this->postJson(self::API.'points', ['code' => $code, 'name' => $code, 'room' => '1', 'open' => true])->assertOk();
            $this->slot($code, '08:00', '09:00', 20)->assertOk();
        }
    }

    private function slot($point, $start, $end, $capacity, $open = true)
    {
        return $this->postJson(self::API.'slots', compact('point', 'start', 'end', 'capacity', 'open') + ['date' => now('Asia/Bangkok')->toDateString()]);
    }

    private function issue($hn = '0001', $point = 'REG', $extra = [])
    {
        return $this->postJson(self::API.'tickets', $extra + compact('hn', 'point') + ['name' => 'ผู้ป่วยทดสอบ', 'verified' => true, 'listno' => 1]);
    }

    private function act($row, $action, $extra = [])
    {
        return $this->postJson(self::API.'tickets/'.$row['id'].'/'.$action, $extra + ['version' => $row['version']]);
    }

    /** "รับเข้าคิว" in manual mode (HIMPRO 254 gates closed on local SQLite). */
    private function receive($row, $extra = [])
    {
        return $this->postJson(self::API.'tickets/'.$row['id'].'/receive', $extra + ['version' => $row['version'], 'listno' => 1]);
    }

    public function test_twenty_then_next_slot_full_and_duplicate(): void
    {
        $this->slot('REG', '09:00', '10:00', 1)->assertOk();
        $this->slot('REG', '08:30', '09:30', 2)->assertConflict();
        for ($i = 1; $i <= 20; $i++) {
            $this->issue("TEST-$i")->assertOk()->assertJsonPath('start', '08:00');
        }
        $this->issue('TEST-20')->assertConflict();
        $row = $this->issue('TEST-21')->assertOk()->assertJsonPath('start', '09:00')->assertJsonPath('number', 'REG-021')->json();
        $this->issue('TEST-22')->assertConflict();
        $this->receive($row)->assertUnprocessable();
        $this->receive($row, ['reason' => 'early'])->assertOk();
        $this->assertDatabaseCount('queue_tickets', 21);
    }

    public function test_closed_expired_reserved_and_priority(): void
    {
        $this->slot('REG', '08:00', '09:00', 1, false)->assertOk();
        $this->issue()->assertConflict();
        $this->issue('0001', 'REG', ['priority' => true])->assertUnprocessable();
        $this->issue('0001', 'REG', ['priority' => true, 'reason' => 'triage'])->assertOk();
        $this->postJson(self::API.'points', ['code' => 'REG', 'name' => 'REG', 'room' => '1', 'open' => false])->assertOk();
        $this->issue('0002', 'REG', ['priority' => true, 'reason' => 'triage'])->assertConflict();
        $ticket = $this->issue('0003', 'OPD')->assertOk()->json();
        $this->travel(61)->minutes();
        $this->issue('0004', 'OPD')->assertConflict();
        $this->receive($ticket)->assertUnprocessable();
        $this->receive($ticket, ['reason' => 'late'])->assertOk();
    }

    public function test_lifecycle_reprint_and_transfer(): void
    {
        $t = $this->issue()->assertOk()->json();
        $first = $this->act($t, 'print')->assertOk()->assertJsonPath('hn', '0001')->json();
        $this->act($t, 'print')->assertOk()->assertJsonPath('token', $first['token']);
        $this->assertDatabaseCount('queue_tickets', 1);
        $this->act($t, 'start')->assertConflict();
        $w = $this->receive($t)->assertOk()->assertJsonPath('state', 'WAITING')->json();
        $this->receive($w)->assertConflict();
        $this->act($w, 'checkin')->assertStatus(410);
        $t = $this->postJson(self::API.'call-next', ['point' => 'REG'])->assertOk()->json();
        $this->getJson(self::API.'display')->assertOk()->assertJsonMissingPath('calls.0.hn')->assertJsonMissingPath('calls.0.name');
        foreach (['recall', 'skip', 'restore', 'hold', 'restore', 'call', 'start'] as $action) {
            $t = $this->act($t, $action, ['reason' => 'test'])->assertOk()->json();
        }
        $this->act($t, 'transfer', ['point' => 'BAD', 'reason' => 'test'])->assertConflict();
        foreach (['OPD', 'REG'] as $point) {
            $t = $this->act($t, 'transfer', ['point' => $point, 'reason' => 'test'])->assertOk()->json();
            $this->act($t, 'print')->assertOk()->assertJsonPath('token', $first['token'])->assertJsonPath('number', 'REG-001');
            $t = $this->receive($t)->assertOk()->json();
            foreach (['call', 'start'] as $action) {
                $t = $this->act($t, $action)->assertOk()->json();
            }
        }
        $this->act($t, 'complete')->assertOk();
        $this->assertDatabaseHas('patient_journeys', ['id' => $first['journey'], 'active_key' => null]);
        $this->getJson(self::API.'board')->assertOk()->assertJsonPath('stats.completed', 1);
        foreach (DB::table('outbox')->pluck('body') as $body) {
            $payload = decrypt($body)['payload'];
            foreach (['hn', 'name', 'token', 'actor', 'journey'] as $field) {
                $this->assertArrayNotHasKey($field, $payload);
            }
        }
    }

    public function test_revocation_replacement_and_expiration(): void
    {
        $t = $this->issue()->assertOk()->json();
        $token = $this->act($t, 'print')->assertOk()->json('token');
        $this->assertDatabaseHas('patient_journeys', ['hash' => hash('sha256', $token)]);
        $t = $this->act($t, 'revoke', ['reason' => 'lost'])->assertOk()->json();
        $this->act($t, 'print')->assertConflict();
        $t = $this->act($t, 'replace', ['reason' => 'lost'])->assertOk()->json();
        $this->assertNotSame($token, $this->act($t, 'print')->assertOk()->json('token'));
        $this->travel(41)->hours();
        $this->act($t, 'print')->assertConflict();
    }

    public function test_count_ahead_priority_and_cancellation(): void
    {
        $one = $this->receive($this->issue('A')->assertOk()->json())->assertOk()->json();
        $two = $this->receive($this->issue('B')->assertOk()->json())->assertOk()->json();
        $this->act($two, 'priority')->assertUnprocessable();
        $this->act($two, 'priority', ['reason' => 'approved'])->assertOk();
        $this->assertSame(1, decrypt(DB::table('outbox')->latest('id')->value('body'))['payload']['ahead']);
        $this->postJson(self::API.'call-next', ['point' => 'REG'])->assertOk()->assertJsonPath('id', $two['id']);
        $this->act($one, 'cancel', ['reason' => 'withdrawn'])->assertOk();
        $this->assertDatabaseHas('patient_journeys', ['id' => $one['journey'], 'active_key' => null]);
        $this->act($this->issue('C')->json(), 'absent', ['reason' => 'did not arrive'])->assertOk()->assertJsonPath('state', 'NO_SHOW');
    }

    public function test_scope_and_role_enforcement(): void
    {
        $t = $this->issue()->assertOk()->json();
        $this->withSession(['role' => 'operator', 'point' => 'OPD']);
        $this->slot('OPD', '09:00', '10:00', 1)->assertForbidden();
        $this->issue('2', 'OPD', ['priority' => true, 'reason' => 'test'])->assertForbidden();
        $this->receive($t)->assertForbidden();
        $this->act($t, 'print')->assertForbidden();
        $this->getJson(self::API.'board')->assertOk()->assertJsonCount(0, 'tickets');
        $this->flushSession();
        $this->getJson(self::API.'board')->assertUnauthorized();
    }

    public function test_seed_repeatable(): void
    {
        $this->seed(DemoQueueSeeder::class);
        $this->seed(DemoQueueSeeder::class);
        $this->assertDatabaseCount('queue_tickets', 11);
    }
}
