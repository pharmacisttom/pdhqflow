<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

/**
 * Public, unauthenticated queue board. The stored snapshot is sanitised on the
 * way in (PUBLIC_QUEUE_BOARD_UPDATED) and contains numbers / time slots /
 * statuses only — never names, HN, phone numbers, tokens or journey ids.
 */
final class PublicBoardController extends Controller
{
    private const QUEUE_STATES = [
        'CALLED', 'IN_SERVICE', 'WAITING', 'WAITING_FOR_SLOT', 'BOOKED', 'ISSUED',
        'ON_HOLD', 'SKIPPED', 'TRANSFERRED', 'COMPLETED', 'NO_SHOW', 'CANCELLED',
    ];

    public function show()
    {
        abort_unless(config('flow.board_enabled', true), 503, 'กระดานคิวปิดปรับปรุงชั่วคราว');
        $row = DB::table('queue_boards')->orderByDesc('stamp')->first();
        abort_unless($row, 404, 'ยังไม่มีข้อมูลคิวที่เผยแพร่');

        $board = json_decode($row->snapshot, true);
        abort_unless(is_array($board), 500);
        $board = $this->addTicketDetails($board);
        $heartbeat = (int) ($row->heartbeat ?? $row->stamp);

        return response()->json([
            'board' => $board,
            'updated' => (int) $row->stamp,
            'server_time' => time(),
            // heartbeat = last successful signed sync from 240 (content may not change)
            'stale' => (time() - $heartbeat) > 180,
            'checked' => $heartbeat,
        ])->header('Cache-Control', 'public, max-age=5, stale-while-revalidate=20');
    }

    /**
     * Older PUBLIC_QUEUE_BOARD_UPDATED snapshots only carry counts and current
     * calling lists. Build the complete today's ticket table from the already
     * sanitised queue projections until 240 publishes the richer snapshot.
     */
    private function addTicketDetails(array $board): array
    {
        $points = $board['points'] ?? [];
        $needsTickets = false;
        foreach ($points as $point) {
            if (! array_key_exists('tickets', $point) || ! array_key_exists('state_counts', $point)) {
                $needsTickets = true;
                break;
            }
        }
        if (! $needsTickets) {
            return $board;
        }

        $date = (string) ($board['date'] ?? '');
        $publicCodes = array_column($points, 'code');
        $tickets = [];
        $stateCounts = [];
        if ($date !== '' && $publicCodes !== []) {
            $rows = DB::table('projections')
                ->where('snapshot', 'like', '%"date":"'.$date.'"%')
                ->pluck('snapshot');
            foreach ($rows as $raw) {
                $snap = json_decode((string) $raw, true);
                if (! is_array($snap) || ($snap['date'] ?? null) !== $date) {
                    continue;
                }
                $code = (string) ($snap['point'] ?? '');
                $state = (string) ($snap['state'] ?? '');
                if (! in_array($code, $publicCodes, true) || $state === '') {
                    continue;
                }
                $tickets[$code][] = [
                    'number' => (string) ($snap['number'] ?? ''),
                    'state' => $state,
                    'start' => $snap['start'] ?? null,
                    'end' => $snap['end'] ?? null,
                    'his_queue' => isset($snap['his_queue']) ? (int) $snap['his_queue'] : null,
                    'priority' => false,
                ];
                $stateCounts[$code][$state] = ($stateCounts[$code][$state] ?? 0) + 1;
            }
        }

        foreach ($points as $index => $point) {
            if (array_key_exists('tickets', $point) && array_key_exists('state_counts', $point)) {
                continue;
            }
            $code = (string) ($point['code'] ?? '');
            $counts = array_fill_keys(self::QUEUE_STATES, 0);
            foreach ($stateCounts[$code] ?? [] as $state => $count) {
                $counts[$state] = (int) $count;
            }
            $list = $tickets[$code] ?? [];
            usort($list, static function (array $a, array $b): int {
                return strcmp((string) ($a['start'] ?? '99:99'), (string) ($b['start'] ?? '99:99'))
                    ?: strnatcmp((string) $a['number'], (string) $b['number']);
            });
            $points[$index]['tickets'] = $list;
            $points[$index]['state_counts'] = $counts;
        }
        $board['points'] = $points;

        return $board;
    }
}
