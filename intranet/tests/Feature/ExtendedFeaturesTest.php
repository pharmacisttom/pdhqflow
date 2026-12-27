<?php

namespace Tests\Feature;

use App\Services\Accounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExtendedFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private array $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = ['username' => 'adminuser', 'password' => bin2hex(random_bytes(10))];
        Accounts::create($this->admin + ['role' => 'admin']);
    }

    private function seedPointsAndSlots(): void
    {
        $today = now('Asia/Bangkok')->toDateString();
        $this->postJson('/api/v1/points', ['code' => 'REG', 'name' => 'Registration', 'room' => 'R1', 'open' => true])->assertOk();
        $this->postJson('/api/v1/points', ['code' => 'LAB', 'name' => 'Laboratory', 'room' => 'L1', 'open' => true])->assertOk();
        $this->postJson('/api/v1/slots', ['point' => 'REG', 'date' => $today, 'start' => '00:00', 'end' => '24:00', 'capacity' => 10, 'open' => true])->assertOk();
        $this->postJson('/api/v1/slots', ['point' => 'LAB', 'date' => $today, 'start' => '00:00', 'end' => '24:00', 'capacity' => 10, 'open' => true])->assertOk();
    }

    public function test_tv_account_access_and_isolation(): void
    {
        $this->postJson('/api/v1/login', $this->admin)->assertOk();
        $this->seedPointsAndSlots();

        $tvPass = bin2hex(random_bytes(10));
        $this->postJson('/api/v1/accounts', ['username' => 'tv.lobby', 'password' => $tvPass, 'role' => 'tv', 'point' => 'REG'])->assertOk();
        $this->postJson('/api/v1/logout')->assertOk();

        $this->postJson('/api/v1/login', ['username' => 'tv.lobby', 'password' => $tvPass])
            ->assertOk()
            ->assertJsonPath('role', 'tv')
            ->assertJsonPath('point', 'REG');

        $this->getJson('/api/v1/display')
            ->assertOk()
            ->assertJsonCount(1, 'points')
            ->assertJsonPath('points.0.code', 'REG');

        $this->getJson('/api/v1/board')->assertForbidden();
        $this->getJson('/api/v1/reports')->assertForbidden();
        $this->getJson('/api/v1/accounts')->assertForbidden();
        $this->postJson('/api/v1/tickets', ['hn' => 'HN001', 'name' => 'Test', 'point' => 'REG', 'verified' => true])->assertForbidden();
    }

    public function test_parallel_workflow_steps_and_journey_completion(): void
    {
        $this->postJson('/api/v1/login', $this->admin)->assertOk();
        $this->seedPointsAndSlots();

        $first = $this->postJson('/api/v1/tickets', [
            'hn' => 'HN-PAR-1',
            'name' => 'Parallel Patient',
            'point' => 'REG',
            'verified' => true,
            'listno' => 1,
        ])->assertOk()->json();
        $first = $this->postJson('/api/v1/tickets/'.$first['id'].'/receive', [
            'version' => $first['version'], 'listno' => 1,
        ])->assertOk()->json();

        $second = $this->postJson('/api/v1/tickets/'.$first['id'].'/parallel', [
            'version' => $first['version'],
            'point' => 'LAB',
            'reason' => 'Order lab work concurrently',
        ])->assertOk()->json();

        $this->assertSame($first['journey'], $second['journey']);
        $this->assertSame(2, $second['step']);
        $this->assertSame('LAB', $second['point']);

        // Cannot add duplicate parallel step at the same active point
        $this->postJson('/api/v1/tickets/'.$first['id'].'/parallel', [
            'version' => $first['version'],
            'point' => 'LAB',
            'reason' => 'Duplicate',
        ])->assertStatus(409);

        // Complete first ticket -> journey remains active because LAB is still open
        $this->postJson('/api/v1/tickets/'.$first['id'].'/call', ['version' => $first['version']])->assertOk();
        $this->postJson('/api/v1/tickets/'.$first['id'].'/start', ['version' => $first['version'] + 1])->assertOk();
        $this->postJson('/api/v1/tickets/'.$first['id'].'/complete', ['version' => $first['version'] + 2])->assertOk();

        $journey = DB::table('patient_journeys')->where('id', $first['journey'])->first();
        $this->assertNotNull($journey->active_key);
        $this->assertNull($journey->completed_at);

        // Receive, call, start, complete second ticket -> journey completes
        $labCheckin = $this->postJson('/api/v1/tickets/'.$second['id'].'/receive', ['version' => $second['version'], 'listno' => 1])->assertOk()->json();
        $this->postJson('/api/v1/tickets/'.$second['id'].'/call', ['version' => $labCheckin['version']])->assertOk();
        $this->postJson('/api/v1/tickets/'.$second['id'].'/start', ['version' => $labCheckin['version'] + 1])->assertOk();
        $this->postJson('/api/v1/tickets/'.$second['id'].'/complete', ['version' => $labCheckin['version'] + 2])->assertOk();

        $journeyAfter = DB::table('patient_journeys')->where('id', $first['journey'])->first();
        $this->assertNull($journeyAfter->active_key);
        $this->assertNotNull($journeyAfter->completed_at);
    }

    public function test_aggregate_reports_endpoint_and_scoping(): void
    {
        $this->postJson('/api/v1/login', $this->admin)->assertOk();
        $this->seedPointsAndSlots();

        $t1 = $this->postJson('/api/v1/tickets', [
            'hn' => 'HN-RPT-1',
            'name' => 'Report One',
            'point' => 'REG',
            'verified' => true,
            'listno' => 1,
        ])->assertOk()->json();
        $t1 = $this->postJson('/api/v1/tickets/'.$t1['id'].'/receive', [
            'version' => $t1['version'], 'listno' => 1,
        ])->assertOk()->json();
        $this->postJson('/api/v1/tickets/'.$t1['id'].'/call', ['version' => $t1['version']])->assertOk();
        $this->postJson('/api/v1/tickets/'.$t1['id'].'/start', ['version' => $t1['version'] + 1])->assertOk();
        $this->postJson('/api/v1/tickets/'.$t1['id'].'/complete', ['version' => $t1['version'] + 2])->assertOk();

        $today = now('Asia/Bangkok')->toDateString();
        $this->getJson("/api/v1/reports?from=$today&to=$today")
            ->assertOk()
            ->assertJsonPath('summary.total', 1)
            ->assertJsonPath('summary.completed', 1)
            ->assertJsonCount(2, 'byPoint');

        // Operator scoped to LAB sees only LAB in reports
        $opPass = bin2hex(random_bytes(10));
        $this->postJson('/api/v1/accounts', ['username' => 'op.lab', 'password' => $opPass, 'role' => 'operator', 'point' => 'LAB'])->assertOk();
        $this->postJson('/api/v1/logout')->assertOk();
        $this->postJson('/api/v1/login', ['username' => 'op.lab', 'password' => $opPass])->assertOk();

        $this->getJson("/api/v1/reports?from=$today&to=$today")
            ->assertOk()
            ->assertJsonPath('summary.total', 0)
            ->assertJsonCount(1, 'byPoint')
            ->assertJsonPath('byPoint.0.code', 'LAB')
            ->assertJsonPath('reviews', null);
    }
}
