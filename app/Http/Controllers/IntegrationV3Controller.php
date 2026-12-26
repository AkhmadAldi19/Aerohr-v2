<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\CalendarEvent;
use App\Models\CompanyHoliday;
use App\Models\EmployeeCertification;
use App\Models\EmployeeDocument;
use App\Models\IntegrationConfig;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\ActivityNotificationService;
use App\Services\EntitlementService;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IntegrationV3Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load('tenant');
        $tenant = $user->tenant;

        return view('portals.app.settings.integrations', [
            'user' => $user,
            'configs' => IntegrationConfig::where('tenant_id', $tenant->id)->orderBy('provider')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $bounds = PlatformSetting::webhookRateBounds();

        $validated = $request->validate([
            'provider' => ['required', Rule::in(['fingerprint_machine', 'bank_transfer', 'email_smtp', 'calendar_ics', 'webhook_automation'])],
            'label' => ['required', 'string', 'max:120'],
            'endpoint_url' => ['nullable', 'string', 'max:255'],
            'is_enabled' => ['nullable', 'boolean'],
            'rate_limit_per_minute' => ['nullable', 'integer', 'min:'.$bounds['min'], 'max:'.$bounds['max']],
        ]);

        $existing = IntegrationConfig::where('tenant_id', $user->tenant_id)->where('provider', $validated['provider'])->first();
        $plainNewKey = null;
        if (! $existing?->api_key || $request->boolean('rotate_key')) {
            $plainNewKey = 'aero_'.Str::random(24);
            $storedKey = 'hmac:'.hash_hmac('sha256', $plainNewKey, (string) config('app.key'));
        } else {
            $storedKey = $existing->api_key;
        }

        $cfg = IntegrationConfig::query()->updateOrCreate(
            ['tenant_id' => $user->tenant_id, 'provider' => $validated['provider']],
            [
                'label' => $validated['label'],
                'endpoint_url' => $validated['endpoint_url'] ?? null,
                'api_key' => $storedKey,
                'is_enabled' => $request->boolean('is_enabled', true),
                'rate_limit_per_minute' => $validated['rate_limit_per_minute'] ?? $existing?->rate_limit_per_minute ?? $bounds['default'],
            ]
        );

        ActivityNotificationService::audit($user, 'integration.updated', $cfg->provider, 'Status: '.($cfg->is_enabled ? 'Aktif' : 'Nonaktif')." | RateLimit: {$cfg->rate_limit_per_minute}/min".($plainNewKey ? ' (API Key digenerate/rotasi)' : ''), 'IntegrationConfig', $cfg->id);

        $redirect = back()->with('success', "Integrasi \"{$cfg->label}\" berhasil disimpan.");
        if ($plainNewKey) {
            $redirect->with('new_integration_api_key', $plainNewKey);
        }

        return $redirect;
    }

    public function runExpiryReminders(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;
        $threshold = now()->addDays(30)->toDateString();
        $count = 0;

        // 1. Expiring employee contracts (delegate to Phase 7M idempotent engine when schema is available)
        if (\App\Services\ContractCompatibilityService::hasPhase7MSchema()) {
            $remStats = app(\App\Services\ContractReminderService::class)->processTenant((int) $tenantId, null, 'manual', false);
            $count += (int) $remStats['sent'];
        } else {
            $expiringContracts = User::where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->whereNotNull('contract_end_date')
                ->whereDate('contract_end_date', '<=', $threshold)
                ->get();

            foreach ($expiringContracts as $emp) {
                ActivityNotificationService::notifyPermissionHolders($tenantId, 'employees.manage', "Pengingat Kontrak: {$emp->name}", "Kontrak {$emp->contract_type} berakhir pada {$emp->contract_end_date->format('d M Y')}.", 'hr', route('hris.suite', ['tab' => 'documents']));
                $count++;
            }
        }

        // 2. Expiring documents
        $expiringDocs = EmployeeDocument::with('employee')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<=', $threshold)
            ->get();

        foreach ($expiringDocs as $doc) {
            ActivityNotificationService::notifyPermissionHolders($tenantId, 'employees.manage', "Dokumen Akan Kadaluarsa: {$doc->title}", "Milik {$doc->employee?->name} berakhir pada {$doc->expires_at->format('d M Y')}.", 'hr', route('hris.suite', ['tab' => 'documents']));
            $count++;
        }

        // 3. Expiring certifications
        $expiringCerts = EmployeeCertification::with('employee')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('expires_at')
            ->whereDate('expires_at', '<=', $threshold)
            ->get();

        foreach ($expiringCerts as $cert) {
            if ($cert->employee) {
                ActivityNotificationService::notify($cert->employee, "Pengingat Sertifikat: {$cert->title}", "Sertifikasi Anda berakhir pada {$cert->expires_at->format('d M Y')}.", 'hr', route('hris.suite', ['tab' => 'certifications']));
            }
            $count++;
        }

        ActivityNotificationService::audit($user, 'automation.reminders_executed', 'Expiry Reminders', "Total {$count} pengingat dikirim untuk kontrak, dokumen & sertifikasi.");

        return back()->with('success', "Automasi pengingat selesai dijalankan ({$count} item akan kadaluarsa dalam 30 hari).");
    }

    public function exportCalendarIcs(Request $request): Response
    {
        $tenant = $request->user()->tenant;
        $events = CalendarEvent::where('tenant_id', $tenant->id)->get();
        $holidays = CompanyHoliday::where('tenant_id', $tenant->id)->get();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//AEROHR v3//Calendar Integration//ID',
        ];

        foreach ($events as $ev) {
            $dt = $ev->event_date->format('Ymd');
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = "UID:ev-{$ev->id}@aerohr.id";
            $lines[] = "DTSTART;VALUE=DATE:{$dt}";
            $lines[] = 'SUMMARY:'.str_replace(["\r", "\n"], ' ', $ev->title);
            $lines[] = 'END:VEVENT';
        }

        foreach ($holidays as $hol) {
            $dt = $hol->holiday_date->format('Ymd');
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = "UID:hol-{$hol->id}@aerohr.id";
            $lines[] = "DTSTART;VALUE=DATE:{$dt}";
            $lines[] = 'SUMMARY:[LIBUR] '.str_replace(["\r", "\n"], ' ', $hol->name);
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", $lines), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="aerohr-calendar.ics"',
        ]);
    }

    /**
     * Machine / Fingerprint Attendance Push Endpoint secured by X-Aero-Integration-Key.
     */
    public function pushAttendanceMachine(Request $request): JsonResponse
    {
        $apiKey = trim((string) $request->header('X-Aero-Integration-Key', ''));
        if ($apiKey === '') {
            return response()->json(['ok' => false, 'message' => 'API Key integrasi mesin absensi tidak valid.'], 401);
        }

        $expectedHmac = 'hmac:'.hash_hmac('sha256', $apiKey, (string) config('app.key'));
        $candidates = IntegrationConfig::query()
            ->with('tenant')
            ->where('provider', 'fingerprint_machine')
            ->where('is_enabled', true)
            ->get();

        $config = $candidates->first(function (IntegrationConfig $cfg) use ($apiKey): bool {
            return \App\Services\ApiCredentialLifecycleService::isCredentialValid($cfg, $apiKey);
        });

        if (! $config) {
            return response()->json(['ok' => false, 'message' => 'API Key integrasi mesin absensi tidak valid.'], 401);
        }

        if (! $config->tenant?->is_active) {
            return response()->json(['ok' => false, 'message' => 'Tenant perusahaan sedang nonaktif.'], 403);
        }

        if (! EntitlementService::isModuleEnabled($config->tenant, 'attendance_integration')) {
            return response()->json(['ok' => false, 'message' => 'Modul integrasi mesin absensi tidak aktif atau tidak termasuk dalam paket langganan perusahaan.'], 403);
        }

        $validated = $request->validate([
            'employee_code' => ['required', 'string', 'max:40'],
            'attendance_date' => ['required', 'date'],
            'clock_in' => ['required', 'date_format:H:i'],
            'status' => ['nullable', Rule::in(['Hadir', 'Terlambat'])],
        ]);

        return TenantContext::runAs((int) $config->tenant_id, function () use ($config, $validated): JsonResponse {
            $emp = User::where('tenant_id', $config->tenant_id)
                ->where('employee_code', $validated['employee_code'])
                ->where('is_active', true)
                ->first();

            if (! $emp) {
                return response()->json(['ok' => false, 'message' => 'Kode karyawan tidak ditemukan pada tenant ini.'], 404);
            }

            $attrs = [
                'tenant_id' => $config->tenant_id,
                'user_id' => $emp->id,
                'attendance_date' => $validated['attendance_date'],
                'work_shift_id' => $emp->work_shift_id,
                'clock_in_at' => $validated['attendance_date'].' '.$validated['clock_in'].':00',
                'status' => $validated['status'] ?? 'Hadir',
                'mood' => 'mesin',
            ];

            $upsert = function () use ($config, $emp, $validated, $attrs): AttendanceLog {
                $existing = AttendanceLog::query()
                    ->where('tenant_id', $config->tenant_id)
                    ->where('user_id', $emp->id)
                    ->whereDate('attendance_date', $validated['attendance_date'])
                    ->first();

                if ($existing) {
                    $existing->update($attrs);

                    return $existing;
                }

                return AttendanceLog::query()->create($attrs);
            };

            try {
                $log = DB::transaction($upsert);
            } catch (QueryException $e) {
                // Concurrency-safe retry when two identical webhook pushes race on UNIQUE(user_id, attendance_date)
                if ((string) $e->getCode() === '23000' || str_contains($e->getMessage(), 'UNIQUE constraint')) {
                    $log = DB::transaction($upsert);
                } else {
                    throw $e;
                }
            }

            $config->update(['last_synced_at' => now()]);
            ActivityNotificationService::audit($emp, 'integration.attendance_pushed', $emp->employee_code, "Sinkron mesin absensi: {$validated['attendance_date']} {$validated['clock_in']}", 'AttendanceLog', $log->id);

            return response()->json([
                'ok' => true,
                'attendance_id' => $log->id,
                'employee' => $emp->name,
            ]);
        });
    }
}
