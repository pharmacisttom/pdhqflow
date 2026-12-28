<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sanitised snapshot of today's queues for the public VPS board.
 *
 * Only points explicitly marked service_points.public_board = true are included.
 * The payload carries queue numbers / counts only — never HN, name, token,
 * journey id or phone — so the cloud can serve it without any authentication.
 */
final class PublicQueueBoard
{
    /** Stable aggregate id for this facility's board (a valid UUID v4-shaped id). */
    public static function aggregate(): string
    {
        return '00000000-0000-4000-8000-'.str_pad((string) (int) config('flow.facility'), 12, '0', STR_PAD_LEFT);
    }

    public function enabled(): bool
    {
        return (bool) config('flow.sync_enabled');
    }

    public function build(?Carbon $at = null): array
    {
        $now = $at ?: now('Asia/Bangkok');
        $date = $now->toDateString();

        $points = DB::table('service_points')
            ->where('public_board', true)
            ->orderBy('code')
            ->get(['code', 'name', 'room', 'building', 'floor', 'english']);

        $rows = DB::table('queue_tickets')
            ->where('date', $date)
            ->whereIn('state', ['WAITING', 'CALLED', 'IN_SERVICE'])
            ->orderByDesc('priority')
            ->orderBy('checked_in_at')
            ->orderBy('id')
            ->get(['point', 'number', 'state', 'his_queue', 'priority']);

        $completed = DB::table('queue_tickets')
            ->where('date', $date)
            ->where('state', 'COMPLETED')
            ->whereIn('point', $points->pluck('code')->all())
            ->selectRaw('point, count(*) as c')
            ->groupBy('point')
            ->pluck('c', 'point');

        $out = [];
        foreach ($points as $p) {
            $group = ['WAITING' => [], 'CALLED' => [], 'IN_SERVICE' => []];
            foreach ($rows as $r) {
                if ($r->point !== $p->code) {
                    continue;
                }
                $item = ['number' => (string) $r->number];
                if ($r->his_queue !== null) {
                    $item['his_queue'] = (int) $r->his_queue;
                }
                $group[$r->state][] = $item;
            }
            $out[] = [
                'code' => $p->code,
                'name' => $p->name,
                'room' => $p->room,
                'building' => $p->building,
                'floor' => $p->floor,
                'english' => $p->english,
                'counts' => [
                    'waiting' => count($group['WAITING']),
                    'called' => count($group['CALLED']),
                    'serving' => count($group['IN_SERVICE']),
                    'completed' => (int) ($completed[$p->code] ?? 0),
                ],
                'called' => $group['CALLED'],
                'serving' => $group['IN_SERVICE'],
                'waiting' => $group['WAITING'],
            ];
        }

        return [
            'facility' => (string) config('flow.facility'),
            'hospital' => (string) config('flow.hospital_name', 'โรงพยาบาลปลวกแดง'),
            'date' => $date,
            'generated_at' => $now->timestamp,
            'points' => $out,
        ];
    }

    /**
     * Queue an outbox event only when the sanitised snapshot actually changed.
     * The version is monotonic (time-based, bumped if two emits land in one second).
     */
    public function publishIfChanged(): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        $board = $this->build();
        // generated_at changes every run; exclude it from the change fingerprint
        // so an unchanged board is not re-sent every minute.
        $fingerprint = $board;
        unset($fingerprint['generated_at']);
        $hash = hash('sha256', json_encode($fingerprint, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $last = (string) Cache::get('public_board.hash', '');
        if ($last !== '' && hash_equals($last, $hash)) {
            return false;
        }
        $version = max(time(), ((int) Cache::get('public_board.version', 0)) + 1);
        Bus::emit('PUBLIC_QUEUE_BOARD_UPDATED', self::aggregate(), $version, $board);
        Cache::forever('public_board.hash', $hash);
        Cache::forever('public_board.version', $version);

        return true;
    }
}
