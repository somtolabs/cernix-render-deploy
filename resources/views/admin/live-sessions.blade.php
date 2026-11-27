@extends('layouts.admin-control')

@section('admin-title', 'Live Assessment Sessions')

@section('admin-content')
<style>
    .ls-row {
        display:flex; align-items:flex-start; gap:14px;
        padding:14px 16px; background:#fff;
        border:1px solid var(--line); border-radius:12px;
        box-shadow:0 1px 3px rgba(0,0,0,.04);
    }
    .ls-row-icon {
        width:40px; height:40px; border-radius:10px; flex:0 0 40px;
        display:grid; place-items:center;
        background:rgba(5,150,105,.1); color:var(--emerald);
        font-size:11px; font-weight:900; text-transform:uppercase;
    }
    .ls-row-info { flex:1; min-width:0; }
    .ls-row-name { font-weight:900; color:var(--ink); line-height:1.2; overflow-wrap:break-word; }
    .ls-row-meta { margin-top:3px; font-size:12px; color:var(--ink-3); line-height:1.5; }
    .ls-type { display:inline-flex; padding:3px 9px; border-radius:999px; font-size:10px; font-weight:900; letter-spacing:.06em; }
    .ls-type.exam { background:rgba(15,32,80,.08); color:var(--navy); }
    .ls-type.test { background:rgba(138,117,85,.1); color:var(--amber); }
    .ls-type.makeup { background:rgba(138,91,91,.1); color:var(--red); }
    .ls-stats { display:flex; flex-wrap:wrap; gap:14px; margin-top:8px; font-size:12px; }
    .ls-stat-label { font-size:9px; font-weight:900; text-transform:uppercase; letter-spacing:.08em; color:var(--ink-4); display:block; }
    .ls-stat-val { font-family:'JetBrains Mono',monospace; font-weight:900; font-size:14px; color:var(--ink); }
    @media (max-width:640px) { .ls-row { flex-wrap:wrap; } }
</style>

<div class="admin-page-head">
    <div>
        <div class="cx-eyebrow">Live Operations</div>
        <h1>Live Assessment Sessions</h1>
        <p>Active examiner scanning halls currently open for attendance and verification.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="admin-action ghost" href="{{ route('admin.session-audits') }}">Session Audits</a>
        <a class="admin-action" href="{{ route('admin.dashboard') }}">Dashboard</a>
    </div>
</div>

@if($liveSessions->isEmpty())
    <div class="admin-empty" style="text-align:center;padding:40px 20px">
        <div style="font-size:14px;font-weight:700;color:var(--ink-2);margin-bottom:6px">No live assessment sessions active right now</div>
        <div style="font-size:13px;color:var(--ink-3)">Active examiner scanning sessions will appear here as soon as an invigilator starts scanning.</div>
    </div>
@else
    <div style="display:grid;gap:8px">
        @foreach($liveSessions as $sess)
            @php
                $rawType = strtolower($sess->assessment_type ?? 'exam');
                $typeLabel = match($rawType) { 'test' => 'Test', 'makeup' => 'Make-up', default => 'Exam' };
                $typeCss   = match($rawType) { 'test' => 'test', 'makeup' => 'makeup', default => 'exam' };
            @endphp
            <div class="ls-row">
                <div class="ls-row-icon">LIVE</div>
                <div class="ls-row-info">
                    <div class="ls-row-name">
                        <span style="margin-right:8px">{{ $sess->course_code }}</span>
                        <span class="ls-type {{ $typeCss }}">{{ $typeLabel }}</span>
                    </div>
                    <div class="ls-row-meta">
                        @if(!empty($sess->course_title)){{ $sess->course_title }} &middot; @endif
                        {{ $sess->venue ?? 'Venue not recorded' }}
                        @if(!empty($sess->dept_name))&middot; {{ $sess->dept_name }}@endif
                        &middot; {{ $sess->examiner_name }}
                    </div>
                    <div class="ls-stats">
                        <div>
                            <span class="ls-stat-label">Checked In</span>
                            <span class="ls-stat-val">{{ $sess->checked_in_count ?? 0 }}</span>
                        </div>
                        <div>
                            <span class="ls-stat-label">Elapsed</span>
                            <span class="ls-stat-val">{{ $sess->elapsed_minutes ?? 0 }}m</span>
                        </div>
                        <div>
                            <span class="ls-stat-label">Started</span>
                            <span class="ls-stat-val">{{ \Carbon\Carbon::parse($sess->started_at)->format('H:i') }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
