<?php

namespace App\Services;

use DateTimeImmutable;

/**
 * Checks a booking against HIMPRO 251 pt.pt / pt.ptclass (workflow_plan.md
 * steps B–C) and repeats the same checks when the patient arrives (step I).
 * Any mismatch stops the flow for medical-records review.
 */
final class PatientVerification
{
    public function __construct(private PatientDirectory $directory) {}

    public static function normaliseName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name));
    }

    public static function date10(?string $date): string
    {
        return $date === null ? '' : substr(trim($date), 0, 10);
    }

    public static function classActive(array $class, string $date): bool
    {
        $start = self::date10($class['startdate'] ?? null);
        $expire = self::date10($class['expire'] ?? null);

        return ($start === '' || $start <= $date) && ($expire === '' || $expire >= $date);
    }

    /** Age from ptdob as of a service date: [years, months, days] for yage/mage/dage. */
    public static function age(?string $dob, string $on): array
    {
        $birth = self::date10($dob);
        if ($birth === '' || $birth > $on) {
            return [0, 0, 0];
        }
        $a = new DateTimeImmutable($birth);
        $b = new DateTimeImmutable($on);
        $diff = $a->diff($b);

        return [$diff->y, $diff->m, $diff->d];
    }

    public function findClass(array $patient, int $listno): ?array
    {
        foreach ($patient['classes'] ?? [] as $class) {
            if ((int) ($class['listno'] ?? -1) === $listno) {
                return $class;
            }
        }

        return null;
    }

    /**
     * Booking-time verification against pt.pt. Aborts with a staff-readable reason.
     *
     * @return array{patient: array, class: array, source: string}
     */
    public function forBooking(string $hn, int $listno, string $date): array
    {
        $patient = $this->directory->find($hn);
        abort_if(! $patient, 404, 'ไม่พบ HN นี้ใน HIMPRO 251 กรุณาตรวจสอบกับเวชระเบียน');
        abort_if($patient['ambiguous'] ?? false, 409, 'พบข้อมูลผู้ป่วยซ้ำใน HIMPRO 251 กรุณาส่งเวชระเบียนตรวจสอบ');
        abort_if(empty($patient['classes']), 409, 'ไม่พบสิทธิ์การรักษาใน HIMPRO 251 กรุณาส่งเวชระเบียนตรวจสอบ');
        abort_if(trim((string) ($patient['fullname'] ?? '')) === '', 409, 'ข้อมูลชื่อผู้ป่วยใน HIMPRO 251 ไม่สมบูรณ์ กรุณาส่งเวชระเบียนตรวจสอบ');

        $class = $this->findClass($patient, $listno);
        abort_unless($class, 422, 'กรุณาเลือกสิทธิ์การรักษาที่ตรงกับผู้ป่วยรายนี้');
        abort_unless(self::classActive($class, $date), 409, 'สิทธิ์ที่เลือกไม่ครอบคลุมวันที่นัด กรุณาตรวจสอบกับเวชระเบียน');

        return ['patient' => $patient, 'class' => $class, 'source' => $this->directory->source()];
    }

    /**
     * Arrival-time re-check. Never throws for a mismatch: the caller shows the
     * reasons so staff can stop and send the case to medical records.
     */
    public function inspect(string $hn, array $snapshot, int $listno, string $today, bool $forWrite = false): array
    {
        $patient = $forWrite ? $this->directory->forWrite($hn) : $this->directory->find($hn);
        $reasons = [];
        $class = null;

        if (! $patient) {
            $reasons[] = 'ไม่พบ HN นี้ใน HIMPRO 251';
        } else {
            if ($patient['ambiguous'] ?? false) {
                $reasons[] = 'พบข้อมูลผู้ป่วยซ้ำใน HIMPRO 251 ต้องให้เวชระเบียนตรวจสอบ';
            }
            $was = (array) ($snapshot['patient'] ?? []);
            if (self::normaliseName((string) $patient['fullname']) !== self::normaliseName((string) ($was['fullname'] ?? ''))) {
                $reasons[] = 'ชื่อ-นามสกุลไม่ตรงกับข้อมูลที่ลงทะเบียนไว้';
            }
            if (self::date10($patient['dob'] ?? null) !== self::date10($was['dob'] ?? null)) {
                $reasons[] = 'วันเกิดไม่ตรงกับข้อมูลที่ลงทะเบียนไว้';
            }
            if (trim((string) ($patient['sex'] ?? '')) !== trim((string) ($was['sex'] ?? ''))) {
                $reasons[] = 'เพศไม่ตรงกับข้อมูลที่ลงทะเบียนไว้';
            }
            $class = $this->findClass($patient, $listno);
            if (! $class) {
                $reasons[] = 'ไม่พบสิทธิ์การรักษาที่เลือกใน HIMPRO 251';
            } elseif (! self::classActive($class, $today)) {
                $reasons[] = 'สิทธิ์การรักษาที่เลือกหมดอายุหรือยังไม่เริ่มในวันที่รับบริการ';
            }
            if ($forWrite && trim((string) ($patient['cardid'] ?? '')) === '') {
                $reasons[] = 'ไม่พบเลขบัตรประชาชนสำหรับบันทึก visit (cardid)';
            }
        }

        return [
            'ok' => $reasons === [],
            'reasons' => $reasons,
            'patient' => $this->publicPatient($patient),
            'class' => $class,
        ];
    }

    /** Public view of a patient record: never expose cardid to the browser. */
    public function publicPatient(?array $patient): ?array
    {
        if (! $patient) {
            return null;
        }
        unset($patient['cardid']);

        return $patient;
    }
}
