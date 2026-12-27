<?php
// Synthetic lab only. Never replace a running application database.
if(PHP_SAPI!=='cli')exit(1);
$dir=dirname(__DIR__).'/storage/app/private';
$file=dirname(__DIR__).'/database/database.sqlite';
if(!is_file($file)||!is_dir($dir))exit(1);
$db=new PDO('sqlite:'.$file);
$path=$dir.'/lab-'.bin2hex(random_bytes(8)).'.sqlite';
$db->exec('VACUUM INTO '.$db->quote($path));
$digest=hash_file('sha256',$path);
file_put_contents($path.'.sha256',$digest);
$clone=$path.'.restore';
if(!copy($path,$clone)||!hash_equals($digest,hash_file('sha256',$clone)))exit(2);
$recovered=new PDO('sqlite:'.$clone);
if($recovered->query('PRAGMA integrity_check')->fetchColumn()!=='ok'||$recovered->query('PRAGMA foreign_key_check')->fetch())exit(3);
foreach(['migrations','inbox','outbox'] as $name){
 $sql="SELECT count(*) FROM $name";
 if($db->query($sql)->fetchColumn()!==$recovered->query($sql)->fetchColumn())exit(4);
}
echo "SQLite backup and restore verified. Offline candidate: ".basename($clone).PHP_EOL;
