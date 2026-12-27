<?php

namespace Tests\Feature;

use App\Services\Accounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StaffTest extends TestCase
{
    use RefreshDatabase;

    private array $creds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->creds = ['username' => 'teststaff', 'password' => bin2hex(random_bytes(10))];
        Accounts::create($this->creds + ['role' => 'admin']);
    }

    public function test_login_logout_and_password_change(): void
    {
        $this->getJson('/api/v1/board')->assertUnauthorized();
        $this->postJson('/api/v1/login', ['password' => 'bad'] + $this->creds)->assertUnauthorized();
        $this->postJson('/api/v1/login', $this->creds)->assertOk()->assertJsonPath('role', 'admin');
        $this->getJson('/api/v1/board')->assertOk();
        $new = bin2hex(random_bytes(10));
        $this->postJson('/api/v1/password', ['password' => $new, 'password_confirmation' => $new, 'current_password' => $this->creds['password']])->assertOk();
        $this->getJson('/api/v1/board')->assertUnauthorized();
        $this->postJson('/api/v1/login', $this->creds)->assertUnauthorized();
        $this->postJson('/api/v1/login', ['password' => $new] + $this->creds)->assertOk();
        $this->postJson('/api/v1/logout')->assertOk();
        $this->getJson('/api/v1/board')->assertUnauthorized();
        $this->assertDatabaseHas('access_events', ['event' => 'logout']);
    }

    public function test_account_management_revocation_and_timeout(): void
    {
        $this->postJson('/api/v1/login', $this->creds)->assertOk();
        $this->postJson('/api/v1/accounts/1/access', ['active' => false])->assertForbidden();
        $other = ['username' => 'second', 'password' => bin2hex(random_bytes(9)), 'role' => 'admin'];
        $this->postJson('/api/v1/accounts', $other)->assertOk();
        $this->getJson('/api/v1/accounts')->assertJsonMissingPath('0.password');
        $this->postJson('/api/v1/accounts/2/access', ['active' => false])->assertOk();
        $this->withSession(['activity' => time() - 1850])->getJson('/api/v1/board')->assertUnauthorized();
        $this->postJson('/api/v1/login', $other)->assertUnauthorized();
    }

    public function test_lockout(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/login', ['password' => 'bad'] + $this->creds)->assertUnauthorized();
        }
        $this->postJson('/api/v1/login', $this->creds)->assertStatus(429);
    }

    public function test_booking_reception_without_otp_and_local_only_details(): void
    {
        $this->postJson('/api/v1/login', $this->creds)->assertOk();
        DB::table('service_points')->insert(['code' => 'REG', 'name' => 'Registration', 'prefix' => 'REG', 'room' => 'A', 'open' => true, 'roomcode' => 'REG01', 'clinic' => 'OPD', 'send_scr_room' => 'SCR1']);
        DB::table('service_slots')->insert(['point' => 'REG', 'date' => now()->toDateString(), 'start' => '00:00', 'end' => '24:00', 'capacity' => 10, 'open' => true]);
        $lookup = $this->postJson('/api/v1/himpro/patient-lookup', ['hn' => 'TEST-002'])->assertOk()
            ->assertJsonPath('source', 'mock')->json('patient');
        $this->assertCount(2, $lookup['classes']);
        $this->assertArrayNotHasKey('cardid', $lookup);

        $data = ['hn' => 'TEST-002', 'point' => 'REG', 'verified' => true, 'listno' => 2, 'date' => now('Asia/Bangkok')->toDateString()];
        $row = $this->postJson('/api/v1/tickets', $data)->assertOk()
            ->assertJsonPath('state', 'ISSUED')->assertJsonPath('class_code', 'DEMO')->json();
        $this->postJson('/api/v1/tickets', $data)->assertConflict();
        $this->assertDatabaseCount('arrivals', 1);
        $details = decrypt(DB::table('arrivals')->value('details'));
        $this->assertSame(2, $details['class']['listno']);
        $this->assertSame('ผู้ทดสอบ สอง', $details['patient']['fullname']);
        $this->assertStringNotContainsString('cardid', json_encode($details));

        $inspect = $this->getJson('/api/v1/tickets/'.$row['id'].'/patient?listno=2')->assertOk()
            ->assertJsonPath('ok', true)->json();
        $this->assertSame('ผู้ทดสอบ สอง', $inspect['patient']['fullname']);
        $this->assertArrayNotHasKey('cardid', $inspect['patient']);

        $received = $this->postJson('/api/v1/tickets/'.$row['id'].'/receive', ['version' => $row['version'], 'listno' => 2])
            ->assertOk()->json();
        $this->assertSame('WAITING', $received['state']);
        $this->assertSame('manual', $received['his_status']);
        $this->assertDatabaseCount('himpro_write_log', 0);

        foreach (DB::table('outbox')->pluck('body') as $body) {
            $this->assertSame([], array_intersect(['hn', 'name', 'phone', 'dob', 'address', 'visit', 'ptclass', 'cardid'], array_keys(decrypt($body)['payload'])));
        }
    }
}
