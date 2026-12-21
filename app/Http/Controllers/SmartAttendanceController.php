<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDevice;
use App\Models\AttendanceMethodPolicy;
use App\Models\OfficeLocation;
use App\Models\PendingAttendanceVerification;
use App\Services\ActivityNotificationService;
use App\Services\EmployeeIdentityCardService;
use App\Services\SmartAttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Smart Attendance Policy, Device Management, Dedicated Kiosk Mode, Two-Step Completion & Monitoring (7H.6–7H.15).
 */
class SmartAttendanceController extends Controller
{
    public function settingsAndDevices(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['settings.manage', 'attendance.manage']), 403);
        $tenantId = (int) $actor->tenant_id;

        $hasTables = Schema::hasTable('attendance_devices');
        $companyPolicy = $hasTables
            ? AttendanceMethodPolicy::query()->where('tenant_id', $tenantId)->where('scope_type', 'company')->first()
            : null;
        $devices = $hasTables
            ? AttendanceDevice::query()->with('officeLocation')->where('tenant_id', $tenantId)->latest()->get()
            : collect();
        $locations = OfficeLocation::query()->where('tenant_id', $tenantId)->orderBy('name')->get();
        $recentPending = $hasTables
            ? PendingAttendanceVerification::query()->with(['employee', 'device'])->where('tenant_id', $tenantId)->latest('scanned_at')->paginate(15)
            : null;

        return view('portals.app.smart-attendance.index', [
            'user' => $actor,
            'hasTables' => $hasTables,
            'companyPolicy' => $companyPolicy,
            'devices' => $devices,
            'locations' => $locations,
            'recentPending' => $recentPending,
            'allMethods' => AttendanceMethodPolicy::ALL_METHODS,
            'cardPresets' => EmployeeIdentityCardService::templatePresets(),
            'cardBranding' => EmployeeIdentityCardService::brandingForTenant($tenantId),
        ]);
    }

    public function savePolicy(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['settings.manage', 'attendance.manage']), 403);

        $validated = $request->validate([
            'enabled_methods' => ['required', 'array', 'min:1'],
            'enabled_methods.*' => [Rule::in(AttendanceMethodPolicy::ALL_METHODS)],
            'required_method' => ['nullable', Rule::in(AttendanceMethodPolicy::ALL_METHODS)],
            'geofence_radius_m' => ['required', 'integer', 'min:20', 'max:5000'],
            'max_gps_accuracy_m' => ['required', 'integer', 'min:10', 'max:1000'],
            'verification_timeout_min' => ['required', 'integer', Rule::in([1, 3, 5, 10, 15])],
            'grace_period_min' => ['required', 'integer', 'min:0', 'max:120'],
            'effective_timestamp_policy' => ['nullable', Rule::in(['scan_time', 'completion_time'])],
            'allow_fallback' => ['nullable', 'boolean'],
            'fallback_method' => ['nullable', Rule::in(AttendanceMethodPolicy::ALL_METHODS)],
            'public_show_name' => ['nullable', 'boolean'],
            'public_show_code' => ['nullable', 'boolean'],
            'public_show_position' => ['nullable', 'boolean'],
            'public_show_department' => ['nullable', 'boolean'],
            'card_preset' => ['nullable', Rule::in(array_keys(EmployeeIdentityCardService::templatePresets()))],
            'card_layout' => ['nullable', Rule::in(['landscape', 'portrait'])],
            'card_primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'card_secondary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'card_footer_text' => ['nullable', 'string', 'max:60'],
        ]);

        $presetKey = $validated['card_preset'] ?? 'corporate_professional';
        $preset = EmployeeIdentityCardService::templatePresets()[$presetKey];

        $policy = AttendanceMethodPolicy::query()->updateOrCreate(
            ['tenant_id' => $actor->tenant_id, 'scope_type' => 'company', 'scope_id' => null],
            [
                'enabled_methods' => array_values(array_unique($validated['enabled_methods'])),
                'required_method' => $validated['required_method'] ?: null,
                'geofence_radius_m' => (int) $validated['geofence_radius_m'],
                'max_gps_accuracy_m' => (int) $validated['max_gps_accuracy_m'],
                'verification_timeout_min' => (int) $validated['verification_timeout_min'],
                'grace_period_min' => (int) $validated['grace_period_min'],
                'effective_timestamp_policy' => $validated['effective_timestamp_policy'] ?? 'scan_time',
                'allow_fallback' => (bool) ($validated['allow_fallback'] ?? false),
                'fallback_method' => $validated['fallback_method'] ?: null,
                'public_qr_disclosure' => [
                    'show_name' => (bool) ($validated['public_show_name'] ?? false),
                    'show_employee_code' => (bool) ($validated['public_show_code'] ?? false),
                    'show_position' => (bool) ($validated['public_show_position'] ?? false),
                    'show_department' => (bool) ($validated['public_show_department'] ?? false),
                ],
                'id_card_branding' => [
                    'preset' => $presetKey,
                    'layout' => $validated['card_layout'] ?? 'landscape',
                    'primary_color' => $validated['card_primary_color'] ?: $preset['primary_color'],
                    'secondary_color' => $validated['card_secondary_color'] ?: $preset['secondary_color'],
                    'text_color' => $preset['text_color'],
                    'footer_text' => strip_tags((string) ($validated['card_footer_text'] ?: 'AEROHR Digital ID')),
                ],
                'is_active' => true,
                'updated_by' => $actor->id,
            ]
        );

        ActivityNotificationService::audit($actor, 'attendance_policy.updated', 'Company Policy', 'Kebijakan metode absensi perusahaan diperbarui.', AttendanceMethodPolicy::class, $policy->id);

        return back()->with('success', 'Kebijakan metode absensi berhasil disimpan.');
    }

    public function enrollDevice(Request $request): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['settings.manage', 'attendance.manage']), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'location_name' => ['nullable', 'string', 'max:120'],
            'office_location_id' => ['nullable', 'integer', Rule::exists('office_locations', 'id')->where('tenant_id', $actor->tenant_id)],
        ]);

        $res = SmartAttendanceService::enrollDevice(
            $actor,
            $validated['name'],
            $validated['location_name'] ?? null,
            ! empty($validated['office_location_id']) ? (int) $validated['office_location_id'] : null
        );

        return back()
            ->with('success', "Perangkat {$res['device']->device_code} berhasil didaftarkan. Simpan secret satu kali tampil ini!")
            ->with('enrolled_device_secret', $res['plain_secret'])
            ->with('enrolled_device_code', $res['device']->device_code);
    }

    public function rotateDevice(Request $request, AttendanceDevice $device): RedirectResponse
    {
        $actor = $request->user();
        abort_unless((int) $actor->tenant_id === (int) $device->tenant_id, 403);
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['settings.manage', 'attendance.manage']), 403);

        $res = SmartAttendanceService::rotateDeviceSecret($actor, $device);

        return back()
            ->with('success', "Secret perangkat {$device->device_code} berhasil dirotasi.")
            ->with('enrolled_device_secret', $res['plain_secret'])
            ->with('enrolled_device_code', $device->device_code);
    }

    public function revokeDevice(Request $request, AttendanceDevice $device): RedirectResponse
    {
        $actor = $request->user();
        abort_unless((int) $actor->tenant_id === (int) $device->tenant_id, 403);
        abort_unless($actor->roleSlug() === 'owner' || $actor->hasAnyPermission(['settings.manage', 'attendance.manage']), 403);

        SmartAttendanceService::revokeDevice($actor, $device);

        return back()->with('success', "Perangkat {$device->device_code} telah dicabut.");
    }

    /**
     * Dedicated Kiosk Mode UI (Does NOT require HR/Owner session; authenticates via device_code + device_secret).
     */
    public function kioskView(): View
    {
        return view('portals.kiosk.scanner');
    }

    /**
     * Restricted Device-Authorized Kiosk Scan Endpoint (Throttled, Tenant-Bound, Zero General API Access).
     */
    public function kioskScan(Request $request): JsonResponse
    {
        $deviceCode = (string) ($request->header('X-Aero-Device-Code') ?: $request->input('device_code', ''));
        $deviceSecret = (string) ($request->header('X-Aero-Device-Secret') ?: $request->input('device_secret', ''));

        $device = SmartAttendanceService::authenticateDevice($deviceCode, $deviceSecret);
        if (! $device) {
            return response()->json(['ok' => false, 'message' => 'Perangkat kiosk tidak terotorisasi atau telah dicabut.'], 401);
        }

        $validated = $request->validate([
            'qr_token' => ['required', 'string', 'max:200'],
            'method' => ['nullable', Rule::in(['two_step_qr_selfie_gps', 'two_step_qr_selfie', 'qr_card_only', 'qr_kiosk_selfie'])],
            'action' => ['nullable', Rule::in(['check_in', 'check_out'])],
        ]);

        try {
            $result = SmartAttendanceService::handleKioskScan(
                $device,
                $validated['qr_token'],
                $validated['method'] ?? 'two_step_qr_selfie_gps',
                $validated['action'] ?? null
            );

            return response()->json(array_merge(['ok' => true], $result), 200);
        } catch (RuntimeException $e) {
            $status = $e->getCode() === 503 ? 503 : 422;

            return response()->json(['ok' => false, 'message' => $e->getMessage(), 'retryable' => $status === 503], $status);
        }
    }

    /**
     * Device-Authorized Kiosk Selfie Completion Endpoint (Method 4: qr_kiosk_selfie — Checkpoint 7H-H2.04).
     */
    public function kioskSelfieComplete(Request $request): JsonResponse
    {
        $deviceCode = (string) ($request->header('X-Aero-Device-Code') ?: $request->input('device_code', ''));
        $deviceSecret = (string) ($request->header('X-Aero-Device-Secret') ?: $request->input('device_secret', ''));

        $device = SmartAttendanceService::authenticateDevice($deviceCode, $deviceSecret);
        if (! $device) {
            return response()->json(['ok' => false, 'message' => 'Perangkat kiosk tidak terotorisasi atau telah dicabut.'], 401);
        }

        $validated = $request->validate([
            'verification_id' => ['required', 'integer'],
            'kiosk_challenge_token' => ['required', 'string', 'max:200'],
            'selfie' => ['required', 'file', 'max:2048'],
        ]);

        $verification = PendingAttendanceVerification::withoutTenantScope()
            ->with(['employee.tenant', 'card'])
            ->find($validated['verification_id']);

        if (! $verification) {
            return response()->json(['ok' => false, 'message' => 'Transaksi selfie kiosk tidak ditemukan.'], 404);
        }

        try {
            $binary = (string) file_get_contents($request->file('selfie')->getRealPath());
            $log = SmartAttendanceService::completeKioskSelfie($device, $verification, $validated['kiosk_challenge_token'], $binary);

            return response()->json([
                'ok' => true,
                'attendance_log_id' => $log->id,
                'message' => 'Absensi QR + Selfie Kiosk berhasil dicatat.',
            ], 200);
        } catch (RuntimeException $e) {
            $status = $e->getCode() === 503 ? 503 : 422;

            return response()->json(['ok' => false, 'message' => $e->getMessage(), 'retryable' => $status === 503], $status);
        }
    }

    /**
     * Lightweight employee pending verification poll (bounded query, low overhead for shared hosting).
     */
    public function myPendingJson(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! Schema::hasTable('pending_attendance_verifications')) {
            return response()->json(['pending' => null]);
        }

        $pending = PendingAttendanceVerification::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->id)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first(['id', 'action', 'method', 'scanned_at', 'expires_at']);

        return response()->json(['pending' => $pending]);
    }

    public function showPendingVerification(Request $request, PendingAttendanceVerification $verification): View
    {
        $user = $request->user();
        abort_unless((int) $verification->user_id === (int) $user->id && (int) $verification->tenant_id === (int) $user->tenant_id, 403);

        return view('portals.ess.attendance-verify', [
            'user' => $user,
            'verification' => $verification->load('device'),
        ]);
    }

    public function completePendingVerification(Request $request, PendingAttendanceVerification $verification): RedirectResponse
    {
        $user = $request->user();
        abort_unless((int) $verification->user_id === (int) $user->id && (int) $verification->tenant_id === (int) $user->tenant_id, 403);

        $requiresGps = $verification->method === 'two_step_qr_selfie_gps';
        $validated = $request->validate([
            'selfie' => ['required', 'file', 'max:2048'],
            'lat' => [$requiresGps ? 'required' : 'nullable', 'numeric', 'between:-90,90'],
            'lng' => [$requiresGps ? 'required' : 'nullable', 'numeric', 'between:-180,180'],
            'gps_accuracy_m' => [$requiresGps ? 'required' : 'nullable', 'integer', 'min:1', 'max:5000'],
        ]);

        try {
            $binary = (string) file_get_contents($request->file('selfie')->getRealPath());
            SmartAttendanceService::completePendingVerification(
                $user,
                $verification,
                $binary,
                isset($validated['lat']) ? (float) $validated['lat'] : null,
                isset($validated['lng']) ? (float) $validated['lng'] : null,
                isset($validated['gps_accuracy_m']) ? (int) $validated['gps_accuracy_m'] : null
            );

            return redirect()->route('ess.dashboard')->with('success', 'Verifikasi absensi two-step (selfie & GPS) berhasil diselesaikan!');
        } catch (RuntimeException $e) {
            return back()->withErrors(['verification' => $e->getMessage()]);
        }
    }
}
