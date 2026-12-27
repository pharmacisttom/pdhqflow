<?php

namespace Tests\Feature;

use App\Services\Bus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EnvelopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_replay_signature_and_expiry(): void
    {
        config(['flow.key' => Str::random(64), 'flow.mock' => true]);
        $packet = ['nonce' => (string) Str::uuid(), 'time' => time(), 'events' => [], 'ack' => []];
        $raw = json_encode($packet);
        $sig = Bus::sign($raw, 'request');
        $this->assertSame($packet, Bus::verify($raw, $sig, 'request'));
        $expired = json_encode(['time' => time() - 120] + $packet);
        foreach ([[$raw, $sig, 409], [$raw, 'invalid', 403], [$expired, Bus::sign($expired, 'request'), 403]] as [$bytes,$s,$status]) {
            try {
                Bus::verify($bytes, $s, 'request');
                $this->fail('Invalid packet accepted');
            } catch (HttpException $e) {
                $this->assertSame($status, $e->getStatusCode());
            }
        }
    }

    public function test_lease_and_ack(): void
    {
        Bus::emit('HEARTBEAT', (string) Str::uuid(), 1, ['ping' => true]);
        $events = Bus::lease();
        $this->assertCount(1, $events);
        $this->assertSame([], Bus::lease());
        Bus::consume(['ack' => [$events[0]['id']], 'events' => []]);
        $this->assertDatabaseHas('outbox', ['sent' => true]);
    }
}
