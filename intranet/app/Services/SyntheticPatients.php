<?php

namespace App\Services;

/**
 * Synthetic pt.pt / pt.ptclass records for automated tests and the isolated
 * local lab (SQLite, QFLOW_LAB_MODE). Never used against HIMPRO 251.
 */
final class SyntheticPatients
{
    public const CARDID = '1100200300401';

    public static function find(string $hn): ?array
    {
        $hn = trim($hn);
        if ($hn === '' || ! preg_match('/^[A-Z0-9-]{1,30}$/', $hn)) {
            return null;
        }
        $base = [
            'hn' => $hn,
            'fullname' => 'ผู้ทดสอบ '.$hn,
            'sex' => '1',
            'dob' => '1990-01-01',
            'phone' => '0810000000',
            'address' => '123 หมู่ 1 ตำบลปลวกแดง',
            'classes' => [self::classRow(1, 'DEMO', 'DEMO-'.substr($hn, -4), '2020-01-01', '2035-12-31')],
            'ambiguous' => false,
            'review_required' => false,
        ];

        return match ($hn) {
            'TEST-001' => array_replace($base, ['fullname' => 'ผู้ทดสอบ หนึ่ง']),
            'TEST-002' => array_replace($base, [
                'fullname' => 'ผู้ทดสอบ สอง',
                'sex' => '2',
                'dob' => '1985-05-05',
                'classes' => [
                    self::classRow(1, 'UCS', 'UCS-0002', '2024-01-01', '2029-12-31'),
                    self::classRow(2, 'DEMO', 'DEMO-0002', '2020-01-01', '2035-12-31'),
                ],
            ]),
            'TEST-003' => array_replace($base, [
                'fullname' => 'ผู้ทดสอบ สาม',
                'classes' => [],
                'review_required' => true,
            ]),
            'TEST-004' => array_replace($base, [
                'fullname' => 'ผู้ทดสอบ ซ้ำ',
                'ambiguous' => true,
                'review_required' => true,
            ]),
            'TEST-005' => array_replace($base, [
                'fullname' => 'ผู้ทดสอบ สิทธิ์หมดอายุ',
                'classes' => [self::classRow(1, 'OLD', 'OLD-0005', '2010-01-01', '2020-12-31')],
            ]),
            default => $base,
        };
    }

    public static function findForWrite(string $hn): ?array
    {
        $patient = self::find($hn);
        if ($patient) {
            $patient['cardid'] = self::CARDID;
        }

        return $patient;
    }

    private static function classRow(int $listno, string $ptclass, string $classNo, string $start, string $expire): array
    {
        return [
            'listno' => $listno,
            'ptclass' => $ptclass,
            'subclass' => null,
            'classNo' => $classNo,
            'startdate' => $start,
            'expire' => $expire,
            'mainhos' => '10832',
            'subhos' => '10832',
            'class_default' => $listno === 1 ? 1 : 0,
        ];
    }
}
