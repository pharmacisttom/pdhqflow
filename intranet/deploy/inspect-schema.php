<?php

// Approved metadata inspection only. No patient tables are queried.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
use Dotenv\Dotenv;

$target = $argv[1] ?? '';
if (! in_array($target, ['240', '251'], true) || ($argv[2] ?? '') !== '--approved-metadata') {
    exit("Metadata inspection requires approval and a specified target.\n");
}
$shared = ($argv[3] ?? '') === '--approved-pdhtime';
$path = $shared ? dirname(__DIR__, 3).'/pdhtime/.env' : dirname(__DIR__).'/.env';
$prefix = $shared ? ($target === '240' ? 'DB_XAMPP_' : 'HIS_DB_') : ($target === '240' ? 'DB_' : 'HIMPRO_READ_');
try {
    $config = Dotenv::parse(file_get_contents($path));
    $host = '192.168.111.'.$target;
    if (($config[$prefix.'HOST'] ?? '') !== $host || empty($config[$prefix.'USERNAME']) || empty($config[$prefix.'PASSWORD'])) {
        throw new RuntimeException('Unconfigured');
    }
    $port = (int) ($config[$prefix.'PORT'] ?? 3306);
    if ($port < 1 || $port > 65535) {
        throw new RuntimeException('Port');
    }
    $db = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $config[$prefix.'USERNAME'], $config[$prefix.'PASSWORD'], [
        PDO::ATTR_TIMEOUT => 4, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS => false, PDO::ATTR_EMULATE_PREPARES => false]);
    $db->exec('START TRANSACTION READ ONLY');
    $report = ['target' => $target, 'version' => $db->getAttribute(PDO::ATTR_SERVER_VERSION)];
    if ($target === '240') {
        $report['schema'] = $db->query("SELECT DEFAULT_CHARACTER_SET_NAME,DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='qflow'")->fetch(PDO::FETCH_ASSOC);
        $report['visible_tables'] = $db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='qflow'")->fetchColumn();
        $report['innodb'] = $db->query("SELECT SUPPORT FROM information_schema.ENGINES WHERE ENGINE='InnoDB'")->fetchColumn();
    } else {
        $filter = "(TABLE_SCHEMA='opd' AND TABLE_NAME IN ('opd','opd2','oqueue')) OR (TABLE_SCHEMA='pt' AND TABLE_NAME IN ('pt','pt2','ptclass')) OR (TABLE_SCHEMA='hos' AND TABLE_NAME IN ('roomno','status_opd','opd_status','clinic'))";
        $report['columns'] = $db->query("SELECT TABLE_SCHEMA,TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_KEY,CHARACTER_SET_NAME FROM information_schema.COLUMNS WHERE $filter ORDER BY TABLE_SCHEMA,TABLE_NAME,ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
        $report['indexes'] = $db->query("SELECT TABLE_SCHEMA,TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME FROM information_schema.STATISTICS WHERE $filter ORDER BY TABLE_SCHEMA,TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC);
    }
    $db->rollBack();
    echo json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Metadata check unavailable for '.$target.' ('.get_class($e).' '.(int) $e->getCode().")\n");
    exit(2);
}

