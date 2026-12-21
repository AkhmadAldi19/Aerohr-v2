<?php

namespace App\Services;

use App\Models\AttendanceMethodPolicy;
use App\Models\EmployeeIdentityCard;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cryptographically Secure Employee Digital Identity Card Service (Checkpoints 7H.3–7H.5).
 * Stores only HMAC-SHA256 hash of high-entropy QR tokens; never embeds sequential IDs or PII.
 */
class EmployeeIdentityCardService
{
    public static function hashQrToken(string $plainToken): string
    {
        return hash_hmac('sha256', trim($plainToken), (string) config('app.key'));
    }

    /**
     * Issue a new active digital identity card (atomically marks any prior active card as replaced).
     *
     * @return array{card: EmployeeIdentityCard, plain_token: string}
     */
    public static function issueCard(User $actor, User $employee, ?\DateTimeInterface $expiresAt = null, array $metadata = []): array
    {
        if (! $employee->is_active || $employee->account_type !== 'company') {
            throw new RuntimeException('Kartu identitas hanya dapat diterbitkan untuk karyawan perusahaan yang aktif.');
        }

        $plainToken = 'AEROID-'.bin2hex(random_bytes(24));
        $tokenHash = self::hashQrToken($plainToken);
        $tokenPrefix = substr($plainToken, 0, 14);
        $cardNumber = 'ID-'.$employee->tenant_id.'-'.strtoupper(Str::random(8));

        $card = DB::transaction(function () use ($actor, $employee, $cardNumber, $tokenHash, $tokenPrefix, $expiresAt, $metadata): EmployeeIdentityCard {
            $newCard = EmployeeIdentityCard::query()->create([
                'tenant_id' => $employee->tenant_id,
                'user_id' => $employee->id,
                'card_number' => $cardNumber,
                'qr_token_hash' => $tokenHash,
                'qr_token_prefix' => $tokenPrefix,
                'status' => 'active',
                'issued_at' => now(),
                'expires_at' => $expiresAt,
                'issued_by' => $actor->id,
                'metadata' => array_merge(['layout' => 'landscape', 'size_mm' => '85.60x53.98'], $metadata),
            ]);

            EmployeeIdentityCard::query()
                ->where('tenant_id', $employee->tenant_id)
                ->where('user_id', $employee->id)
                ->where('id', '!=', $newCard->id)
                ->where('status', 'active')
                ->update([
                    'status' => 'replaced',
                    'revoked_at' => now(),
                    'revocation_reason' => 'Digantikan kartu baru '.$cardNumber,
                    'replaced_by_card_id' => $newCard->id,
                ]);

            return $newCard;
        });

        ActivityNotificationService::audit(
            $actor,
            'identity_card.issued',
            $cardNumber,
            "Kartu identitas digital {$cardNumber} diterbitkan untuk {$employee->name}.",
            EmployeeIdentityCard::class,
            $card->id,
            ['employee_id' => $employee->id, 'card_number' => $cardNumber]
        );

        return ['card' => $card, 'plain_token' => $plainToken];
    }

    public static function revokeCard(User $actor, EmployeeIdentityCard $card, string $reason = 'Dicabut oleh HR'): EmployeeIdentityCard
    {
        $card->forceFill([
            'status' => 'revoked',
            'revoked_at' => now(),
            'revocation_reason' => mb_substr($reason, 0, 250),
        ])->save();

        ActivityNotificationService::audit(
            $actor,
            'identity_card.revoked',
            $card->card_number,
            "Kartu identitas {$card->card_number} dicabut ({$reason}).",
            EmployeeIdentityCard::class,
            $card->id,
            ['employee_id' => $card->user_id, 'card_number' => $card->card_number, 'reason' => $reason]
        );

        return $card->fresh();
    }

    /**
     * Resolve a card from a presented QR token without leaking tenant or internal IDs.
     */
    public static function resolveByPlainToken(string $plainToken): ?EmployeeIdentityCard
    {
        if (trim($plainToken) === '') {
            return null;
        }
        $hash = self::hashQrToken($plainToken);

        return EmployeeIdentityCard::withoutTenantScope()
            ->with(['employee.tenant', 'employee.department'])
            ->where('qr_token_hash', $hash)
            ->first();
    }

    /**
     * Public identity verification payload — minimum disclosure by default (zero PII unless explicitly enabled by company).
     *
     * @return array<string, mixed>
     */
    public static function publicVerificationPayload(string $plainToken): array
    {
        $card = self::resolveByPlainToken($plainToken);
        if (! $card || ! $card->employee || ! $card->employee->tenant) {
            return ['valid' => false, 'status' => 'unknown', 'message' => 'Kartu identitas tidak ditemukan.'];
        }

        $emp = $card->employee;
        $tenant = $emp->tenant;

        if (! $tenant->is_active) {
            return ['valid' => false, 'status' => 'inactive_company', 'message' => 'Kartu tidak berlaku.'];
        }
        if (! $emp->is_active) {
            return ['valid' => false, 'status' => 'inactive_employee', 'company_name' => $tenant->name, 'message' => 'Status karyawan tidak aktif.'];
        }
        if ($card->status !== 'active') {
            return ['valid' => false, 'status' => $card->status, 'company_name' => $tenant->name, 'message' => 'Kartu telah '.$card->status.'.'];
        }
        if ($card->expires_at !== null && $card->expires_at->isPast()) {
            return ['valid' => false, 'status' => 'expired', 'company_name' => $tenant->name, 'message' => 'Masa berlaku kartu telah habis.'];
        }

        $policy = AttendanceMethodPolicy::withoutTenantScope()
            ->where('tenant_id', $tenant->id)
            ->where('scope_type', 'company')
            ->first();

        $disclosure = $policy?->public_qr_disclosure ?? [];
        $result = [
            'valid' => true,
            'status' => 'active',
            'company_name' => $tenant->name,
            'card_number' => $card->card_number,
            'issued_at' => $card->issued_at?->toDateString(),
            'expires_at' => $card->expires_at?->toDateString(),
        ];

        if (! empty($disclosure['show_name'])) {
            $result['employee_name'] = $emp->name;
        }
        if (! empty($disclosure['show_employee_code'])) {
            $result['employee_code'] = $emp->employee_code;
        }
        if (! empty($disclosure['show_position'])) {
            $result['position_title'] = $emp->position_title;
        }
        if (! empty($disclosure['show_department'])) {
            $result['department_name'] = $emp->department?->name;
        }

        return $result;
    }

    /**
     * Structured ID Card template presets (zero arbitrary HTML/JS — Checkpoint 7H.5).
     *
     * @return array<string, array<string, string>>
     */
    public static function templatePresets(): array
    {
        return [
            'corporate_professional' => [
                'label' => 'Corporate Professional',
                'primary_color' => '#0B132B',
                'secondary_color' => '#0066FF',
                'text_color' => '#FFFFFF',
            ],
            'modern_minimalist' => [
                'label' => 'Modern Minimalist',
                'primary_color' => '#1E293B',
                'secondary_color' => '#0EA5E9',
                'text_color' => '#FFFFFF',
            ],
            'industrial_workforce' => [
                'label' => 'Industrial Workforce',
                'primary_color' => '#1C1917',
                'secondary_color' => '#D97706',
                'text_color' => '#FFFFFF',
            ],
        ];
    }

    /**
     * Get company ID card branding defaults (CR80 85.60mm x 53.98mm).
     *
     * @return array<string, mixed>
     */
    public static function brandingForTenant(int $tenantId): array
    {
        $policy = AttendanceMethodPolicy::withoutTenantScope()
            ->where('tenant_id', $tenantId)
            ->where('scope_type', 'company')
            ->first();

        $saved = $policy?->id_card_branding ?? [];
        $presetKey = (string) ($saved['preset'] ?? 'corporate_professional');
        $preset = self::templatePresets()[$presetKey] ?? self::templatePresets()['corporate_professional'];

        return array_merge([
            'preset' => $presetKey,
            'primary_color' => $preset['primary_color'],
            'secondary_color' => $preset['secondary_color'],
            'text_color' => $preset['text_color'],
            'layout' => 'landscape',
            'footer_text' => 'AEROHR Digital ID',
            'dimensions_mm' => '85.60 x 53.98',
            'visible_fields' => ['photo', 'name', 'employee_code', 'position', 'department', 'card_number', 'qr'],
        ], $saved);
    }
}
