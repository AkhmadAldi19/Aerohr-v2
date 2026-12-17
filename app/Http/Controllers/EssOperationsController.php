<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceLog;
use App\Models\ClaimRequest;
use App\Models\LeaveRequest;
use App\Models\OffboardingCase;
use App\Models\OfficeLocation;
use App\Models\OvertimeRequest;
use App\Services\ActivityNotificationService;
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
        $user = $request->user()->load('workShift');
        $today = now()->toDateString();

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

            $matchedLocation = null;
            $distanceMeters = null;
            $locations = OfficeLocation::query()->where('tenant_id', $user->tenant_id)->where('is_active', true)->get();

            if ($locations->isNotEmpty() && isset($validated['lat'], $validated['lng'])) {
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

            $selfiePath = $request->hasFile('selfie')
                ? $request->file('selfie')->store("attendance-selfies/{$user->tenant_id}", 'local')
                : null;

            $status = 'Hadir';
            if ($user->workShift) {
                $shiftStart = Carbon::parse($today.' '.$user->workShift->start_time)
                    ->addMinutes($user->workShift->late_tolerance_minutes);
                if (now()->gt($shiftStart)) {
                    $status = 'Terlambat';
                }
            }

            AttendanceLog::query()->create([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'work_shift_id' => $user->work_shift_id,
                'office_location_id' => $matchedLocation?->id,
                'attendance_date' => $today,
                'clock_in_at' => now(),
                'mood' => $validated['mood'] ?? 'semangat',
                'status' => $status,
                'lat' => $validated['lat'] ?? null,
                'lng' => $validated['lng'] ?? null,
                'selfie_path' => $selfiePath,
                'distance_meters' => $distanceMeters,
            ]);

            $locNote = $matchedLocation ? " di {$matchedLocation->name} ({$distanceMeters}m)" : '';

            return back()->with('success', 'Absen Masuk berhasil dicatat pukul '.now()->format('H:i')."{$locNote} ({$status}).");
        }

        if (! $log->clock_out_at) {
            $log->update(['clock_out_at' => now()]);

            return back()->with('success', 'Absen Pulang berhasil dicatat pukul '.now()->format('H:i').'. Terima kasih atas kerja keras hari ini!');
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
        $user = $request->user();
        $validated = $request->validate([
            'correction_date' => ['required', 'date'],
            'requested_clock_in' => ['required', 'date_format:H:i'],
            'requested_clock_out' => ['nullable', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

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
        $user = $request->user();
        $validated = $request->validate([
            'type' => ['required', Rule::in(['Cuti Tahunan', 'Sakit', 'Izin Khusus'])],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:500'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        $attachmentPath = $request->hasFile('attachment')
            ? $request->file('attachment')->store("leave-attachments/{$user->tenant_id}", 'local')
            : null;

        $days = Carbon::parse($validated['start_date'])->diffInDays(Carbon::parse($validated['end_date'])) + 1;
        $initialStatus = $user->manager_id ? 'Menunggu Manager' : 'Menunggu HR';

        LeaveRequest::query()->create([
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
        ]);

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

        OvertimeRequest::query()->create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'manager_id' => $user->manager_id,
            'overtime_date' => $validated['overtime_date'],
            'start_time' => $validated['start_time'].':00',
            'end_time' => $validated['end_time'].':00',
            'hours' => $validated['hours'],
            'reason' => $validated['reason'],
            'status' => $initialStatus,
        ]);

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

        ClaimRequest::query()->create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'manager_id' => $user->manager_id,
            'category' => $validated['category'],
            'amount' => $validated['amount'],
            'claim_date' => $validated['claim_date'],
            'description' => $validated['description'],
            'receipt_path' => $receiptPath,
            'status' => $initialStatus,
        ]);

        if ($user->manager) {
            ActivityNotificationService::notify($user->manager, 'Pengajuan Klaim Baru', "{$user->name} mengajukan klaim {$validated['category']} Rp ".number_format($validated['amount'], 0, ',', '.').'.', 'approval', route('app.approvals.index', ['tab' => 'claims']));
        }

        return back()->with('success', 'Pengajuan klaim Rp '.number_format($validated['amount'], 0, ',', '.')." terkirim — Status: {$initialStatus}.");
    }

    public function viewEvidence(Request $request, string $type, int $id): BinaryFileResponse
    {
        $user = $request->user();
        $path = null;

        if ($type === 'leave') {
            $item = LeaveRequest::query()->findOrFail($id);
            abort_unless($item->user_id === $user->id || $item->tenant_id === $user->tenant_id, 403);
            $path = $item->attachment_path;
        } elseif ($type === 'claim') {
            $item = ClaimRequest::query()->findOrFail($id);
            abort_unless($item->user_id === $user->id || $item->tenant_id === $user->tenant_id, 403);
            $path = $item->receipt_path;
        } elseif ($type === 'selfie') {
            $item = AttendanceLog::query()->findOrFail($id);
            abort_unless($item->user_id === $user->id || $item->tenant_id === $user->tenant_id, 403);
            $path = $item->selfie_path;
        }

        abort_if(! $path || ! Storage::disk('local')->exists($path), 404, 'Lampiran tidak ditemukan.');

        return response()->file(Storage::disk('local')->path($path));
    }
}
