<?php

namespace App\Services;

use InvalidArgumentException;
use PDO;
use RuntimeException;

final class HimproVisitReader
{
    public function __construct(private PDO $replica, private string $facility, private array $confirmedOpenValues)
    {
        if (trim($facility) === '' || ! $confirmedOpenValues) {
            throw new InvalidArgumentException('Unverified facility or visit state mapping');
        }
    }

    /** Read only. The caller must supply a dedicated SELECT-only connection. */
    public function today(string $hn): array
    {
        if (! preg_match('/^[A-Za-z0-9-]{1,11}$/D', $hn)) {
            throw new InvalidArgumentException('Invalid HN');
        }
        $day = now('Asia/Bangkok')->toDateString();
        $sql = 'SELECT o.pcucode,o.regdate,o.hn,o.frequency,o.fullname,o.timereg,o.regroom,o.clinic,o.ptclass,o.close_visit,
            (SELECT COUNT(*) FROM opd.opd x WHERE x.regdate=o.regdate AND x.hn=o.hn AND x.frequency=o.frequency AND x.pcucode=o.pcucode) AS matches_visit, q.queue AS his_queue,q.regroom AS queue_room,q.status AS queue_status
            FROM opd.opd o LEFT JOIN opd.oqueue q
            ON q.pcucode=o.pcucode AND q.regdate=o.regdate AND q.hn=o.hn AND q.frequency=o.frequency
            WHERE o.pcucode=? AND o.regdate=? AND o.hn=?
            ORDER BY o.frequency,q.regroom,q.queue LIMIT 101';
        $stmt = $this->replica->prepare($sql);
        $stmt->execute([$this->facility, $day, $hn]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 100) {
            throw new RuntimeException('Visit result requires reconciliation');
        }
        $result = [];
        foreach ($rows as $row) {
            if ((int) $row['matches_visit'] !== 1 || $row['hn'] !== $hn || $row['pcucode'] !== $this->facility || $row['regdate'] !== $day ||
                ! ctype_digit((string) $row['frequency'])) {
                throw new RuntimeException('Inconsistent visit identity');
            }
            $id = hash_hmac('sha256', json_encode(['opd', $this->facility, $day, $hn, (int) $row['frequency']], JSON_THROW_ON_ERROR), config('app.key'));
            $queue = ['number' => $row['his_queue'], 'room' => $row['queue_room'], 'status' => $row['queue_status']];
            $open = $row['close_visit'] !== null && in_array((string) $row['close_visit'], $this->confirmedOpenValues, true);
            unset($row['matches_visit'],$row['his_queue'],$row['queue_room'],$row['queue_status'],$row['close_visit']);
            if (isset($result[$id]) && ($result[$id]['visit'] !== $row || $result[$id]['open'] !== $open)) {
                throw new RuntimeException('Conflicting visit rows');
            }
            $result[$id] ??= ['key' => $id, 'visit' => $row, 'open' => $open, 'queues' => []];
            if ($queue['number'] !== null) {
                $result[$id]['queues'][] = $queue;
            }
        }
        foreach ($result as &$entry) {
            $entry['review_required'] = ! $entry['open'] || count($entry['queues']) !== 1 ||
                trim((string) $entry['visit']['timereg']) === '' || trim((string) $entry['visit']['fullname']) === '';
        }
        unset($entry);

        return array_values($result);
    }
}
