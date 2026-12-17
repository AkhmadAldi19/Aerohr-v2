<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\CompanyAsset;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CompanyAssetV2Controller extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user()->load('tenant');
        $tenant = $user->tenant;

        $assets = CompanyAsset::query()
            ->with('assignee.department')
            ->where('tenant_id', $tenant->id)
            ->latest()
            ->get();

        $employees = User::query()
            ->where('tenant_id', $tenant->id)
            ->where('account_type', 'company')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('portals.app.assets.index', [
            'user' => $user,
            'assets' => $assets,
            'employees' => $employees,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $request->user()->tenant;

        $validated = $request->validate([
            'asset_code' => ['required', 'string', 'max:50', Rule::unique('company_assets', 'asset_code')->where('tenant_id', $tenant->id)],
            'name' => ['required', 'string', 'max:140'],
            'category' => ['required', Rule::in(['Laptop', 'HP Kerja', 'ID Card', 'Seragam/APD', 'Kendaraan', 'Lainnya'])],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'condition' => ['required', Rule::in(['Baik', 'Perlu Servis', 'Rusak'])],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $assigneeId = $validated['assigned_to'] ?? null;

        $asset = CompanyAsset::query()->create([
            'tenant_id' => $tenant->id,
            'asset_code' => strtoupper(trim($validated['asset_code'])),
            'name' => $validated['name'],
            'category' => $validated['category'],
            'serial_number' => $validated['serial_number'] ?? null,
            'assigned_to' => $assigneeId,
            'assigned_at' => $assigneeId ? now()->toDateString() : null,
            'condition' => $validated['condition'],
            'status' => $assigneeId ? 'Dipinjam' : 'Tersedia',
            'notes' => $validated['notes'] ?? null,
        ]);

        if ($assigneeId) {
            AppNotification::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $assigneeId,
                'category' => 'asset',
                'title' => "Penyerahan Aset: {$asset->name}",
                'message' => "Aset {$asset->asset_code} ({$asset->category}) telah tercatat dipinjamkan kepada Anda.",
                'action_url' => route('profile.show'),
            ]);
        }

        return back()->with('success', "Aset {$asset->asset_code} — {$asset->name} berhasil didaftarkan.");
    }

    public function update(Request $request, CompanyAsset $asset): RedirectResponse
    {
        $tenant = $request->user()->tenant;
        abort_if($asset->tenant_id !== $tenant->id, 403);

        $validated = $request->validate([
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('tenant_id', $tenant->id)],
            'condition' => ['required', Rule::in(['Baik', 'Perlu Servis', 'Rusak'])],
            'status' => ['required', Rule::in(['Tersedia', 'Dipinjam', 'Dikembalikan'])],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $assigneeId = $validated['status'] === 'Dipinjam' ? ($validated['assigned_to'] ?? null) : null;
        if ($validated['status'] === 'Dipinjam' && ! $assigneeId) {
            return back()->withErrors(['assigned_to' => 'Pilih karyawan penerima jika status aset adalah Dipinjam.']);
        }

        $asset->update([
            'assigned_to' => $assigneeId,
            'assigned_at' => $assigneeId ? ($asset->assigned_at ?? now()->toDateString()) : null,
            'condition' => $validated['condition'],
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', "Status aset {$asset->asset_code} diperbarui menjadi {$validated['status']}.");
    }
}
