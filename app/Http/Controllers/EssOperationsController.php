<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceLog;
use App\Models\ClaimRequest;
use App\Models\LeaveRequest;
use App\Models\OffboardingCase;
use App\Models\OfficeLocation;
use App\Models\OvertimeRequest;
use App\Models\User;
use App\Services\ActivityNotificationService;
use App\Services\ApprovalWorkflowService;
use App\Services\WorkScheduleService;
use App\Support\AccessScope;
use App\Support\TenantFormatting;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EssOperationsController extends Controller
{
    public function clock(Request $request): RedirectResponse
    {
        $user = $request->user()->load(['tenant', 'workShift', 'department']);
        $tenant = $user->tenant;
        $tz = TenantFormatting::timezone($tenant);
        $nowLocal = TenantFormatting::now($tenant);
        $shift = WorkScheduleService::resolveForEmployee($user, $nowLocal->toDateString());
        $today = $shift
            ? WorkScheduleService::resolveAttendanceDate($shift, $nowLocal, $tz)
            : $nowLocal->toDateString();

        $log = AttendanceLog::query()
            ->where('user_id', $user->id)
            ->whereDate('attendance_date', $today)
            ->first();

        if (! $log) {
            $validated = $request->validate([
                'mood' => ['nullable', Rule::in(['semangat', 'fokus', 'santai', 'lelah'])],
                'lat' => ['nullable', 'numeric', 'between:-90,90'],
                'lng' => ['nullable', 'numeric', 'between:-180,180'],
                'selfie' => ['nullable', 'image', 'max:5120'],
            ]);

            // Server-side enforcement of tenant attendance_policy (Phase 2C.3)
            $policy = is_array($tenant?->attendance_policy) ? $tenant->attendance_policy : [];
            $allowedMethods = is_array($policy['allowed_methods'] ?? null) ? $policy['allowed_methods'] : ['manual', 'gps', 'selfie', 'machine'];
            $hasGps = isset($validated['lat'], $validated['lng']);
            $hasSelfie = $request->hasFile('selfie');

            if (! $hasGps && ! $hasSelfie && ! in_array('manual', $allowedMethods, true)) {
                return back()->withErrors(['attendance' => 'Absensi manual tidak diizinkan oleh kebijakan perusahaan. Gunakan metode yang diizinkan (GPS/Selfie).']);
            }
            if (! empty($policy['require_selfie']) && ! $hasSelfie) {
                return back()->withErrors(['selfie' => 'Foto selfie wajib dilampirkan sesuai kebijakan absensi perusahaan.']);
            }

            $matchedLocation = null;
            $distanceMeters = null;
            $locations = OfficeLocation::query()->where('tenant_id', $user->tenant_id)->where('is_active', true)->get();

            if (! empty($policy['require_geofence']) && $locations->isNotEmpty() && ! $hasGps) {
                return back()->withErrors(['gps' => 'Koordinat GPS wajib dikirim untuk verifikasi geofence sesuai kebijakan perusahaan.']);
            }

            if ($locations->isNotEmpty() && $hasGps) {
                $bestDist = PHP_INT_MAX;
                foreach ($locations as $loc) {
                    $dist = $loc->distanceTo((float) $validated['lat'], (float) $validated['lng']);
                    if ($dist < $bestDist) {
                        $bestDist = $dist;
                        $matchedLocation = $loc;
                    }
                }
                $distanceMeters = $bestDist;

                if ($matchedLocation && $bestDist > $matchedLocation->radius_meters) {
                    return back()->withErrors([
                        'gps' => "Lokasi Anda berada {$bestDist}m dari {$matchedLocation->name} (batas radius {$matchedLocation->radius_meters}m). Silakan mendekat ke area kerja.",
                    ]);
                }
            }

            $selfiePath = $hasSelfie
                ? $request->file('selfie')->store("attendance-selfies/{$user->tenant_id}", 'local')
                : null;

            $status = 'Hadir';
            if ($shift) {
                $eval = WorkScheduleService::evaluateAttendance($shift, $today, $nowLocal, null, $tz);
                if ($eval['is_late']) {
                    $status = 'Terlambat';
                }
            }

            AttendanceLog::query()->create([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'work_shift_id' => $shift?->id ?? $user->work_shift_id,
                'office_location_id' => $matchedLocation?->id,
                'attendance_date' => $today,
                'clock_in_at' => $nowLocal,
                'mood' => $validated['mood'] ?? 'semangat',
                'status' => $status,
                'lat' => $validated['lat'] ?? null,
                'lng' => $validated['lng'] ?? null,
                'selfie_path' => $selfiePath,
                'distance_meters' => $distanceMeters,
            ]);

            $locNote = $matchedLocation ? " di {$matchedLocation->name} ({$distanceMeters}m)" : '';

            return back()->with('success', 'Absen Masuk berhasil dicatat pukul '.TenantFormatting::formatTime($nowLocal, $tenant)."{$locNote} ({$status}).");
        }

        if (! $log->clock_out_at) {
            $log->update(['clock_out_at' => $nowLocal]);

            return back()->with('success', 'Absen Pulang berhasil dicatat pukul '.TenantFormatting::formatTime($nowLocal, $tenant).'. Terima kasih atas kerja keras hari ini!');
        }

        return back()->with('success', 'Anda sudah menyelesaikan Absen Masuk & Pulang hari ini.');
    }

    public function requests(Request $request): View
    {
        $user = $request->user()->load(['department', 'manager', 'workShift']);

        return view('portals.ess.requests', [
            'user' => $user,
            'leaves' => LeaveRequest::query()->where('user_id', $user->id)->latest()->get(),
            'overtimes' => OvertimeRequest::query()->where('user_id', $user->id)->latest()->get(),
            'claims' => ClaimRequest::query()->where('user_id', $user->id)->latest()->get(),
            'offboardings' => OffboardingCase::query()->where('user_id', $user->id)->latest()->get(),
            'corrections' => AttendanceCorrection::query()->where('user_id', $user->id)->latest()->get(),
        ]);
    }

    public function storeAttendanceCorrection(Request $request): RedirectResponse
    {
        $user = $request->user()->load('tenant');
        $policy = is_array($user->tenant?->attendance_policy) ? $user->tenant->attendance_policy : [];

        if (array_key_exists('allow_correction', $policy) && ! $policy['allow_correction']) {
            return back()->withErrors(['correction_date' => 'Pengajuan koreksi absensi dinonaktifkan oleh kebijakan perusahaan.']);
        }

        $validated = $request->validate([
            'correction_date' => ['required', 'date'],
            'requested_clock_in' => ['required', 'date_format:H:i'],
            'requested_clock_out' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        if (! empty($policy['correction_max_days'])) {
            $maxDays = (int) $policy['correction_max_days'];
            $daysAgo = Carbon::parse($validated['correction_date'])->startOfDay()->diffInDays(TenantFormatting::now($user->tenant)->startOfDay(), false);
            if ($daysAgo > $maxDays) {
                return back()->withErrors(['correction_date' => "Koreksi absensi hanya dapat diajukan maksimal {$maxDays} hari ke belakang."]);
            }
        }

        $existingLog = AttendanceLog::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->id)
            ->whereDate('attendance_date', $validated['correction_date'])
            ->first();

        $correction = AttendanceCorrection::query()->create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'attendance_log_id' => $existingLog?->id,
            'correction_date' => $validated['correction_date'],
            'requested_clock_in' => $validated['requested_clock_in'],
            'requested_clock_out' => $validated['requested_clock_out'] ?? null,
            'reason' => $validated['reason'],
            'status' => 'Menunggu HR',
        ]);

        ActivityNotificationService::notifyPermissionHolders(
            $user->tenant_id,
            'attendance.view_all',
            'Pengajuan Koreksi Absensi',
            "{$user->name} mengajukan koreksi absensi tanggal {$validated['correction_date']} ({$validated['requested_clock_in']}).",
            'attendance',
            route('app.attendance.index'),
            $user->id
        );

        ActivityNotificationService::audit(
            $user,
            'attendance.correction_requested',
            "{$user->name} ({$validated['correction_date']})",
            "Koreksi jam masuk {$validated['requested_clock_in']}: {$validated['reason']}",
            'AttendanceCorrection',
            $correction->id
        );

        return back()->with('success', "Pengajuan koreksi absensi tanggal {$validated['correction_date']} berhasil dikirim ke HR.");
    }

    public function storeLeave(Request $request): RedirectResponse
    {
        $user = $request->user()->load(['workShift', 'department']);
        $validated = $request->validate([
            'type' => ['required', Rule::in(['Cuti Tahunan', 'Sakit', 'Izin Khusus', 'Cuti Tanpa Gaji'])],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:500'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        // Check matching tenant LeavePolicy eligibility if configured (Phase 2C.4)
        $matchingPolicy = \App\Models\LeavePolicy::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true)
            ->where('name', $validated['type'])
            ->first();

        if ($matchingPolicy) {
            $elig = \App\Services\LeavePolicyService::checkEligibility($user, $matchingPolicy, $validated['start_date']);
            if (! $elig['eligible']) {
                return back()->withErrors(['type' => $elig['reason']]);
            }
        }

        $attachmentPath = $request->hasFile('attachment')
            ? $request->file('attachment')->store("leave-attachments/{$user->tenant_id}", 'local')
            : null;

        $workingDays = \App\Services\LeavePolicyService::calculateWorkingLeaveDays(
            $user->tenant_id,
            $validated['start_date'],
            $validated['end_date'],
            $user->workShift,
            $user->department?->office_location_id
        );
        $days = $workingDays > 0
            ? $workingDays
            : (Carbon::parse($validated['start_date'])->diffInDays(Carbon::parse($validated['end_date'])) + 1);

        $initialStatus = $user->manager_id ? 'Menunggu Manager' : 'Menunggu HR';
        $snapshot = ApprovalWorkflowService::captureSnapshot($user->tenant_id, 'leave', $user);

        $leavePayload = [
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'manager_id' => $user->manager_id,
            'type' => $validated['type'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'days_count' => $days,
            'reason' => $validated['reason'],
            'attachment_path' => $attachmentPath,
            'status' => $initialStatus,
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('leave_requests', 'workflow_snapshot')) {
            $leavePayload['workflow_version'] = $snapshot['workflow_version'];
            $leavePayload['workflow_snapshot'] = $snapshot;
            $leavePayload['is_paid'] = $validated['type'] !== 'Cuti Tanpa Gaji' && ($matchingPolicy ? (bool) $matchingPolicy->is_paid : true);
            $leavePayload['balance_deducted'] = false;
        }

        LeaveRequest::query()->create($leavePayload);

        if ($user->manager) {
            ActivityNotificationService::notify($user->manager, "Pengajuan {$validated['type']} Baru", "{$user->name} mengajukan {$validated['type']} ({$days} hari).", 'approval', route('app.approvals.index', ['tab' => 'leaves']));
        }

        return back()->with('success', "Pengajuan {$validated['type']} ({$days} hari) terkirim — Status: {$initialStatus}.");
    }

    public function storeOvertime(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'overtime_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'hours' => ['required', 'numeric', 'min:0.5', 'max:12'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $initialStatus = $user->manager_id ? 'Menunggu Manager' : 'Menunggu HR';
        $snapshot = ApprovalWorkflowService::captureSnapshot($user->tenant_id, 'overtime', $user);

        $otPayload = [
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'manager_id' => $user->manager_id,
            'overtime_date' => $validated['overtime_date'],
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'hours' => $validated['hours'],
            'reason' => $validated['reason'],
            'status' => $initialStatus,
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('overtime_requests', 'workflow_snapshot')) {
            $otPayload['workflow_version'] = $snapshot['workflow_version'];
            $otPayload['workflow_snapshot'] = $snapshot;
        }

        OvertimeRequest::query()->create($otPayload);

        return back()->with('success', "Pengajuan lembur {$validated['hours']} jam terkirim — Status: {$initialStatus}.");
    }

    public function storeClaim(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'category' => ['required', Rule::in(['Transportasi', 'Makan Dinas', 'Kesehatan', 'Operasional'])],
            'amount' => ['required', 'integer', 'min:1000'],
            'claim_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:500'],
            'receipt' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        $receiptPath = $request->hasFile('receipt')
            ? $request->file('receipt')->store("claim-receipts/{$user->tenant_id}", 'local')
            : null;

        $initialStatus = $user->manager_id ? 'Menunggu Manager' : 'Menunggu Finance';
        $snapshot = ApprovalWorkflowService::captureSnapshot($user->tenant_id, 'claim', $user, (int) $validated['amount']);

        $claimPayload = [
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'manager_id' => $user->manager_id,
            'category' => $validated['category'],
            'amount' => $validated['amount'],
            'claim_date' => $validated['claim_date'],
            'description' => $validated['description'],
            'receipt_path' => $receiptPath,
            'status' => $initialStatus,
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('claim_requests', 'workflow_snapshot')) {
            $claimPayload['workflow_version'] = $snapshot['workflow_version'];
            $claimPayload['workflow_snapshot'] = $snapshot;
        }

        ClaimRequest::query()->create($claimPayload);

        if ($user->manager) {
            ActivityNotificationService::notify($user->manager, 'Pengajuan Klaim Baru', "{$user->name} mengajukan klaim {$validated['category']} Rp ".number_format($validated['amount'], 0, ',', '.').'.', 'approval', route('app.approvals.index', ['tab' => 'claims']));
        }

        return back()->with('success', 'Pengajuan klaim Rp '.number_format($validated['amount'], 0, ',', '.')." terkirim — Status: {$initialStatus}.");
    }

    public function viewEvidence(Request $request, string $type, int $id): BinaryFileResponse
    {
        // 1. Authentication
        $user = $request->user();
        abort_if(! $user, 401);

        // 2. Valid evidence type
        abort_unless(in_array($type, ['leave', 'claim', 'selfie'], true), 404, 'Lampiran tidak ditemukan.');

        // 3. Active company account & active tenant (local protection for evidence endpoint)
        abort_if(
            $user->account_type !== 'company'
                || ! $user->tenant_id
                || ! $user->is_active
                || ! $user->tenant?->is_active,
            403,
            'Akses lampiran ditolak.'
        );

        // 4. Valid resource
        [$item, $path] = match ($type) {
            'leave' => (static function () use ($id): array {
                $record = LeaveRequest::query()->with('user')->findOrFail($id);

                return [$record, $record->attachment_path];
            })(),
            'claim' => (static function () use ($id): array {
                $record = ClaimRequest::query()->with('user')->findOrFail($id);

                return [$record, $record->receipt_path];
            })(),
            'selfie' => (static function () use ($id): array {
                $record = AttendanceLog::query()->with('user')->findOrFail($id);

                return [$record, $record->selfie_path];
            })(),
        };

        // 5. Strict tenant association before ownership or permission check
        abort_if((int) $item->tenant_id !== (int) $user->tenant_id, 403, 'Akses lampiran ditolak.');

        // 6 & 7. Resource ownership OR legitimate permission + organizational scope (BEFORE file check)
        abort_unless(
            $this->canAccessEvidence($user, $type, $item),
            403,
            'Anda tidak memiliki izin untuk mengakses lampiran ini.'
        );

        // 8. File path safety & existence check
        $normalizedPath = is_string($path) ? trim($path) : '';
        $isUnsafePath = $normalizedPath === ''
            || str_contains($normalizedPath, '..')
            || str_contains($normalizedPath, "\0")
            || str_starts_with($normalizedPath, '/')
            || str_starts_with($normalizedPath, '\\');

        abort_if($isUnsafePath || ! Storage::disk('local')->exists($normalizedPath), 404, 'Lampiran tidak ditemukan.');

        return response()->file(Storage::disk('local')->path($normalizedPath), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function canAccessEvidence(User $actor, string $type, LeaveRequest|ClaimRequest|AttendanceLog $item): bool
    {
        if ((int) $item->user_id === (int) $actor->id) {
            return true;
        }

        $owner = $item->user;
        if (! $owner || (int) $owner->tenant_id !== (int) $actor->tenant_id) {
            return false;
        }

        $isDirectManager = (int) $owner->manager_id === (int) $actor->id
            || (property_exists($item, 'manager_id') || isset($item->manager_id)) && (int) $item->manager_id === (int) $actor->id;

        return match ($type) {
            'leave' => ($actor->hasPermission('leave.approve_l1') && $isDirectManager)
                || ($actor->hasAnyPermission(['leave.review_hr', 'leave.approve_final']) && AccessScope::canAccessUser($actor, $owner)),
            'claim' => ($actor->hasPermission('claim.approve_l1') && $isDirectManager)
                || ($actor->hasPermission('claim.approve_final') && AccessScope::canAccessUser($actor, $owner)),
            'selfie' => ($actor->hasPermission('attendance.view_team') && $isDirectManager)
                || ($actor->hasPermission('attendance.view_all')
                    && $actor->hasAnyPermission(['employees.manage', 'employees.create_edit', 'schedule.manage'])
                    && AccessScope::canAccessUser($actor, $owner)),
            default => false,
        };
    }
}
