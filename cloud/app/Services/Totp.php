<?php

namespace App\Services;

/**
 * RFC 6238 TOTP (SHA-1, 6 digits, 30-second step) compatible with Google Authenticator.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public const ISSUER = 'Pluakdaeng Hospital QFlow Cloud';

    public static function secret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function uri(string $account, string $secret): string
    {
        $label = rawurlencode(self::ISSUER.':'.$account);

        return 'otpauth://totp/'.$label.'?secret='.rawurlencode($secret)
            .'&issuer='.rawurlencode(self::ISSUER).'&algorithm=SHA1&digits=6&period=30';
    }

    public static function code(string $secret, ?int $step = null): string
    {
        $step ??= intdiv(time(), 30);
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('N2', 0, $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function match(string $secret, string $code, ?int $time = null, int $window = 1): ?int
    {
        if (! preg_match('/^\d{6}$/D', $code)) {
            return null;
        }
        $time ??= time();
        $step = intdiv($time, 30);
        for ($i = $step - $window; $i <= $step + $window; $i++) {
            if ($i < 0) {
                continue;
            }
            try {
                if (hash_equals(self::code($secret, $i), $code)) {
                    return $i;
                }
            } catch (\InvalidArgumentException) {
                return null;
            }
        }

        return null;
    }

    private static function base32Encode(string $binary): string
    {
        $bits = '';
        for ($i = 0, $n = strlen($binary); $i < $n; $i++) {
            $bits .= str_pad(decbin(ord($binary[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0', STR_PAD_RIGHT))];
        }

        return $out;
    }

    private static function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/\s+/', '', $secret) ?? '');
        $bits = '';
        for ($i = 0, $n = strlen($secret); $i < $n; $i++) {
            $idx = strpos(self::ALPHABET, $secret[$i]);
            if ($idx === false) {
                throw new \InvalidArgumentException('Invalid TOTP secret');
            }
            $bits .= str_pad(decbin($idx), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) < 8) {
                break;
            }
            $out .= chr(bindec($byte));
        }

        return $out;
    }
}
