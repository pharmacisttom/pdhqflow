<?php

namespace App\Services;

use PDO;

final class HimproReferenceReader
{
    public function __construct(private PDO $replica, private string $sep = '.', private ?string $facility = null) {}

    private function utf8(?string $value): ?string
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

    /**
     * Read-only lookup of hospital rooms and OPD status master codes for the
     * configured facility. Names are TIS-620 on 251 and are converted to UTF-8.
     */
    public function references(): array
    {
        $where = $this->facility ? ' WHERE pcucode = ? ' : ' ';
        $roomStmt = $this->replica->prepare("SELECT roomcode, roomname, pcucode FROM hos{$this->sep}roomno{$where}ORDER BY roomcode LIMIT 500");
        $roomStmt->execute($this->facility ? [$this->facility] : []);
        $rooms = $roomStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rooms as &$room) {
            $room['roomname'] = $this->utf8($room['roomname'] ?? null);
        }
        unset($room);

        $statusStmt = $this->replica->prepare("SELECT code, name, statustype FROM hos{$this->sep}status_opd{$where}ORDER BY code LIMIT 200");
        $statusStmt->execute($this->facility ? [$this->facility] : []);
        $statuses = $statusStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($statuses as &$status) {
            $status['name'] = $this->utf8($status['name'] ?? null);
        }
        unset($status);

        $clinicStmt = $this->replica->prepare("SELECT code, NAME FROM hos{$this->sep}clinic{$where}ORDER BY code LIMIT 500");
        $clinicStmt->execute($this->facility ? [$this->facility] : []);
        $clinics = $clinicStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($clinics as &$clinic) {
            $clinic['name'] = $this->utf8($clinic['NAME'] ?? null);
            unset($clinic['NAME']);
        }
        unset($clinic);

        return [
            'rooms' => $rooms,
            'clinics' => $clinics,
            'opd_statuses' => $statuses,
        ];
    }
}
