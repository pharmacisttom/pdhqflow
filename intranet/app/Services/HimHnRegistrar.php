<?php

namespace App\Services;

use PDO;
use Throwable;

/**
 * Opens a new HN in HIMPRO 254 the same way HIMPRO's registration screen does:
 * take the next number from hosdata.docno (code HN, current year, width) while
 * holding HIMPRO's NEWHN lock, then insert the patient into pt.pt.
 *
 * Verified against the 254 routine pt.NewHNV2 (GET_LOCK('NEWHN',5) + docno
 * no/width + pt.pt insert). pcu.person is intentionally left to HIMPRO/PCU.
 */
class HimHnRegistrar
{
    public function __construct(private ?\Closure $connection = null) {}

    public static function enabled(): bool
    {
        $g = HimproWriteGateway::gates();

        return $g['live'] && $g['write'] && $g['patient_write'];
    }

    /**
     * @return array{target_ref: string, hn: string, year: string}
     */
    public function open(array $profile, bool $dryRun = false): array
    {
        abort_unless(self::enabled(), 503, 'ยังไม่เปิดสิทธิ์การเปิด HN ใหม่ใน HIMPRO 254');
        $data = $this->normalise($profile);
        $pdo = $this->connection ? ($this->connection)() : Hospital::patientWriterPdo();
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $now = now('Asia/Bangkok');
        $year = $now->format('Y');
        $locked = false;

        if ($mysql) {
            $locked = (int) $pdo->query("SELECT GET_LOCK('NEWHN', 5)")->fetchColumn() === 1;
            abort_unless($locked, 503, 'จองลำดับ HN ไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        try {
            $pdo->beginTransaction();
            try {
                $this->assertNoExistingPatient($pdo, $data);

                $stmt = $pdo->prepare('SELECT `no`, `width` FROM hosdata.docno WHERE `code` = ? AND `year` = ?'.($mysql ? ' FOR UPDATE' : ''));
                $stmt->execute(['HN', $year]);
                $sequence = $stmt->fetch(PDO::FETCH_ASSOC);
                abort_unless($sequence, 503, 'ไม่พบลำดับ HN ของปีนี้ใน hosdata.docno');

                $next = (int) $sequence['no'] + 1;
                $width = max(1, (int) $sequence['width']);
                if ($width > 11) {
                    $width = 11;
                }

                do {
                    $hn = str_pad((string) $next, $width, '0', STR_PAD_LEFT);
                    $taken = $pdo->prepare('SELECT COUNT(*) FROM pt.pt WHERE hn = ?');
                    $taken->execute([$hn]);
                    $exists = (int) $taken->fetchColumn() > 0;
                    if ($exists) {
                        $next++;
                    }
                } while ($exists);

                $update = $pdo->prepare('UPDATE hosdata.docno SET `no` = ? WHERE `code` = ? AND `year` = ?');
                $update->execute([$next, 'HN', $year]);
                abort_if($update->rowCount() !== 1, 503, 'อัปเดตลำดับ HN ไม่สำเร็จ');

                $this->insertPatient($pdo, $hn, $data, $now->toDateString(), $now->format('H:i:s'));
                if ($dryRun) {
                    // Diagnostic only: prove the real insert path without persisting it.
                    $check = $pdo->prepare('SELECT hn, pttitle, ptfname, ptlname, ptsex, cardid, ptdob, passport, typeHn, pcucode, HEX(pttitle) htitle, HEX(ptfname) hfname, HEX(ptlname) hlname FROM pt.pt WHERE hn = ?');
                    $check->execute([$hn]);
                    $preview = $check->fetch(PDO::FETCH_ASSOC);
                    $pdo->rollBack();

                    return ['target_ref' => $hn, 'hn' => $hn, 'year' => $year, 'dry_run' => true, 'preview' => $preview];
                }
                $pdo->commit();

                return ['target_ref' => $hn, 'hn' => $hn, 'year' => $year];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        } finally {
            if ($locked) {
                try {
                    $pdo->query("SELECT RELEASE_LOCK('NEWHN')");
                } catch (Throwable) {
                    // The lock is released when the connection closes anyway.
                }
            }
        }
    }

    private function assertNoExistingPatient(PDO $pdo, array $data): void
    {
        if ($data['cardid'] !== '') {
            $stmt = $pdo->prepare("SELECT hn FROM pt.pt WHERE REPLACE(cardid, '-', '') = ? AND ptdob = ? LIMIT 5");
            $stmt->execute([str_replace('-', '', $data['cardid']), $data['ptdob']]);
        } elseif ($data['passport'] !== '') {
            $stmt = $pdo->prepare('SELECT hn FROM pt.pt WHERE passport = ? AND ptdob = ? LIMIT 5');
            $stmt->execute([$data['passport'], $data['ptdob']]);
        } else {
            return;
        }
        $hns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        abort_if($hns !== [], 409, 'พบ HN เดิมใน HIMPRO แล้ว: '.implode(', ', $hns));
    }

    private function insertPatient(PDO $pdo, string $hn, array $data, string $date, string $time): void
    {
        $actor = mb_substr((string) (session('actor') ?: 'qflow'), 0, 40);
        $sql = 'INSERT INTO pt.pt (regdate, hn, cardid, pttitle, ptfname, ptlname, ptsex, ptdob, ptdobtrust, married, ptblgr, ptnation, ptrace, religion, ptphone, pcucode, typeHn, timereg, user_update, updatedate, date_update, passport, encrypted, sendamp, sendpro, carduser)'
            .' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $date,
            $hn,
            $data['cardid'],
            $data['pttitle'],
            $data['ptfname'],
            $data['ptlname'],
            $data['ptsex'],
            $data['ptdob'],
            'AGETY1',
            'MA1',
            '',
            '99',
            '99',
            'RL1',
            '',
            mb_substr((string) config('flow.facility'), 0, 10),
            'HNTY1',
            $time,
            $actor,
            $date,
            $date,
            $data['passport'],
            0,
            0,
            0,
            $actor,
        ]);
        abort_if($stmt->rowCount() !== 1, 503, 'บันทึกผู้ป่วยใหม่ลง pt.pt ไม่สำเร็จ');
    }

    /**
     * Normalise what the cloud request contains into pt.pt column values.
     * Only columns present in the registration form are filled; HIMPRO staff can
     * complete address/phone/rights later, the same as any walk-in registration.
     */
    public function normalise(array $profile): array
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($profile['name'] ?? '')));
        abort_if(mb_strlen($name) < 2, 422, 'คำขอไม่มีชื่อผู้ป่วย');
        $dob = trim((string) ($profile['dob'] ?? ''));
        abort_unless((bool) preg_match('/^\d{4}-\d{2}-\d{2}$/D', $dob), 422, 'วันเกิดในคำขอไม่ถูกต้อง');
        $check = \DateTimeImmutable::createFromFormat('!Y-m-d', $dob);
        abort_unless($check && $check->format('Y-m-d') === $dob && $check->format('Y') >= 1900, 422, 'วันเกิดในคำขอไม่ถูกต้อง');
        abort_if($dob > now('Asia/Bangkok')->toDateString(), 422, 'วันเกิดในคำขอไม่ถูกต้อง');

        $titles = ['เด็กชาย', 'เด็กหญิง', 'นางสาว', 'น.ส.', 'ด.ช.', 'ด.ญ.', 'นาย', 'นาง', 'Mr.', 'Mrs.', 'Ms.'];
        $title = '';
        $rest = $name;
        foreach ($titles as $candidate) {
            if (str_starts_with($name, $candidate)) {
                $title = $candidate;
                $rest = trim(substr($name, strlen($candidate)));
                break;
            }
        }
        $parts = preg_split('/\s+/u', $rest, 2) ?: [];
        $fname = mb_substr($parts[0] ?? '', 0, 30);
        $lname = mb_substr($parts[1] ?? '', 0, 30);
        abort_if($fname === '', 422, 'คำขอไม่มีชื่อผู้ป่วย');

        $sex = match ($title) {
            'นาย', 'ด.ช.', 'เด็กชาย', 'Mr.' => 'SX1',
            'นาง', 'นางสาว', 'น.ส.', 'ด.ญ.', 'เด็กหญิง', 'Mrs.', 'Ms.' => 'SX2',
            default => null,
        };

        $kind = (string) ($profile['kind'] ?? '');
        $document = trim((string) ($profile['document'] ?? ''));
        $digits = preg_replace('/\D+/', '', $document) ?: '';
        $cardid = '';
        $passport = '';
        if (in_array($kind, ['thai', 'nonthai', 'pink'], true) && strlen($digits) === 13) {
            $cardid = substr($digits, 0, 1).'-'.substr($digits, 1, 4).'-'.substr($digits, 5, 5).'-'.substr($digits, 10, 2).'-'.substr($digits, 12, 1);
        } elseif (in_array($kind, ['passport', 'certificate', 'other'], true)) {
            $passport = mb_substr($document, 0, 50);
        } elseif ($kind !== 'none' && $document !== '') {
            $passport = mb_substr($document, 0, 50);
        }

        return [
            'pttitle' => mb_substr($title, 0, 15),
            'ptfname' => $fname,
            'ptlname' => $lname,
            'ptsex' => $sex,
            'ptdob' => $dob,
            'cardid' => $cardid,
            'passport' => $passport,
        ];
    }
}
