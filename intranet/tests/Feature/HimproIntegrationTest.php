<?php

namespace Tests\Feature;

use App\Services\Accounts;
use App\Services\HimproPatientReader;
use App\Services\HimproReferenceReader;
use App\Services\HimproWriteGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class HimproIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function memoryHisPdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE pt_pt (hn TEXT, cardid TEXT, passport TEXT, pttitle TEXT, ptfname TEXT, ptlname TEXT, ptsex TEXT, ptdob TEXT, ptphone TEXT, ptaddress TEXT)');
        $pdo->exec('CREATE TABLE pt_ptclass (hn TEXT, listno INTEGER, ptclass TEXT, subclass TEXT, classNo TEXT, startdate TEXT, expire TEXT, mainhos TEXT, subhos TEXT, class_default INTEGER)');
        $pdo->exec('CREATE TABLE hos_roomno (pcucode TEXT, roomcode TEXT, roomname TEXT)');
        $pdo->exec('CREATE TABLE hos_clinic (pcucode TEXT, code TEXT, NAME TEXT)');
        $pdo->exec('CREATE TABLE hos_status_opd (pcucode TEXT, code TEXT, name TEXT, statustype TEXT)');
        $pdo->exec('CREATE TABLE hos_insclasses (pcucode TEXT, code TEXT, Name TEXT)');

        $pdo->exec("INSERT INTO pt_pt VALUES ('0001234', '1100200300401', '', 'นาย', 'ทดสอบ', 'ระบบ', '1', '1990-01-01', '0810000000', '123 หมู่ 1')");
        $pdo->exec("INSERT INTO pt_pt VALUES ('0007777', '1-1002-00300-40-1', '', 'นาย', 'ทดสอบ', 'ขีด', '1', '1991-02-03', '', '')");
        $pdo->exec("INSERT INTO pt_pt VALUES ('0005678', '1100200300402', 'P12345', 'นาง', 'ซ้ำ', 'หนึ่ง', '2', '1985-05-05', '0810000001', '456 หมู่ 2')");
        $pdo->exec("INSERT INTO pt_pt VALUES ('0005679', '1100200300402', 'P12345', 'นาง', 'ซ้ำ', 'สอง', '2', '1985-05-05', '0810000002', '789 หมู่ 3')");
        $pdo->exec("INSERT INTO pt_ptclass VALUES ('0001234', 1, 'UCS', NULL, 'UCS-0001', '2025-01-01', '2027-12-31', '10832', '10832', 1)");
        $pdo->exec("INSERT INTO hos_roomno VALUES ('10832', 'REG01', 'เวชระเบียน 1')");
        $pdo->exec("INSERT INTO hos_clinic VALUES ('10832', 'OPD', 'ตรวจทั่วไป')");
        $pdo->exec("INSERT INTO hos_status_opd VALUES ('10832', '0', 'รอตรวจ', 'OPEN')");
        $pdo->exec("INSERT INTO hos_insclasses VALUES ('10832', 'UCS', 'สิทธิ์ทดสอบ')");

        return $pdo;
    }

    public function test_patient_and_reference_readers_against_his_schema(): void
    {
        $pdo = $this->memoryHisPdo();
        $patientReader = new HimproPatientReader($pdo, '_');
        $refReader = new HimproReferenceReader($pdo, '_', '10832');

        $patient = $patientReader->findByHn('0001234');
        $this->assertNotNull($patient);
        $this->assertSame('นาย ทดสอบ ระบบ', $patient['fullname']);
        $this->assertArrayNotHasKey('cardid', $patient);
        $this->assertFalse($patient['ambiguous']);
        $this->assertCount(1, $patient['classes']);
        $this->assertSame('UCS', $patient['classes'][0]['ptclass']);
        $this->assertSame('UCS-0001', $patient['classes'][0]['classNo']);
        $this->assertSame('2027-12-31', $patient['classes'][0]['expire']);
        $named = (new HimproPatientReader($pdo, '_', '10832'))->findByHn('0001234');
        $this->assertSame('สิทธิ์ทดสอบ', $named['classes'][0]['insclass_name']);
        $this->assertNull($patient['classes'][0]['insclass_name']);
        $forWrite = $patientReader->findForWrite('0001234');
        $this->assertSame('1100200300401', $forWrite['cardid']);

        $matchSingle = $patientReader->matchRegistration(['kind' => 'thai', 'document' => '1100200300401', 'dob' => '1990-01-01']);
        $this->assertFalse($matchSingle['ambiguous']);
        $this->assertSame('0001234', $matchSingle['matches'][0]['hn']);
        $matchDashed = $patientReader->matchRegistration(['kind' => 'thai', 'document' => '1100200300401', 'dob' => '1991-02-03']);
        $this->assertSame('0007777', $matchDashed['matches'][0]['hn']);

        $matchDup = $patientReader->matchRegistration(['kind' => 'passport', 'document' => 'P12345', 'dob' => '1985-05-05']);
        $this->assertTrue($matchDup['ambiguous']);
        $this->assertCount(2, $matchDup['matches']);

        $refs = $refReader->references();
        $this->assertCount(1, $refs['clinics']);
        $this->assertSame('ตรวจทั่วไป', $refs['clinics'][0]['name']);
        $this->assertCount(1, $refs['rooms']);
        $this->assertCount(1, $refs['opd_statuses']);
    }

    public function test_write_gateway_enforces_release_gates(): void
    {
        $gateway = new HimproWriteGateway;
        $key = hash('sha256', 'test-op-1');
        $corr = (string) Str::uuid();

        $this->expectException(HttpException::class);
        try {
            $gateway->execute('hn_register', $corr, $key, ['name' => 'Test'], fn () => 'HN-999');
        } catch (HttpException $e) {
            $this->assertSame(503, $e->getStatusCode());
            throw $e;
        }
    }

    public function test_himpro_status_reconcile_and_lookup_endpoints(): void
    {
        $creds = ['username' => 'himproadmin', 'password' => bin2hex(random_bytes(10))];
        Accounts::create($creds + ['role' => 'admin']);
        $this->postJson('/api/v1/login', $creds)->assertOk();

        $logId = DB::table('himpro_write_log')->insertGetId([
            'correlation' => (string) Str::uuid(),
            'operation' => 'hn_register',
            'idempotency_key' => hash('sha256', 'ambiguous-1'),
            'payload_hash' => hash('sha256', '{}'),
            'status' => 'ambiguous',
            'error' => 'Timeout during 254 commit',
            'actor' => 'himproadmin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/himpro/status')
            ->assertOk()
            ->assertJsonPath('gates.write', false)
            ->assertJsonPath('ambiguous.0.id', $logId);

        $this->postJson('/api/v1/himpro/reconcile/'.$logId, [
            'status' => 'confirmed',
            'target_ref' => '0009999',
        ])->assertOk();

        $this->assertDatabaseHas('himpro_write_log', [
            'id' => $logId,
            'status' => 'confirmed',
            'target_ref' => '0009999',
        ]);

        $this->postJson('/api/v1/himpro/patient-lookup', ['hn' => 'TEST-001'])
            ->assertOk()
            ->assertJsonPath('source', 'mock')
            ->assertJsonPath('patient.fullname', 'ผู้ทดสอบ หนึ่ง');
    }

    public function test_database_connections_include_his_read_and_his_main(): void
    {
        $this->assertSame('192.168.111.251', config('database.connections.his_read.host'));
        $this->assertSame('tis620', config('database.connections.his_read.charset'));
        $this->assertSame('192.168.111.254', config('database.connections.his_main.host'));
        $this->assertSame('tis620', config('database.connections.his_main.charset'));
        $this->assertSame('his_main', config('himpro.himpro_write.connection'));
    }

    public function test_patient_reader_converts_tis620_text_and_normalises_zero_dates_and_sex_codes(): void
    {
        $pdo = $this->memoryHisPdo();
        $tis = fn (string $text) => iconv('UTF-8', 'TIS-620', $text);
        $pdo->prepare('UPDATE pt_pt SET pttitle = ?, ptfname = ?, ptlname = ?, ptsex = ?, ptaddress = ? WHERE hn = ?')
            ->execute([$tis('นาย'), $tis('สมชาย'), $tis('ทดสอบ'), 'SX2', $tis('ระยอง'), '0001234']);
        $pdo->exec("UPDATE pt_ptclass SET startdate = '0000-00-00', expire = '0000-00-00' WHERE hn = '0001234'");

        $patient = (new HimproPatientReader($pdo, '_'))->findByHn('0001234');

        $this->assertSame('นาย สมชาย ทดสอบ', $patient['fullname']);
        $this->assertTrue(mb_check_encoding($patient['fullname'], 'UTF-8'));
        $this->assertSame('ระยอง', $patient['address']);
        $this->assertSame('2', $patient['sex']); // SX2 -> hosp.csex code 2
        $this->assertNull($patient['classes'][0]['startdate']);
        $this->assertNull($patient['classes'][0]['expire']);
    }
}

