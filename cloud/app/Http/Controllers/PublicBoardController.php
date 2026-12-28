<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

/**
 * Public, unauthenticated queue board. The stored snapshot is sanitised on the
 * way in (PUBLIC_QUEUE_BOARD_UPDATED) and contains numbers/counts only.
 */
final class PublicBoardController extends Controller
{
    public function show()
    {
        abort_unless(config('flow.board_enabled', true), 503, 'กระดานคิวปิดปรับปรุงชั่วคราว');
        $row = DB::table('queue_boards')->orderByDesc('stamp')->first();
        abort_unless($row, 404, 'ยังไม่มีข้อมูลคิวที่เผยแพร่');

        $board = json_decode($row->snapshot, true);
        abort_unless(is_array($board), 500);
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
}
