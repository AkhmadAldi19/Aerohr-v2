<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * RBAC-protected foundation endpoints for v3 navigation targets that will be
 * expanded with full domain features in Tahap 2/3.
 */
class FoundationPlaceholderController extends Controller
{
    public function superadminSettings(Request $request): View
    {
        return view('portals.foundation.module', [
            'kicker' => 'SUPERADMIN PLATFORM • TAHAP 1 FONDASI',
            'title' => 'Platform Settings & Konfigurasi Global',
            'description' => 'Konfigurasi global platform SaaS AEROHR v3 (kebijakan paket default, batas keamanan, dan isolasi tenant). Akses khusus Superadmin Platform.',
            'backUrl' => route('superadmin.dashboard'),
            'backLabel' => 'Kembali ke Overview Platform',
        ]);
    }

    public function factoryInstructions(Request $request): View
    {
        return view('portals.foundation.module', [
            'kicker' => 'OPERASIONAL PABRIK • MANDOR & OPERATOR',
            'title' => 'Instruksi Kerja Shift (Work Instructions)',
            'description' => 'Fondasi akses khusus Mandor Pabrik & Operator Pabrik untuk SOP dan instruksi kerja harian per line produksi. Modul penuh akan diaktifkan pada Tahap 2.',
            'backUrl' => $request->user()->homeUrl(),
            'backLabel' => 'Kembali ke Beranda',
        ]);
    }

    public function factoryChecklist(Request $request): View
    {
        return view('portals.foundation.module', [
            'kicker' => 'OPERASIONAL PABRIK • MANDOR & OPERATOR',
            'title' => 'Checklist Produksi & Kualitas (Production Checklist)',
            'description' => 'Fondasi akses terproteksi RBAC + Scope untuk pengisian checklist produksi oleh Operator Pabrik dan verifikasi oleh Mandor Pabrik.',
            'backUrl' => $request->user()->homeUrl(),
            'backLabel' => 'Kembali ke Beranda',
        ]);
    }

    public function factoryHandover(Request $request): View
    {
        return view('portals.foundation.module', [
            'kicker' => 'OPERASIONAL PABRIK • SERAH TERIMA SHIFT',
            'title' => 'Serah Terima Shift (Shift Handover)',
            'description' => 'Fondasi catatan serah terima antar shift (Shift 1 → Shift 2 → Shift 3) khusus peran pabrik yang terisolasi per divisi & lokasi.',
            'backUrl' => $request->user()->homeUrl(),
            'backLabel' => 'Kembali ke Beranda',
        ]);
    }
}
