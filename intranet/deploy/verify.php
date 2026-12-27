<?php
// Offline template lint. This process never opens a network connection.
$p=parse_ini_file(__DIR__.'/target.env.example',false,INI_SCANNER_RAW);
foreach($p as $k=>$v)if(str_ends_with($k,'_ENABLED')&&$v!=='false')exit(1);
if($p['APP_ENV']!=='staging'||$p['APP_DEBUG']!=='false'||$p['DB_PASSWORD']!=='')exit(1);
echo "Locked template OK\n";
