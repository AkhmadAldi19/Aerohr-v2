@extends('layouts.app')

@section('title', $title . ' — AEROHR v3')

@section('content')
<div class="aero-card p-6 sm:p-8 space-y-4">
    <span class="inline-flex items-center px-3 py-1 rounded-full text-[11px] font-bold uppercase tracking-wider bg-[#0066FF]/10 text-[#0066FF]">
        {{ $kicker }}
    </span>
    <h1 class="text-2xl font-bold text-[#0B132B] dark:text-white">{{ $title }}</h1>
    <p class="text-sm text-[#475569] dark:text-slate-400 max-w-2xl leading-relaxed">{{ $description }}</p>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 text-xs">
        <div class="p-4 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A]">
            <p class="font-bold text-[#0066FF]">Role Aktif</p>
            <p class="text-[#0B132B] dark:text-white font-semibold mt-1">{{ auth()->user()->roleLabel() }}</p>
        </div>
        <div class="p-4 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A]">
            <p class="font-bold text-[#0066FF]">Access Scope</p>
            <p class="text-[#0B132B] dark:text-white font-semibold uppercase mt-1">{{ auth()->user()->effectiveScope() }}</p>
        </div>
        <div class="p-4 rounded-xl bg-[#F0F5FF] dark:bg-[#111C3A]">
            <p class="font-bold text-[#0066FF]">Status Keamanan</p>
            <p class="text-emerald-600 dark:text-emerald-400 font-semibold mt-1">RBAC + Tenant Isolation Aktif</p>
        </div>
    </div>

    <div class="pt-2">
        <a href="{{ $backUrl }}" class="inline-flex items-center px-4 py-2.5 rounded-xl bg-[#0066FF] hover:bg-[#0052CC] text-white text-xs font-semibold transition">
            &larr; {{ $backLabel }}
        </a>
    </div>
</div>
@endsection
