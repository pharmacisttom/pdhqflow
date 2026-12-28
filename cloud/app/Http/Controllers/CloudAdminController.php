<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CloudAdminController extends Controller
{
    public function dashboard(Request $request)
    {
        // Primary auth: Google Authenticator session from /api/v1/admin/login.
        // An explicitly configured CLOUD_ADMIN_KEY still works for scripts/API.
        $sessionOk = (int) $request->session()->get('cloud_admin_until', 0) > time();
        $key = (string) config('flow.admin_key');
        $provided = (string) $request->header('X-Cloud-Admin-Key', '');
        $headerOk = strlen($key) >= 32 && strlen($provided) >= 32 && hash_equals($key, $provided);
        abort_unless($sessionOk || $headerOk, 403, 'ต้องยืนยันด้วย Google Authenticator');

        $regStatuses = DB::table('registration_requests')
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $regLocales = DB::table('registration_requests')
            ->select('locale', DB::raw('count(*) as total'))
            ->groupBy('locale')
            ->pluck('total', 'locale');

        $now = time();
        $projTotal = 0;
        $projActive = 0;
        $projExpired = 0;
        $projRevoked = 0;
        $lastStamp = null;
        foreach (DB::table('projections')->select('snapshot', 'stamp')->cursor() as $row) {
            $projTotal++;
            if ($lastStamp === null || $row->stamp > $lastStamp) {
                $lastStamp = $row->stamp;
            }
            $snap = json_decode($row->snapshot, true);
            if (! empty($snap['revoked'])) {
                $projRevoked++;
            } elseif (($snap['expires'] ?? 0) <= $now) {
                $projExpired++;
            } else {
                $projActive++;
            }
        }

        $notifStatuses = DB::table('email_notifications')
            ->select('delivery_status', DB::raw('count(*) as total'))
            ->groupBy('delivery_status')
            ->pluck('total', 'delivery_status');

        return response()->json([
            'registrations' => [
                'total' => $regStatuses->sum(),
                'submitted' => (int) ($regStatuses['submitted'] ?? 0),
                'review' => (int) ($regStatuses['review'] ?? 0),
                'more' => (int) ($regStatuses['more'] ?? 0),
                'approved' => (int) ($regStatuses['approved'] ?? 0),
                'rejected' => (int) ($regStatuses['rejected'] ?? 0),
                'by_locale' => $regLocales,
            ],
            'projections' => [
                'total' => $projTotal,
                'active' => $projActive,
                'expired' => $projExpired,
                'revoked' => $projRevoked,
            ],
            'sync' => [
                'outbox_pending' => DB::table('outbox')->where('sent', false)->where('attempts', '<', 10)->count(),
                'outbox_failed' => DB::table('outbox')->where('sent', false)->where('attempts', '>=', 10)->count(),
                'outbox_sent' => DB::table('outbox')->where('sent', true)->count(),
                'inbox_total' => DB::table('inbox')->count(),
                'last_projection_stamp' => $lastStamp,
            ],
            'notifications' => [
                'total' => $notifStatuses->sum(),
                'by_status' => $notifStatuses,
            ],
            'generated_at' => now('Asia/Bangkok')->toIso8601String(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
