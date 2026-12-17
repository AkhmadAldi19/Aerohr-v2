<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\OfficeLocation;
use App\Services\ActivityNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsV2Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $tenant = $user->tenant;

        return view('portals.app.settings.index', [
            'user' => $user,
            'tenant' => $tenant,
            'locations' => OfficeLocation::query()->where('tenant_id', $tenant->id)->orderBy('name')->get(),
            'auditLogs' => AuditLog::query()->with('user')->where('tenant_id', $tenant->id)->latest()->take(40)->get(),
        ]);
    }

    public function updateCompany(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'industry_type' => ['required', Rule::in(['office', 'factory', 'retail'])],
        ]);

        $tenant->update($validated);
        ActivityNotificationService::audit($user, 'company.updated', $tenant->name, "Jenis operasional: {$validated['industry_type']}");

        return back()->with('success', 'Profil perusahaan berhasil diperbarui.');
    }

    public function storeLocation(Request $request): RedirectResponse
    {
        $user = $request->user();
        $tenant = $user->tenant;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'min:30', 'max:5000'],
        ]);

        $loc = OfficeLocation::query()->create([
            ...$validated,
            'tenant_id' => $tenant->id,
            'is_active' => true,
        ]);

        ActivityNotificationService::audit($user, 'geofence.created', $loc->name, "Radius {$loc->radius_meters}m ({$loc->latitude}, {$loc->longitude})");

        return back()->with('success', "Lokasi GPS \"{$loc->name}\" berhasil ditambahkan.");
    }

    public function destroyLocation(Request $request, OfficeLocation $officeLocation): RedirectResponse
    {
        $user = $request->user();
        abort_if($officeLocation->tenant_id !== $user->tenant_id, 403);

        $name = $officeLocation->name;
        $officeLocation->delete();
        ActivityNotificationService::audit($user, 'geofence.deleted', $name, 'Lokasi GPS dihapus.');

        return back()->with('success', "Lokasi GPS \"{$name}\" dihapus.");
    }
}
