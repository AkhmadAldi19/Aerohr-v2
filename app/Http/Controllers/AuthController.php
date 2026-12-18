<?php

namespace App\Http\Controllers;

use App\Models\CompanyRole;
use App\Models\Department;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PermissionRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'Email atau kata sandi tidak sesuai.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();
        $user = $request->user();

        if (! $user->is_active) {
            Auth::logout();

            return back()->withErrors(['email' => 'Akun Anda sedang dinonaktifkan. Hubungi HR / Owner perusahaan.']);
        }

        if ($user->account_type === 'company' && ! $user->tenant?->is_active) {
            Auth::logout();

            return back()->withErrors(['email' => 'Perusahaan Anda sedang dinonaktifkan (Suspended). Hubungi Superadmin Platform.']);
        }

        return redirect()->intended($user->homeUrl());
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function registerCompany(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'industry_type' => ['required', Rule::in(['office', 'factory', 'retail'])],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $baseSlug = Str::slug($validated['company_name']);
        $slug = $baseSlug ?: 'perusahaan';
        $i = 1;
        while (Tenant::query()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.(++$i);
        }

        $defaultPlanId = null;
        $defaultPlanSlug = 'basic';
        $defaultQuota = 50;
        if (\Illuminate\Support\Facades\Schema::hasTable('subscription_plans')) {
            \App\Models\SubscriptionPlan::ensureDefaultTemplates();
            $basicPlan = \App\Models\SubscriptionPlan::query()->where('code', 'basic')->where('is_active', true)->first();
            if ($basicPlan) {
                $defaultPlanId = $basicPlan->id;
                $defaultPlanSlug = $basicPlan->code;
                $defaultQuota = (int) $basicPlan->default_employee_quota;
            }
        }

        $tenant = Tenant::query()->create([
            'name' => $validated['company_name'],
            'slug' => $slug,
            'email' => $validated['email'],
            'industry_type' => $validated['industry_type'],
            'plan_slug' => $defaultPlanSlug,
            'subscription_plan_id' => $defaultPlanId,
            'max_employees' => $defaultQuota,
            'is_active' => true,
        ]);

        $ownerRole = null;
        foreach (PermissionRegistry::defaultRoles() as $def) {
            $role = CompanyRole::query()->create([
                'tenant_id' => $tenant->id,
                'slug' => $def['slug'],
                'name' => $def['name'],
                'description' => $def['description'],
                'badge_color' => $def['badge_color'],
                'portal_access' => $def['portal_access'],
                'default_scope' => $def['default_scope'] ?? 'self',
                'workspace_type' => $def['workspace_type'] ?? 'office',
                'permissions' => $def['permissions'],
                'is_system' => true,
            ]);
            if ($def['slug'] === 'owner') {
                $ownerRole = $role;
            }
        }

        $defaultDept = Department::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $validated['industry_type'] === 'factory' ? 'Operasional Produksi' : 'Manajemen & HR',
            'workspace_mode' => $validated['industry_type'] === 'factory' ? 'field' : 'full',
            'kpi_score' => 95.0,
        ]);

        $user = User::query()->create([
            'tenant_id' => $tenant->id,
            'company_role_id' => $ownerRole->id,
            'department_id' => $defaultDept->id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'account_type' => 'company',
            'access_scope' => 'tenant',
            'employee_code' => 'EMP-001',
            'position_title' => 'Owner / Direktur',
            'is_active' => true,
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('app.dashboard')->with('success', "Selamat datang di AEROHR v2! Perusahaan {$tenant->name} berhasil dibuat.");
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
