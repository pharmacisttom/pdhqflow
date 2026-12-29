<?php

namespace Tests\Feature;

use App\Services\Bus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicBoardTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $payload, int $version = 1): array
    {
        $id = (string) Str::uuid();

        return [
            'id' => $id, 'key' => $id, 'type' => 'PUBLIC_QUEUE_BOARD_UPDATED',
            'aggregate' => '00000000-0000-4000-8000-000000010832', 'correlation' => '00000000-0000-4000-8000-000000010832',
            'schema' => '4.0', 'time' => time(), 'version' => $version, 'source' => 'intranet', 'payload' => $payload,
        ];
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'facility' => '10832', 'hospital' => 'โรงพยาบาลปลวกแดง', 'date' => '2026-12-27', 'generated_at' => time(),
            'points' => [[
                'code' => 'REG', 'name' => 'ลงทะเบียน', 'room' => 'ห้องบัตร ตึก OPD1', 'building' => 'ตึก OPD', 'floor' => '1',
                'english' => 'Registration',
                'counts' => ['waiting' => 2, 'called' => 1, 'serving' => 1, 'completed' => 5],
                'called' => [['number' => 'REG-103', 'his_queue' => 8]],
                'serving' => [['number' => 'REG-102']],
                'waiting' => [['number' => 'REG-104', 'his_queue' => 9], ['number' => 'REG-105']],
                'state_counts' => ['CALLED' => 1, 'IN_SERVICE' => 1, 'WAITING' => 2, 'COMPLETED' => 5, 'ISSUED' => 1],
                'tickets' => [
                    ['number' => 'REG-101', 'state' => 'ISSUED', 'start' => '09:00', 'end' => '10:00', 'his_queue' => 7],
                    ['number' => 'REG-104', 'state' => 'WAITING', 'start' => '10:00', 'end' => '11:00', 'his_queue' => 9],
                    ['number' => 'REG-105', 'state' => 'WAITING', 'start' => null, 'end' => null, 'his_queue' => null],
                ],
                'patient_name' => 'secret-patient-name', 'hn' => 'secret-hn',
            ]],
            'patient_name' => 'secret-patient-name',
        ];
    }

    public function test_public_board_returns_only_sanitised_numbers_and_counts(): void
    {
        $payload = $this->payload();
        $payload['points'][0]['waiting'][0]['patient_name'] = 'secret-patient-name';
        $payload['points'][0]['waiting'][0]['hn'] = 'secret-hn';
        $payload['points'][0]['tickets'][0]['patient_name'] = 'secret-ticket-name';

        Bus::consume(['events' => [$this->event($payload)], 'ack' => []]);

        $res = $this->getJson('/api/v1/public/board')
            ->assertOk()
            ->assertJsonPath('board.hospital', 'โรงพยาบาลปลวกแดง')
            ->assertJsonPath('board.points.0.code', 'REG')
            ->assertJsonPath('board.points.0.counts.waiting', 2)
            ->assertJsonPath('board.points.0.waiting.0.number', 'REG-104')
            ->assertJsonPath('board.points.0.called.0.his_queue', 8)
            ->assertJsonPath('board.points.0.state_counts.ISSUED', 1)
            ->assertJsonPath('board.points.0.tickets.0.start', '09:00')
            ->assertJsonPath('board.points.0.tickets.0.end', '10:00')
            ->assertJsonPath('board.points.0.tickets.0.his_queue', 7)
            ->assertJsonPath('board.points.0.tickets.0.state', 'ISSUED');
        $text = $res->getContent();
        $this->assertStringNotContainsString('secret-patient-name', $text);
        $this->assertStringNotContainsString('secret-hn', $text);
        $this->assertStringNotContainsString('secret-ticket-name', $text);
        $this->assertArrayNotHasKey('hn', $res->json('board.points.0'));
        $this->assertArrayNotHasKey('patient_name', $res->json('board.points.0.waiting.0'));
        $this->assertArrayNotHasKey('patient_name', $res->json('board.points.0.tickets.0'));
        $this->assertFalse($res->json('stale'));
        $this->assertDatabaseHas('queue_boards', ['facility' => '10832', 'version' => 1]);
    }

    public function test_public_board_404_until_published_and_ignores_older_versions(): void
    {
        $this->getJson('/api/v1/public/board')->assertNotFound();

        Bus::consume(['events' => [$this->event($this->payload(['date' => '2026-12-27']), 2)], 'ack' => []]);
        $this->getJson('/api/v1/public/board')->assertOk()->assertJsonPath('board.date', '2026-12-27');

        Bus::consume(['events' => [$this->event($this->payload(['date' => '2026-12-26']), 1)], 'ack' => []]);
        $this->getJson('/api/v1/public/board')->assertOk()->assertJsonPath('board.date', '2026-12-27');
        $this->assertDatabaseCount('queue_boards', 1);
        $this->assertSame(2, (int) DB::table('queue_boards')->value('version'));
    }

    public function test_older_board_snapshot_is_enriched_from_sanitised_projections(): void
    {
        $payload = $this->payload();
        unset($payload['points'][0]['state_counts'], $payload['points'][0]['tickets']);
        Bus::consume(['events' => [$this->event($payload)], 'ack' => []]);

        DB::table('projections')->insert([
            'id' => (string) Str::uuid(),
            'hash' => hash('sha256', Str::uuid()),
            'snapshot' => json_encode([
                'date' => '2026-12-27', 'point' => 'REG', 'number' => 'REG-201',
                'state' => 'ISSUED', 'start' => '09:00', 'end' => '10:00',
                'his_queue' => 14, 'name' => 'secret-projection-name', 'hn' => 'secret-projection-hn',
            ]),
            'stamp' => time(),
        ]);

        $res = $this->getJson('/api/v1/public/board')
            ->assertOk()
            ->assertJsonPath('board.points.0.tickets.0.number', 'REG-201')
            ->assertJsonPath('board.points.0.tickets.0.state', 'ISSUED')
            ->assertJsonPath('board.points.0.tickets.0.start', '09:00')
            ->assertJsonPath('board.points.0.tickets.0.end', '10:00')
            ->assertJsonPath('board.points.0.tickets.0.his_queue', 14)
            ->assertJsonPath('board.points.0.state_counts.ISSUED', 1)
            ->assertJsonPath('board.points.0.state_counts.WAITING', 0);
        $this->assertSame(12, count($res->json('board.points.0.state_counts')));
        $text = $res->getContent();
        $this->assertStringNotContainsString('secret-projection-name', $text);
        $this->assertStringNotContainsString('secret-projection-hn', $text);
    }

    public function test_board_can_be_switched_off_without_taking_the_portal_down(): void
    {
        Bus::consume(['events' => [$this->event($this->payload())], 'ack' => []]);
        $this->getJson('/api/v1/public/board')->assertOk();

        config(['flow.board_enabled' => false]);
        $this->getJson('/api/v1/public/board')->assertStatus(503);
    }
}
