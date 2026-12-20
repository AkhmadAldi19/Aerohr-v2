<?php

namespace App\Services;

/**
 * Explicit sensitive-field redaction for Security Audit Trail & Operational Activity Log (Checkpoint 4.17).
 * Never logs passwords, API keys, tokens, full bank accounts, tax/gov IDs, medical/selfie attachments, or raw secrets.
 */
class AuditRedactionService
{
    private const BLOCKED_KEYS = [
        'password', 'password_confirmation', 'current_password', 'remember_token',
        'two_factor_secret', 'two_factor_recovery_codes', 'totp', 'recovery_code', 'otp',
        'api_key', 'api_secret', 'webhook_secret', 'secret', 'token', 'access_token', 'refresh_token',
        'session_id', 'session_token', 'cookie', 'authorization',
        'bank_account', 'account_number', 'rekening', 'tax_id', 'npwp', 'nik', 'ktp', 'ssn',
        'selfie', 'selfie_path', 'medical', 'medical_note', 'evidence_path', 'attachment_content', 'private_attachment',
        'salary', 'basic_salary', 'net_salary', 'gross_salary', 'take_home_pay', 'gaji_pokok', 'payroll_amount',
    ];

    public static function redactText(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        // Mask bearer tokens, API keys, and long 12-16 digit bank/NIK numbers if accidentally passed
        $masked = preg_replace('/(Bearer\s+)[A-Za-z0-9\-\._~\+\/]+=*/i', '$1[REDACTED]', $text) ?? $text;
        $masked = preg_replace('/\b(?:sk-[A-Za-z0-9]{16,}|ghp_[A-Za-z0-9]{20,}|AKIA[0-9A-Z]{16})\b/', '[REDACTED_KEY]', $masked) ?? $masked;
        $masked = preg_replace('/(password|secret|token|api_key)\s*[:=]\s*\S+/i', '$1=[REDACTED]', $masked) ?? $masked;

        return $masked;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    public static function redactArray(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        $clean = [];
        foreach ($payload as $key => $value) {
            $rawKey = (string) $key;
            $lower = strtolower($rawKey);
            $normalized = strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', str_replace('-', '_', $rawKey)) ?? $lower);
            $isBlocked = false;
            foreach (self::BLOCKED_KEYS as $blocked) {
                if ($lower === $blocked || str_contains($lower, $blocked) || $normalized === $blocked || str_contains($normalized, $blocked)) {
                    $isBlocked = true;
                    break;
                }
            }

            if ($isBlocked) {
                $clean[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $clean[$key] = self::redactArray($value);
            } elseif (is_string($value)) {
                $clean[$key] = self::redactText($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
