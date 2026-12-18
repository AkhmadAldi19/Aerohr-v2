<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceLog;
use App\Models\User;
use App\Models\WorkShift;
use App\Services\ActivityNotificationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShiftAttendanceController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $tenant = $user->tenant;
        $date = $request->query('date', now()->toDateString());

        $shifts = WorkShift::query()
            ->withCount('users')
            ->where('tenant_id', $tenant->id)
            ->orderBy('start_time')
            ->get();

        $employeesQuery = User::query()
            ->with(['department', 'workShift'])
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->orderBy('name');

        if (! $user->hasPermission('attendance.view_all')) {
            $employeesQuery->where('department_id', $user->department_id);
        }

        $employees = $employeesQuery->get();
        $logsByUser = AttendanceLog::query()
            ->where('tenant_id', $tenant->id)
            ->whereDate('attendance_date', $date)
            ->get()
            ->keyBy('user_id');

        $correctionsQuery = AttendanceCorrection::query()
            ->with(['user.department', 'reviewer'])
            ->where('tenant_id', $tenant->id)
            ->latest();

        if (! $user->hasPermission('attendance.view_all')) {
            $correctionsQuery->whereIn('user_id', $employees->pluck('id'));
        }

        return view('portals.app.attendance.index', [
            'user' => $user,
            'tenant' => $tenant,
            'date' => $date,
            'shifts' => $shifts,
            'employees' => $employees,
            'logsByUser' => $logsByUser,
            'corrections' => $correctionsQuery->take(20)->get(),
        ]);
    }

    public function storeShift(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $tenant = $actor->tenant;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'schedule_type' => ['nullable', Rule::in(['office', 'flexible', 'factory'])],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'is_overnight' => ['nullable', 'boolean'],
            'break_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'early_leave_tolerance_minutes' => ['nullable', 'integer', 'min:0', 'max:120'],
            'working_days' => ['nullable', 'array'],
            'working_days.*' => ['integer', 'min:1', 'max:7'],
            'overtime_eligible' => ['nullable', 'boolean'],
            'effective_date' => ['nullable', 'date'],
            'office_location_id' => ['nullable', 'integer'],
        ]);

        if (! empty($validated['office_location_id'])) {
            $locOk = \App\Models\OfficeLocation::query()
                ->where('tenant_id', $tenant->id)
                ->where('id', $validated['office_location_id'])
                ->exists();
            if (! $locOk) {
                return back()->withErrors(['office_location_id' => 'Lokasi shift tidak valid untuk tenant ini.']);
            }
        }

        $isOvernight = $request->has('is_overnight')
            ? $request->boolean('is_overnight')
            : ($validated['end_time'] <= $validated['start_time']);

        // Granular `advanced_shifts` entitlement gate (Phase 2C.7): factory & overnight shifts require Enterprise/legacy entitlement
        $isAdvancedShift = ($validated['schedule_type'] ?? 'office') === 'factory' || $isOvernight;
        if ($isAdvancedShift && ! \App\Services\EntitlementService::isModuleEnabled($tenant, 'advanced_shifts')) {
            abort(403, 'Konfigurasi Shift Pabrik / Overnight (Advanced Shifts) hanya tersedia pada paket Enterprise.');
        }

        $shift = WorkShift::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'schedule_type' => $validated['schedule_type'] ?? 'office',
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'is_overnight' => $isOvernight,
            'break_minutes' => (int) ($validated['break_minutes'] ?? 60),
            'late_tolerance_minutes' => $validated['late_tolerance_minutes'],
            'early_leave_tolerance_minutes' => (int) ($validated['early_leave_tolerance_minutes'] ?? 15),
            'working_days' => $validated['working_days'] ?? [1, 2, 3, 4, 5],
            'overtime_eligible' => $request->has('overtime_eligible') ? $request->boolean('overtime_eligible') : true,
            'effective_date' => $validated['effective_date'] ?? null,
            'office_location_id' => $validated['office_location_id'] ?? null,
            'is_active' => true,
        ]);

        ActivityNotificationService::audit(
            $actor,
            'shift.created',
            $shift->name,
            "Tipe: {$shift->schedule_type} | {$validated['start_time']}–{$validated['end_time']}".($isOvernight ? ' (Overnight)' : ''),
            'WorkShift',
            $shift->id
        );

        return back()->with('success', "Shift \"{$validated['name']}\" berhasil ditambahkan.");
    }

    public function reviewCorrection(Request $request, AttendanceCorrection $correction): RedirectResponse
    {
        $actor = $request->user();
        abort_if($correction->tenant_id !== $actor->tenant_id, 403);
        abort_unless($actor->hasAnyPermission(['attendance.view_all', 'schedule.manage']), 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['Disetujui', 'Ditolak'])],
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);

        $correction->update([
            'status' => $validated['status'],
            'reviewed_by' => $actor->id,
            'review_note' => $validated['review_note'] ?? null,
        ]);

        if ($validated['status'] === 'Disetujui') {
            $dateStr = $correction->correction_date->toDateString();
            $clockIn = $correction->requested_clock_in ? Carbon::parse($dateStr.' '.$correction->requested_clock_in) : null;
            $clockOut = $correction->requested_clock_out ? Carbon::parse($dateStr.' '.$correction->requested_clock_out) : null;

            $log = AttendanceLog::query()->updateOrCreate(
                [
                    'tenant_id' => $correction->tenant_id,
                    'user_id' => $correction->user_id,
                    'attendance_date' => $dateStr,
                ],
                [
                    'work_shift_id' => $correction->user?->work_shift_id,
                    'clock_in_at' => $clockIn,
                    'clock_out_at' => $clockOut,
                    'status' => 'Hadir',
                    'mood' => 'fokus',
                ]
            );

            $correction->update(['attendance_log_id' => $log->id]);
        }

        ActivityNotificationService::audit(
            $actor,
            'attendance.corrected',
            $correction->user?->name ?? 'Karyawan',
            "Koreksi absensi {$correction->correction_date->format('d M Y')} -> {$validated['status']}",
            'AttendanceCorrection',
            $correction->id
        );

        if ($correction->user) {
            ActivityNotificationService::notify(
                $correction->user,
                "Koreksi Absensi {$validated['status']}",
                "Pengajuan koreksi absensi tanggal {$correction->correction_date->format('d M Y')} telah {$validated['status']} oleh {$actor->name}.",
                'attendance',
                route('ess.requests')
            );
        }

        return back()->with('success', "Koreksi absensi {$correction->user?->name} berhasil ditandai {$validated['status']}.");
    }
}
