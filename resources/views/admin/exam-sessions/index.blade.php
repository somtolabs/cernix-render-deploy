@extends('layouts.admin-control')

@section('admin-title', 'Academic Sessions')

@section('admin-content')
@php
    $isSuperSessionAdmin = \App\Support\Roles::isSuperAdmin(session('examiner_role'));
    $activeSess = $sessions->firstWhere('is_active', true);
    $archivedSessions = $sessions->filter(fn ($s) => ! (bool) ($s->is_active ?? false))->values();
@endphp
<div class="admin-page-head">
    <div>
        <div class="cx-eyebrow">Institutional Session Governance</div>
        <h1>Academic Sessions</h1>
        <p>The active institutional academic session binds registrations, examination arrangements, fee verification, and QR keys. Historical sessions are preserved read-only for audit traceability.</p>
    </div>
    @if($isSuperSessionAdmin && ! $activeSess)
        <a class="admin-action" href="{{ route('admin.settings') }}#sessions">Establish Session in Settings</a>
    @else
        <span class="admin-status {{ $activeSess ? 'green' : 'neutral' }}">{{ $activeSess ? 'Established & Protected' : 'Read Only' }}</span>
    @endif
</div>

<section class="admin-section">
    <div class="admin-section-head">
        <h2>Established Active Session</h2>
        <span>Protected institutional configuration</span>
    </div>
    <div class="admin-section-body">
        @if($activeSess)
            <div style="display:flex;align-items:center;gap:14px;padding:14px 16px;background:rgba(85,117,101,.04);border:1px solid rgba(85,117,101,.28);border-radius:12px;flex-wrap:wrap">
                <div style="width:42px;height:42px;border-radius:10px;flex:0 0 42px;display:grid;place-items:center;background:rgba(85,117,101,.14);color:var(--emerald);font-size:10.5px;font-weight:900;font-family:'JetBrains Mono',monospace">LOCKED</div>
                <div style="flex:1;min-width:0">
                    <div style="font-weight:900;color:var(--ink)">{{ $activeSess->semester }} &mdash; {{ $activeSess->academic_year }}</div>
                    <div style="margin-top:3px;font-size:12px;color:var(--ink-3)">
                        <span class="mono" style="font-size:11px">#{{ $activeSess->session_id }}</span>
                        &middot; Fee benchmark: <span class="mono">₦{{ number_format($activeSess->fee_amount ?? 0) }}</span>
                        @if(!empty($activeSess->established_at))
                            &middot; Established: {{ \Illuminate\Support\Carbon::parse($activeSess->established_at, \App\Services\AssessmentTimeService::TIMEZONE)->format('d M Y, H:i') }} WAT
                        @endif
                    </div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                    <span class="admin-status green">Active &amp; Protected</span>
                    <a class="admin-action ghost" href="{{ route('admin.attendance', ['session_id' => $activeSess->session_id]) }}" style="min-height:30px;padding:0 10px;font-size:11.5px">Attendance &rarr;</a>
                </div>
            </div>
        @else
            <div class="admin-empty" style="text-align:center;padding:32px 20px">
                <div style="font-size:14px;font-weight:700;color:var(--ink-2);margin-bottom:8px">No active academic session established</div>
                <div style="font-size:13px;color:var(--ink-3);margin-bottom:14px">Only a Super Admin can establish the institutional academic session in Settings.</div>
                @if($isSuperSessionAdmin)
                    <a class="admin-action" href="{{ route('admin.settings') }}#sessions">Establish Session</a>
                @endif
            </div>
        @endif
    </div>
</section>

@if($archivedSessions->isNotEmpty())
<section class="admin-section" style="margin-top:18px">
    <div class="admin-section-head">
        <h2>Previous / Historical Academic Sessions ({{ $archivedSessions->count() }})</h2>
        <span>Retained read-only for historical examination records and attendance audit</span>
    </div>
    <div class="admin-section-body">
        <div style="display:grid;gap:8px">
            @foreach($archivedSessions as $session)
                <div style="display:flex;align-items:center;gap:14px;padding:13px 16px;background:var(--bg);border:1px solid var(--line);border-radius:12px;flex-wrap:wrap">
                    <div style="width:42px;height:42px;border-radius:10px;flex:0 0 42px;display:grid;place-items:center;background:#fff;border:1px solid var(--line);color:var(--ink-3);font-size:10px;font-weight:900;font-family:'JetBrains Mono',monospace">HIST</div>
                    <div style="flex:1;min-width:0">
                        <div style="font-weight:800;color:var(--ink-2)">{{ $session->semester }} &mdash; {{ $session->academic_year }}</div>
                        <div style="margin-top:3px;font-size:12px;color:var(--ink-3)">
                            <span class="mono" style="font-size:11px">#{{ $session->session_id }}</span>
                            &middot; Fee: <span class="mono">₦{{ number_format($session->fee_amount ?? 0) }}</span>
                            &middot; Recorded: {{ $session->created_at ? \Illuminate\Support\Carbon::parse($session->created_at, \App\Services\AssessmentTimeService::TIMEZONE)->format('d M Y') : '—' }}
                        </div>
                    </div>
                    <div style="display:flex;gap:8px;align-items:center">
                        <span class="admin-status neutral">Historical</span>
                        <a class="admin-action ghost" href="{{ route('admin.attendance', ['session_id' => $session->session_id]) }}" style="min-height:30px;padding:0 10px;font-size:11.5px">View Records</a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>
@endif
@endsection
