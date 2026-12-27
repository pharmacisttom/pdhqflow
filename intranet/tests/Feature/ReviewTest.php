<?php

namespace Tests\Feature;

use App\Services\Bus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_controls_and_authorization(): void
    {
        $this->getJson('/api/v1/records')->assertUnauthorized();
        $this->withSession(['actor' => 'staff', 'role' => 'operator'])->getJson('/api/v1/records')->assertForbidden();
        $this->withSession(['actor' => 'test', 'role' => 'admin']);
        foreach (['TEST-ONE', 'TEST-TWO', 'TEST-LAG', 'TEST-UNKNOWN', 'TEST-NEW'] as $document) {
            $id = (string) Str::uuid();
            $ref = (string) Str::uuid();
            $p = compact('document') + ['kind' => 'passport', 'country' => 'ZZ', 'dob' => '1990-01-01', 'name' => 'Demo Person', 'guardian' => '', 'additional' => '', 'purpose' => 'new'];
            $event = compact('id') + ['key' => $id, 'aggregate' => $ref, 'correlation' => $ref, 'type' => 'HN_REGISTRATION_REQUEST', 'schema' => '4.0', 'time' => time(), 'version' => 1, 'source' => 'cloud', 'payload' => $p];
            Bus::consume(['events' => [$event, $event], 'ack' => []]);
            $path = '/api/v1/records/'.$ref;
            $input = ['status' => 'approved', 'version' => 1, 'reason' => 'test', 'hn' => $document === 'TEST-ONE' ? 'DEMO-00001' : null];
            $this->postJson($path, $input + ['verified' => false])->assertUnprocessable();
            $ok = in_array($document, ['TEST-ONE', 'TEST-NEW']);
            $this->postJson($path, $input + ['verified' => true])->assertStatus($ok ? 200 : 409);
            $this->postJson($path, $input + ['verified' => true])->assertConflict();
        }
        $this->assertDatabaseCount('review_log', 2);
        $this->assertDatabaseCount('outbox', 2);
    }
}
