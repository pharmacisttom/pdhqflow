<?php

namespace Tests\Feature;

use App\Services\HimproWriteGateway;
use App\Services\OpdVisitWriter;
use App\Services\PatientDirectory;
use App\Services\PatientVerification;
use App\Services\SyntheticPatients;
use App\Services\VisitRechecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Tests\TestCase;

class BookingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/';

    private string $today;

    private string $tomorrow;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->travelTo(now('Asia/Bangkok')->setTime(8, 0));
        $this->today = now('Asia/Bangkok')->toDateString();
        $this->tomorrow = now('Asia/Bangkok')->addDay()->toDateString();
        $this->withSession(['actor' => 'test', 'role' => 'admin']);
        $this->postJson(self::API.'points', [
            'code' => 'REG', 'name' => 'ลงทะเบียน', 'room' => '1', 'open' => true,
            'roomcode' => 'REG01', 'clinic' => 'OPD', 'send_scr_room' => 'SCR1',
        ])->assertOk();
        $this->slot($this->today, '00:00', '24:00', 20);
        $this->slot($this->tomorrow, '08:00', '09:00', 2);
        $this->slot($this->tomorrow, '09:00', '10:00', 1);
        $this->slot(now('Asia/Bangkok')->addDays(2)->toDateString(), '08:00', '09:00', 5);
    }

    private function slot(string $date, string $start, string $end, int $capacity): array
    {
        return $this->postJson(self::API.'slots', compact('date', 'start', 'end', 'capacity') + ['point' => 'REG', 'open' => true])
            ->assertOk()->json();
    }

    private function book(array $extra = [])
    {
        return $this->postJson(self::API.'tickets', $extra + ['hn' => 'TEST-001', 'point' => 'REG', 'verified' => true, 'listno' => 1]);
    }

    private function receive(array $row, array $extra = [])
    {
        return $this->postJson(self::API.'tickets/'.$row['id'].'/receive', $extra + [
            'version' => $row['version'], 'listno' => $row['class_listno'] ?: 1,
        ]);
    }

    private function fakeHis(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE opd_opd (pcucode TEXT NOT NULL, regdate TEXT NOT NULL, hn TEXT NOT NULL, frequency INTEGER NOT NULL, cardid TEXT NOT NULL, timereg TEXT, timestart TEXT, regperiod TEXT, regroom TEXT, clinic TEXT, sendScrRoom TEXT, fullname TEXT, yage INTEGER, mage INTEGER, dage INTEGER, ptclass TEXT, noptclass TEXT, class_expire TEXT, hospmain TEXT, hospsub TEXT, oldnew TEXT, comein TEXT, typevisit TEXT, reguser TEXT, encrypted INTEGER NOT NULL, sendamp INTEGER NOT NULL, sendpro INTEGER NOT NULL, secret INTEGER NOT NULL, PRIMARY KEY (regdate, hn, frequency, cardid))');
        $pdo->exec('CREATE TABLE opd_oqueue (pcucode TEXT NOT NULL, regdate TEXT NOT NULL, hn TEXT NOT NULL, frequency INTEGER NOT NULL, queue INTEGER NOT NULL, regroom TEXT, status TEXT, sendscrroom TEXT, scrqueue INTEGER NOT NULL, lab INTEGER NOT NULL, xray INTEGER NOT NULL, oper_other INTEGER NOT NULL, refer INTEGER NOT NULL, admit INTEGER NOT NULL, drug INTEGER NOT NULL, dent INTEGER NOT NULL, bill INTEGER NOT NULL, death TEXT NOT NULL, invested INTEGER NOT NULL, encrypted INTEGER NOT NULL, sendamp INTEGER NOT NULL, sendpro INTEGER NOT NULL, PRIMARY KEY (regdate, queue))');

        return $pdo;
    }

    private function writeConfig(): void
    {
        config([
            'flow.live' => true,
            'flow.facility' => '10832',
            'himpro.flags' => ['write' => true, 'patient_write' => false, 'visit_write' => true, 'queue_write' => true],
            'himpro.write.allocator' => 'locked_max_plus_one',
            'himpro.write.defaults' => [
                'opd' => ['encrypted' => 0, 'sendamp' => 0, 'sendpro' => 0, 'secret' => 0],
                'oqueue' => ['scrqueue' => 0, 'lab' => 0, 'xray' => 0, 'oper_other' => 0, 'refer' => 0, 'admit' => 0, 'drug' => 0, 'dent' => 0, 'bill' => 0, 'death' => '', 'invested' => 0, 'encrypted' => 0, 'sendamp' => 0, 'sendpro' => 0],
            ],
            'himpro.codes' => [
                'status' => 'W', 'oldnew' => 'O', 'comein' => 'W', 'typevisit' => 'OPD',
                'period_morning' => 'M', 'period_afternoon' => 'A', 'period_night' => 'N',
            ],
        ]);
    }

    private function fakeWriter(PDO $pdo, bool $withRecheck = true): OpdVisitWriter
    {
        $allocator = function (PDO $pdo, array $ctx): array {
            $f = $pdo->prepare('SELECT COALESCE(MAX(frequency),0) FROM opd_opd WHERE pcucode = ? AND regdate = ? AND hn = ?');
            $f->execute([$ctx['facility'], $ctx['regdate'], $ctx['hn']]);
            $q = $pdo->prepare('SELECT COALESCE(MAX(queue),0) FROM opd_oqueue WHERE regdate = ?');
            $q->execute([$ctx['regdate']]);

            return ['frequency' => (int) $f->fetchColumn() + 1, 'queue' => (int) $q->fetchColumn() + 1];
        };
        $writer = new OpdVisitWriter(fn () => $pdo, 'opd_opd', 'opd_oqueue', $allocator, config('himpro.write.defaults'));
        $this->app->instance(OpdVisitWriter::class, $writer);
        $this->flushRouteControllers();
        if ($withRecheck) {
            $this->app->instance(VisitRechecker::class, new class extends VisitRechecker
            {
                public function visits(string $hn): array
                {
                    return [['visit' => ['frequency' => 1], 'queues' => [['number' => 1, 'status' => 'SC']]]];
                }
            });
        }

        return $writer;
    }

    /** Laravel caches the controller on each Route instance during a test; drop it so new bindings apply. */
    private function flushRouteControllers(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            $route->controller = null;
        }
    }

    public function test_booking_can_select_a_future_date_and_slot_and_blocks_same_day_duplicates(): void
    {
        $slots = $this->getJson(self::API.'slots?date='.$this->tomorrow.'&point=REG')->assertOk()->json('slots');
        $this->assertCount(2, $slots);
        $this->assertSame(2, $slots[0]['remaining']);

        $row = $this->book(['date' => $this->tomorrow, 'slot_id' => $slots[0]['id']])->assertOk()->json();
        $this->assertSame('BOOKED', $row['state']);
        $this->assertSame($this->tomorrow, $row['date']);
        $this->assertSame('REG-001', $row['number']);
        $this->assertSame('DEMO', $row['class_code']);
        $this->assertNull($row['his_status']);
        $this->assertDatabaseCount('himpro_write_log', 0);
        $this->assertSame(1, DB::table('queue_events')->where('action', 'issue')->where('ticket', $row['id'])->count());
        $this->assertSame(0, DB::table('queue_events')->whereIn('action', ['receive-manual', 'receive-his', 'receive-ambiguous'])->count());
        $this->assertSame(1, DB::table('service_slots')->where('id', $slots[0]['id'])->value('used'));

        $journey = DB::table('patient_journeys')->where('id', $row['journey'])->first();
        $this->assertSame($this->tomorrow, $journey->date);
        $this->assertSame(\Illuminate\Support\Carbon::parse($this->tomorrow.' 23:59:59', 'Asia/Bangkok')->timestamp, (int) $journey->expires);

        // Same HN, same date again is refused even if another slot is free.
        $this->book(['date' => $this->tomorrow, 'slot_id' => $slots[1]['id']])->assertConflict();

        // Same HN on another date is allowed (one appointment per date).
        $dayAfter = now('Asia/Bangkok')->addDays(2)->toDateString();
        $other = $this->book(['date' => $dayAfter])->assertOk()->json();
        $this->assertSame('BOOKED', $other['state']);
        $this->assertSame('REG-001', $other['number'], 'queue numbers restart for each service date');

        // Another patient can take the second slot; then the day is full.
        $this->book(['hn' => 'TEST-002', 'date' => $this->tomorrow, 'slot_id' => $slots[1]['id'], 'listno' => 2])->assertOk();
        $this->book(['hn' => 'OTHER-1', 'date' => $this->tomorrow])->assertOk()->assertJsonPath('start', '08:00');
        $this->book(['hn' => 'OTHER-2', 'date' => $this->tomorrow])->assertConflict(); // no free slot
        $this->assertCount(0, $this->getJson(self::API.'slots?date='.$this->tomorrow)->json('slots'));
    }

    public function test_booking_date_and_slot_validation(): void
    {
        $yesterday = now('Asia/Bangkok')->subDay()->toDateString();
        $tooFar = now('Asia/Bangkok')->addDays(91)->toDateString();
        $this->book(['date' => $yesterday])->assertUnprocessable();
        $this->book(['date' => $tooFar])->assertUnprocessable();
        $this->getJson(self::API.'slots?date='.$yesterday)->assertUnprocessable();

        $wrongPoint = DB::table('service_slots')->insertGetId(['point' => 'REG', 'date' => now('Asia/Bangkok')->addDays(3)->toDateString(), 'start' => '08:00', 'end' => '09:00', 'capacity' => 3, 'open' => true]);
        $this->postJson(self::API.'points', ['code' => 'LAB', 'name' => 'Lab', 'room' => 'L', 'open' => true])->assertOk();
        $this->slot(now('Asia/Bangkok')->addDays(3)->toDateString(), '10:00', '11:00', 3);
        $this->book(['date' => now('Asia/Bangkok')->addDays(3)->toDateString(), 'slot_id' => $wrongPoint, 'point' => 'LAB'])->assertConflict();

        $closed = DB::table('service_slots')->where('date', $this->tomorrow)->where('start', '09:00')->update(['open' => false]);
        $this->assertSame(1, $closed);
        $closedId = DB::table('service_slots')->where('date', $this->tomorrow)->where('start', '09:00')->value('id');
        $this->book(['date' => $this->tomorrow, 'slot_id' => $closedId])->assertConflict();
    }

    public function test_patient_must_exist_in_himpru_with_an_active_confirmed_eligibility(): void
    {
        $this->book(['hn' => 'TEST-003'])->assertConflict(); // no ptclass row
        $this->book(['hn' => 'TEST-004'])->assertConflict(); // ambiguous patient
        $this->book(['hn' => 'TEST-001', 'listno' => 99])->assertUnprocessable();
        $this->book(['hn' => 'TEST-005'])->assertConflict(); // entitlement expired 2020

        $lookup = $this->postJson(self::API.'himpro/patient-lookup', ['hn' => 'TEST-002'])->assertOk()->json();
        $this->assertSame('mock', $lookup['source']);
        $this->assertCount(2, $lookup['patient']['classes']);
        $this->assertArrayNotHasKey('cardid', $lookup['patient']);

        $row = $this->book(['hn' => 'TEST-002', 'listno' => 1, 'name' => 'ชื่อที่หน้าจอส่งมา'])->assertOk()->json();
        $this->assertSame('UCS', $row['class_code']);
        $board = $this->getJson(self::API.'board')->assertOk()->json('tickets');
        $this->assertSame('ผู้ทดสอบ สอง', $board[0]['name'], 'the name always comes from HIMPRO, not from the request');
        $snapshot = decrypt(DB::table('arrivals')->value('details'));
        $this->assertSame('UCS-0002', $snapshot['class']['classNo']);
        $this->assertStringNotContainsString('cardid', json_encode($snapshot));
        $this->assertSame('test', $snapshot['verified_by']);
    }

    public function test_missing_patient_is_refused_and_nothing_is_booked(): void
    {
        $this->app->instance(PatientDirectory::class, new class extends PatientDirectory
        {
            public function find(string $hn): ?array
            {
                return $hn === 'GHOST-1' ? null : parent::find($hn);
            }
        });
        $this->book(['hn' => 'GHOST-1'])->assertNotFound();
        $this->assertDatabaseCount('queue_tickets', 0);
        $this->assertDatabaseCount('arrivals', 0);
    }

    public function test_arrival_lookup_by_number_hn_name_and_qr_token_then_manual_receive(): void
    {
        $row = $this->book()->assertOk()->json();
        $this->assertSame('ISSUED', $row['state']);
        $this->postJson(self::API.'arrival/lookup', ['q' => $row['number']])->assertOk()->assertJsonPath('via', 'search')->assertJsonCount(1, 'matches');
        $this->postJson(self::API.'arrival/lookup', ['q' => 'TEST-001'])->assertOk()->assertJsonCount(1, 'matches');
        $this->postJson(self::API.'arrival/lookup', ['q' => 'ผู้ทดสอบ'])->assertOk()->assertJsonCount(1, 'matches');
        $this->postJson(self::API.'arrival/lookup', ['q' => 'ไม่พบแน่นอน'])->assertOk()->assertJsonCount(0, 'matches');

        $token = $this->postJson(self::API.'tickets/'.$row['id'].'/print', ['version' => $row['version']])->assertOk()->json('token');
        $this->postJson(self::API.'arrival/lookup', ['q' => 'http://localhost/pdhqflow/cloud/public/#/journey/'.$token])
            ->assertOk()->assertJsonPath('via', 'qr')->assertJsonCount(1, 'matches')->assertJsonPath('matches.0.id', $row['id']);

        $fresh = $this->getJson(self::API.'tickets/'.$row['id'].'/patient?listno=1')->assertOk()->json();
        $this->assertTrue($fresh['ok']);
        $this->assertSame([], $fresh['reasons']);
        $this->assertSame('manual', $fresh['mode']);
        $this->assertSame('ผู้ทดสอบ หนึ่ง', $fresh['patient']['fullname']);
        $this->assertArrayNotHasKey('cardid', $fresh['patient']);

        $received = $this->receive($row)->assertOk()->json();
        $this->assertSame('WAITING', $received['state']);
        $this->assertSame('manual', $received['his_status']);
        $this->assertNull($received['his_queue']);
        $this->assertNotNull($received['checked_in_at']);
        $this->assertSame('DEMO', $received['class_code']);
        $this->assertSame(1, $received['class_listno']);
        $this->assertDatabaseCount('himpro_write_log', 0);
        $this->receive($received)->assertConflict();
        $this->postJson(self::API.'arrival/lookup', ['q' => $row['number']])->assertJsonCount(0, 'matches');

        // A future booking cannot be received before its date.
        $future = $this->book(['date' => $this->tomorrow, 'slot_id' => $this->getJson(self::API.'slots?date='.$this->tomorrow)->json('slots.0.id')])->assertOk()->json();
        $this->receive($future)->assertConflict();
        $this->assertSame('BOOKED', DB::table('queue_tickets')->where('id', $future['id'])->value('state'));
    }

    public function test_arrival_recheck_stops_when_his_name_or_eligibility_changed(): void
    {
        $row = $this->book()->assertOk()->json();
        $this->app->instance(PatientDirectory::class, new class extends PatientDirectory
        {
            public function find(string $hn): ?array
            {
                $p = parent::find($hn);
                $p['fullname'] = 'ชื่อที่เปลี่ยนไป';

                return $p;
            }

            public function forWrite(string $hn): ?array
            {
                $p = parent::forWrite($hn);
                $p['fullname'] = 'ชื่อที่เปลี่ยนไป';

                return $p;
            }
        });

        $inspect = $this->getJson(self::API.'tickets/'.$row['id'].'/patient?listno=1')->assertOk()->json();
        $this->assertFalse($inspect['ok']);
        $this->assertContains('ชื่อ-นามสกุลไม่ตรงกับข้อมูลที่ลงทะเบียนไว้', $inspect['reasons']);
        $this->receive($row)->assertConflict();
        $this->assertSame('ISSUED', DB::table('queue_tickets')->where('id', $row['id'])->value('state'));
        $this->assertDatabaseCount('himpro_write_log', 0);
    }

    public function test_receive_writes_opd_visit_and_oquequeue_once_when_gates_are_confirmed(): void
    {
        $this->writeConfig();
        $pdo = $this->fakeHis();
        $this->fakeWriter($pdo);

        $row = $this->book(['hn' => 'TEST-002', 'listno' => 1])->assertOk()->json();
        $received = $this->receive($row)->assertOk()->json();

        $this->assertSame('WAITING', $received['state']);
        $this->assertSame('confirmed', $received['his_status']);
        $this->assertSame(1, $received['his_frequency']);
        $this->assertSame(1, $received['his_queue']);
        $this->assertSame('matched', $received['his_verify']);
        $this->assertSame('SC', $received['his_oqueue_status']);
        $this->assertNotNull($received['his_written_at']);
        $this->assertNotNull($received['his_verified_at']);

        $visit = (array) $pdo->query('SELECT * FROM opd_opd')->fetch(PDO::FETCH_ASSOC);
        $queue = (array) $pdo->query('SELECT * FROM opd_oqueue')->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('10832', $visit['pcucode']);
        $this->assertSame($this->today, $visit['regdate']);
        $this->assertSame('TEST-002', $visit['hn']);
        $this->assertSame(1, $visit['frequency']);
        $this->assertSame(SyntheticPatients::CARDID, $visit['cardid']);
        $this->assertSame('ผู้ทดสอบ สอง', $visit['fullname']);
        $this->assertSame('08:00:00', $visit['timereg']);
        $this->assertSame('08:00', $visit['timestart']);
        $this->assertSame('M', $visit['regperiod']);
        $this->assertSame('REG01', $visit['regroom']);
        $this->assertSame('OPD', $visit['clinic']);
        $this->assertSame('SCR1', $visit['sendScrRoom']);
        $this->assertSame('UCS', $visit['ptclass']);
        $this->assertSame('UCS-0002', $visit['noptclass']);
        $this->assertSame('2029-12-31', $visit['class_expire']);
        $this->assertSame('10832', $visit['hospmain']);
        $this->assertSame('10832', $visit['hospsub']);
        $this->assertSame('O', $visit['oldnew']);
        $this->assertSame('W', $visit['comein']);
        $this->assertSame('OPD', $visit['typevisit']);
        $this->assertSame('test', $visit['reguser']);
        [$ageY, $ageM, $ageD] = PatientVerification::age('1985-05-05', $this->today);
        $this->assertSame($ageY, (int) $visit['yage']); // yage/mage/dage computed from ptdob
        $this->assertSame($ageM, (int) $visit['mage']);
        $this->assertSame($ageD, (int) $visit['dage']);
        $this->assertEquals(0, $visit['encrypted']);
        $this->assertEquals(0, $visit['secret']);

        $this->assertSame('10832', $queue['pcucode']);
        $this->assertSame(1, $queue['frequency']);
        $this->assertSame(1, $queue['queue']);
        $this->assertSame('REG01', $queue['regroom']);
        $this->assertSame('W', $queue['status']);
        $this->assertSame('SCR1', $queue['sendscrroom']);
        $this->assertEquals(0, $queue['scrqueue']);
        $this->assertSame('', $queue['death']);

        $log = DB::table('himpro_write_log')->sole();
        $this->assertSame('visit_create', $log->operation);
        $this->assertSame('confirmed', $log->status);
        $this->assertSame($row['id'], (int) $log->ticket_id);
        $this->assertSame('10832|'.$this->today.'|TEST-002|1|1', $log->target_ref);
        $stored = json_decode($log->result, true);
        $this->assertSame(1, $stored['frequency']);
        $this->assertSame(1, $stored['queue']);
        $this->assertSame('10832|'.$this->today.'|TEST-002|1|1', $stored['target_ref']);

        // Status pushed to the outbox carries the HIS queue number but no PHI.
        $event = decrypt(DB::table('outbox')->orderByDesc('id')->value('body'));
        $this->assertSame(1, $event['payload']['his_queue']);
        $this->assertSame('confirmed', $event['payload']['his_status']);
        $this->assertSame([], array_intersect(['hn', 'name', 'cardid', 'fullname'], array_keys($event['payload'])));

        // Second receive is refused before another HIS write could happen.
        $this->receive($received)->assertConflict();
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM opd_opd')->fetchColumn());
    }

    public function test_write_requires_complete_configuration_else_receive_stays_manual(): void
    {
        // Gates open but codes/mappings missing -> 503, nothing is written or changed.
        $this->writeConfig();
        config(['himpro.codes.status' => '', 'himpro.write.defaults' => []]);
        $row = $this->book()->assertOk()->json();
        $this->receive($row)->assertStatus(503);
        $this->assertSame('ISSUED', DB::table('queue_tickets')->where('id', $row['id'])->value('state'));
        $this->assertDatabaseCount('himpro_write_log', 0);

        $status = $this->getJson(self::API.'himpro/status')->assertOk()->json('readiness');
        $this->assertTrue($status['write_enabled']);
        $this->assertContains('code.status', $status['missing']);
        $this->assertContains('default.opd.secret', $status['missing']);
        $this->assertSame([], $status['points'][0]['missing']);

        // Closing one gate turns the same action into manual mode again.
        config(['himpro.flags.write' => false]);
        $manual = $this->receive($row)->assertOk()->json();
        $this->assertSame('manual', $manual['his_status']);
        $this->assertSame('WAITING', $manual['state']);
    }

    public function test_ambiguous_write_is_frozen_for_reconciliation_and_can_be_confirmed(): void
    {
        $this->writeConfig();
        $broken = new PDO('sqlite::memory:');
        $this->app->instance(OpdVisitWriter::class, new OpdVisitWriter(fn () => $broken, 'opd_opd', 'opd_oqueue',
            fn () => ['frequency' => 1, 'queue' => 1], config('himpro.write.defaults')));

        $row = $this->book()->assertOk()->json();
        $ambiguous = $this->receive($row)->assertOk()->json();
        $this->assertSame('ISSUED', $ambiguous['state']);
        $this->assertSame('ambiguous', $ambiguous['his_status']);
        $this->assertNull($ambiguous['his_frequency']);

        $log = DB::table('himpro_write_log')->sole();
        $this->assertSame('ambiguous', $log->status);
        $this->assertSame($row['id'], (int) $log->ticket_id);
        $this->assertNotEmpty($log->error);

        // A second click must not send another write.
        $this->receive($ambiguous)->assertConflict();
        $this->assertDatabaseCount('himpro_write_log', 1);

        $this->getJson(self::API.'himpro/status')->assertOk()->assertJsonPath('ambiguous.0.id', $log->id);
        $this->postJson(self::API.'himpro/reconcile/'.$log->id, ['status' => 'confirmed', 'target_ref' => 'reconciled'])
            ->assertUnprocessable(); // visit_create needs frequency + queue
        $this->postJson(self::API.'himpro/reconcile/'.$log->id, [
            'status' => 'confirmed', 'target_ref' => 'reconciled', 'frequency' => 2, 'queue' => 7,
        ])->assertOk();

        $fresh = DB::table('queue_tickets')->where('id', $row['id'])->first();
        $this->assertSame('WAITING', $fresh->state);
        $this->assertSame('confirmed', $fresh->his_status);
        $this->assertSame(2, (int) $fresh->his_frequency);
        $this->assertSame(7, (int) $fresh->his_queue);
        $this->assertSame('confirmed', DB::table('himpro_write_log')->where('id', $log->id)->value('status'));
        $this->assertSame('test', DB::table('himpro_write_log')->where('id', $log->id)->value('reconciled_by'));
    }

    public function test_failed_reconciliation_allows_one_new_attempt(): void
    {
        $this->writeConfig();
        $broken = new PDO('sqlite::memory:');
        $this->app->instance(OpdVisitWriter::class, new OpdVisitWriter(fn () => $broken, 'opd_opd', 'opd_oqueue',
            fn () => ['frequency' => 1, 'queue' => 1], config('himpro.write.defaults')));
        $row = $this->book()->assertOk()->json();
        $ambiguous = $this->receive($row)->assertOk()->json();
        $log = DB::table('himpro_write_log')->sole();
        $this->postJson(self::API.'himpro/reconcile/'.$log->id, ['status' => 'failed'])->assertOk();

        $failed = DB::table('queue_tickets')->where('id', $row['id'])->first();
        $this->assertSame('failed', $failed->his_status);
        $this->assertSame(1, (int) $failed->his_attempt);
        $this->assertSame('ISSUED', $failed->state);

        $pdo = $this->fakeHis();
        $this->fakeWriter($pdo);
        $retry = $this->receive(['id' => $row['id'], 'version' => $failed->version, 'class_listno' => 1])->assertOk()->json();
        $this->assertSame('WAITING', $retry['state']);
        $this->assertSame('confirmed', $retry['his_status']);
        $this->assertSame(2, DB::table('himpro_write_log')->where('ticket_id', $row['id'])->count());
        $this->assertSame(1, DB::table('himpro_write_log')->where('ticket_id', $row['id'])->where('status', 'failed')->count());
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM opd_opd')->fetchColumn());
    }

    public function test_gateway_replays_a_confirmed_key_without_calling_the_writer_again(): void
    {
        $this->writeConfig();
        $gateway = new HimproWriteGateway;
        $key = hash('sha256', 'idempotent-1');
        $calls = 0;
        $writer = function () use (&$calls) {
            $calls++;

            return ['frequency' => 3, 'queue' => 9, 'target_ref' => 'ref-3-9'];
        };
        $first = $gateway->execute('visit_create', (string) Str::uuid(), $key, ['ticket_id' => 1], $writer);
        $this->assertSame('confirmed', $first['status']);
        $this->assertFalse($first['replayed']);
        $second = $gateway->execute('visit_create', (string) Str::uuid(), $key, ['ticket_id' => 1], $writer);
        $this->assertSame('confirmed', $second['status']);
        $this->assertTrue($second['replayed']);
        $this->assertSame(['frequency' => 3, 'queue' => 9, 'target_ref' => 'ref-3-9'], $second['result']);
        $this->assertSame(1, $calls);
        $this->assertDatabaseCount('himpro_write_log', 1);
        try {
            $gateway->execute('visit_create', (string) Str::uuid(), $key, ['ticket_id' => 2], $writer);
            $this->fail('payload mismatch must be refused');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_public_tracking_link_shows_queue_status_without_identity(): void
    {
        $row = $this->book()->assertOk()->json();
        $sheet = $this->postJson(self::API.'tickets/'.$row['id'].'/print', ['version' => $row['version']])->assertOk()->json();
        $token = $sheet['token'];

        $track = $this->getJson('/api/v1/track/'.$token)->assertOk()->json();
        $this->assertSame($row['number'], $track['number']);
        $this->assertSame('ISSUED', $track['state']);
        $this->assertSame('ลงทะเบียน', $track['point']);
        $this->assertArrayNotHasKey('hn', $track);
        $this->assertArrayNotHasKey('name', $track);
        $this->assertStringNotContainsString('TEST-001', json_encode($track, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('ผู้ทดสอบ', json_encode($track, JSON_UNESCAPED_UNICODE));
        $this->getJson('/api/v1/track/'.str_repeat('a', 64))->assertNotFound();
        $this->getJson('/api/v1/track/short')->assertNotFound();
        $this->get('/track/'.$token)->assertOk()->assertSee('ติดตามคิวของฉัน');

        $received = $this->receive($row)->assertOk()->json();
        $after = $this->getJson('/api/v1/track/'.$token)->assertOk()->json();
        $this->assertSame('WAITING', $after['state']);
        $this->assertSame(0, $after['ahead']);

        $this->postJson(self::API.'tickets/'.$row['id'].'/revoke', ['version' => $received['version'], 'reason' => 'lost'])->assertOk();
        $this->getJson('/api/v1/track/'.$token)->assertNotFound();
    }

    public function test_tracking_link_is_only_valid_on_the_service_date(): void
    {
        $row = $this->book(['date' => $this->tomorrow])->assertOk()->json();
        $sheet = $this->postJson(self::API.'tickets/'.$row['id'].'/print', ['version' => $row['version']])->assertOk()->json();
        $this->getJson('/api/v1/track/'.$sheet['token'])->assertNotFound();
    }

    public function test_bulk_slots_open_selected_weekdays_and_skip_overlaps(): void
    {
        $from = now('Asia/Bangkok')->addDays(10)->toDateString();
        $to = now('Asia/Bangkok')->addDays(23)->toDateString();
        $payload = ['point' => 'REG', 'from' => $from, 'to' => $to, 'start' => '11:00', 'end' => '12:00', 'capacity' => 7, 'days' => [1, 2, 3, 4, 5]];
        $expected = 0;
        for ($c = \Illuminate\Support\Carbon::parse($from), $e = \Illuminate\Support\Carbon::parse($to); $c->lte($e); $c->addDay()) {
            if ($c->dayOfWeekIso <= 5) {
                $expected++;
            }
        }
        $first = $this->postJson(self::API.'slots/bulk', $payload)->assertOk()->json();
        $this->assertSame($expected, $first['created']);
        $this->assertSame(0, $first['skipped']);
        $slot = DB::table('service_slots')->where('point', 'REG')->where('date', $from)->where('start', '11:00')->first();
        $this->assertNotNull($slot);
        $this->assertSame(7, (int) $slot->capacity);
        $this->assertSame('12:00', $slot->end);
        $this->assertSame(0, (int) $slot->used);

        $again = $this->postJson(self::API.'slots/bulk', $payload)->assertOk()->json();
        $this->assertSame(0, $again['created']);
        $this->assertSame($expected, $again['skipped']);

        $this->postJson(self::API.'slots/bulk', ['from' => now('Asia/Bangkok')->subDay()->toDateString()] + $payload)->assertUnprocessable();
        $this->withSession(['role' => 'operator', 'point' => 'REG']);
        $this->postJson(self::API.'slots/bulk', $payload)->assertForbidden();
    }
}
