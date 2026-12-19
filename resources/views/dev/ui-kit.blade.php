@extends('layouts.app')

@section('title', 'AEROHR Design System — Internal UI Kit')

@section('content')
<x-ui.page-header
    title="AEROHR Enterprise Design System"
    subtitle="Internal development-only component reference (disabled automatically outside local environment)."
    breadcrumb="Dev / Design System"
>
    <x-slot:actions>
        <x-ui.button variant="primary">Primary Action</x-ui.button>
        <x-ui.button variant="secondary">Secondary</x-ui.button>
        <x-ui.button variant="outline">Outline</x-ui.button>
        <x-ui.button variant="danger">Danger</x-ui.button>
    </x-slot:actions>
</x-ui.page-header>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <x-ui.stat-card label="Active Employees" value="128" hint="Tabular numerals enabled" tone="primary" />
    <x-ui.stat-card label="Attendance Rate" value="98.4%" hint="On-time shift compliance" tone="success" />
    <x-ui.stat-card label="Pending Approvals" value="7" hint="Awaiting L1/HR review" tone="warning" />
    <x-ui.stat-card label="Open Safety K3" value="1" hint="Requires immediate follow-up" tone="danger" />
</div>

<x-ui.card title="Semantic Status Badges & Alerts" subtitle="Semantic colors are locked and never overridden by tenant branding.">
    <div class="flex flex-wrap gap-2 mb-4">
        <x-ui.badge tone="neutral">Neutral</x-ui.badge>
        <x-ui.badge tone="info">In Progress</x-ui.badge>
        <x-ui.badge tone="success">Approved</x-ui.badge>
        <x-ui.badge tone="warning">Pending Review</x-ui.badge>
        <x-ui.badge tone="danger">Rejected</x-ui.badge>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <x-ui.alert tone="success" title="Saved Successfully">Configuration updated and recorded in the Audit Log.</x-ui.alert>
        <x-ui.alert tone="warning" title="Compatibility Guard">Unapproved monthly-to-biweekly conversion is blocked.</x-ui.alert>
    </div>
</x-ui.card>

<x-ui.empty-state title="No Records Found" description="Try adjusting your filters or create a new item to get started." />
@endsection
