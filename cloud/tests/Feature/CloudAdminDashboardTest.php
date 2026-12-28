<?php

namespace Tests\Feature;

use App\Services\Bus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CloudAdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_cloud_admin_dashboard_requires_key_and_returns_aggregates(): void
    {
        $adminKey = str_repeat('a', 32);
        config(['flow.admin_key' => $adminKey]);

        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->getJson('/api/v1/admin/dashboard', ['X-Cloud-Admin-Key' => str_repeat('b', 32)])->assertForbidden();

        $token = Str::random(64);
        $journey = (string) Str::uuid();
        $id = (string) Str::uuid();
        Bus::consume([
            'events' => [[
                'id' => $id,
                'key' => $id,
                'correlation' => $journey,
                'schema' => '4.0',
                'aggregate' => $journey,
                'type' => 'QUEUE_STATUS_UPDATED',
                'time' => time(),
                'version' => 1,
                'source' => 'intranet',
                'payload' => [
                    'state' => 'WAITING',
                    'hash' => hash('sha256', $token),
                    'number' => 'REG-001',
                    'point' => 'REG',
                    'room' => 'R1',
                    'expires' => time() + 3600,
                    'revoked' => false,
                ],
            ]],
            'ack' => [],
        ]);

        DB::table('registration_requests')->insert([
            'reference' => (string) Str::uuid(),
            'owner' => hash('sha256', 'owner-1'),
            'active_key' => hash('sha256', 'doc-1'),
            'email' => encrypt('patient@example.test'),
            'profile' => encrypt(['name' => 'Hidden Name']),
            'locale' => 'th',
            'notice' => 'email',
            'status' => 'submitted',
            'request_version' => 1,
            'result_version' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/admin/dashboard', ['X-Cloud-Admin-Key' => $adminKey])
            ->assertOk()
            ->assertJsonPath('registrations.total', 1)
            ->assertJsonPath('registrations.submitted', 1)
            ->assertJsonPath('projections.total', 1)
            ->assertJsonPath('projections.active', 1)
            ->assertJsonPath('sync.inbox_total', 1)
            ->assertJsonMissingPath('registrations.email')
            ->assertJsonMissingPath('registrations.profile');
    }
}
