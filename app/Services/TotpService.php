<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

/**
 * RFC 6238 TOTP Two-Factor Authentication & One-Time Recovery Code Service (Checkpoint 5.20).
 * Secrets are encrypted at rest with Laravel Crypt; recovery codes are hashed one-way and consumed once.
 * Never logs secrets or transmits them to external QR services.
 */
class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20): string
    {
        $raw = random_bytes($bytes);
        $bits = '';
        for ($i = 0; $i < strlen($raw); $i++) {
            $bits .= str_pad(decbin(ord($raw[$i])), 8, '0', STR_PAD_LEFT);
        }
        $secret = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $secret .= self::BASE32_ALPHABET[bindec($chunk)];
        }

        return $secret;
    }

    public static function buildOtpAuthUri(User $user, string $plainSecret): string
    {
        $issuer = rawurlencode('AEROHR');
        $label = rawurlencode('AEROHR:'.$user->email);

        return "otpauth://totp/{$label}?secret={$plainSecret}&issuer={$issuer}&algorithm=SHA1&digits=6&period=30";
    }

    public static function generateCode(string $base32Secret, ?int $timestamp = null): string
    {
        $timeSlice = intdiv($timestamp ?? time(), 30);
        $key = self::base32Decode($base32Secret);
        $timeBytes = pack('N*', 0).pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $timeBytes, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($binary % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    public static function verifyCode(User $user, string $base32Secret, string $code, ?int $timestamp = null, int $window = 1): bool
    {
        $clean = preg_replace('/\s+/', '', $code) ?? '';
        if (! preg_match('/^\d{6}$/', $clean)) {
            return false;
        }

        $now = $timestamp ?? time();
        for ($offset = -$window; $offset <= $window; $offset++) {
            $slotTs = $now + ($offset * 30);
            $expected = self::generateCode($base32Secret, $slotTs);
            if (hash_equals($expected, $clean)) {
                $slotKey = 'totp:used:u'.$user->id.':'.intdiv($slotTs, 30);
                // Replay protection: each 30s TOTP code can be accepted at most once
                if (! Cache::add($slotKey, 1, 90)) {
                    return false;
                }

                return true;
            }
        }

        return false;
    }

    public static function decryptUserSecret(User $user): ?string
    {
        if (! $user->two_factor_secret) {
            return null;
        }

        return Crypt::decryptString((string) $user->two_factor_secret);
    }

    /**
     * Generate cryptographically secure one-time recovery codes (returned plaintext once; stored hashed).
     *
     * @return array{plain: list<string>, hashed: list<string>}
     */
    public static function generateRecoveryCodes(int $count = 8): array
    {
        $plain = [];
        $hashed = [];
        for ($i = 0; $i < $count; $i++) {
            $part1 = strtoupper(bin2hex(random_bytes(2)));
            $part2 = strtoupper(bin2hex(random_bytes(2)));
            $code = "{$part1}-{$part2}";
            $plain[] = $code;
            $hashed[] = Hash::make($code);
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    /**
     * Verify and atomically consume a one-time recovery code.
     */
    public static function consumeRecoveryCode(User $user, string $inputCode): bool
    {
        $clean = strtoupper(trim($inputCode));

        return \Illuminate\Support\Facades\DB::transaction(function () use ($user, $clean): bool {
            $locked = User::query()->where('id', $user->id)->lockForUpdate()->first();
            if (! $locked) {
                return false;
            }
            $rawJson = (string) ($locked->two_factor_recovery_codes ?? '[]');
            $stored = json_decode($rawJson, true);
            if (! is_array($stored) || $stored === []) {
                return false;
            }

            foreach ($stored as $idx => $hash) {
                if (is_string($hash) && Hash::check($clean, $hash)) {
                    unset($stored[$idx]);
                    $nextJson = json_encode(array_values($stored));
                    // Compare-and-swap guarantees atomic single consumption on SQLite as well as PostgreSQL/MySQL
                    $updated = User::query()
                        ->where('id', $locked->id)
                        ->where('two_factor_recovery_codes', $rawJson)
                        ->update(['two_factor_recovery_codes' => $nextJson]);

                    return $updated === 1;
                }
            }

            return false;
        });
    }

    private static function base32Decode(string $base32): string
    {
        $base32 = strtoupper(preg_replace('/[^A-Z2-7]/', '', $base32) ?? '');
        $bits = '';
        for ($i = 0; $i < strlen($base32); $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $base32[$i]);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $bytes .= chr(bindec($byte));
            }
        }

        return $bytes;
    }
}
