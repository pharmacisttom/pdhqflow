<?php

namespace Tests\Feature;

use App\Services\Registration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/api/v1/';

    private const DATA = [
        'kind' => 'passport', 'name' => 'Test Applicant', 'purpose' => 'new',
        'document' => '000000DEMO', 'country' => 'DEMO', 'email' => 'user@example.test',
        'dob' => '2000-01-01', 'notice' => Registration::NOTICE,
    ];

    private function otp(string $email = 'user@example.test'): string
    {
        return $this->postJson(self::BASE.'auth/email/otp', ['email' => $email, 'locale' => 'en'])
            ->assertOk()->json('mockCode');
    }

    private function authenticate(string $email = 'user@example.test'): void
    {
        $code = $this->otp($email);
        $this->postJson(self::BASE.'auth/email/verify', compact('code'))->assertOk();
    }

    public function test_otp_is_local_only_expiring_and_single_use(): void
    {
        $this->postJson(self::BASE.'auth/email/otp', ['email' => 'user@example.org', 'locale' => 'th'])->assertUnprocessable();
        $code = $this->otp();
        $this->travel(6)->minutes();
        $this->postJson(self::BASE.'auth/email/verify', compact('code'))->assertUnprocessable();
        $code = $this->otp();
        $this->postJson(self::BASE.'auth/email/verify', compact('code'))->assertOk();
        $this->postJson(self::BASE.'auth/email/verify', compact('code'))->assertUnprocessable();
    }

    public function test_failed_challenges_lock_after_five_attempts(): void
    {
        $code = $this->otp();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::BASE.'auth/email/verify', ['code' => $code === '111111' ? '222222' : '111111'])->assertUnprocessable();
        }
        $this->postJson(self::BASE.'auth/email/verify', compact('code'))->assertUnprocessable();
    }

    public function test_otp_mock_is_disabled_outside_local_and_testing(): void
    {
        $this->app->instance('env', 'staging');
        $token = bin2hex(random_bytes(20));
        $this->withSession(['_token' => $token])->withHeader('X-CSRF-TOKEN', $token);
        $this->postJson(self::BASE.'auth/email/otp', ['email' => 'user@example.test', 'locale' => 'en'])->assertStatus(503);
        // Outside local/testing the OTP code is never returned; without a challenge verify is a 422.
        $this->postJson(self::BASE.'auth/email/verify', ['code' => '123456'])->assertStatus(422);
        $this->assertDatabaseCount('email_notifications', 0);
    }

    public function test_production_sends_the_otp_by_mail_and_never_returns_the_code(): void
    {
        config(['flow.otp_mock' => false, 'flow.email_live' => true]);

        $this->postJson(self::BASE.'auth/email/otp', ['email' => 'patient@example.com', 'locale' => 'th'])
            ->assertOk()
            ->assertJsonPath('sent', true)
            ->assertJsonMissingPath('mockCode');

        $this->assertDatabaseCount('email_verifications', 1);
        $this->assertDatabaseCount('email_notifications', 1);
        $this->assertDatabaseHas('email_notifications', ['delivery_status' => 'sent', 'template' => 'otp']);
    }

    public function test_recovery_needs_the_request_reference_and_verified_email(): void
    {
        $this->authenticate();
        $reference = $this->postJson(self::BASE.'registrations', ['purpose' => 'existing'] + self::DATA)->assertOk()->json('reference');
        Registration::receive($reference, 1, ['status' => 'approved', 'hn' => 'TEST-01']);
        $this->postJson(self::BASE.'auth/email/clear')->assertOk();
        $this->getJson(self::BASE."registrations/$reference/status")->assertUnauthorized();
        $code = $this->otp('different@example.test');
        $this->postJson(self::BASE.'auth/email/verify', compact('reference', 'code'))->assertNotFound();
        $this->getJson(self::BASE.'patient/hn')->assertNotFound();
        $code = $this->otp();
        $this->postJson(self::BASE.'auth/email/verify', compact('reference', 'code'))->assertOk();
        $this->getJson(self::BASE.'patient/hn')->assertExactJson(['hn' => 'TEST-01']);
    }

    public function test_registration_requires_otp_valid_document_and_guardian_for_minors(): void
    {
        $path = self::BASE.'registrations';
        $this->postJson($path, self::DATA)->assertForbidden();
        $this->authenticate();
        foreach (['thai', 'nonthai', 'pink'] as $kind) {
            $this->postJson($path, ['kind' => $kind, 'document' => '0000000000000'] + self::DATA)->assertJsonValidationErrors('document');
        }
        $this->postJson($path, ['country' => ''] + self::DATA)->assertJsonValidationErrors('country');
        $minor = ['dob' => now()->subYear()->toDateString(), 'kind' => 'none', 'document' => ''] + self::DATA;
        $this->postJson($path, $minor)->assertJsonValidationErrors('guardian');
        $this->postJson($path, ['guardian' => 'Test Guardian'] + $minor)->assertOk();
        $this->postJson($path, ['kind' => 'certificate'] + self::DATA)->assertOk();
        $this->assertDatabaseCount('registration_requests', 2);
    }

    public function test_encrypted_unique_submission_and_results_require_ownership_and_approval(): void
    {
        $this->authenticate();
        $path = self::BASE.'registrations';
        $ref = $this->postJson($path, self::DATA)->assertOk()->json('reference');
        $this->postJson($path, self::DATA)->assertConflict();
        $this->assertDatabaseCount('outbox', 1);
        $this->assertStringNotContainsString(self::DATA['document'], DB::table('registration_requests')->value('profile'));
        $this->assertSame(self::DATA['document'], decrypt(DB::table('outbox')->value('body'))['payload']['document']);
        $this->getJson(self::BASE.'patient/card')->assertForbidden();
        $this->postJson("$path/$ref/additional-information", ['additional' => 'demo'])->assertConflict();
        Registration::receive($ref, 1, ['status' => 'more']);
        $this->postJson("$path/$ref/additional-information", ['additional' => 'demo'])->assertOk();
        $this->assertDatabaseCount('outbox', 2);
        Registration::receive($ref, 2, ['status' => 'approved', 'hn' => '0001']);
        Registration::receive($ref, 2, ['status' => 'approved', 'hn' => '0001']);
        Registration::receive($ref, 1, ['status' => 'more']);
        $this->assertDatabaseCount('email_notifications', 5);
        $this->getJson("$path/$ref/status")->assertJsonPath('status', 'approved')->assertJsonMissingPath('hn');
        $this->getJson(self::BASE.'patient/card')->assertExactJson(['hn' => '0001']);
        $this->authenticate('other@example.test');
        $this->getJson("$path/$ref/status")->assertNotFound();
        $this->getJson(self::BASE.'patient/card', ['X-Registration-Reference' => $ref])->assertNotFound();
        $this->travel(31)->minutes();
        $this->getJson("$path/$ref/status")->assertUnauthorized();
    }

    public function test_hn_online_forms_can_be_closed_without_stopping_tracking_or_board(): void
    {
        config(['flow.hn_online' => false]);

        $this->getJson(self::BASE.'portal/config')->assertOk()->assertJsonPath('hn_online', false);
        $this->getJson(self::BASE.'health')->assertOk()->assertJsonPath('ok', true);
        $this->getJson(self::BASE.'public/board')->assertStatus(404); // no snapshot in this test; route still reachable

        $this->postJson(self::BASE.'auth/email/otp', ['email' => 'user@example.test', 'locale' => 'th'])->assertStatus(503);
        $this->postJson(self::BASE.'auth/email/verify', ['code' => '123456'])->assertStatus(503);
        $this->postJson(self::BASE.'registrations', self::DATA)->assertStatus(503);
        $this->getJson(self::BASE.'patient/card')->assertStatus(503);
        // Clearing the session is still allowed so a visitor can leave the form.
        $this->postJson(self::BASE.'auth/email/clear')->assertOk();
    }
}
