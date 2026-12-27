<?php

// Local UI evidence only: enrich the board snapshot with synthetic queue numbers
// through the real cloud Bus consume path. (Not USED in production.)
require __DIR__.'/../cloud/vendor/autoload.php';
$app = require __DIR__.'/../cloud/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$row = Illuminate\Support\Facades\DB::table('queue_boards')->firstOrFail();
$snap = json_decode($row->snapshot, true);
$p = &$snap['points'][0];
$p['called'] = [['number' => 'REG-103', 'his_queue' => 7]];
$p['serving'] = [['number' => 'REG-104', 'his_queue' => 8]];
$p['waiting'] = [];
foreach (range(105, 110) as $n) {
    $p['waiting'][] = ['number' => 'REG-'.$n, 'his_queue' => $n - 98];
}
$p['counts'] = ['waiting' => 6, 'called' => 1, 'serving' => 1, 'completed' => 12];
$snap['generated_at'] = time();
unset($p);

$id = (string) Illuminate\Support\Str::uuid();
$event = [
    'id' => $id, 'key' => $id, 'schema' => '4.0', 'source' => 'intranet', 'type' => 'PUBLIC_QUEUE_BOARD_UPDATED',
    'aggregate' => $row->id, 'correlation' => $row->id, 'time' => time(), 'version' => (int) $row->version + 1,
    'payload' => $snap,
];
App\Services\Bus::consume(['events' => [$event], 'ack' => []]);
echo "synthetic board event applied\n";
