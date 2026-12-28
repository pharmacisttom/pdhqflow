<?php

namespace App\Services;

use PDO;

/**
 * Staff login backed by HIMPRO's own user table on the read-only 251 replica.
 *
 * HOSxP/HIMPRO keeps the login in hosdata.user (userlogin / npass). npass is the
 * lowercase SHA-224 hex of the password (verified from the empty-password hash
 * d14a028c...). Legacy plain / md5 `password` is accepted as a fallback.
 */
class HimproUserAuth
{
    public function __construct(private ?PDO $pdo = null) {}

    /** @return array<string, mixed>|null */
    public function find(string $login): ?array
    {
        try {
            $stmt = $this->connection()->prepare(
                'SELECT userlogin, username, npass, password, netpass, netgpass, status, expire, master FROM hosdata.user WHERE LOWER(userlogin) = ? LIMIT 1'
            );
            $stmt->execute([strtolower(trim($login))]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? $row : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    public function usable(array $row): bool
    {
        $status = strtoupper(trim((string) ($row['status'] ?? '')));
        if (! in_array($status, ['PASS1', 'PASS2'], true)) {
            return false;
        }
        $expire = trim((string) ($row['expire'] ?? ''));
        if ($expire !== '' && ! str_starts_with($expire, '0000-00-00') && $expire < now('Asia/Bangkok')->toDateString()) {
            return false;
        }

        return true;
    }

    public function verify(array $row, string $password): bool
    {
        $npass = strtolower(trim((string) ($row['npass'] ?? '')));
        if ($npass !== '' && hash_equals($npass, hash('sha224', $password))) {
            return true;
        }
        // Legacy HOSxP password columns (plain or md5). Kept for old accounts.
        $hash = hash('sha224', $password);
        $md5 = md5($password);
        foreach (['password', 'netpass', 'netgpass'] as $col) {
            $stored = trim((string) ($row[$col] ?? ''));
            if ($stored === '') {
                continue;
            }
            if (hash_equals($stored, $password) || hash_equals(strtolower($stored), $md5) || hash_equals(strtolower($stored), $hash)) {
                return true;
            }
        }

        return false;
    }

    private function connection(): PDO
    {
        if ($this->pdo) {
            return $this->pdo;
        }
        $p = Hospital::profile('251');
        $pdo = new PDO("mysql:host={$p['host']};port={$p['port']};charset=utf8mb4", $p['username'], $p['password'], [
            PDO::ATTR_TIMEOUT => 4, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('SET NAMES utf8mb4');

        return $pdo;
    }
}
