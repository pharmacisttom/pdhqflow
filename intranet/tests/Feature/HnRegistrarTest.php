<?php

namespace Tests\Feature;

use App\Services\HimHnRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PDO;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class HnRegistrarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withSession(['actor' => 'test', 'role' => 'admin']);
        config([
            'flow.live' => true,
            'flow.facility' => '10832',
            'himpro.flags' => ['write' => true, 'patient_write' => true, 'visit_write' => false, 'queue_write' => false],
        ]);
    }

    private function sqlite(int $nextNo = 100): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("ATTACH DATABASE ':memory:' AS pt");
        $pdo->exec("ATTACH DATABASE ':memory:' AS hosdata");
        $pdo->exec('CREATE TABLE pt.pt (hn TEXT PRIMARY KEY, regdate TEXT, cardid TEXT, pttitle TEXT, ptfname TEXT, ptlname TEXT, ptsex TEXT, ptdob TEXT, ptdobtrust TEXT, married TEXT, ptblgr TEXT, ptnation TEXT, ptrace TEXT, religion TEXT, ptphone TEXT, pcucode TEXT, typeHn TEXT, timereg TEXT, user_update TEXT, updatedate TEXT, date_update TEXT, passport TEXT, encrypted INTEGER NOT NULL, sendamp INTEGER NOT NULL, sendpro INTEGER NOT NULL, carduser TEXT)');
        $pdo->exec('CREATE TABLE hosdata.docno (code TEXT, no INTEGER, year TEXT, width INTEGER)');
        $year = now('Asia/Bangkok')->format('Y');
        $pdo->exec("INSERT INTO hosdata.docno (code, no, year, width) VALUES ('HN', $nextNo, '$year', 7)");

        return $pdo;
    }

    private function profile(array $extra = []): array
    {
        return $extra + [
            'name' => 'นาย ทดสอบ ระบบเอสเอ็น', 'dob' => '1990-01-01', 'kind' => 'thai',
            'document' => '1100200300401', 'country' => 'TH', 'guardian' => '', 'additional' => '', 'purpose' => 'new',
        ];
    }

    private function httpStatus(callable $fn): int
    {
        try {
            $fn();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        }
        $this->fail('Expected an HttpException');
    }

    public function test_open_allocates_next_hn_from_hosdata_docno_and_inserts_pt_pt(): void
    {
        $pdo = $this->sqlite(100);
        $registrar = new HimHnRegistrar(fn () => $pdo);

        $first = $registrar->open($this->profile());
        $this->assertSame('0000101', $first['hn']);
        $row = $pdo->query("SELECT * FROM pt.pt WHERE hn = '0000101'")->fetch(PDO::FETCH_ASSOC);
        $this->assertSame('นาย', $row['pttitle']);
        $this->assertSame('ทดสอบ', $row['ptfname']);
        $this->assertSame('ระบบเอสเอ็น', $row['ptlname']);
        $this->assertSame('SX1', $row['ptsex']);
        $this->assertSame('1-1002-00300-40-1', $row['cardid']);
        $this->assertSame('', $row['passport']);
        $this->assertSame('AGETY1', $row['ptdobtrust']);
        $this->assertSame('HNTY1', $row['typeHn']);
        $this->assertSame('10832', $row['pcucode']);
        $this->assertSame('1990-01-01', $row['ptdob']);
        $this->assertSame(0, (int) $row['encrypted']);
        $this->assertSame('test', $row['user_update']);
        $this->assertSame(101, (int) $pdo->query("SELECT no FROM hosdata.docno WHERE code = 'HN'")->fetchColumn());
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM pt.pt')->fetchColumn());

        $second = $registrar->open($this->profile(['document' => '1100200300402']));
        $this->assertSame('0000102', $second['hn']);
    }

    public function test_allocator_skips_existing_hn_and_refuses_a_duplicate_document(): void
    {
        $pdo = $this->sqlite(100);
        $pdo->exec("INSERT INTO pt.pt (hn, ptdob, encrypted, sendamp, sendpro) VALUES ('0000101', '1990-01-01', 0, 0, 0)");
        $registrar = new HimHnRegistrar(fn () => $pdo);

        $result = $registrar->open($this->profile(['kind' => 'passport', 'document' => 'P-0001']));
        $this->assertSame('0000102', $result['hn']);
        $this->assertSame(102, (int) $pdo->query("SELECT no FROM hosdata.docno WHERE code = 'HN'")->fetchColumn());

        // Same document + DOB already exists: no second HN.
        $this->assertSame(409, $this->httpStatus(fn () => $registrar->open($this->profile(['kind' => 'passport', 'document' => 'P-0001']))));
        $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM pt.pt')->fetchColumn());
    }

    public function test_dry_run_rolls_back_and_does_not_burn_the_number(): void
    {
        $pdo = $this->sqlite(100);
        $registrar = new HimHnRegistrar(fn () => $pdo);

        $dry = $registrar->open($this->profile(), true);
        $this->assertSame('0000101', $dry['hn']);
        $this->assertTrue($dry['dry_run']);
        $this->assertSame('นาย', $dry['preview']['pttitle']);
        $this->assertSame(100, (int) $pdo->query("SELECT no FROM hosdata.docno WHERE code = 'HN'")->fetchColumn());
        $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM pt.pt')->fetchColumn());

        $real = $registrar->open($this->profile());
        $this->assertSame('0000101', $real['hn']);
    }

    public function test_write_is_refused_until_both_hn_gates_are_on(): void
    {
        $pdo = $this->sqlite(100);
        $registrar = new HimHnRegistrar(fn () => $pdo);
        config(['himpro.flags' => ['write' => true, 'patient_write' => false, 'visit_write' => false, 'queue_write' => false]]);
        $this->assertSame(503, $this->httpStatus(fn () => $registrar->open($this->profile())));
        $this->assertSame(100, (int) $pdo->query("SELECT no FROM hosdata.docno WHERE code = 'HN'")->fetchColumn());
    }
}
