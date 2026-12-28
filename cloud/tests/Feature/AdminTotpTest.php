<?php

namespace Tests\Feature;

use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTotpTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    public function test_admin_dashboard_uses_google_authenticator_session_instead_of_admin_key(): void
    {
        config(['flow.admin_totp_secret' => $this->secret, 'flow.admin_key' => '']);

        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->postJson('/api/v1/admin/login', ['code' => '000000'])->assertStatus(422);

        $code = Totp::code($this->secret);
        $this->postJson('/api/v1/admin/login', ['code' => $code])
            ->assertOk()->assertJsonPath('ok', true);
        $this->getJson('/api/v1/admin/dashboard')->assertOk();
        $this->assertStringNotContainsString($this->secret, $this->getJson('/api/v1/admin/dashboard')->getContent());

        // A used 30-second code cannot be replayed, even from a fresh session.
        $this->postJson('/api/v1/admin/logout')->assertOk();
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->postJson('/api/v1/admin/login', ['code' => $code])->assertStatus(409);
    }

    public function test_admin_login_is_unavailable_until_the_totp_secret_is_configured(): void
    {
        config(['flow.admin_totp_secret' => '']);
        $this->postJson('/api/v1/admin/login', ['code' => '123456'])->assertStatus(503);
    }
}
