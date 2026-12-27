<?php

// SAFE DRY RUN against 254: runs the real HN open path inside a transaction and
// rolls it back. No patient/HN/sequence is persisted. Read the printed summary.
require __DIR__.'/../intranet/vendor/autoload.php';
$app = require __DIR__.'/../intranet/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$pdo = App\Services\Hospital::patientWriterPdo();
$year = now('Asia/Bangkok')->format('Y');
$stats = function () use ($pdo, $year) {
    $s = $pdo->query("SELECT `no` FROM hosdata.docno WHERE `code`='HN' AND `year`='$year'")->fetchColumn();
    $c = $pdo->query('SELECT COUNT(*) FROM pt.pt')->fetchColumn();
    $m = $pdo->query("SELECT MAX(hn) FROM pt.pt WHERE hn REGEXP '^[0-9]+$'")->fetchColumn();
    return ['docno_no' => $s, 'pt_count' => $c, 'max_hn' => $m];
};
$before = $stats();

$profile = [
    'name' => 'นาย ทดสอบ ระบบเอชเอ็น',
    'dob' => '1990-01-01',
    'kind' => 'passport',
    'document' => 'QFLOW-DRYRUN-'.date('YmdHis'),
    'country' => 'ZZ', 'guardian' => '', 'additional' => '', 'purpose' => 'new',
];

try {
    $result = app(App\Services\HimHnRegistrar::class)->open($profile, true);
    $after = $stats();
    echo 'dry_run=', ($result['dry_run'] ?? false) ? 'yes' : 'no', "\n";
    echo 'attempt_hn=', $result['hn'], "\n";
    echo 'preview=', json_encode($result['preview'] ?? null, JSON_UNESCAPED_UNICODE), "\n";
    echo 'before=', json_encode($before), "\n";
    echo 'after=', json_encode($after), "\n";
    echo 'unchanged=', ($before == $after) ? 'YES' : 'NO', "\n";
} catch (Throwable $e) {
    echo 'ERR '.get_class($e).': '.$e->getMessage()."\n";
    echo $e->getTraceAsString(), "\n";
    exit(1);
}
