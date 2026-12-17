<?php

namespace App\Support;

/**
 * Standard multi-level approval workflow status definitions for AEROHR v3:
 * Manager/Mandor L1 -> HR Review -> Owner/Finance Final.
 */
class ApprovalWorkflow
{
    public const STATUS_DRAFT = 'Draft';
    public const STATUS_PENDING_L1 = 'Menunggu Manager';
    public const STATUS_PENDING_HR = 'Menunggu HR';
    public const STATUS_PENDING_FINANCE = 'Menunggu Finance';
    public const STATUS_PENDING_OWNER = 'Menunggu Owner';
    public const STATUS_APPROVED = 'Disetujui';
    public const STATUS_REJECTED = 'Ditolak';
    public const STATUS_REVISION = 'Perlu Revisi';

    /**
     * @return list<string>
     */
    public static function stagesFor(string $workflowType): array
    {
        return match ($workflowType) {
            'leave', 'overtime' => [
                self::STATUS_PENDING_L1,
                self::STATUS_PENDING_HR,
                self::STATUS_APPROVED,
            ],
            'claim' => [
                self::STATUS_PENDING_L1,
                self::STATUS_PENDING_FINANCE,
                self::STATUS_APPROVED,
            ],
            'payroll' => [
                self::STATUS_DRAFT,
                self::STATUS_PENDING_OWNER,
                self::STATUS_APPROVED,
            ],
            default => [
                self::STATUS_PENDING_L1,
                self::STATUS_PENDING_HR,
                self::STATUS_PENDING_OWNER,
                self::STATUS_APPROVED,
            ],
        };
    }

    public static function isTerminal(string $status): bool
    {
        return in_array($status, [self::STATUS_APPROVED, self::STATUS_REJECTED], true);
    }
}
