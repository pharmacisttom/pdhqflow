<?php

namespace Tests\Feature;

use App\Services\HimproVisitReader;
use PDO;
use Tests\TestCase;

class VisitReaderTest extends TestCase
{
    public function test_multiple_queues_do_not_create_multiple_visits_and_unknown_status_requires_review(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec("ATTACH DATABASE ':memory:' AS opd");
        $db->exec('CREATE TABLE opd.opd(pcucode TEXT,regdate TEXT,hn TEXT,frequency INTEGER,fullname TEXT,timereg TEXT,regroom TEXT,clinic TEXT,ptclass TEXT,close_visit TEXT)');
        $db->exec('CREATE TABLE opd.oqueue(pcucode TEXT,regdate TEXT,hn TEXT,frequency INTEGER,queue INTEGER,regroom TEXT,status TEXT)');
        $day = now('Asia/Bangkok')->toDateString();
        foreach ([1, 2, 3, 4] as $i) {
            $db->prepare('INSERT INTO opd.opd VALUES (?,?,?,?,?,?,?,?,?,?)')->execute(['TEST', $day, '00021', $i, 'Synthetic', '08:00', 'A', 'C', 'X', $i === 3 ? null : 'OPEN_TEST']);
            if ($i !== 2) {
                $db->prepare('INSERT INTO opd.oqueue VALUES (?,?,?,?,?,?,?)')->execute(['TEST', $day, '00021', $i, 1, 'A', 'demo']);
            }
        }
        $db->prepare('INSERT INTO opd.oqueue VALUES (?,?,?,?,?,?,?)')->execute(['TEST', $day, '00021', 1, 2, 'B', 'demo']);
        $db->exec('PRAGMA query_only=ON');
        $reader = new HimproVisitReader($db, 'TEST', ['OPEN_TEST']);
        $this->assertSame([], $reader->today('21'));
        $rows = $reader->today('00021');
        $this->assertCount(4, $rows);
        $this->assertCount(2, $rows[0]['queues']);
        $this->assertSame([true, true, true, false], array_column($rows, 'review_required'));
        $this->assertSame(4, count(array_unique(array_column($rows, 'key'))));
    }

    public function test_configuration_must_be_verified(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new HimproVisitReader(new PDO('sqlite::memory:'), 'TEST', []);
    }
}
