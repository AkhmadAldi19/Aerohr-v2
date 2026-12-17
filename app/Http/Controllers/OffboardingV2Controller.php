<?php

namespace App\Http\Controllers;

use App\Models\CareerLog;
use App\Models\OffboardingCase;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OffboardingV2Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $cases = OffboardingCase::query()
            ->with(['user.department', 'initiator', 'manager'])
            ->where('tenant_id', $tenant->id)
            ->latest()
            ->get();

        $activeEmployees = User::query()
            ->with('department')
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->orderBy('name')
            ->get();

        return view('portals.app.offboarding.index', [
            'user' => $user,
            'tenant' => $tenant,
            'cases' => $cases,
            'activeEmployees' => $activeEmployees,
        ]);
    }

    public function initiate(Request $request): RedirectResponse
    {
        $actor = $request->user();
        $tenant = $actor->tenant;

        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'exit_type' => ['required', Rule::in(['Resign', 'Habis Kontrak', 'PHK'])],
            'last_working_day' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        abort_if((int) $validated['user_id'] === $actor->id, 422, 'Anda tidak dapat memproses offboarding akun sendiri.');

        $target = User::query()->findOrFail($validated['user_id']);

        OffboardingCase::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $target->id,
            'initiated_by' => $actor->id,
            'manager_id' => $target->manager_id,
            'exit_type' => $validated['exit_type'],
            'last_working_day' => $validated['last_working_day'],
            'reason' => $validated['reason'],
            'status' => 'Proses HR',
            'checklist' => OffboardingCase::defaultChecklist(),
        ]);

        $target->update([
            'employment_status' => 'Masa Notice',
            'exit_date' => $validated['last_working_day'],
        ]);

        return redirect()->route('app.offboarding.index')
            ->with('success', "Proses offboarding ({$validated['exit_type']}) untuk {$target->name} dimulai.");
    }

    public function submitResign(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'last_working_day' => ['required', 'date', 'after_or_equal:today'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $initialStatus = $user->manager_id ? 'Menunggu Manager' : 'Proses HR';

        OffboardingCase::query()->create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'initiated_by' => $user->id,
            'manager_id' => $user->manager_id,
            'exit_type' => 'Resign',
            'last_working_day' => $validated['last_working_day'],
            'reason' => $validated['reason'],
            'status' => $initialStatus,
            'checklist' => OffboardingCase::defaultChecklist(),
        ]);

        if ($initialStatus === 'Proses HR') {
            $user->update([
                'employment_status' => 'Masa Notice',
                'exit_date' => $validated['last_working_day'],
            ]);
        }

        return back()->with('success', "Pengajuan pengunduran diri Anda terkirim — Status: {$initialStatus}.");
    }

    public function reviewL1(Request $request, OffboardingCase $offboardingCase): RedirectResponse
    {
        $user = $request->user();
        abort_if($offboardingCase->tenant_id !== $user->tenant_id, 403);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
        ]);

        if ($validated['decision'] === 'reject') {
            $offboardingCase->update(['status' => 'Dibatalkan']);

            return back()->with('success', "Pengajuan resign {$offboardingCase->user->name} dibatalkan / ditahan oleh Manager.");
        }

        $offboardingCase->update(['status' => 'Proses HR']);
        $offboardingCase->user?->update([
            'employment_status' => 'Masa Notice',
            'exit_date' => $offboardingCase->last_working_day,
        ]);

        return back()->with('success', "Pengajuan resign {$offboardingCase->user->name} disetujui Level 1 dan diteruskan ke HR Manager.");
    }

    public function toggleChecklist(Request $request, OffboardingCase $offboardingCase): RedirectResponse
    {
        abort_if($offboardingCase->tenant_id !== $request->user()->tenant_id, 403);
        $idx = (int) $request->input('index', -1);
        $items = collect($offboardingCase->checklist ?? OffboardingCase::defaultChecklist())->values()->all();

        if (isset($items[$idx])) {
            $items[$idx]['done'] = ! (bool) ($items[$idx]['done'] ?? false);
            $offboardingCase->update(['checklist' => $items]);
        }

        return back();
    }

    public function finalize(Request $request, OffboardingCase $offboardingCase): RedirectResponse
    {
        $actor = $request->user();
        abort_if($offboardingCase->tenant_id !== $actor->tenant_id, 403);

        $offboardingCase->update([
            'status' => 'Selesai',
            'hr_note' => $request->input('hr_note'),
            'completed_at' => now(),
        ]);

        $target = $offboardingCase->user;
        if ($target) {
            $target->update([
                'is_active' => false,
                'employment_status' => $offboardingCase->exit_type,
                'exit_date' => $offboardingCase->last_working_day,
            ]);

            CareerLog::query()->create([
                'tenant_id' => $offboardingCase->tenant_id,
                'user_id' => $target->id,
                'recorded_by' => $actor->id,
                'category' => 'Catatan HR',
                'title' => "Offboarding Selesai — {$offboardingCase->exit_type}",
                'effective_date' => $offboardingCase->last_working_day,
                'notes' => $offboardingCase->reason,
            ]);
        }

        return back()->with('success', "Offboarding {$target?->name} selesai! Akun login dinonaktifkan, arsip tersimpan, dan otomatis keluar dari payroll berikutnya.");
    }

    public function paklaring(Request $request, OffboardingCase $offboardingCase): View
    {
        abort_if($offboardingCase->tenant_id !== $request->user()->tenant_id, 403);
        $offboardingCase->load(['user.department', 'user.tenant']);

        return view('portals.app.offboarding.paklaring', [
            'case' => $offboardingCase,
            'tenant' => $offboardingCase->user->tenant,
        ]);
    }
}
