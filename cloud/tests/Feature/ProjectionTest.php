<?php

namespace Tests\Feature;

use App\Services\Bus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProjectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_old_and_revoked_updates(): void
    {
        $token = Str::random(64);
        $journey = (string) Str::uuid();
        $send = function ($v, $state, $revoked = false) use ($token, $journey) {
            $id = (string) Str::uuid();
            $event = ['id' => $id, 'key' => $id, 'correlation' => $journey, 'schema' => '4.0', 'aggregate' => $journey, 'type' => 'QUEUE_STATUS_UPDATED', 'time' => time(), 'version' => $v, 'source' => 'intranet', 'payload' => ['state' => $state, 'hash' => hash('sha256', $token), 'number' => 'REG-123', 'point' => 'REG', 'room' => 'A', 'date' => now('Asia/Bangkok')->toDateString(), 'expires' => time() + 60, 'revoked' => $revoked, 'hn' => 'HIDDEN']];
            Bus::consume(['events' => [$event, $event], 'ack' => []]);
        };
        $send(2, 'CALLED');
        $send(1, 'WAITING');
        $this->assertDatabaseCount('inbox', 2);
        $this->postJson('/api/v1/public/journey', compact('token'))->assertOk()->assertJsonPath('state', 'CALLED')->assertJsonMissingPath('hn')->assertJsonMissingPath('hash');
        $send(3, 'CALLED', true);
        $this->postJson('/api/v1/public/journey', compact('token'))->assertNotFound();
        $this->postJson('/api/v1/public/journey', ['token' => Str::random(64)])->assertNotFound();
    }

    public function test_journey_link_only_works_on_the_service_date(): void
    {
        $token = Str::random(64);
        $journey = (string) Str::uuid();
        $id = (string) Str::uuid();
        $event = ['id' => $id, 'key' => $id, 'correlation' => $journey, 'schema' => '4.0', 'aggregate' => $journey, 'type' => 'QUEUE_STATUS_UPDATED', 'time' => time(), 'version' => 1, 'source' => 'intranet', 'payload' => ['state' => 'WAITING', 'hash' => hash('sha256', $token), 'number' => 'REG-123', 'point' => 'REG', 'date' => now('Asia/Bangkok')->addDay()->toDateString(), 'expires' => time() + 86400, 'revoked' => false]];
        Bus::consume(['events' => [$event], 'ack' => []]);
        $res = $this->postJson('/api/v1/public/journey', compact('token'))->assertNotFound();
        $this->assertStringContainsString('ใช้ได้เฉพาะวันนัด', (string) $res->json('message'));
        $this->assertStringContainsString('ธันวาคม', (string) $res->json('message'));
    }
}
