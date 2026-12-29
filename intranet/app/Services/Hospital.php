<?php

namespace App\Services;

use Dotenv\Dotenv;
use PDO;
use RuntimeException;

final class Hospital
{
    public static function profile(string $side): array
    {
        if (! in_array($side, ['240', '251', '254'], true)) {
            throw new RuntimeException('Unknown host');
        }
        $shared = config('flow.profile') === 'pdhtime';
        $pdhtimeEnv = file_exists(dirname(base_path()).'/pdhtime/.env')
            ? dirname(base_path()).'/pdhtime/.env'
            : dirname(base_path(), 2).'/pdhtime/.env';
        $env = $shared ? Dotenv::parse(file_get_contents($pdhtimeEnv)) : Dotenv::parse(file_get_contents(base_path('.env')));
        $prefix = match ($side) {
            '240' => $shared ? 'DB_XAMPP_' : 'DB_',
            '251' => $shared ? 'HIS_DB_' : 'HIMPRO_READ_',
            // pdhtime stores its 254 write connection under HIS_APPOINTMENT_DB_*.
            '254' => $shared && empty($env['HIS_MAIN_HOST']) && ! empty($env['HIS_APPOINTMENT_DB_HOST'])
                ? 'HIS_APPOINTMENT_DB_' : 'HIS_MAIN_',
        };
        $isServer240 = $side === '240' && self::isServer240();
        // pdhtime uses DB_SERVER_* for its local MySQL connection on 240.
        // The application database remains qflow, regardless of pdhtime's waittime database.
        if ($isServer240 && $shared) {
            $host = $env['DB_SERVER_HOST'] ?? 'localhost';
            $port = (int) ($env['DB_SERVER_PORT'] ?? 3306);
            $username = $env['DB_SERVER_USERNAME'] ?? '';
            $password = $env['DB_SERVER_PASSWORD'] ?? '';
            if ($host === '' || $username === '' || $password === '' || $port < 1 || $port > 65535) {
                throw new RuntimeException('Missing pdhtime server database profile');
            }

            return compact('host', 'port', 'username', 'password');
        }
        if ($isServer240 && ! empty($env['DB_LOCAL_USERNAME']) && ! empty($env['DB_LOCAL_PASSWORD'])) {
            return [
                'host' => 'localhost',
                'port' => (int) ($env['DB_LOCAL_PORT'] ?? 3306),
                'username' => $env['DB_LOCAL_USERNAME'],
                'password' => $env['DB_LOCAL_PASSWORD'],
            ];
        }
        $host = '192.168.111.'.$side;
        $port = (int) ($env[$prefix.'PORT'] ?? 3306);
        $username = $env[$prefix.'USERNAME'] ?? '';
        $password = $env[$prefix.'PASSWORD'] ?? '';
        if (($env[$prefix.'HOST'] ?? '') !== $host || $username === '' || $password === '' || $port < 1 || $port > 65535) {
            throw new RuntimeException('Missing hospital profile');
        }

        return compact('host', 'port', 'username', 'password');
    }

    private static function isServer240(): bool
    {
        $mode = strtolower((string) config('flow.server_profile', 'auto'));
        if ($mode === 'server') {
            return true;
        }
        if ($mode === 'xampp') {
            return false;
        }
        if (($_SERVER['SERVER_ADDR'] ?? $_SERVER['LOCAL_ADDR'] ?? '') === '192.168.111.240') {
            return true;
        }
        if (PHP_SAPI === 'cli' && function_exists('net_get_interfaces')) {
            foreach ((array) @net_get_interfaces() as $interface) {
                foreach ($interface['unicast'] ?? [] as $address) {
                    if (($address['address'] ?? '') === '192.168.111.240') {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private static function readOnly(callable $fn, string $errorMessage)
    {
        abort_unless(config('flow.live') && config('flow.read') && config('database.default') === 'mysql' && config('database.connections.mysql.database') === 'qflow', 503, 'ยังไม่ได้เปิดการอ่าน HIMPRO');
        try {
            $p = self::profile('251');
            $db = new PDO("mysql:host={$p['host']};port={$p['port']};charset=utf8mb4", $p['username'], $p['password'], [
                PDO::ATTR_TIMEOUT => 4, PDO::ATTR_EMULATE_PREPARES => false, PDO::MYSQL_ATTR_MULTI_STATEMENTS => false, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $db->exec('START TRANSACTION READ ONLY');
            try {
                return $fn($db);
            } finally {
                $db->rollBack();
            }
        } catch (\Throwable $e) {
            abort(503, $errorMessage);
        }
    }

    public static function visits(string $hn): array
    {
        return self::readOnly(
            fn (PDO $db) => (new HimproVisitReader($db, config('flow.facility'), ['0']))->today($hn),
            'ตรวจการยื่นบัตรกับ HIMPRO ไม่สำเร็จ กรุณาติดต่อเวชระเบียน'
        );
    }

    public static function patientByHn(string $hn): ?array
    {
        return self::readOnly(
            fn (PDO $db) => (new HimproPatientReader($db, '.', (string) config('flow.facility')))->findByHn($hn),
            'ค้นหาข้อมูลผู้ป่วยจาก HIMPRO ไม่สำเร็จ กรุณาติดต่อเวชระเบียน'
        );
    }

    public static function patientForWrite(string $hn): ?array
    {
        return self::readOnly(
            fn (PDO $db) => (new HimproPatientReader($db, '.', (string) config('flow.facility')))->findForWrite($hn),
            'ค้นหาข้อมูลผู้ป่วยจาก HIMPRO เพื่อรับเข้าคิวไม่สำเร็จ กรุณาติดต่อเวชระเบียน'
        );
    }

    public static function matchRegistration(array $profile): array
    {
        return self::readOnly(
            fn (PDO $db) => (new HimproPatientReader($db, '.', (string) config('flow.facility')))->matchRegistration($profile),
            'ตรวจสอบข้อมูลซ้ำกับ HIMPRO ไม่สำเร็จ กรุณาติดต่อเวชระเบียน'
        );
    }

    public static function references(): array
    {
        return self::readOnly(
            fn (PDO $db) => (new HimproReferenceReader($db, '.', (string) config('flow.facility')))->references(),
            'โหลดข้อมูลอ้างอิงจาก HIMPRO ไม่สำเร็จ'
        );
    }

    public static function mainPdo(): PDO
    {
        abort_unless(config('flow.live') && env('HIMPRO_WRITE_ENABLED', false), 503, 'ยังไม่เปิดสิทธิ์การเขียนข้อมูลไปยัง HIMPRO 254');
        $p = self::profile('254');
        $db = new PDO("mysql:host={$p['host']};port={$p['port']};dbname=opd;charset=utf8mb4", $p['username'], $p['password'], [
            PDO::ATTR_TIMEOUT => 5,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // Force utf8mb4: the 254 server keeps the client charset at tis620 despite
        // the DSN and would otherwise truncate/garbled Thai patient names.
        $db->exec('SET NAMES utf8mb4');
        $db->exec("SET time_zone = '+07:00'");

        return $db;
    }

    /**
     * 254 connection for patient/HN registration (pt.pt + hosdata.docno).
     * Uses the same credentials as the visit writer but a utf8mb4 session so the
     * Thai names from the cloud request can be bound safely.
     */
    public static function patientWriterPdo(): PDO
    {
        abort_unless(
            config('flow.live') && config('himpro.flags.write') && config('himpro.flags.patient_write'),
            503,
            'ยังไม่เปิดสิทธิ์การเปิด HN ใหม่ใน HIMPRO 254'
        );
        $p = self::profile('254');
        $db = new PDO("mysql:host={$p['host']};port={$p['port']};charset=utf8mb4", $p['username'], $p['password'], [
            PDO::ATTR_TIMEOUT => 5,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // The 254 server keeps @@character_set_client = tis620 despite the DSN charset;
        // force utf8mb4 here so Thai names from the cloud are converted, not truncated.
        $db->exec('SET NAMES utf8mb4');
        $db->exec("SET time_zone = '+07:00'");

        return $db;
    }
}
