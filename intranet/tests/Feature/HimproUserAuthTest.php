<?php

namespace Tests\Feature;

use App\Services\Accounts;
use App\Services\HimproUserAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class HimproUserAuthTest extends TestCase
{
    use RefreshDatabase;

    private function pdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("ATTACH DATABASE ':memory:' AS hosdata");
        $pdo->exec('CREATE TABLE hosdata.user (userlogin TEXT, username TEXT, npass TEXT, password TEXT, netpass TEXT, netgpass TEXT, status TEXT, expire TEXT, master INTEGER)');
        $stmt = $pdo->prepare('INSERT INTO hosdata.user VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute(['SOMCHAI', 'สมชาย ใจดี', hash('sha224', 'CorrectHorse123!'), '', '', '', 'PASS1', '2099-12-31', 1]);
        $stmt->execute(['expired', 'บัญชีหมดอายุ', hash('sha224', 'Whatever123!'), '', '', '', 'PASS1', '2020-01-01', 0]);
        $stmt->execute(['legacy', 'บัญชีเก่า', '', 'LegacyPass1!', '', '', 'PASS2', '2099-12-31', 0]);

        return $pdo;
    }

    public function test_verify_sha224_npass_and_usability(): void
    {
        $auth = new HimproUserAuth($this->pdo());
        $row = $auth->find('somchai');
        $this->assertNotNull($row);
        $this->assertSame('สมชาย ใจดี', $row['username']);
        $this->assertTrue($auth->usable($row));
        $this->assertTrue($auth->verify($row, 'CorrectHorse123!'));
        $this->assertFalse($auth->verify($row, 'wrong'));

        $expired = $auth->find('expired');
        $this->assertNotNull($expired);
        $this->assertFalse($auth->usable($expired));

        $legacy = $auth->find('legacy');
        $this->assertTrue($auth->verify($legacy, 'LegacyPass1!'));
        $this->assertNull($auth->find('not-there'));
    }

    public function test_first_himpro_login_provisions_qflow_account_as_admin_for_master(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $pdo = $this->pdo();
        $this->app->instance(HimproUserAuth::class, new HimproUserAuth($pdo));
        $this->app['env'] = 'local';
        config(['flow.live' => true, 'flow.read' => true]);

        $this->postJson('/api/v1/login', ['username' => 'SOMCHAI', 'password' => 'CorrectHorse123!'])
            ->assertOk()->assertJsonPath('actor', 'สมชาย ใจดี')->assertJsonPath('role', 'admin');
        $this->assertDatabaseHas('staff_accounts', ['username' => 'somchai', 'role' => 'admin', 'active' => true]);
        $this->getJson('/api/v1/board')->assertOk();
        $this->assertSame('สมชาย ใจดี', session('actor'));

        $this->postJson('/api/v1/logout')->assertOk();
        $this->postJson('/api/v1/login', ['username' => 'somchai', 'password' => 'wrong-password'])->assertUnauthorized();
        $this->postJson('/api/v1/login', ['username' => 'somchai', 'password' => 'CorrectHorse123!'])->assertOk();
        $this->assertDatabaseCount('staff_accounts', 1);
    }

    public function test_qflow_local_account_still_works_when_not_in_himpro(): void
    {
        Accounts::create(['username' => 'localstaff', 'password' => 'LocalPassword123!', 'role' => 'admin']);
        $this->app->instance(HimproUserAuth::class, new HimproUserAuth($this->pdo()));

        $this->postJson('/api/v1/login', ['username' => 'localstaff', 'password' => 'LocalPassword123!'])
            ->assertOk()->assertJsonPath('actor', 'localstaff');
    }
}
