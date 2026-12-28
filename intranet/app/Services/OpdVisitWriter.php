<?php

namespace App\Services;

use Closure;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Writes one HIMPRO 254 visit: opd.opd + opd.oqueue inside a single transaction.
 *
 * The instance is normally built by fromConfig(): a live PDO to HIMPRO 254 and
 * the allocator explicitly confirmed in config/himpro.php. Tests inject a
 * synthetic SQLite connection and a fake allocator through the constructor.
 */
final class OpdVisitWriter
{
    /** NOT NULL columns of opd.opd and opd.oqueue from the 251 schema snapshot. */
    public const REQUIRED = [
        'opd' => ['pcucode', 'regdate', 'hn', 'frequency', 'cardid', 'encrypted', 'sendamp', 'sendpro', 'secret'],
        'oqueue' => ['pcucode', 'regdate', 'hn', 'frequency', 'queue', 'scrqueue', 'lab', 'xray', 'oper_other', 'refer', 'admit', 'drug', 'dent', 'bill', 'death', 'invested', 'encrypted', 'sendamp', 'sendpro'],
    ];

    /** @var callable(PDO, array): array{frequency:int, queue:int} */
    private $allocator;

    private array $defaults;

    public function __construct(
        private Closure $connection,
        private string $opdTable = 'opd.opd',
        private string $oqueueTable = 'opd.oqueue',
        ?callable $allocator = null,
        ?array $defaults = null,
        private bool $dryRun = false,
    ) {
        $this->allocator = $allocator ?? new LockedMaxPlusOneAllocator($opdTable, $oqueueTable);
        $this->defaults = $defaults ?? (array) config('himpro.write.defaults', []);
    }

    public static function fromConfig(): self
    {
        $allocator = config('himpro.write.allocator') === 'locked_max_plus_one'
            ? new LockedMaxPlusOneAllocator
            : null;

        return new self(fn () => Hospital::mainPdo(), 'opd.opd', 'opd.oqueue', $allocator, (array) config('himpro.write.defaults', []));
    }

    /** Missing NOT NULL values after applying configured audit defaults. */
    public function missing(array $opd, array $oqueue): array
    {
        $missing = [];
        foreach (self::REQUIRED['opd'] as $column) {
            if (! array_key_exists($column, $opd) || $opd[$column] === null) {
                $missing[] = 'opd.'.$column;
            }
        }
        foreach (self::REQUIRED['oqueue'] as $column) {
            if (! array_key_exists($column, $oqueue) || $oqueue[$column] === null) {
                $missing[] = 'oqueue.'.$column;
            }
        }

        return $missing;
    }

    /**
     * @param  array{ticket_id?:int, opd:array, oqueue:array}  $payload
     * @return array{frequency:int, queue:int, target_ref:string}
     */
    public function write(array $payload): array
    {
        $opd = $payload['opd'] ?? null;
        $oqueue = $payload['oqueue'] ?? null;
        if (! is_array($opd) || ! is_array($oqueue) || ! isset($opd['pcucode'], $opd['regdate'], $opd['hn'])) {
            throw new RuntimeException('Incomplete visit payload');
        }

        $pdo = ($this->connection)();
        $pdo->beginTransaction();
        try {
            $allocated = ($this->allocator)($pdo, [
                'facility' => $opd['pcucode'], 'regdate' => $opd['regdate'], 'hn' => $opd['hn'],
                'regroom' => $opd['regroom'] ?? null, 'sendscrroom' => $oqueue['sendscrroom'] ?? null,
            ]);
            $frequency = (int) ($allocated['frequency'] ?? 0);
            $queue = (int) ($allocated['queue'] ?? 0);
            if ($frequency < 1 || $queue < 1) {
                throw new RuntimeException('Allocator did not return a positive frequency and queue');
            }

            $opdRow = $this->withDefaults('opd', ['frequency' => $frequency] + $opd);
            $oqueueRow = $this->withDefaults('oqueue', ['frequency' => $frequency, 'queue' => $queue] + $oqueue);
            if (array_key_exists('scrqueue', $allocated)) {
                // Screening queue (scrqueue) is per date + sendscrroom, not per room queue.
                $oqueueRow['scrqueue'] = (int) $allocated['scrqueue'];
            }
            $missing = $this->missing($opdRow, $oqueueRow);
            if ($missing) {
                throw new RuntimeException('Missing HIMPRO columns: '.implode(', ', $missing));
            }

            $this->insert($pdo, $this->opdTable, $opdRow);
            $this->insert($pdo, $this->oqueueTable, $oqueueRow);
            if ($this->dryRun) {
                $pdo->rollBack();

                return [
                    'frequency' => $frequency, 'queue' => $queue,
                    'scrqueue' => (int) ($oqueueRow['scrqueue'] ?? 0),
                    'target_ref' => sprintf('%s|%s|%s|%d|%d', $opd['pcucode'], $opd['regdate'], $opd['hn'], $frequency, $queue),
                    'dry_run' => true,
                ];
            }
            $pdo->commit();

            return [
                'frequency' => $frequency, 'queue' => $queue,
                'scrqueue' => (int) ($oqueueRow['scrqueue'] ?? 0),
                'target_ref' => sprintf('%s|%s|%s|%d|%d', $opd['pcucode'], $opd['regdate'], $opd['hn'], $frequency, $queue),
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private function withDefaults(string $table, array $row): array
    {
        foreach (($this->defaults[$table] ?? []) as $column => $value) {
            if (! array_key_exists($column, $row) || $row[$column] === null) {
                $row[$column] = $value;
            }
        }
        foreach (array_keys($row) as $column) {
            if (! preg_match('/^[A-Za-z0-9_]+$/D', (string) $column)) {
                throw new RuntimeException('Invalid HIMPRO column name');
            }
        }

        return $row;
    }

    private function insert(PDO $pdo, string $table, array $row): void
    {
        if (! preg_match('/^[A-Za-z0-9_.]+$/D', $table)) {
            throw new RuntimeException('Invalid HIMPRO table name');
        }
        $columns = array_keys($row);
        $sql = 'INSERT INTO '.$table.' (`'.implode('`, `', $columns).'`) VALUES ('.implode(', ', array_fill(0, count($columns), '?')).')';
        $pdo->prepare($sql)->execute(array_values($row));
    }
}
