<?php

namespace App\Services;

use PDO;

/**
 * Locking MAX+1 allocator for HIMPRO 254.
 *
 * ⚠ ONLY for use after the HIMPRO owner confirms in writing that HIMPRO's own
 * registration desks allocate opd.opd.frequency and opd.oqueue.queue the same
 * way under the same locks. Otherwise HIMPRO can hand out the same number to a
 * patient registering at the card desk at the same moment. Without that
 * confirmation HIMPRO_ALLOCATOR stays empty and 254 writes are refused.
 *
 * frequency is per (pcucode, regdate, hn) — opd.opd primary key includes hn.
 * queue is per regdate — opd.oqueue primary key is (regdate, queue).
 */
final class LockedMaxPlusOneAllocator
{
    public function __construct(private string $opdTable = 'opd.opd', private string $oqueueTable = 'opd.oqueue') {}

    /**
     * @param  array{facility:string, regdate:string, hn:string}  $context
     * @return array{frequency:int, queue:int}
     */
    public function __invoke(PDO $pdo, array $context): array
    {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';

        $stmt = $pdo->prepare("SELECT frequency FROM {$this->opdTable} WHERE pcucode = ? AND regdate = ? AND hn = ? ORDER BY frequency DESC LIMIT 1".$lock);
        $stmt->execute([$context['facility'], $context['regdate'], $context['hn']]);
        $maxFrequency = $stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT queue FROM {$this->oqueueTable} WHERE regdate = ? ORDER BY queue DESC LIMIT 1".$lock);
        $stmt->execute([$context['regdate']]);
        $maxQueue = $stmt->fetchColumn();

        // Screening queue per sendScrRoom (hosdata.get_opd_queue_all uses
        // MAX(scrqueue)+1 per date + sendscrroom).
        $scrStmt = $pdo->prepare("SELECT scrqueue FROM {$this->oqueueTable} WHERE regdate = ? AND sendscrroom = ? ORDER BY scrqueue DESC LIMIT 1".$lock);
        $scrStmt->execute([$context['regdate'], (string) ($context['sendscrroom'] ?? '')]);
        $maxScrQueue = $scrStmt->fetchColumn();

        return [
            'frequency' => ($maxFrequency === false ? 0 : (int) $maxFrequency) + 1,
            'queue' => ($maxQueue === false ? 0 : (int) $maxQueue) + 1,
            'scrqueue' => ($maxScrQueue === false ? 0 : (int) $maxScrQueue) + 1,
        ];
    }
}
