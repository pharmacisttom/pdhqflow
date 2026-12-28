<?php

namespace App\Services;

use InvalidArgumentException;
use PDO;

final class HimproPatientReader
{
    public function __construct(private PDO $replica, private string $sep = '.', private ?string $facility = null) {}

    /**
     * HIMPRO 251 stores Thai text in TIS-620 (tis620 columns); the PDO client
     * receives the bytes as-is, so convert them to UTF-8 for JSON and comparison.
     */
    private function text(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! mb_check_encoding($value, 'UTF-8')) {
            $converted = @iconv('TIS-620', 'UTF-8//IGNORE', $value);

            return $converted === false ? '' : $converted;
        }

        return $value;
    }

    private function dateOrNull(?string $value): ?string
    {
        if ($value === null || str_starts_with($value, '0000-00-00')) {
            return null;
        }

        return $value;
    }

    /** HIMPRO writes SX1/SX2 while hos.csex uses 1/2 — normalise for the UI. */
    private function sex(?string $value): ?string
    {
        return match (strtoupper((string) $value)) {
            'SX1' => '1',
            'SX2' => '2',
            default => $value,
        };
    }

    /**
     * Read-only lookup of patient demographics and eligibility classes by HN.
     * Caller must supply a SELECT-only connection in a READ ONLY transaction.
     *
     * Column names follow the 251 schema snapshot (pt.ptclass: startdate, expire,
     * mainhos, subhos, classNo, subclass). No cardid is returned to the UI.
     */
    public function findByHn(string $hn): ?array
    {
        if (! preg_match('/^[A-Za-z0-9-]{1,15}$/D', $hn)) {
            throw new InvalidArgumentException('Invalid HN');
        }

        $stmt = $this->replica->prepare(
            "SELECT hn, pttitle, ptfname, ptlname, ptsex, ptdob, ptphone, ptaddress FROM pt{$this->sep}pt WHERE hn = ? LIMIT 2"
        );
        $stmt->execute([$hn]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (! $rows) {
            return null;
        }

        $ambiguous = count($rows) > 1;
        $patient = $rows[0];

        // hos.insclasses gives the Thai name of each entitlement code (ptclass.code).
        // Without a facility (e.g. isolated unit tests) keep the plain pt.ptclass read.
        $join = $this->facility !== null
            ? " LEFT JOIN hos{$this->sep}insclasses ic ON ic.code = p.ptclass AND ic.pcucode = ?"
            : '';
        $nameColumn = $this->facility !== null ? 'ic.Name AS insclass_name' : 'NULL AS insclass_name';
        $classStmt = $this->replica->prepare(
            "SELECT p.listno, p.ptclass, p.subclass, p.classNo, p.startdate, p.expire, p.mainhos, p.subhos, p.class_default, {$nameColumn}
             FROM pt{$this->sep}ptclass p{$join} WHERE p.hn = ? ORDER BY p.listno LIMIT 50"
        );
        $classStmt->execute($this->facility !== null ? [$this->facility, $hn] : [$hn]);
        $classes = $classStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($classes as &$class) {
            // MySQL zero dates (0000-00-00) mean "not set", not "expired in year 0".
            $class['startdate'] = $this->dateOrNull($class['startdate'] ?? null);
            $class['expire'] = $this->dateOrNull($class['expire'] ?? null);
            $class['subclass'] = $this->text($class['subclass'] ?? null);
            $class['classNo'] = $this->text($class['classNo'] ?? null);
            $class['insclass_name'] = $this->text($class['insclass_name'] ?? null);
        }
        unset($class);

        return [
            'hn' => $patient['hn'],
            'fullname' => trim($this->text($patient['pttitle'] ?? '').' '.$this->text($patient['ptfname'] ?? '').' '.$this->text($patient['ptlname'] ?? '')),
            'sex' => $this->sex($patient['ptsex'] ?? null),
            'dob' => $this->dateOrNull($patient['ptdob'] ?? null),
            'phone' => $this->text($patient['ptphone'] ?? null),
            'address' => $this->text($patient['ptaddress'] ?? null),
            'classes' => $classes,
            'ambiguous' => $ambiguous,
            // Multiple entitlement rows are normal: staff pick the row for this visit.
            'review_required' => $ambiguous,
        ];
    }

    /**
     * The same record plus cardid, used only to build the opd.opd insert on 254.
     * Callers must never send this value back to a browser or store it in 240.
     */
    public function findForWrite(string $hn): ?array
    {
        $patient = $this->findByHn($hn);
        if (! $patient) {
            return null;
        }
        $stmt = $this->replica->prepare("SELECT cardid FROM pt{$this->sep}pt WHERE hn = ? LIMIT 2");
        $stmt->execute([$hn]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $patient['cardid'] = $rows[0]['cardid'] ?? null;
        if (count($rows) > 1) {
            $patient['ambiguous'] = true;
        }

        return $patient;
    }

    /**
     * Match an online registration profile against pt.pt without exposing cardid.
     */
    public function matchRegistration(array $profile): array
    {
        $kind = $profile['kind'] ?? '';
        $doc = trim((string) ($profile['document'] ?? ''));
        $dob = trim((string) ($profile['dob'] ?? ''));
        if ($doc === '' || $dob === '' || $kind === 'none') {
            return ['matches' => [], 'ambiguous' => false];
        }

        // HIMPRO stores cardid with dashes (1-2345-67890-12-3); the cloud form uses
        // plain digits. Compare without separators so both forms find the patient.
        if (in_array($kind, ['thai', 'nonthai', 'pink'], true)) {
            $stmt = $this->replica->prepare(
                "SELECT hn, pttitle, ptfname, ptlname, ptdob FROM pt{$this->sep}pt WHERE REPLACE(cardid, '-', '') = ? AND ptdob = ? LIMIT 5"
            );
            $stmt->execute([preg_replace('/\D+/', '', $doc) ?: $doc, $dob]);
        } else {
            $stmt = $this->replica->prepare(
                "SELECT hn, pttitle, ptfname, ptlname, ptdob FROM pt{$this->sep}pt WHERE passport = ? AND ptdob = ? LIMIT 5"
            );
            $stmt->execute([$doc, $dob]);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $matches = array_map(fn ($r) => [
            'hn' => $r['hn'],
            'fullname' => trim($this->text($r['pttitle'] ?? '').' '.$this->text($r['ptfname'] ?? '').' '.$this->text($r['ptlname'] ?? '')),
            'dob' => $r['ptdob'],
        ], $rows);

        return [
            'matches' => $matches,
            'ambiguous' => count($matches) > 1,
        ];
    }
}
