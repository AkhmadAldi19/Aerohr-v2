<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\PerformanceReview;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PerformanceV2Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load(['tenant', 'department', 'companyRole']);
        $tenant = $user->tenant;
        $canSeeAll = $user->hasAnyPermission(['employees.manage', 'workspace.view_all']);

        $employeesQuery = User::query()
            ->with('department')
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->orderBy('name');

        if (! $canSeeAll && $user->department_id) {
            $employeesQuery->where('department_id', $user->department_id);
        }
        $employees = $employeesQuery->get();

        $reviewsQuery = PerformanceReview::query()
            ->with(['employee.department', 'reviewer'])
            ->where('tenant_id', $tenant->id)
            ->latest();

        if (! $canSeeAll && $user->department_id) {
            $reviewsQuery->whereIn('user_id', $employees->pluck('id'));
        }
        $reviews = $reviewsQuery->get();

        return view('portals.app.performance.index', [
            'user' => $user,
            'employees' => $employees,
            'reviews' => $reviews,
            'avgScore' => $reviews->count() ? round($reviews->avg('score'), 1) : 0,
            'canSeeAll' => $canSeeAll,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;
        $canSeeAll = $user->hasAnyPermission(['employees.manage', 'workspace.view_all']);

        $validated = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'period_label' => ['required', 'string', 'max:80'],
            'score' => ['required', 'integer', 'min:0', 'max:100'],
            'goals_achieved' => ['nullable', 'string', 'max:1500'],
            'feedback' => ['nullable', 'string', 'max:1500'],
        ]);

        $target = User::query()->findOrFail($validated['user_id']);
        if (! $canSeeAll && $user->department_id && $target->department_id !== $user->department_id) {
            abort(403, 'Anda hanya dapat menilai karyawan di divisi Anda.');
        }

        $score = (int) $validated['score'];
        $rating = match (true) {
            $score >= 90 => 'Sangat Baik',
            $score >= 75 => 'Baik',
            $score >= 60 => 'Cukup',
            default => 'Perlu Bimbingan',
        };

        PerformanceReview::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $target->id,
            'reviewer_id' => $user->id,
            'period_label' => $validated['period_label'],
            'score' => $score,
            'rating' => $rating,
            'goals_achieved' => $validated['goals_achieved'] ?? null,
            'feedback' => $validated['feedback'] ?? null,
            'status' => 'Final',
        ]);

        if ($target->department) {
            $deptAvg = PerformanceReview::query()
                ->where('tenant_id', $tenant->id)
                ->whereHas('employee', fn ($q) => $q->where('department_id', $target->department_id))
                ->avg('score');
            if ($deptAvg !== null) {
                $target->department->update(['kpi_score' => round((float) $deptAvg, 1)]);
            }
        }

        AppNotification::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $target->id,
            'category' => 'performance',
            'title' => "Evaluasi Kinerja {$validated['period_label']} Dirilis",
            'message' => "Skor KPI Anda: {$score}/100 ({$rating}) oleh {$user->name}.",
            'action_url' => route('ess.performance.index'),
        ]);

        return back()->with('success', "Evaluasi kinerja {$target->name} ({$score}/100 • {$rating}) berhasil disimpan.");
    }

    public function essIndex(Request $request): View
    {
        $user = $request->user()->load(['department', 'manager']);
        $reviews = PerformanceReview::query()
            ->with('reviewer')
            ->where('user_id', $user->id)
            ->where('status', 'Final')
            ->latest()
            ->get();

        return view('portals.ess.performance.index', [
            'user' => $user,
            'reviews' => $reviews,
            'avgScore' => $reviews->count() ? round($reviews->avg('score'), 1) : 0,
        ]);
    }
}
