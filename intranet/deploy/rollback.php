<?php
// Prepare a separate rollback database for offline inspection. No in-place restore.
if(PHP_SAPI!=='cli'||!preg_match('/^lab-[a-f0-9]{16}\.sqlite$/D',$argv[1]??''))exit(1);
$path=dirname(__DIR__).'/storage/app/private/'.$argv[1];
if(!is_file($path)||!hash_equals(trim(file_get_contents($path.'.sha256')),hash_file('sha256',$path)))exit(2);
$db=new PDO('sqlite:'.$path);
if($db->query('PRAGMA integrity_check')->fetchColumn()!=='ok')exit(3);
$dest=$path.'.candidate-'.bin2hex(random_bytes(4));
if(!copy($path,$dest))exit(4);
echo "Prepared only: ".basename($dest).PHP_EOL;
