<?php

namespace App\Services;

use App\Models\NotificationPreference;
use App\Models\User;

/**
 * Bilingual (ID/EN) safe notification template registry & action URL sanitizer (Checkpoint 4.13).
 * Never renders raw HTML or executable code, and strictly blocks open redirects or javascript: URIs.
 */
class NotificationTemplateRegistry
{
    /**
     * @var array<string, array{id: array{title: string, message: string}, en: array{title: string, message: string}}>
     */
    private const TEMPLATES = [
        'approval.submitted' => [
            'id' => ['title' => 'Pengajuan Baru Menunggu Persetujuan', 'message' => ':actor mengajukan :subject (:reference). Silakan tinjau di Pusat Persetujuan.'],
            'en' => ['title' => 'New Request Awaiting Approval', 'message' => ':actor submitted :subject (:reference). Please review it in Approval Center.'],
        ],
        'approval.approved' => [
            'id' => ['title' => 'Pengajuan Disetujui', 'message' => 'Pengajuan :subject (:reference) Anda telah disetujui oleh :actor.'],
            'en' => ['title' => 'Request Approved', 'message' => 'Your :subject request (:reference) was approved by :actor.'],
        ],
        'approval.rejected' => [
            'id' => ['title' => 'Pengajuan Ditolak', 'message' => 'Pengajuan :subject (:reference) ditolak oleh :actor.'],
            'en' => ['title' => 'Request Rejected', 'message' => 'Your :subject request (:reference) was rejected by :actor.'],
        ],
        'payroll.reminder' => [
            'id' => ['title' => 'Pengingat Jadwal Payroll (:group)', 'message' => 'Periode :period dijadwalkan untuk pembayaran pada :payment_date. Tidak ada eksekusi otomatis; silakan tinjau di modul Payroll.'],
            'en' => ['title' => 'Payroll Schedule Reminder (:group)', 'message' => 'Period :period is scheduled for payment on :payment_date. No automatic execution occurs; please review in Payroll.'],
        ],
        'payroll.payslip_available' => [
            'id' => ['title' => 'Slip Gaji Tersedia (:period)', 'message' => 'Slip gaji resmi Anda untuk periode :period telah dirilis dan dapat diakses secara aman di portal ESS.'],
            'en' => ['title' => 'Payslip Available (:period)', 'message' => 'Your official payslip for period :period is now available securely in the ESS portal.'],
        ],
        'factory.safety_alert' => [
            'id' => ['title' => 'Peringatan Keselamatan K3', 'message' => 'Laporan K3 baru pada area :area memerlukan tindak lanjut segera. (Notifikasi ini bersifat pendukung, bukan pengganti alarm darurat pabrik).'],
            'en' => ['title' => 'Safety K3 Alert', 'message' => 'A new K3 safety report in area :area requires immediate follow-up. (Supplementary alert only; does not replace factory emergency alarms).'],
        ],
        'reminder.scheduled' => [
            'id' => ['title' => ':title', 'message' => ':message'],
            'en' => ['title' => ':title', 'message' => ':message'],
        ],
    ];

    public static function resolveLocale(User $recipient, ?NotificationPreference $pref = null): string
    {
        $candidate = $pref?->locale ?: ($recipient->tenant?->default_locale ?: app()->getLocale());

        return in_array($candidate, ['id', 'en'], true) ? $candidate : 'id';
    }

    /**
     * @param  array<string, scalar|null>  $params
     * @return array{title: string, message: string, locale: string}
     */
    public static function render(string $eventType, User $recipient, array $params = [], ?NotificationPreference $pref = null): array
    {
        $locale = self::resolveLocale($recipient, $pref);
        $tpl = self::TEMPLATES[$eventType][$locale] ?? self::TEMPLATES['reminder.scheduled'][$locale];

        $title = $tpl['title'];
        $message = $tpl['message'];

        foreach ($params as $key => $val) {
            $safeVal = e(strip_tags((string) ($val ?? '')));
            $title = str_replace(':' . $key, $safeVal, $title);
            $message = str_replace(':' . $key, $safeVal, $message);
        }

        return [
            'title' => mb_substr(html_entity_decode($title, ENT_QUOTES, 'UTF-8'), 0, 155),
            'message' => html_entity_decode($message, ENT_QUOTES, 'UTF-8'),
            'locale' => $locale,
        ];
    }

    /**
     * Sanitize notification action_url to prevent open redirects, javascript:, or cross-origin phishing links.
     * Only relative internal paths ('/...') or same-host URLs are permitted.
     */
    public static function sanitizeActionUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }
        if (str_starts_with($trimmed, '/') && ! str_starts_with($trimmed, '//')) {
            return $trimmed;
        }

        $parsed = parse_url($trimmed);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
        $host = strtolower((string) ($parsed['host'] ?? ''));
        $appHost = strtolower((string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?? '127.0.0.1'));

        if (in_array($scheme, ['http', 'https'], true) && $host !== '' && in_array($host, [$appHost, '127.0.0.1', 'localhost'], true)) {
            $path = ($parsed['path'] ?? '/') ?: '/';
            $query = isset($parsed['query']) ? '?' . $parsed['query'] : '';
            $frag = isset($parsed['fragment']) ? '#' . $parsed['fragment'] : '';

            return $path . $query . $frag;
        }

        return null;
    }
}
