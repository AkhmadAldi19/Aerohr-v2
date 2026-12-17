<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\CalendarEvent;
use App\Models\CompanyHoliday;
use App\Models\EmployeeCertification;
use App\Models\EmployeeDocument;
use App\Models\IntegrationConfig;
use App\Models\User;
use App\Services\ActivityNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        $validated = $request->validate([
            'provider' => ['required', Rule::in(['fingerprint_machine', 'bank_transfer', 'email_smtp', 'calendar_ics', 'webhook_automation'])],
            'label' => ['required', 'string', 'max:120'],
            'endpoint_url' => ['nullable', 'string', 'max:255'],
            'is_enabled' => ['nullable', 'boolean'],
        ]);

        $existing = IntegrationConfig::where('tenant_id', $user->tenant_id)->where('provider', $validated['provider'])->first();
        $apiKey = $existing?->api_key ?: 'aero_'.Str::random(24);

        $cfg = IntegrationConfig::query()->updateOrCreate(
            ['tenant_id' => $user->tenant_id, 'provider' => $validated['provider']],
            [
                'label' => $validated['label'],
                'endpoint_url' => $validated['endpoint_url'] ?? null,
                'api_key' => $apiKey,
                'is_enabled' => $request->boolean('is_enabled', true),
            ]
        );

        ActivityNotificationService::audit($user, 'integration.updated', $cfg->provider, "Status: ".($cfg->is_enabled ? 'Aktif' : 'Nonaktif'), 'IntegrationConfig', $cfg->id);

        return back()->with('success', "Integrasi \"{$cfg->label}\" berhasil disimpan.");
    }

    public function runExpiryReminders(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenantId = $user->tenant_id;
        $threshold = now()->addDays(30)->toDateString();
        $count = 0;

        // 1. Expiring employee contracts
        $expiringContracts = User::where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereNotNull('contract_end_date')
            ->whereDate('contract_end_date', '<=', $threshold)
            ->get();

        foreach ($expiringContracts as $emp) {
            ActivityNotificationService::notifyPermissionHolders($tenantId, 'employees.manage', "Pengingat Kontrak: {$emp->name}", "Kontrak {$emp->contract_type} berakhir pada {$emp->contract_end_date->format('d M Y')}.", 'hr', route('hris.suite', ['tab' => 'documents']));
            $count++;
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
        $apiKey = (string) $request->header('X-Aero-Integration-Key', '');
        $config = IntegrationConfig::where('provider', 'fingerprint_machine')
            ->where('is_enabled', true)
            ->where('api_key', $apiKey)
            ->first();

        if (! $config || $apiKey === '') {
            return response()->json(['ok' => false, 'message' => 'API Key integrasi mesin absensi tidak valid.'], 401);
        }

        $validated = $request->validate([
            'employee_code' => ['required', 'string', 'max:40'],
            'attendance_date' => ['required', 'date'],
            'clock_in' => ['required', 'date_format:H:i'],
            'status' => ['nullable', Rule::in(['Hadir', 'Terlambat'])],
        ]);

        $emp = User::where('tenant_id', $config->tenant_id)
            ->where('employee_code', $validated['employee_code'])
            ->first();

        if (! $emp) {
            return response()->json(['ok' => false, 'message' => 'Kode karyawan tidak ditemukan pada tenant ini.'], 404);
        }

        $log = AttendanceLog::query()->updateOrCreate(
            ['user_id' => $emp->id, 'attendance_date' => $validated['attendance_date']],
            [
                'tenant_id' => $config->tenant_id,
                'work_shift_id' => $emp->work_shift_id,
                'clock_in_at' => $validated['attendance_date'].' '.$validated['clock_in'].':00',
                'status' => $validated['status'] ?? 'Hadir',
                'mood' => 'mesin',
            ]
        );

        $config->update(['last_synced_at' => now()]);
        ActivityNotificationService::audit($emp, 'integration.attendance_pushed', $emp->employee_code, "Sinkron mesin absensi: {$validated['attendance_date']} {$validated['clock_in']}", 'AttendanceLog', $log->id);

        return response()->json([
            'ok' => true,
            'attendance_id' => $log->id,
            'employee' => $emp->name,
        ]);
    }
}
