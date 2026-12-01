@extends('layouts.admin-control')

@section('admin-title', ($permissions['is_super_admin'] ?? false) ? 'Super Admin Control Center' : 'Admin Operations Desk')

@section('admin-content')
@php
    $isSuperAdmin       = $permissions['is_super_admin'] ?? false;
    $roleLabel          = \Illuminate\Support\Str::headline(strtolower((string) $currentRole));
    $evalLagos          = $lagosNow ?? \Illuminate\Support\Carbon::now(\App\Services\AssessmentTimeService::TIMEZONE);
    $pulse              = $timePulse ?? [
        'active_now' => 0, 'early_window' => 0, 'in_progress' => 0, 'departure_grace' => 0,
        'upcoming_today' => 0, 'upcoming_total' => 0, 'ended_today' => 0,
        'invalid_schedule' => 0, 'unconfirmed_active_or_upcoming' => 0,
    ];

    $pendingPhotoCount  = $metrics['pending_photo_approvals'] ?? 0;
    $pendingChangeCount = $metrics['pending_photo_change_requests'] ?? 0;
    $identityQueueTotal = $pendingPhotoCount + $pendingChangeCount;
    $unconfirmedRegCount= $metrics['unconfirmed_registers'] ?? 0;
    $missingEndTimeCount= $metrics['missing_end_times'] ?? 0;
    $officialStudents   = $metrics['official_students'] ?? 0;
    $activeOfficial     = $metrics['active_official_students'] ?? 0;
    $registeredStudents = $metrics['students'] ?? 0;
    $paymentsVerified   = $metrics['payments_verified'] ?? 0;
    $qrIssued           = $metrics['qr_issued'] ?? 0;
    $totalScans         = $metrics['total_scans'] ?? 0;
    $adminUsersCount    = $metrics['admin_users'] ?? 0;
    $examinerUsersCount = $metrics['examiner_users'] ?? 0;
    $auditEvents        = $metrics['audit_events'] ?? 0;

    $dupScans           = $riskMetrics['duplicate_scans'] ?? 0;
    $rejScans           = $riskMetrics['rejected_scans'] ?? 0;
    $inactExam          = $riskMetrics['inactive_examiners'] ?? 0;
    $staleOpenCount     = $staleOpenSessionsCount ?? 0;

    $attCheckedIn       = $attendanceOverview['checked_in'] ?? 0;
    $attSubmitted       = $attendanceOverview['submitted'] ?? 0;
    $attFlagged         = $attendanceOverview['flagged'] ?? 0;
    $attTotal           = $attCheckedIn + $attSubmitted + $attFlagged;

    $intelSource        = $intelligenceReport['source_label'] ?? 'Live System Summary';
    $intelTotalScans    = $intelligenceReport['total_scans'] ?? 0;
    $intelDuplicate     = $intelligenceReport['duplicate_count'] ?? 0;
    $intelNotSubmitted  = $intelligenceReport['checked_in_not_submitted'] ?? 0;
    $intelHighRisk      = $intelligenceReport['high_risk_count'] ?? 0;

    /* ── Time-aware operational pulse narrative ── */
    $pulseParts = [];
    if ($pulse['early_window'] > 0)    $pulseParts[] = $pulse['early_window'] . ' in early check-in';
    if ($pulse['in_progress'] > 0)     $pulseParts[] = $pulse['in_progress'] . ' currently in progress';
    if ($pulse['departure_grace'] > 0) $pulseParts[] = $pulse['departure_grace'] . ' in departure grace';
    $liveWindowText = ! empty($pulseParts)
        ? implode(' · ', $pulseParts)
        : ($pulse['upcoming_today'] > 0
            ? $pulse['upcoming_today'] . ' scheduled later today'
            : ($pulse['ended_today'] > 0 ? $pulse['ended_today'] . ' ended earlier today' : 'No papers running right now'));

    /* ── Role-tailored action queue ── */
    $attentionItems = [];
    if (! $activeSession) {
        $attentionItems[] = [
            'severity' => 'red',
            'title'    => 'No active examination session selected',
            'detail'   => 'Portal registration and QR pass generation are paused until an active session is enabled.',
            'route'    => route($isSuperAdmin ? 'admin.settings' : 'admin.exam-sessions'),
            'cta'      => $isSuperAdmin ? 'Configure Session' : 'View Sessions',
        ];
    }
    if ($missingEndTimeCount > 0) {
        $attentionItems[] = [
            'severity' => 'red',
            'title'    => number_format($missingEndTimeCount) . ' assessment' . ($missingEndTimeCount === 1 ? '' : 's') . ' with incomplete schedule times',
            'detail'   => 'Mandatory date, start, and end times must be valid before invigilation windows can open.',
            'route'    => route('admin.timetable', ['type' => 'exam']),
            'cta'      => 'Review Schedule',
        ];
    }
    if ($unconfirmedRegCount > 0) {
        $attentionItems[] = [
            'severity' => 'amber',
            'title'    => number_format($unconfirmedRegCount) . ' active or upcoming register' . ($unconfirmedRegCount === 1 ? '' : 's') . ' awaiting confirmation',
            'detail'   => 'Confirm course candidate rosters in the Assessments workspace so eligible students can generate passes.',
            'route'    => route('admin.timetable', ['type' => 'exam']),
            'cta'      => 'Open Assessments',
        ];
    }
    if ($identityQueueTotal > 0) {
        $attentionItems[] = [
            'severity' => $identityQueueTotal > 30 ? 'red' : 'amber',
            'title'    => number_format($identityQueueTotal) . ' student identity ' . ($identityQueueTotal === 1 ? 'submission' : 'submissions') . ' awaiting review',
            'detail'   => number_format($pendingPhotoCount) . ' onboarding approvals and ' . number_format($pendingChangeCount) . ' profile change requests.',
            'route'    => route('admin.photo-approvals'),
            'cta'      => 'Review Queue',
        ];
    }
    if ($officialStudents === 0) {
        $attentionItems[] = [
            'severity' => 'amber',
            'title'    => 'Official student registry is empty',
            'detail'   => 'Import the official registry CSV before opening candidate onboarding.',
            'route'    => route('admin.student-registry'),
            'cta'      => 'Import Registry',
        ];
    }
    if ($intelNotSubmitted > 0) {
        $attentionItems[] = [
            'severity' => 'red',
            'title'    => number_format($intelNotSubmitted) . ' checked-in candidate' . ($intelNotSubmitted === 1 ? '' : 's') . ' without script submission',
            'detail'   => 'Verify script hand-in status with hall invigilators in Attendance Hierarchy.',
            'route'    => route('admin.attendance'),
            'cta'      => 'Attendance Report',
        ];
    }
    if ($staleOpenCount > 0) {
        $attentionItems[] = [
            'severity' => 'amber',
            'title'    => number_format($staleOpenCount) . ' invigilator session' . ($staleOpenCount === 1 ? '' : 's') . ' left open past exam close',
            'detail'   => 'Review unclosed hall scanning sessions whose scheduled window has already closed.',
            'route'    => route('admin.live-sessions'),
            'cta'      => 'Inspect Sessions',
        ];
    }
    if ($isSuperAdmin && ($dupScans > 0 || $rejScans > 0 || $intelHighRisk > 0)) {
        $attentionItems[] = [
            'severity' => $intelHighRisk > 0 ? 'red' : 'amber',
            'title'    => 'Verification anomalies flagged for governance oversight',
            'detail'   => number_format($dupScans) . ' repeated attempts · ' . number_format($rejScans) . ' rejected scans across verification logs.',
            'route'    => route('admin.intelligence'),
            'cta'      => 'Risk Intelligence',
        ];
    }
@endphp

<style>
    .cc-head { display:flex; justify-content:space-between; align-items:flex-end; gap:16px; flex-wrap:wrap; margin-bottom:18px; }
    .cc-head h1 { margin:0; font-size:clamp(24px,3.6vw,34px); line-height:1.06; letter-spacing:-.04em; color:var(--ink); }
    .cc-head p { margin:6px 0 0; color:var(--ink-3); font-size:13px; line-height:1.5; max-width:640px; }
    .cc-head-meta { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
    .cc-role-badge { display:inline-flex; align-items:center; gap:6px; padding:5px 11px; border-radius:999px; border:1px solid var(--line); background:#fff; color:var(--navy); font-size:11px; font-weight:900; letter-spacing:.07em; text-transform:uppercase; }
    .cc-clock { font-family:'JetBrains Mono',monospace; font-size:11px; color:var(--ink-3); padding:5px 10px; border-radius:999px; background:rgba(51,71,95,.06); border:1px solid var(--line); }

    .cc-pulse-bar {
        display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
        padding:12px 16px; border-radius:12px; background:#fff; border:1px solid var(--line);
        border-left:4px solid {{ $pulse['active_now'] > 0 ? 'var(--emerald)' : 'var(--navy)' }};
        margin-bottom:16px;
    }
    .cc-pulse-main { min-width:0; }
    .cc-pulse-title { display:flex; align-items:center; gap:8px; font-size:13px; font-weight:800; color:var(--ink); }
    .cc-pulse-dot { width:8px; height:8px; border-radius:50%; background:{{ $pulse['active_now'] > 0 ? 'var(--emerald)' : 'var(--ink-4)' }}; flex-shrink:0; }
    .cc-pulse-sub { font-size:11.5px; color:var(--ink-3); margin-top:2px; }
    .cc-pulse-actions { display:flex; gap:8px; flex-wrap:wrap; }

    .cc-kpi-strip {
        display:grid; grid-template-columns:repeat(4, minmax(0, 1fr));
        background:#fff; border:1px solid var(--line); border-radius:14px; overflow:hidden; margin-bottom:18px;
    }
    .cc-kpi { padding:15px 18px; border-right:1px solid var(--line); min-width:0; text-decoration:none; color:inherit; transition:background .12s; }
    .cc-kpi:last-child { border-right:0; }
    .cc-kpi:hover { background:rgba(51,71,95,.025); }
    .cc-kpi-label { font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.09em; color:var(--ink-4); }
    .cc-kpi-val { font-family:'JetBrains Mono',monospace; font-size:24px; font-weight:900; color:var(--navy); line-height:1.1; margin-top:6px; }
    .cc-kpi-val.warn { color:var(--amber); }
    .cc-kpi-val.ok { color:var(--emerald); }
    .cc-kpi-val.bad { color:var(--red); }
    .cc-kpi-sub { font-size:11.5px; color:var(--ink-3); margin-top:4px; line-height:1.35; }
    @media (max-width:880px) {
        .cc-kpi-strip { grid-template-columns:repeat(2, minmax(0, 1fr)); }
        .cc-kpi:nth-child(2) { border-right:0; }
        .cc-kpi:nth-child(-n+2) { border-bottom:1px solid var(--line); }
    }
    @media (max-width:440px) {
        .cc-kpi-strip { grid-template-columns:1fr; }
        .cc-kpi { border-right:0; border-bottom:1px solid var(--line); }
        .cc-kpi:last-child { border-bottom:0; }
    }

    .cc-grid { display:grid; grid-template-columns:minmax(0,1fr); gap:18px; }
    @media (min-width:980px) {
        .cc-grid { grid-template-columns:minmax(0,1fr) 300px; align-items:start; }
    }
    .cc-col { display:grid; gap:16px; min-width:0; }

    .cc-panel { background:#fff; border:1px solid var(--line); border-radius:14px; overflow:hidden; }
    .cc-panel-head { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; padding:13px 18px; border-bottom:1px solid var(--line); background:var(--bg); }
    .cc-panel-head h2, .cc-panel-head h3 { margin:0; font-size:13px; font-weight:900; color:var(--ink); }
    .cc-panel-head a { font-size:11.5px; font-weight:800; color:var(--navy); text-decoration:none; }
    .cc-panel-head a:hover { text-decoration:underline; }
    .cc-panel-sub { font-size:11px; color:var(--ink-3); }

    .cc-row { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:12px 18px; border-bottom:1px solid var(--line); text-decoration:none; color:inherit; }
    .cc-row:last-child { border-bottom:0; }
    .cc-row:hover { background:rgba(51,71,95,.02); }
    .cc-row-left { display:flex; align-items:flex-start; gap:10px; min-width:0; flex:1; }
    .cc-dot { width:8px; height:8px; border-radius:50%; margin-top:5px; flex-shrink:0; }
    .cc-dot.red { background:var(--red); }
    .cc-dot.amber { background:var(--amber); }
    .cc-dot.green { background:var(--emerald); }
    .cc-row-text { min-width:0; flex:1; }
    .cc-row-text b { display:block; font-size:13px; font-weight:700; color:var(--ink); line-height:1.3; }
    .cc-row-text span { display:block; font-size:11.5px; color:var(--ink-3); margin-top:2px; line-height:1.4; }
    .cc-badge { font-family:'JetBrains Mono',monospace; font-size:11px; font-weight:800; white-space:nowrap; padding:3px 9px; border-radius:999px; background:var(--bg); border:1px solid var(--line); color:var(--ink-2); flex-shrink:0; }
    .cc-badge.red { background:rgba(138,91,91,.1); border-color:rgba(138,91,91,.24); color:var(--red); }
    .cc-badge.amber { background:rgba(138,117,85,.1); border-color:rgba(138,117,85,.24); color:var(--amber); }
    .cc-badge.green { background:rgba(85,117,101,.1); border-color:rgba(85,117,101,.24); color:var(--emerald); }

    .cc-bar-box { padding:15px 18px; border-bottom:1px solid var(--line); }
    .cc-bar-box:last-child { border-bottom:0; }
    .cc-bar-top { display:flex; justify-content:space-between; gap:8px; font-size:12.5px; color:var(--ink-2); }
    .cc-bar-top b { color:var(--navy); font-family:'JetBrains Mono',monospace; }
    .cc-track { height:6px; background:var(--line); border-radius:999px; overflow:hidden; margin:8px 0 5px; }
    .cc-fill { height:100%; background:var(--emerald); border-radius:999px; }

    .cc-kv { display:flex; justify-content:space-between; gap:8px; padding:8px 16px; border-bottom:1px solid var(--line); font-size:12px; }
    .cc-kv:last-child { border-bottom:0; }
    .cc-kv span { color:var(--ink-3); }
    .cc-kv b { color:var(--ink); text-align:right; }

    @media (max-width:560px) {
        .cc-row { flex-wrap:wrap; padding:11px 14px; }
        .cc-panel-head { padding:12px 14px; }
    }
</style>

{{-- ── Institutional Header ── --}}
<header class="cc-head">
    <div>
        <div class="cx-eyebrow">{{ $isSuperAdmin ? 'Governance & Institutional Control' : 'Examination Operations' }}</div>
        <h1>{{ $isSuperAdmin ? 'Super Admin Control Center' : 'Admin Operations Desk' }}</h1>
        <p>
            {{ $isSuperAdmin
                ? 'Institutional readiness, staff permission governance, registry integrity, and system-wide risk oversight.'
                : 'Daily examination clearance, candidate identity approvals, hall attendance tracking, and verification exceptions.' }}
        </p>
    </div>
    <div class="cc-head-meta">
        <span class="cc-clock">{{ $evalLagos->format('D, d M Y · H:i') }} WAT</span>
        <span class="cc-role-badge">{{ $roleLabel }}</span>
    </div>
</header>

{{-- ── Concise Time-Aware Operational Pulse ── --}}
<div class="cc-pulse-bar" role="region" aria-label="Operational time window status">
    <div class="cc-pulse-main">
        <div class="cc-pulse-title">
            <span class="cc-pulse-dot" aria-hidden="true"></span>
            @if($pulse['active_now'] > 0)
                {{ $pulse['active_now'] }} assessment{{ $pulse['active_now'] === 1 ? '' : 's' }} in active verification window
            @elseif($pulse['upcoming_today'] > 0)
                {{ $pulse['upcoming_today'] }} assessment{{ $pulse['upcoming_today'] === 1 ? '' : 's' }} scheduled later today
            @elseif($pulse['ended_today'] > 0)
                All scheduled assessments for today have ended
            @else
                No assessments currently in an active hall window
            @endif
        </div>
        <div class="cc-pulse-sub">
            {{ $activeSession ? ($activeSession->semester . ' · ' . $activeSession->academic_year) : 'No active academic session' }}
            &middot; {{ $liveWindowText }}
            @if($pulse['upcoming_total'] > 0) &middot; {{ $pulse['upcoming_total'] }} total upcoming @endif
        </div>
    </div>
    <div class="cc-pulse-actions">
        <a class="admin-action ghost" href="{{ route('admin.timetable', ['type' => 'exam']) }}" style="min-height:34px;font-size:12px">Assessments Workspace</a>
        <a class="admin-action" href="{{ route('admin.attendance') }}" style="min-height:34px;font-size:12px">Attendance Hierarchy</a>
    </div>
</div>

{{-- ── Primary Role-Differentiated Snapshot ── --}}
<section class="cc-kpi-strip" aria-label="{{ $isSuperAdmin ? 'System & Session Snapshot' : 'Operations & Attendance Snapshot' }}">
    @if($isSuperAdmin)
        <a class="cc-kpi" href="{{ route('admin.student-registry') }}">
            <div class="cc-kpi-label">Registry Integrity</div>
            <div class="cc-kpi-val">{{ number_format($officialStudents) }}</div>
            <div class="cc-kpi-sub">{{ number_format($registeredStudents) }} onboarded ({{ number_format($activeOfficial) }} active official)</div>
        </a>
        <a class="cc-kpi" href="{{ route('admin.examiners') }}">
            <div class="cc-kpi-label">Staff Governance</div>
            <div class="cc-kpi-val {{ $inactExam > 0 ? 'warn' : 'ok' }}">{{ number_format($examinerUsersCount + $adminUsersCount) }}</div>
            <div class="cc-kpi-sub">{{ number_format($adminUsersCount) }} admins &middot; {{ number_format($examinerUsersCount) }} examiners @if($inactExam > 0) <span>({{ $inactExam }} inactive)</span> @endif</div>
        </a>
        <a class="cc-kpi" href="{{ route('admin.photo-approvals') }}">
            <div class="cc-kpi-label">Identity Review Queue</div>
            <div class="cc-kpi-val {{ $identityQueueTotal > 0 ? 'warn' : 'ok' }}">{{ number_format($identityQueueTotal) }}</div>
            <div class="cc-kpi-sub">{{ number_format($pendingPhotoCount) }} onboarding &middot; {{ number_format($pendingChangeCount) }} change requests</div>
        </a>
        <a class="cc-kpi" href="{{ route('admin.qr-tokens') }}">
            <div class="cc-kpi-label">QR Passes Issued</div>
            <div class="cc-kpi-val">{{ number_format($qrIssued) }}</div>
            <div class="cc-kpi-sub">{{ number_format($totalScans) }} total scans &middot; {{ number_format($paymentsVerified) }} verified payments</div>
        </a>
    @else
        <a class="cc-kpi" href="{{ route('admin.photo-approvals') }}">
            <div class="cc-kpi-label">Identity Review Queue</div>
            <div class="cc-kpi-val {{ $identityQueueTotal > 0 ? 'warn' : 'ok' }}">{{ number_format($identityQueueTotal) }}</div>
            <div class="cc-kpi-sub">{{ number_format($pendingPhotoCount) }} submissions &middot; {{ number_format($pendingChangeCount) }} change requests</div>
        </a>
        <a class="cc-kpi" href="{{ route('admin.attendance') }}">
            <div class="cc-kpi-label">Hall Attendance</div>
            <div class="cc-kpi-val ok">{{ number_format($attTotal) }}</div>
            <div class="cc-kpi-sub">{{ number_format($attSubmitted) }} submitted &middot; {{ number_format($attCheckedIn) }} active</div>
        </a>
        <a class="cc-kpi" href="{{ route('admin.qr-tokens') }}">
            <div class="cc-kpi-label">QR Passes Issued</div>
            <div class="cc-kpi-val">{{ number_format($qrIssued) }}</div>
            <div class="cc-kpi-sub">{{ number_format($paymentsVerified) }} payments verified</div>
        </a>
        <a class="cc-kpi" href="{{ route('admin.timetable', ['type' => 'exam']) }}">
            <div class="cc-kpi-label">Upcoming Register Queue</div>
            <div class="cc-kpi-val {{ $unconfirmedRegCount > 0 ? 'warn' : 'ok' }}">{{ number_format($unconfirmedRegCount) }}</div>
            <div class="cc-kpi-sub">{{ $unconfirmedRegCount > 0 ? 'Awaiting roster confirmation' : 'Upcoming schedules confirmed' }}</div>
        </a>
    @endif
</section>

<div class="cc-grid">
    {{-- ── Left / Primary Column ── --}}
    <div class="cc-col">

        {{-- Priority Queue --}}
        <section class="cc-panel">
            <div class="cc-panel-head">
                <div>
                    <h2>{{ $isSuperAdmin ? 'Governance & Operational Alerts' : 'Operational Priorities' }}</h2>
                    <span class="cc-panel-sub">{{ count($attentionItems) > 0 ? count($attentionItems) . ' item(s) requiring action' : 'All primary queues clear' }}</span>
                </div>
                <span class="cc-badge {{ count($attentionItems) > 0 ? 'amber' : 'green' }}">
                    {{ count($attentionItems) > 0 ? count($attentionItems) . ' Open' : 'All Clear' }}
                </span>
            </div>
            @forelse($attentionItems as $item)
                <div class="cc-row">
                    <div class="cc-row-left">
                        <span class="cc-dot {{ $item['severity'] }}" aria-hidden="true"></span>
                        <div class="cc-row-text">
                            <b>{{ $item['title'] }}</b>
                            <span>{{ $item['detail'] }}</span>
                        </div>
                    </div>
                    <a class="admin-action ghost" href="{{ $item['route'] }}" style="font-size:11.5px;min-height:30px;padding:0 10px;flex-shrink:0">{{ $item['cta'] }}</a>
                </div>
            @empty
                <div class="cc-row">
                    <div class="cc-row-left">
                        <span class="cc-dot green" aria-hidden="true"></span>
                        <div class="cc-row-text">
                            <b>No immediate operational bottlenecks</b>
                            <span>Registry, identity queues, active schedules, and verification logs are clean.</span>
                        </div>
                    </div>
                </div>
            @endforelse
        </section>

        {{-- Onboarding & Fee Clearance Summary (Admin Ops) OR System Snapshot Label (Super Admin) --}}
        <section class="cc-panel">
            <div class="cc-panel-head">
                <div>
                    <h2>{{ $isSuperAdmin ? 'System &amp; Session Snapshot' : 'Operations &amp; Attendance Snapshot' }}</h2>
                    <span class="cc-panel-sub">{{ $activeSession ? ($activeSession->semester . ' · ' . $activeSession->academic_year) : 'No active session' }}</span>
                </div>
                <a href="{{ route('admin.students') }}">Candidate Directory &rarr;</a>
            </div>
            @if($officialStudents > 0)
                @php $regPct = min(100, (int) round(($registeredStudents / $officialStudents) * 100)); @endphp
                <div class="cc-bar-box">
                    <div class="cc-bar-top">
                        <span>Official Registry Onboarded</span>
                        <b>{{ number_format($registeredStudents) }} / {{ number_format($officialStudents) }} ({{ $regPct }}%)</b>
                    </div>
                    <div class="cc-track"><div class="cc-fill" style="width:{{ $regPct }}%"></div></div>
                    <div class="cc-panel-sub">{{ number_format($paymentsVerified) }} fee clearances recorded &middot; {{ number_format($qrIssued) }} course QR credentials issued</div>
                </div>
            @endif
            <div class="cc-bar-box" style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <div>
                    <div style="font-size:12px;font-weight:700;color:var(--ink)">Session Attendance Breakdown</div>
                    <div class="cc-panel-sub">{{ number_format($attCheckedIn) }} {{ $pulse['active_now'] > 0 ? 'currently checked in' : 'pending script exit' }} &middot; {{ number_format($attSubmitted) }} submitted &middot; {{ number_format($attFlagged) }} flagged</div>
                </div>
                <a class="admin-action ghost" href="{{ route('admin.attendance') }}" style="min-height:30px;font-size:11.5px;padding:0 11px">Inspect Attendance</a>
            </div>
        </section>

        {{-- Live Hall Invigilation (only operationally live sessions) --}}
        <section class="cc-panel" id="liveSessionsPanel">
            <div class="cc-panel-head">
                <div>
                    <h2>Live Invigilation Halls</h2>
                    <span class="cc-panel-sub">Sessions currently within active verification or departure grace window</span>
                </div>
                <a href="{{ route('admin.live-sessions') }}">All Open Sessions @if($staleOpenCount > 0) <span>({{ $staleOpenCount }} stale)</span> @endif &rarr;</a>
            </div>
            @forelse($liveSessions as $ls)
                <a class="cc-row" href="{{ route('admin.attendance', ['session_id' => $ls->session_id, 'timetable_id' => $ls->timetable_id]) }}">
                    <div class="cc-row-left">
                        <span class="cc-dot green" aria-hidden="true"></span>
                        <div class="cc-row-text">
                            <b>{{ $ls->course_code }} &mdash; {{ $ls->examiner_name }}</b>
                            <span>{{ $ls->venue }} &middot; {{ $ls->dept_name ?? 'All' }} &middot; {{ $ls->time_status->relative_label ?: $ls->time_status->badge_label }}</span>
                        </div>
                    </div>
                    <span class="cc-badge green">{{ $ls->checked_in_count }} present</span>
                </a>
            @empty
                <div style="padding:16px 18px;font-size:12.5px;color:var(--ink-3)">
                    No active hall scanning sessions running at this moment.
                    @if($staleOpenCount > 0)
                        <a href="{{ route('admin.live-sessions') }}" style="color:var(--amber);font-weight:700;margin-left:4px">{{ $staleOpenCount }} expired session(s) need closure &rarr;</a>
                    @endif
                </div>
            @endforelse
        </section>

        {{-- Role-Specific Stream: Super Admin Audit Trail vs Admin Verification Scans --}}
        @if($isSuperAdmin)
            <section class="cc-panel">
                <div class="cc-panel-head">
                    <div>
                        <h2>Recent System Activity</h2>
                        <span class="cc-panel-sub">Administrative and security audit stream</span>
                    </div>
                    <a href="{{ route('admin.activity') }}">Audit Trail &rarr;</a>
                </div>
                @forelse($recentActivity->take(6) as $event)
                    <div class="cc-row">
                        <div class="cc-row-left">
                            <span class="cc-dot green" aria-hidden="true"></span>
                            <div class="cc-row-text">
                                <b>{{ $event->action ?? 'System event' }}</b>
                                <span>{{ $event->actor_type ?? 'system' }} &middot; {{ \App\Services\AssessmentTimeService::formatHumanTimestamp($event->timestamp, $evalLagos) }}</span>
                            </div>
                        </div>
                    </div>
                @empty
                    <div style="padding:16px 18px;font-size:12.5px;color:var(--ink-3)">No recent system audit entries.</div>
                @endforelse
            </section>
        @else
            <section class="cc-panel">
                <div class="cc-panel-head">
                    <div>
                        <h2>Recent Scan Activity</h2>
                        <span class="cc-panel-sub">Latest verification exceptions &amp; hall check-ins</span>
                    </div>
                    <a href="{{ route('admin.attendance', ['tab' => 'verification']) }}">Verification Feed &rarr;</a>
                </div>
                @forelse($recentLogs->take(6) as $log)
                    <div class="cc-row">
                        <div class="cc-row-left">
                            <span class="cc-dot {{ $log->decision === 'APPROVED' ? 'green' : ($log->decision === 'REJECTED' ? 'red' : 'amber') }}" aria-hidden="true"></span>
                            <div class="cc-row-text">
                                <b>{{ $log->decision === 'DUPLICATE' ? 'Repeated scan' : $log->decision }} &mdash; {{ $log->student_name ?? 'Unknown candidate' }}</b>
                                <span class="mono">{{ $log->matric_no ?? '—' }} &middot; {{ \App\Services\AssessmentTimeService::formatHumanTimestamp($log->timestamp, $evalLagos) }}</span>
                            </div>
                        </div>
                        <a class="admin-action ghost" href="{{ route('admin.scan-logs.show', $log->log_id) }}" style="font-size:11px;min-height:28px;padding:0 9px">Inspect</a>
                    </div>
                @empty
                    <div style="padding:16px 18px;font-size:12.5px;color:var(--ink-3)">No recent verification scans recorded.</div>
                @endforelse
            </section>
        @endif

    </div>

    {{-- ── Right / Context Sidebar ── --}}
    <aside class="cc-col">

        {{-- Risk & Security Posture --}}
        <section class="cc-panel">
            <div class="cc-panel-head">
                <div>
                    <h3>Risk &amp; Security</h3>
                    <span class="cc-panel-sub">{{ $intelSource }} &middot; {{ number_format($intelTotalScans) }} scan{{ $intelTotalScans === 1 ? '' : 's' }} @if($intelDuplicate > 0) &middot; {{ number_format($intelDuplicate) }} repeated @endif</span>
                </div>
                <a href="{{ route('admin.intelligence') }}">Investigate &rarr;</a>
            </div>
            <a class="cc-row" href="{{ route('admin.intelligence') }}">
                <div class="cc-row-left">
                    <span class="cc-dot {{ $dupScans > 0 ? 'amber' : 'green' }}"></span>
                    <div class="cc-row-text"><b>Repeated QR Attempts</b><span>Same credential scanned again</span></div>
                </div>
                <span class="cc-badge {{ $dupScans > 0 ? 'amber' : 'green' }}">{{ number_format($dupScans) }}</span>
            </a>
            <a class="cc-row" href="{{ route('admin.scan-logs', ['decision' => 'REJECTED']) }}">
                <div class="cc-row-left">
                    <span class="cc-dot {{ $rejScans > 0 ? 'red' : 'green' }}"></span>
                    <div class="cc-row-text"><b>Rejected Scans</b><span>Denied at hall gate</span></div>
                </div>
                <span class="cc-badge {{ $rejScans > 0 ? 'red' : 'green' }}">{{ number_format($rejScans) }}</span>
            </a>
            <a class="cc-row" href="{{ route('admin.attendance') }}">
                <div class="cc-row-left">
                    <span class="cc-dot {{ $intelNotSubmitted > 0 ? 'amber' : 'green' }}"></span>
                    <div class="cc-row-text"><b>Unconfirmed Submissions</b><span>Checked in, no script exit</span></div>
                </div>
                <span class="cc-badge {{ $intelNotSubmitted > 0 ? 'amber' : 'green' }}">{{ number_format($intelNotSubmitted) }}</span>
            </a>
            @if($isSuperAdmin)
                <a class="cc-row" href="{{ route('admin.activity') }}">
                    <div class="cc-row-left">
                        <span class="cc-dot green"></span>
                        <div class="cc-row-text"><b>Audit Trail Events</b><span>Logged actions on file</span></div>
                    </div>
                    <span class="cc-badge">{{ number_format($auditEvents) }}</span>
                </a>
            @endif
        </section>

        {{-- Active Session & Role Workspace Boundaries --}}
        <section class="cc-panel">
            <div class="cc-panel-head">
                <h3>Academic Session</h3>
                <a href="{{ route($isSuperAdmin ? 'admin.settings' : 'admin.exam-sessions') }}">{{ $isSuperAdmin ? 'Settings' : 'Exam Sessions Overview' }} &rarr;</a>
            </div>
            <div class="cc-kv"><span>Semester</span><b>{{ $activeSession->semester ?? 'None' }}</b></div>
            <div class="cc-kv"><span>Academic Year</span><b>{{ $activeSession->academic_year ?? '—' }}</b></div>
            <div class="cc-kv"><span>Institutional Time</span><b class="mono">Africa/Lagos (WAT)</b></div>
            <div class="cc-kv"><span>Active Windows Today</span><b>{{ number_format($pulse['active_now'] + $pulse['upcoming_today']) }}</b></div>
        </section>

        @if($isSuperAdmin)
            <section class="cc-panel">
                <div class="cc-panel-head">
                    <h3>System Readiness</h3>
                    <span class="cc-panel-sub">{{ $readiness->filter(fn($c) => $c['ok'] ?? false)->count() }}/{{ $readiness->count() }} passing</span>
                </div>
                @foreach($readiness as $check)
                    @php $chkOk = $check['ok'] ?? false; @endphp
                    <div class="cc-kv">
                        <span>{{ $check['label'] ?? 'Check' }}</span>
                        <b style="color:{{ $chkOk ? 'var(--emerald)' : 'var(--red)' }}">{{ $chkOk ? 'Ready' : 'Pending' }}</b>
                    </div>
                @endforeach
            </section>
        @else
            <section class="cc-panel">
                <div class="cc-panel-head"><h3>Daily Queues</h3></div>
                <a class="cc-kv" href="{{ route('admin.photo-approvals') }}" style="text-decoration:none"><span>Photo Approvals</span><b>{{ number_format($pendingPhotoCount) }}</b></a>
                <a class="cc-kv" href="{{ route('admin.profile-photo-change-requests') }}" style="text-decoration:none"><span>Photo Change Requests</span><b>{{ number_format($pendingChangeCount) }}</b></a>
                <a class="cc-kv" href="{{ route('admin.payments') }}" style="text-decoration:none"><span>Verified Payments</span><b>{{ number_format($paymentsVerified) }}</b></a>
                <a class="cc-kv" href="{{ route('admin.attendance') }}" style="text-decoration:none"><span>Attendance Hierarchy</span><b>Inspect &rarr;</b></a>
            </section>
        @endif

    </aside>
</div>
@endsection
