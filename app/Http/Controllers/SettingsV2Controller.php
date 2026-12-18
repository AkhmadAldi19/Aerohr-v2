<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\OfficeLocation;
use App\Models\User;
use App\Services\ActivityNotificationService;
use App\Services\EmployeeQuotaService;
use App\Services\EntitlementService;
use App\Support\ModuleRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SettingsV2Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $tenant = $user->tenant->load('subscriptionPlan');

        return view('portals.app.settings.index', [
            'user' => $user,
            'tenant' => $tenant,
            'locations' => OfficeLocation::query()->where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'departments' => Department::query()->with(['parent', 'manager', 'officeLocation'])->where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'managers' => User::query()->where('tenant_id', $tenant->id)->where('account_type', 'company')->where('is_active', true)->orderBy('name')->get(),
            'auditLogs' => AuditLog::query()->with('user')->where('tenant_id', $tenant->id)->latest()->take(40)->get(),
            'allModules' => ModuleRegistry::all(),
            'entitledModules' => EntitlementService::entitledModules($tenant),
            'effectiveModules' => EntitlementService::effectiveModules($tenant),
            'quotaSummary' => EmployeeQuotaService::evaluate($tenant),
        ]);
    }

    public function updateCompany(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:180'],
            'registration_number' => ['nullable', 'string', 'max:80'],
            'tax_id' => ['nullable', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:150'],
            'industry_type' => ['required', Rule::in(['office', 'factory', 'retail'])],
            'company_size' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url', 'max:180'],
            'description' => ['nullable', 'string', 'max:1000'],
            'timezone' => ['nullable', 'string', Rule::in(timezone_identifiers_list())],
            'default_locale' => ['nullable', Rule::in(['id', 'en'])],
            'currency' => ['nullable', Rule::in(['IDR', 'USD', 'SGD', 'MYR'])],
            'date_format' => ['nullable', Rule::in(['d/m/Y', 'Y-m-d', 'd M Y', 'm/d/Y'])],
            'time_format' => ['nullable', Rule::in(['H:i', 'h:i A'])],
            'display_name' => ['nullable', 'string', 'max:120'],
            'brand_primary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand_accent_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'document_header_note' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        // Granular `branding` entitlement gate (Phase 2C.7): reject branding writes if tenant lacks entitlement
        $wantsBranding = $request->hasFile('logo')
            || $request->filled('display_name')
            || ($request->filled('brand_primary_color') && $request->input('brand_primary_color') !== ($tenant->brand_primary_color ?? '#0066FF'))
            || ($request->filled('brand_accent_color') && $request->input('brand_accent_color') !== ($tenant->brand_accent_color ?? '#FFA000'))
            || $request->filled('document_header_note');

        if ($wantsBranding && ! EntitlementService::isModuleEnabled($tenant, 'branding')) {
            abort(403, 'Modul Company Branding tidak termasuk dalam paket langganan perusahaan Anda.');
        }

        $payload = collect($validated)->except('logo')->filter(fn ($v) => $v !== null)->all();

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $ext = strtolower($file->getClientOriginalExtension());
            $safeName = 'logo_'.Str::uuid()->toString().'.'.$ext;
            $path = $file->storeAs("tenant-branding/{$tenant->id}", $safeName, 'local');

            if ($tenant->logo_path && str_starts_with($tenant->logo_path, "tenant-branding/{$tenant->id}/")) {
                Storage::disk('local')->delete($tenant->logo_path);
            }
            $payload['logo_path'] = $path;
        }

        $tenant->update($payload);

        // Redact sensitive tax/registration identifiers from audit trail
        $safeFields = implode(', ', array_keys($payload));
        ActivityNotificationService::audit(
            $user,
            'company.updated',
            $tenant->name,
            "Profil & branding diperbarui (fields: {$safeFields})",
            'Tenant',
            $tenant->id
        );

        return back()->with('success', 'Profil & branding perusahaan berhasil diperbarui.');
    }

    public function serveLogo(Request $request): BinaryFileResponse
    {
        $tenant = $request->user()->tenant;
        abort_if(! $tenant || ! $tenant->logo_path, 404);

        $expectedPrefix = "tenant-branding/{$tenant->id}/";
        abort_unless(
            str_starts_with($tenant->logo_path, $expectedPrefix) && ! str_contains($tenant->logo_path, '..'),
            403
        );
        abort_unless(Storage::disk('local')->exists($tenant->logo_path), 404);

        return response()->file(Storage::disk('local')->path($tenant->logo_path), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function updateAttendancePolicy(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'allowed_methods' => ['required', 'array', 'min:1'],
            'allowed_methods.*' => ['required', Rule::in(['manual', 'gps', 'selfie', 'machine'])],
            'require_geofence' => ['nullable', 'boolean'],
            'require_selfie' => ['nullable', 'boolean'],
            'allow_correction' => ['nullable', 'boolean'],
            'correction_max_days' => ['required', 'integer', 'min:1', 'max:60'],
            'late_threshold_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'early_leave_threshold_minutes' => ['required', 'integer', 'min:0', 'max:180'],
            'missing_checkout_action' => ['required', Rule::in(['flag_review', 'auto_mark_incomplete', 'require_correction'])],
        ]);

        $policy = [
            'allowed_methods' => array_values(array_unique($validated['allowed_methods'])),
            'require_geofence' => $request->boolean('require_geofence'),
            'require_selfie' => $request->boolean('require_selfie'),
            'allow_correction' => $request->boolean('allow_correction', true),
            'correction_max_days' => (int) $validated['correction_max_days'],
            'late_threshold_minutes' => (int) $validated['late_threshold_minutes'],
            'early_leave_threshold_minutes' => (int) $validated['early_leave_threshold_minutes'],
            'missing_checkout_action' => $validated['missing_checkout_action'],
        ];

        $tenant->update(['attendance_policy' => $policy]);

        ActivityNotificationService::audit(
            $user,
            'attendance_policy.updated',
            $tenant->name,
            'Metode: '.implode(',', $policy['allowed_methods'])." | Geofence: ".($policy['require_geofence'] ? 'Ya' : 'Tidak'),
            'Tenant',
            $tenant->id
        );

        return back()->with('success', 'Kebijakan absensi perusahaan berhasil diperbarui.');
    }

    public function updateModules(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant->load('subscriptionPlan');

        $validated = $request->validate([
            'modules' => ['required', 'array'],
            'modules.*' => ['required', 'string', Rule::in(ModuleRegistry::keys())],
        ]);

        $requested = array_values(array_unique(array_merge(ModuleRegistry::coreKeys(), $validated['modules'])));
        $entitled = EntitlementService::entitledModules($tenant);

        $unauthorized = array_diff($requested, $entitled);
        if (! empty($unauthorized)) {
            return back()->withErrors([
                'modules' => 'Modul berikut tidak termasuk dalam paket langganan perusahaan Anda: '.implode(', ', $unauthorized),
            ]);
        }

        $depErrors = ModuleRegistry::validateDependencies($requested);
        if (! empty($depErrors)) {
            return back()->withErrors(['modules' => implode(' ', $depErrors)]);
        }

        $tenant->update(['enabled_modules' => $requested]);
        EntitlementService::clearCache($tenant->id);

        ActivityNotificationService::audit(
            $user,
            'modules.updated',
            $tenant->name,
            'Modul aktif: '.implode(', ', $requested),
            'Tenant',
            $tenant->id
        );

        return back()->with('success', 'Aktivasi modul perusahaan berhasil diperbarui.');
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit_type' => ['nullable', Rule::in(['department', 'division', 'business_unit', 'branch'])],
            'workspace_mode' => ['required', Rule::in(['office', 'field'])],
            'parent_id' => ['nullable', 'integer'],
            'manager_id' => ['nullable', 'integer'],
            'office_location_id' => ['nullable', 'integer'],
        ]);

        if (! empty($validated['parent_id'])) {
            $parentOk = Department::query()->where('tenant_id', $tenant->id)->where('id', $validated['parent_id'])->exists();
            if (! $parentOk) {
                return back()->withErrors(['parent_id' => 'Unit induk tidak valid untuk tenant ini.']);
            }
        }
        if (! empty($validated['manager_id'])) {
            $mgrOk = User::query()->where('tenant_id', $tenant->id)->where('id', $validated['manager_id'])->where('is_active', true)->exists();
            if (! $mgrOk) {
                return back()->withErrors(['manager_id' => 'Manager tidak valid untuk tenant ini.']);
            }
        }
        if (! empty($validated['office_location_id'])) {
            $locOk = OfficeLocation::query()->where('tenant_id', $tenant->id)->where('id', $validated['office_location_id'])->exists();
            if (! $locOk) {
                return back()->withErrors(['office_location_id' => 'Lokasi tidak valid untuk tenant ini.']);
            }
        }

        $dept = Department::query()->create([
            'tenant_id' => $tenant->id,
            'name' => $validated['name'],
            'unit_type' => $validated['unit_type'] ?? 'department',
            'workspace_mode' => $validated['workspace_mode'],
            'parent_id' => $validated['parent_id'] ?? null,
            'manager_id' => $validated['manager_id'] ?? null,
            'office_location_id' => $validated['office_location_id'] ?? null,
            'is_active' => true,
        ]);

        ActivityNotificationService::audit($user, 'department.created', $dept->name, "Tipe: {$dept->unit_type} | Mode: {$dept->workspace_mode}", 'Department', $dept->id);

        return back()->with('success', "Unit organisasi \"{$dept->name}\" berhasil ditambahkan.");
    }

    public function updateDepartment(Request $request, Department $department): RedirectResponse
    {
        $user = $request->user();
        abort_if($department->tenant_id !== $user->tenant_id, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit_type' => ['nullable', Rule::in(['department', 'division', 'business_unit', 'branch'])],
            'workspace_mode' => ['required', Rule::in(['office', 'field'])],
            'parent_id' => ['nullable', 'integer'],
            'manager_id' => ['nullable', 'integer'],
            'office_location_id' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['parent_id'])) {
            $parentId = (int) $validated['parent_id'];
            if ($parentId === $department->id || $this->wouldCreateCycle($department->id, $parentId, $user->tenant_id)) {
                return back()->withErrors(['parent_id' => 'Hierarki melingkar (circular parent-child) tidak diizinkan.']);
            }
            $parentOk = Department::query()->where('tenant_id', $user->tenant_id)->where('id', $parentId)->exists();
            if (! $parentOk) {
                return back()->withErrors(['parent_id' => 'Unit induk tidak valid untuk tenant ini.']);
            }
        }
        if (! empty($validated['manager_id'])) {
            $mgrOk = User::query()->where('tenant_id', $user->tenant_id)->where('id', $validated['manager_id'])->where('is_active', true)->exists();
            if (! $mgrOk) {
                return back()->withErrors(['manager_id' => 'Manager tidak valid untuk tenant ini.']);
            }
        }
        if (! empty($validated['office_location_id'])) {
            $locOk = OfficeLocation::query()->where('tenant_id', $user->tenant_id)->where('id', $validated['office_location_id'])->exists();
            if (! $locOk) {
                return back()->withErrors(['office_location_id' => 'Lokasi tidak valid untuk tenant ini.']);
            }
        }

        $department->update([
            'name' => $validated['name'],
            'unit_type' => $validated['unit_type'] ?? $department->unit_type,
            'workspace_mode' => $validated['workspace_mode'],
            'parent_id' => $validated['parent_id'] ?? null,
            'manager_id' => $validated['manager_id'] ?? null,
            'office_location_id' => $validated['office_location_id'] ?? null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $department->is_active,
        ]);

        ActivityNotificationService::audit($user, 'department.updated', $department->name, "Aktif: ".($department->is_active ? 'Ya' : 'Tidak'), 'Department', $department->id);

        return back()->with('success', "Unit organisasi \"{$department->name}\" berhasil diperbarui.");
    }

    public function storeLocation(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
            'location_type' => ['nullable', Rule::in(['office', 'factory', 'branch', 'warehouse'])],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'min:30', 'max:5000'],
        ]);

        $loc = OfficeLocation::query()->create([
            ...$validated,
            'location_type' => $validated['location_type'] ?? 'office',
            'tenant_id' => $tenant->id,
            'is_active' => true,
        ]);

        ActivityNotificationService::audit($user, 'geofence.created', $loc->name, "Tipe: {$loc->location_type} | Radius {$loc->radius_meters}m ({$loc->latitude}, {$loc->longitude})", 'OfficeLocation', $loc->id);

        return back()->with('success', "Lokasi GPS \"{$loc->name}\" berhasil ditambahkan.");
    }

    public function destroyLocation(Request $request, OfficeLocation $officeLocation): RedirectResponse
    {
        $user = $request->user();
        abort_if($officeLocation->tenant_id !== $user->tenant_id, 403);

        $name = $officeLocation->name;
        $isReferenced = Department::query()->where('tenant_id', $user->tenant_id)->where('office_location_id', $officeLocation->id)->exists();

        if ($isReferenced) {
            $officeLocation->update(['is_active' => false]);
            ActivityNotificationService::audit($user, 'geofence.deactivated', $name, 'Lokasi dinonaktifkan karena masih direferensikan oleh departemen.', 'OfficeLocation', $officeLocation->id);

            return back()->with('success', "Lokasi \"{$name}\" dinonaktifkan secara aman (masih memiliki referensi historis).");
        }

        $officeLocation->delete();
        ActivityNotificationService::audit($user, 'geofence.deleted', $name, 'Lokasi GPS dihapus.');

        return back()->with('success', "Lokasi GPS \"{$name}\" dihapus.");
    }

    private function wouldCreateCycle(int $departmentId, int $candidateParentId, int $tenantId): bool
    {
        $visited = [$departmentId => true];
        $current = $candidateParentId;

        for ($depth = 0; $depth < 25 && $current !== null; $depth++) {
            if (isset($visited[$current])) {
                return true;
            }
            $visited[$current] = true;
            $current = Department::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $current)
                ->value('parent_id');
        }

        return false;
    }
}
