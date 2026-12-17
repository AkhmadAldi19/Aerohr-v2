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
        $tenant = $request->user()->tenant;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'late_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:120'],
        ]);

        WorkShift::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'late_tolerance_minutes' => $validated['late_tolerance_minutes'],
            'is_active' => true,
        ]);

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
