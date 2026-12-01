@extends('layouts.examiner-portal', ['title' => 'Live Scanner'])

@section('examiner-content')
<style>
    .scanner-layout { display:grid; gap:14px; }
    .connection-strip { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px; padding:9px 4px 12px; border-bottom:1px solid var(--line); }
    .connection-left { display:flex; align-items:center; gap:9px; min-width:0; }
    .connection-dot { width:8px; height:8px; border-radius:999px; background:var(--line-2); }
    .connection-strip.online .connection-dot { background:var(--emerald); }
    .connection-strip.slow .connection-dot, .connection-strip.pending .connection-dot { background:var(--amber); }
    .connection-strip.offline .connection-dot, .connection-strip.server-down .connection-dot { background:var(--red); }
    .connection-label { display:block; font-weight:900; color:var(--ink); font-size:13px; }
    .connection-sub { display:block; margin-top:1px; font-size:12px; color:var(--ink-3); line-height:1.35; }
    .scanner-panel { overflow:hidden; background:#fff; border:1px solid var(--line); border-radius:12px; max-width:100%; }
    .scanner-stage { position:relative; min-height:clamp(390px, 62dvh, 580px); background:rgba(235,241,255,.18); overflow:hidden; display:grid; place-items:center; width:100%; }
    .scanner-stage video, .scanner-stage canvas { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; object-position:center; }
    .scanner-idle { position:relative; z-index:3; color:var(--ink-3); text-align:center; padding:10px 12px; max-width:300px; border-radius:10px; background:rgba(255,255,255,.86); font-size:13px; line-height:1.5; }
    .scan-frame { position:relative; z-index:2; width:min(390px, 78%); aspect-ratio:1; border:2px solid rgba(23,32,27,.72); border-radius:16px; box-shadow:0 0 0 999px rgba(23,32,27,.12); pointer-events:none; overflow:hidden; }
    .scan-frame::after { content:""; position:absolute; left:10%; right:10%; top:12%; height:2px; border-radius:999px; background:rgba(85,117,101,.72); opacity:0; }
    .scanner-stage[data-state="active"] .scan-frame::after,
    .scanner-stage[data-state="scanning"] .scan-frame::after { opacity:1; animation:scanLine 2.2s ease-in-out infinite; }
    .scanner-stage[data-state="starting"] .scan-frame { border-color:rgba(138,117,85,.68); }
    .scanner-stage[data-state="verifying"] .scan-frame { border-color:var(--emerald); }
    .scanner-live { position:absolute; z-index:4; top:14px; left:14px; display:none; align-items:center; gap:7px; padding:6px 9px; border-radius:999px; background:rgba(255,255,255,.9); color:var(--ink); border:1px solid rgba(23,32,27,.12); font-size:11px; font-weight:900; }
    .scanner-live::before { content:""; width:7px; height:7px; border-radius:999px; background:var(--emerald); animation:livePulse 1.5s ease-in-out infinite; }
    .scanner-stage[data-state="active"] .scanner-live,
    .scanner-stage[data-state="scanning"] .scanner-live,
    .scanner-stage[data-state="verifying"] .scanner-live { display:flex; }
    .scan-frame.detected { border-color:var(--emerald); box-shadow:0 0 0 999px rgba(85,117,101,.1), 0 0 0 5px rgba(85,117,101,.1); }
    .scanner-controls { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; padding:12px; border-top:1px solid var(--line); background:var(--bg); }
    .scanner-state { color:var(--ink-3); font-size:13px; line-height:1.45; max-width:520px; }
    .latest-result { display:grid; gap:9px; }
    .latest-result strong { font-size:16px; }
    .lr-card { border:1px solid var(--line); border-left:4px solid var(--navy); border-radius:11px; padding:12px 13px; background:#fff; display:grid; gap:9px; }
    .lr-card.approved { border-left-color:var(--emerald); background:rgba(85,117,101,.045); }
    .lr-card.duplicate { border-left-color:var(--amber); background:rgba(138,117,85,.045); }
    .lr-card.rejected { border-left-color:var(--red); background:rgba(138,91,91,.045); }
    .lr-directive { font-size:12px; font-weight:700; line-height:1.4; padding:6px 9px; border-radius:7px; background:rgba(255,255,255,.78); border:1px solid rgba(0,0,0,.06); }
    .recent-scan-list { display:grid; gap:8px; margin-top:16px; padding-top:14px; border-top:1px solid var(--line); }
    .rs-filter-row { display:flex; gap:5px; flex-wrap:wrap; margin:4px 0 2px; }
    .rs-pill { padding:4px 9px; border-radius:999px; border:1px solid var(--line); background:var(--bg); color:var(--ink-3); font-size:11px; font-weight:800; cursor:pointer; }
    .rs-pill.active { background:var(--navy); border-color:var(--navy); color:#fff; }
    .rs-search { width:100%; min-height:33px; padding:0 10px; border:1px solid var(--line); border-radius:8px; font-size:12px; background:#fff; color:var(--ink); box-sizing:border-box; }
    .rs-feed { display:grid; gap:7px; max-height:480px; overflow-y:auto; padding-right:2px; }
    .recent-scan-item { display:grid; gap:6px; padding:10px 11px; border:1px solid var(--line); border-left:3px solid var(--line-2); border-radius:10px; background:#fff; min-width:0; }
    .recent-scan-item.is-approved { border-left-color:var(--emerald); }
    .recent-scan-item.is-duplicate { border-left-color:var(--amber); }
    .recent-scan-item.is-rejected { border-left-color:var(--red); }
    .recent-scan-item[hidden] { display:none; }
    .recent-scan-top { display:flex; justify-content:space-between; align-items:flex-start; gap:6px; flex-wrap:wrap; }
    .recent-scan-top strong { color:var(--ink); font-size:13px; overflow-wrap:break-word; word-break:normal; }
    .recent-scan-meta { color:var(--ink-3); font-size:11.5px; overflow-wrap:break-word; word-break:normal; }
    .rs-dir-pill { display:inline-flex; align-items:center; gap:4px; padding:2px 7px; border-radius:5px; font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.04em; background:var(--bg); border:1px solid var(--line); color:var(--ink-2); }
    .rs-dir-pill.entry { background:rgba(51,71,95,.07); color:var(--navy); border-color:rgba(51,71,95,.18); }
    .rs-dir-pill.exit  { background:rgba(85,117,101,.09); color:var(--emerald); border-color:rgba(85,117,101,.24); }
    .result-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px 12px; margin-top:8px; }
    .result-grid span { color:var(--ink-3); font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.08em; }
    .result-grid b { display:block; color:var(--ink); margin-top:2px; overflow-wrap:break-word; word-break:normal; }
    .pending-panel { display:none; margin-top:11px; border:1px solid var(--line-2); border-radius:12px; background:var(--bg-2); padding:11px; color:var(--ink-2); font-size:13px; }
    .pending-panel.show { display:grid; gap:8px; }
    .pending-panel b { color:var(--amber); }
    .scanner-control-hidden { display:none !important; }
    .scanner-checks { display:none; margin:0 0 10px; }
    .scanner-checks summary { color:var(--ink-3); cursor:pointer; font-size:12px; font-weight:800; }
    .scanner-diagnostics { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:7px; margin-top:8px; }
    .scanner-diagnostic { min-width:0; padding:8px 4px; border-bottom:1px solid var(--line); }
    .scanner-diagnostic span { display:block; color:var(--ink-3); font-size:9px; font-weight:900; letter-spacing:.08em; text-transform:uppercase; }
    .scanner-diagnostic b { display:block; margin-top:2px; color:var(--ink); font-size:11px; overflow-wrap:break-word; word-break:normal; }
    .scanner-diagnostic.ok b { color:var(--emerald); }
    .scanner-diagnostic.warn b { color:var(--amber); }
    .scanner-diagnostic.error b { color:var(--red); }
    .verify-overlay { position:fixed; inset:0; z-index:1000; padding:14px; background:rgba(23,32,27,.58); overflow-x:hidden; overflow-y:auto; -webkit-overflow-scrolling:touch; overscroll-behavior:contain; display:block; }
    .verify-overlay[hidden] { display:none; }
    .verify-document { position:relative; isolation:isolate; width:min(760px,100%); min-height:0; margin:0 auto; border-radius:16px; border:1px solid var(--result-border); background:var(--result-bg); color:#291f16; overflow:visible; display:block; box-shadow:0 18px 48px rgba(0,0,0,.18); }
    .verify-document::before { content:""; position:absolute; inset:112px 12px 72px; z-index:-1; background-image:url('{{ $brandingLogoUrl }}'); background-repeat:no-repeat; background-position:center 42%; background-size:min(520px,84%); opacity:.08; pointer-events:none; }
    .verify-document.approved { --result-bg:#f4f7f5; --result-border:#c7d3cc; --result-accent:#557565; --result-soft:#e8efeb; }
    .verify-document.rejected { --result-bg:#f8f4f4; --result-border:#d9c6c6; --result-accent:#8a5b5b; --result-soft:#f0e8e8; }
    .verify-document.duplicate { --result-bg:#f8f6f1; --result-border:#d8cfbf; --result-accent:#8a7555; --result-soft:#efebe2; }
    .verify-top { display:grid; gap:12px; padding:24px 18px 12px; align-items:center; justify-items:center; text-align:center; border-bottom:1px solid rgba(0,0,0,.06); background:rgba(255,255,255,.42); }
    .verify-brand-head { display:flex; align-items:center; justify-content:center; gap:13px; min-width:0; }
    .verify-brand-logo { width:clamp(68px,10vw,86px); height:clamp(68px,10vw,86px); object-fit:contain; flex:0 0 auto; }
    .verify-brand-copy { min-width:0; text-align:left; }
    .verify-brand-copy strong { display:block; color:#2f241b; font-size:clamp(17px,3vw,23px); letter-spacing:-.02em; }
    .verify-brand-copy span { display:block; margin-top:3px; color:#806b59; font-size:11px; font-weight:800; }
    .verify-decision-line { display:flex; align-items:center; justify-content:center; gap:10px; flex-wrap:wrap; }
    .verify-close-mini { position:absolute; top:12px; right:12px; min-height:36px; padding:0 12px; border-radius:999px; border:1px solid rgba(0,0,0,.08); background:rgba(255,255,255,.84); color:#4c2f1d; font-size:12px; font-weight:900; }
    .verify-label { color:#806b59; text-transform:uppercase; letter-spacing:.12em; font-weight:900; font-size:10px; }
    .verify-status { margin:2px 0 0; color:var(--result-accent); font-size:clamp(32px, 7vw, 52px); line-height:.95; font-weight:950; letter-spacing:-.04em; }
    .verify-message { margin:5px auto 0; color:#6f5a49; font-size:15px; line-height:1.45; max-width:520px; }
    .verify-body { padding:0 18px 16px; display:grid; gap:14px; align-content:start; }
    .verify-student { display:grid; gap:12px; justify-items:center; text-align:center; padding:15px 0; border-bottom:1px solid rgba(0,0,0,.06); }
    .verify-photo-wrap { position:relative; width:clamp(96px, 26vw, 128px); height:clamp(96px, 26vw, 128px); border-radius:9999px; overflow:hidden; display:grid; place-items:center; background:var(--result-accent); color:#fff; border:1px solid var(--result-border); box-shadow:inset 0 0 0 4px rgba(255,255,255,.72); font-size:32px; font-weight:950; }
    .verify-photo { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; object-position:center; border-radius:inherit; display:block; }
    .verify-photo[hidden] { display:none; }
    .verify-photo-initials { position:relative; z-index:0; }
    .verify-name { margin:0; font-size:clamp(22px,5vw,34px); line-height:1.04; color:#3a2415; overflow-wrap:break-word; word-break:normal; }
    .verify-meta { margin-top:5px; color:#806b59; font-weight:800; }
    .verify-section { display:grid; gap:8px; padding:12px 0; border-bottom:1px solid rgba(0,0,0,.055); }
    .verify-section h4 { margin:0; color:#4c2f1d; font-size:12px; text-transform:uppercase; letter-spacing:.08em; }
    .verify-details { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:7px; }
    @media (max-width: 580px) {
        .verify-details { grid-template-columns:repeat(2,minmax(0,1fr)); }
    }
    @media (max-width: 360px) {
        .verify-details { grid-template-columns:1fr; }
        .verify-actions { grid-template-columns:1fr; }
    }
    @media (max-width: 480px) {
        .verify-brand-head { flex-direction: column; text-align: center; }
        .verify-brand-copy { text-align: center; }
    }
    .verify-detail { padding:9px 4px; border-bottom:1px solid rgba(0,0,0,.045); min-width:0; }
    .verify-detail.is-primary { border-left:3px solid var(--result-accent); background:rgba(255,255,255,.5); padding-left:10px; }
    .verify-detail.is-primary b { font-size:15px; }
    .verify-detail span { display:block; color:#806b59; font-size:9px; text-transform:uppercase; letter-spacing:.08em; font-weight:900; }
    .verify-detail b { display:block; margin-top:3px; color:#4c2f1d; font-size:13px; overflow-wrap:break-word; word-break:normal; }
    .verify-actions { position:sticky; bottom:0; display:grid; grid-template-columns:1fr 1fr; gap:9px; padding:14px 18px calc(18px + env(safe-area-inset-bottom)); border-top:1px solid rgba(0,0,0,.06); background:rgba(255,255,255,.9); backdrop-filter:blur(10px); border-radius:0 0 16px 16px; }
    .verify-actions button, .verify-actions a { min-height:46px; border-radius:13px; border:1px solid rgba(0,0,0,.08); background:#fff; color:#4c2f1d; display:inline-flex; align-items:center; justify-content:center; text-decoration:none; font-weight:900; font-size:14px; }
    .verify-actions a { background:var(--result-accent); color:#fff; border-color:var(--result-accent); }
    @keyframes scanLine { 0%,100% { top:12%; } 50% { top:86%; } }
    @keyframes livePulse { 0%,100% { opacity:.45; } 50% { opacity:1; } }
    @media (min-width:980px) { .scanner-layout { grid-template-columns:minmax(0,1fr) 320px; align-items:start; } .scanner-stage { min-height:560px; } .scanner-diagnostics { grid-template-columns:repeat(4,minmax(0,1fr)); } }
    /* Session banners */
    .sess-banner { border-radius:12px; padding:14px 16px; margin-bottom:14px; display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; }
    .sess-banner.active { background:rgba(85,117,101,.08); border:1px solid rgba(85,117,101,.24); }
    .sess-banner.idle { background:rgba(95,112,130,.04); border:1px solid var(--line); }
    .sess-banner-label { font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.09em; color:var(--emerald); margin-bottom:4px; }
    .sess-banner.idle .sess-banner-label { color:var(--ink-3); }
    .sess-banner-course { font-size:15px; font-weight:900; color:var(--ink); line-height:1.2; }
    .sess-banner-meta { font-size:12px; color:var(--ink-3); margin-top:3px; line-height:1.4; }
    .sess-banner-idle-title { font-size:14px; font-weight:800; color:var(--ink-2); margin-bottom:4px; }
    .sess-banner-idle-text { font-size:13px; color:var(--ink-3); line-height:1.5; }
    .ex-ops-strip { display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); border:1px solid var(--line); border-radius:12px; background:#fff; overflow:hidden; margin-bottom:14px; }
    .ex-ops-cell { padding:11px 14px; border-right:1px solid var(--line); min-width:0; }
    .ex-ops-cell:last-child { border-right:none; }
    .ex-ops-label { font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.08em; color:var(--ink-4); }
    .ex-ops-val { font-family:'JetBrains Mono',monospace; font-size:19px; font-weight:800; color:var(--ink); margin-top:2px; line-height:1.15; }
    .ex-ops-sub { font-size:11px; color:var(--ink-3); margin-top:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .sess-att-pills { display:flex; flex-wrap:wrap; gap:6px; margin-top:8px; }
    .sess-att-pill { font-size:11px; font-weight:700; color:var(--ink-2); background:rgba(255,255,255,.82); border:1px solid var(--line); padding:3px 9px; border-radius:999px; font-family:'JetBrains Mono',monospace; }
    @media (max-width:760px) { .ex-ops-strip { grid-template-columns:repeat(2, minmax(0, 1fr)); } .ex-ops-cell:nth-child(2) { border-right:none; } .ex-ops-cell:nth-child(-n+2) { border-bottom:1px solid var(--line); } }
    @media (max-width:640px) { .scanner-stage { min-height:420px; } .scan-frame { width:min(320px,78%); } .scanner-controls { align-items:stretch; } .scanner-controls > div { width:100%; } .scanner-controls .ex-action { flex:1 1 auto; } .verify-overlay { padding:8px 8px max(18px, env(safe-area-inset-bottom)); } .verify-document { min-height:0; border-radius:20px; margin:0 auto; } .verify-document::before { background-size:min(390px,92%); background-position:center 38%; opacity:.06; } .verify-top { padding:50px 14px 10px; } .verify-brand-head { gap:10px; } .verify-brand-copy strong { font-size:17px; } .verify-body { padding:12px 14px; } .verify-details { grid-template-columns:repeat(2,minmax(0,1fr)); } .verify-actions { padding:10px 14px calc(14px + env(safe-area-inset-bottom)); grid-template-columns:1fr; border-radius:0 0 20px 20px; } }
    @media (max-width:390px) { .verify-details { grid-template-columns:1fr; } .verify-brand-head { align-items:flex-start; } .verify-brand-logo { width:62px; height:62px; } }
</style>

<div class="ex-page-head" style="align-items:flex-end;gap:12px;flex-wrap:wrap">
    <div>
        <div class="cx-eyebrow">Invigilation Operations Overview</div>
        <h1 class="ex-title">Scanner &amp; Invigilation Desk</h1>
        <p class="ex-subtitle">Manage your active hall session, monitor examination progress, resolve verification exceptions, and scan candidate QR Access IDs.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="ex-action secondary" href="{{ route('examiner.today-exams') }}" style="min-height:36px">Today's Papers</a>
        <a class="ex-action secondary" href="{{ route('examiner.assessments') }}" style="min-height:36px">Examinations Directory</a>
        <a class="ex-action secondary" href="{{ route('examiner.student-records') }}" style="min-height:36px">Candidate Records</a>
    </div>
</div>

@php
    $aCounts = $assessmentCounts ?? ['today' => ($todaysExams ?? collect())->count(), 'upcoming' => 0, 'completed' => 0, 'total' => ($assignedAssessments ?? collect())->count()];
    $sessSum = $activeSessionSummary ?? null;
    $tTotals = $todayTotals ?? ['eligible' => 0, 'verified' => 0, 'yet_to_verify' => 0, 'submitted' => 0];
@endphp
<div class="ex-ops-strip" aria-label="Examiner operations summary">
    <div class="ex-ops-cell">
        <div class="ex-ops-label">Assigned Schedule</div>
        <div class="ex-ops-val">{{ $aCounts['today'] }} <span style="font-size:11.5px;font-weight:700;color:var(--ink-3)">today</span></div>
        <div class="ex-ops-sub">{{ $aCounts['upcoming'] }} upcoming &middot; {{ $aCounts['total'] }} total</div>
    </div>
    <div class="ex-ops-cell">
        <div class="ex-ops-label">{{ $sessSum ? 'Active Paper Check-ins' : 'Today Verified Progress' }}</div>
        <div class="ex-ops-val" style="color:var(--navy)">
            {{ $sessSum ? $sessSum['checked_in'] : $tTotals['verified'] }}
            <span style="font-size:12px;font-weight:700;color:var(--ink-4)">/ {{ $sessSum ? $sessSum['eligible'] : $tTotals['eligible'] }}</span>
        </div>
        <div class="ex-ops-sub">
            {{ $sessSum ? ($sessSum['absent'] . ' awaiting gate entry') : ($tTotals['yet_to_verify'] . ' candidates yet to verify') }}
        </div>
    </div>
    @php $topSessElapsed = $activeTimeStatus?->hasElapsed() ?? (($activeTimetable['operational_state'] ?? '') === 'ended'); @endphp
    <div class="ex-ops-cell">
        <div class="ex-ops-label">{{ $sessSum ? 'Scripts Submitted' : 'Today Submitted' }}</div>
        <div class="ex-ops-val" style="color:var(--emerald)">{{ $sessSum ? $sessSum['submitted'] : $tTotals['submitted'] }}</div>
        <div class="ex-ops-sub">{{ $sessSum ? ($sessSum['writing'] . ($topSessElapsed ? ' unconfirmed exits (ended)' : ' currently writing')) : (($metrics['approved'] ?? 0) . ' cumulative approved') }}</div>
    </div>
    <div class="ex-ops-cell">
        <div class="ex-ops-label">Scans &amp; Exceptions</div>
        <div class="ex-ops-val">{{ $metrics['today'] ?? 0 }} <span style="font-size:11.5px;font-weight:700;color:var(--ink-3)">today</span></div>
        <div class="ex-ops-sub">{{ $metrics['duplicate'] ?? 0 }} repeat &middot; {{ $metrics['rejected'] ?? 0 }} rejected</div>
    </div>
</div>

@if(session('status'))
    <div style="background:rgba(85,117,101,.09);border:1px solid rgba(85,117,101,.28);color:var(--emerald);padding:11px 15px;border-radius:10px;margin-bottom:14px;font-size:13px;font-weight:700">
        &#10003; {{ session('status') }}
    </div>
@endif

@if($activeTimetable)
@php
    $activeState = $activeTimetable['operational_state'] ?? null;
    $activeClassification = $activeTimetable['scan_classification'] ?? null;
    $activeRelative = $activeTimeStatus?->relative_label ?? ($activeTimetable['relative_label'] ?? null);
    $activeElapsed = $activeTimeStatus?->hasElapsed() ?? ($activeState === 'ended');
@endphp
<div id="activeSessBanner" class="sess-banner active" style="border-left: 5px solid @if($activeState === 'early_scanning') var(--navy) @elseif($activeState === 'late_scanning') var(--amber) @elseif($activeState === 'in_progress') var(--emerald) @else var(--red) @endif">
    <div style="min-width:0;flex:1">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;flex-wrap:wrap">
            <div class="sess-banner-label">{{ $activeElapsed ? 'Window Ended (Close Session)' : 'Session Active' }} &mdash; <span id="sessionElapsed">computing elapsed time&hellip;</span></div>
            @if($activeState === 'early_scanning')
                <span class="ex-badge" style="background:rgba(51,71,95,.12);color:var(--navy);border:1px solid rgba(51,71,95,.25);font-size:11px;font-weight:700">{{ $activeRelative ?: 'Early Scanning Mode: Entry / Check-in' }}</span>
            @elseif($activeState === 'in_progress')
                <span class="ex-badge" style="background:rgba(85,117,101,.13);color:var(--emerald);border:1px solid rgba(85,117,101,.28);font-size:11px;font-weight:700">{{ $activeRelative ?: 'In Progress: Entry & Departure' }}</span>
            @elseif($activeState === 'late_scanning')
                <span class="ex-badge" style="background:rgba(166,118,59,.13);color:var(--amber);border:1px solid rgba(166,118,59,.28);font-size:11px;font-weight:700">{{ $activeRelative ?: 'Departure Grace: Exit Only' }}</span>
            @elseif($activeElapsed)
                <span class="ex-badge" style="background:rgba(138,91,91,.13);color:var(--red);border:1px solid rgba(138,91,91,.28);font-size:11px;font-weight:700">{{ $activeRelative ?: 'Scanning Window Closed' }}</span>
            @endif
        </div>
        <div class="sess-banner-course">{{ $activeTimetable['course_code'] }} &mdash; {{ $activeTimetable['course_title'] }}</div>
        @if(!empty($activeTimetable['examination_title']))
            <div style="font-size:11.5px;font-weight:700;color:var(--navy);margin-top:2px">
                Examination: {{ $activeTimetable['examination_title'] }}@if(!empty($activeTimetable['examination_reference'])) ({{ $activeTimetable['examination_reference'] }})@endif
            </div>
        @endif
        <div class="sess-banner-meta">
            {{ $activeTimetable['dept_name'] ?? '' }}
            @if(!empty($activeTimetable['level'])) &middot; Level {{ $activeTimetable['level'] }}@endif
            @if(!empty($activeTimetable['venue'])) &middot; {{ $activeTimetable['venue'] }}@endif
            @if(!empty($activeTimetable['start_time'])) &middot; {{ \Carbon\Carbon::parse($activeTimetable['start_time'])->format('g:i A') }}@endif
            @if(!empty($activeTimetable['end_time'])) &ndash; {{ \Carbon\Carbon::parse($activeTimetable['end_time'])->format('g:i A') }}@endif
        </div>
        @if($sessSum)
            <div class="sess-att-pills">
                <span class="sess-att-pill">Eligible: {{ $sessSum['eligible'] }}</span>
                <span class="sess-att-pill" style="color:var(--navy)">{{ $activeElapsed ? 'Was Present' : 'Checked In' }}: {{ $sessSum['checked_in'] }}</span>
                <span class="sess-att-pill" style="color:var(--amber)">{{ $activeElapsed ? 'Was Writing (No Exit)' : 'Writing' }}: {{ $sessSum['writing'] }}</span>
                <span class="sess-att-pill" style="color:var(--emerald)">Submitted: {{ $sessSum['submitted'] }}</span>
            </div>
        @endif
        @if($activeElapsed)
            <div style="margin-top:6px;font-size:12px;font-weight:700;color:var(--red);background:rgba(138,91,91,.09);padding:6px 10px;border-radius:6px;border:1px solid rgba(138,91,91,.24)">
                Operational window has ended. Scanning is closed; please end this session so it transitions cleanly to Session Audits.
            </div>
        @elseif($activeState === 'late_scanning')
            <div style="margin-top:6px;font-size:12px;font-weight:700;color:var(--amber);background:rgba(166,118,59,.1);padding:6px 10px;border-radius:6px;border:1px solid rgba(166,118,59,.24)">
                Notice: Regular entry is closed. Only departure scans for students who checked in earlier are permitted. New student entry is disabled.
            </div>
        @elseif($activeState === 'early_scanning')
            <div style="margin-top:6px;font-size:12px;font-weight:600;color:var(--navy);background:rgba(51,71,95,.08);padding:6px 10px;border-radius:6px;border:1px solid rgba(51,71,95,.2)">
                Notice: Early check-in window open. Scanning student QR passes records their check-in.
            </div>
        @endif
    </div>
    <div style="display:flex;gap:8px;flex-shrink:0;flex-wrap:wrap">
        <a class="ex-action secondary" href="{{ route('examiner.assessments.show', $activeTimetableId) }}">Workspace &amp; Roster</a>
        <a class="ex-action secondary" href="{{ route('examiner.today-exams') }}">Today's Schedule</a>
        <button type="button" id="stopSessBtn" class="ex-action secondary" style="border-color:var(--red);color:var(--red)">End Session</button>
    </div>
</div>
@else
<div id="noSessBanner" class="sess-banner idle">
    <div>
        <div class="sess-banner-idle-title">No active session selected</div>
        <div class="sess-banner-idle-text">Choose one of today's scheduled assessments below or visit Today's Assessments to open scanning.</div>
    </div>
    <a class="ex-action" href="{{ route('examiner.today-exams') }}" style="flex-shrink:0">Today's Assessments</a>
</div>
@endif

<div class="scanner-layout">
    <section>
        <div class="connection-strip" id="connectionStrip">
            <div class="connection-left">
                <span class="connection-dot"></span>
                <div>
                    <span class="connection-label" id="connectionLabel">Checking verification server…</span>
                    <span class="connection-sub" id="connectionSub">Approval requires a live server response.</span>
                </div>
            </div>
            <button class="ex-action secondary" type="button" id="retryPendingTop" style="display:none">Retry Verification</button>
        </div>
        <details class="scanner-checks">
            <summary>Scanner checks</summary>
            <div class="scanner-diagnostics" aria-label="Scanner diagnostics">
                <div class="scanner-diagnostic" id="diagLibrary"><span>Scanner</span><b>Checking reader...</b></div>
                <div class="scanner-diagnostic" id="diagCamera"><span>Camera</span><b>Waiting to start</b></div>
                <div class="scanner-diagnostic" id="diagServer"><span>Server</span><b>Checking connection...</b></div>
                <div class="scanner-diagnostic" id="diagScan"><span>Latest scan</span><b>Waiting for QR</b></div>
            </div>
        </details>
        <div class="scanner-panel">
            <div class="scanner-stage" id="scannerStage">
                <video id="scannerVideo" playsinline autoplay muted></video>
                <canvas id="scannerCanvas" hidden></canvas>
                <div class="scan-frame" aria-hidden="true"></div>
                <div class="scanner-live">Camera active</div>
                <div class="scanner-idle" id="scannerIdle">Camera is idle. Start the scanner and point it at an exam pass.</div>
            </div>
            <div class="scanner-controls">
                <div class="scanner-state" id="scannerState">
                    @if($activeTimetable)
                        Session active: {{ $activeTimetable['course_code'] }}. Hold the exam pass inside the frame.
                    @else
                        No active session. Select and start a session from Today's Assessments before scanning.
                    @endif
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    @if($activeTimetable)
                        <button class="ex-action" type="button" id="startScanner">Start Scanner</button>
                        <button class="ex-action secondary scanner-control-hidden" type="button" id="stopScanner">Stop Scanner</button>
                        <button class="ex-action secondary scanner-control-hidden" type="button" id="retryScanner">Restart Camera</button>
                    @else
                        <a class="ex-action" href="{{ route('examiner.today-exams') }}">Select Session</a>
                    @endif
                </div>
            </div>
        </div>
    </section>

    <aside class="ex-panel ex-section-pad">
        <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:10px"><h2 style="margin:0;font-size:18px">Latest Result</h2><a class="ex-action secondary" href="{{ route('examiner.scan-history') }}">History</a></div>
        <div id="latestResult" class="latest-result">
            <p class="ex-empty">No scan yet. Start the camera and point it at an exam pass QR code.</p>
        </div>
        <div class="pending-panel" id="pendingPanel">
            <b>Pending verification</b>
            <span id="pendingMessage">QR detected, but verification server is offline. This student is not verified yet.</span>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button class="ex-action" type="button" id="retryPending">Retry Verification</button>
                <button class="ex-action secondary" type="button" id="clearPending">Clear Pending</button>
            </div>
        </div>
        <div class="recent-scan-list" aria-label="Recent scans">
            <div style="display:flex;justify-content:space-between;gap:10px;align-items:center">
                <h3 style="margin:0;font-size:14px;font-weight:900">Recent Scans <span id="recentCountChip" style="font-size:11px;color:var(--ink-3);font-weight:700">({{ count($recentRows ?? []) }})</span></h3>
                <a class="ex-action secondary" href="{{ route('examiner.scan-history') }}" style="min-height:28px;padding:0 10px;font-size:11.5px">Full History &rarr;</a>
            </div>
            <div class="rs-filter-row" role="group" aria-label="Filter recent scans">
                <button type="button" class="rs-pill active" data-rs-filter="all">All</button>
                <button type="button" class="rs-pill" data-rs-filter="exceptions">Exceptions</button>
                <button type="button" class="rs-pill" data-rs-filter="entry">Entry</button>
                <button type="button" class="rs-pill" data-rs-filter="exit">Exit</button>
            </div>
            <input type="search" id="rsSearchInput" class="rs-search" placeholder="Search name, matric, or course..." aria-label="Filter recent scans">
            @if(!empty($recentExceptions))
                <div style="padding:8px 10px;border:1px solid rgba(138,91,91,.24);border-left:3px solid var(--red);border-radius:8px;background:rgba(138,91,91,.045);font-size:11.5px;color:var(--ink-2)">
                    <strong style="color:var(--red);display:block;margin-bottom:2px">{{ count($recentExceptions) }} Recent Exception{{ count($recentExceptions) === 1 ? '' : 's' }}</strong>
                    @foreach(array_slice($recentExceptions, 0, 2) as $exc)
                        <div style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                            <a href="{{ $exc['detail_url'] }}" style="color:var(--ink);font-weight:700;text-decoration:none">{{ $exc['student'] }}</a>
                            ({{ $exc['course_code'] ?? 'Pass' }}) &mdash; {{ $exc['rejection_reason'] ? ucwords(str_replace('_', ' ', $exc['rejection_reason'])) : ($exc['direction_label'] ?? $exc['decision']) }}
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="rs-feed" id="recentScanList">
            @forelse(($recentRows ?? []) as $row)
                @php
                    $photoPath = $row['profile_photo_path'] ?? null;
                    $photoUrl = $photoPath ? '/photo-thumb/' . ltrim($photoPath, '/') : null;
                    $initials = strtoupper(substr($row['student'] ?? 'ST', 0, 2));
                    $dec = strtoupper((string) ($row['decision'] ?? 'REJECTED'));
                    $dir = strtolower((string) ($row['direction'] ?? ''));
                    $cardState = in_array($dec, ['APPROVED', 'SUBMITTED'], true)
                        ? 'is-approved'
                        : (in_array($dec, ['DUPLICATE', 'ALREADY_SUBMITTED'], true) ? 'is-duplicate' : 'is-rejected');
                    $outcomePrefix = match($dec) {
                        'APPROVED', 'SUBMITTED' => '&#10003; ',
                        'DUPLICATE', 'ALREADY_SUBMITTED' => '&#9888; ',
                        default => '&#10005; ',
                    };
                    $outcomeText = match($dec) {
                        'DUPLICATE' => 'ALREADY USED',
                        'APPROVED' => 'VERIFIED',
                        'SUBMITTED' => 'EXIT VERIFIED',
                        'ALREADY_SUBMITTED' => 'ALREADY SUBMITTED',
                        default => $dec,
                    };
                    $dirText = $row['direction_label'] ?? ($dir === 'exit' ? 'Exit / Submission' : ($dir === 'entry' ? 'Entry / Check-in' : ''));
                    $rejReason = ! empty($row['rejection_reason']) ? ucwords(str_replace('_', ' ', (string) $row['rejection_reason'])) : null;
                    $searchBlob = strtolower(trim(($row['student'] ?? '') . ' ' . ($row['matric_no'] ?? '') . ' ' . ($row['course_code'] ?? '') . ' ' . ($row['examination_reference'] ?? '')));
                @endphp
                <article class="recent-scan-item {{ $cardState }}"
                         data-decision="{{ $dec }}"
                         data-direction="{{ $dir }}"
                         data-search="{{ $searchBlob }}">
                    <div style="display:flex;align-items:center;gap:9px">
                        <div style="position:relative;width:32px;height:32px;border-radius:8px;background:var(--bg-2);border:1px solid var(--line);overflow:hidden;display:grid;place-items:center;font-size:10px;font-weight:800;color:var(--ink-2);flex-shrink:0">
                            <span>{{ $initials }}</span>
                            @if($photoUrl)
                                <img src="{{ $photoUrl }}" alt="{{ $row['student'] }}" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover" onerror="this.style.display='none'">
                            @endif
                        </div>
                        <div style="min-width:0;flex:1">
                            <strong style="display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:13px">{{ $row['student'] ?? 'Student unavailable' }}</strong>
                            <div class="recent-scan-meta mono" style="font-size:11px">
                                {{ $row['matric_no'] ?? 'No matric' }}@if(!empty($row['course_code'])) &middot; {{ $row['course_code'] }}@endif @if(!empty($row['examination_reference'])) &middot; {{ $row['examination_reference'] }}@endif
                            </div>
                        </div>
                    </div>
                    <div class="recent-scan-top">
                        <div style="display:flex;gap:5px;align-items:center;flex-wrap:wrap">
                            <span class="ex-badge {{ $dec }}">{!! $outcomePrefix !!}{{ $outcomeText }}</span>
                            @if($dirText)
                                <span class="rs-dir-pill {{ $dir === 'exit' ? 'exit' : ($dir === 'entry' ? 'entry' : '') }}">{{ $dirText }}</span>
                            @endif
                        </div>
                        <span class="recent-scan-meta mono" style="font-size:10.5px">{{ $row['time'] ?? 'No time' }}</span>
                    </div>
                    @if($rejReason)
                        <div style="font-size:11.5px;color:var(--red);font-weight:700">Reason: {{ $rejReason }}</div>
                    @endif
                    <div style="display:flex;gap:6px;flex-wrap:wrap">
                        @if(! empty($row['detail_url']))
                            <a class="ex-action secondary" href="{{ $row['detail_url'] }}" style="min-height:26px;padding:0 8px;font-size:11px">Inspect</a>
                        @endif
                        @if(! empty($row['student_url']))
                            <a class="ex-action secondary" href="{{ $row['student_url'] }}" style="min-height:26px;padding:0 8px;font-size:11px">Candidate</a>
                        @endif
                    </div>
                </article>
            @empty
                <p class="ex-empty" id="recentEmptyState">No recent scans yet.</p>
            @endforelse
            </div>
        </div>
    </aside>
</div>

<div class="verify-overlay" id="verifyOverlay" hidden role="dialog" aria-modal="true" aria-labelledby="verifyStatus">
    <article class="verify-document duplicate" id="verifyDocument">
        <button class="verify-close-mini" type="button" id="verifyCloseTop">Continue</button>
        <div class="verify-top">
            <div class="verify-brand-head">
                <img class="verify-brand-logo" src="{{ $brandingLogoUrl }}" alt="{{ $brandingInstitutionName }} logo">
                <div class="verify-brand-copy">
                    <strong>{{ $brandingSystemName }} Exam Access Verification</strong>
                    <span>{{ $brandingInstitutionName }}</span>
                </div>
            </div>
        </div>
        <div class="verify-body">
            <section class="verify-student">
                <div class="verify-photo-wrap" aria-hidden="true">
                    <span class="verify-photo-initials" id="verifyInitials">ST</span>
                    <img class="verify-photo" id="verifyPhoto" alt="Student photo" hidden>
                </div>
                <div class="safe">
                    <h3 class="verify-name" id="verifyName">Student unavailable</h3>
                    <div class="verify-meta" id="verifyMatric">Unavailable</div>
                </div>
            </section>
            <section class="verify-section">
                <h4>Exam access</h4>
                <div class="verify-details">
                    <div class="verify-detail is-primary"><span>Course / Paper</span><b id="verifyCourse">Course not assigned yet</b></div>
                    <div class="verify-detail is-primary"><span>Hall / Venue</span><b id="verifyVenue">Hall not assigned yet</b></div>
                    <div class="verify-detail"><span>Exam Date</span><b id="verifyExamDate">Timetable not assigned yet</b></div>
                    <div class="verify-detail"><span>Exam Time</span><b id="verifyExamTime">Timetable not assigned yet</b></div>
                    <div class="verify-detail"><span>Session</span><b id="verifySession">Not available</b></div>
                    <div class="verify-detail"><span>Timetable</span><b id="verifyTimetable">Not assigned yet</b></div>
                    <div class="verify-detail"><span>Type</span><b id="verifyAssessmentType">Exam</b></div>
                </div>
            </section>
            <div style="text-align:center;padding:14px 0;border-bottom:1px solid rgba(0,0,0,.055)">
                <div class="verify-label">Verification Result</div>
                <div class="verify-decision-line">
                    <h2 class="verify-status" id="verifyStatus">ALREADY USED</h2>
                    <span class="ex-badge DUPLICATE" id="verifyBadge">ALREADY USED</span>
                </div>
                <p class="verify-message" id="verifyMessage">This exam pass has already been scanned.</p>
                <p id="verifyActionHint" style="display:none;margin:8px auto 0;font-size:13px;font-weight:700;max-width:460px;line-height:1.45;padding:8px 12px;border-radius:8px;background:rgba(0,0,0,.04)"></p>
            </div>
            <section class="verify-section">
                <h4>Student and clearance</h4>
                <div class="verify-details">
                    <div class="verify-detail"><span>Department</span><b id="verifyDepartment">Not available</b></div>
                    <div class="verify-detail"><span>Level</span><b id="verifyLevel">Not available</b></div>
                    <div class="verify-detail"><span>Faculty</span><b id="verifyFaculty">Not available</b></div>
                    <div class="verify-detail"><span>Payment</span><b id="verifyPayment">Not verified</b></div>
                    <div class="verify-detail"><span>Pass Status</span><b id="verifyQrStatus">Not available</b></div>
                    <div class="verify-detail"><span>Seat</span><b id="verifySeat">Not assigned yet</b></div>
                </div>
            </section>
            <section class="verify-section">
                <h4>Scan record</h4>
                <div class="verify-details">
                    <div class="verify-detail"><span>Decision</span><b id="verifyDecision">Not available</b></div>
                    <div class="verify-detail"><span>Timestamp</span><b id="verifyTime">Not available</b></div>
                    <div class="verify-detail"><span>Examiner</span><b id="verifyExaminer">Not available</b></div>
                    <div class="verify-detail"><span>Record</span><b id="verifyTrace">Not available</b></div>
                    <div class="verify-detail"><span>Scan Count</span><b id="verifyCount">0</b></div>
                </div>
            </section>
        </div>
        <div class="verify-actions">
            <button type="button" id="verifyClose">Continue Scanning</button>
            <a href="{{ route('examiner.scan-history') }}" id="verifyReviewLink">Review</a>
        </div>
    </article>
</div>

{{-- Today's Assessments (Grouped by Examination Arrangement) --}}
@if(($todaysExams ?? collect())->isNotEmpty())
<section style="margin-top:22px">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px">
        <h2 style="margin:0;font-size:15px;font-weight:900;color:var(--ink)">Today's Examination Papers</h2>
        <a class="ex-action secondary" href="{{ route('examiner.today-exams') }}">Open Today's Schedule</a>
    </div>
    @php $dashTodayGroups = $todaysExams->groupBy(fn ($e) => !empty($e->examination_id) ? ('exam_' . $e->examination_id) : 'standalone'); @endphp
    <div style="display:grid;gap:14px">
        @foreach($dashTodayGroups as $dtKey => $dtItems)
            @php $dtFirst = $dtItems->first(); @endphp
            <div style="background:#fff;border:1px solid var(--line);border-radius:12px;overflow:hidden">
                <div style="padding:10px 14px;background:var(--bg);border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">
                    <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap">
                        @if($dtKey !== 'standalone')
                            @if(!empty($dtFirst->examination_reference))
                                <span class="mono" style="font-size:10.5px;font-weight:800;padding:2px 7px;border-radius:5px;background:rgba(51,71,95,.09);color:var(--navy)">{{ $dtFirst->examination_reference }}</span>
                            @endif
                            <strong style="font-size:13px;color:var(--ink)">{{ $dtFirst->examination_title ?? 'Examination' }}</strong>
                        @else
                            <strong style="font-size:13px;color:var(--ink)">Standalone Papers Today</strong>
                        @endif
                    </div>
                    <span style="font-size:11px;color:var(--ink-3)">{{ $dtItems->count() }} paper{{ $dtItems->count() === 1 ? '' : 's' }}</span>
                </div>
                @foreach($dtItems as $exam)
                    @php
                        $isActive = ($activeTimetableId ?? null) == $exam->id;
                        $typeLabel = match($exam->assessment_type ?? 'exam') { 'test' => 'Test', 'makeup' => 'Make-up', default => 'Exam' };
                        $timeStr = substr($exam->start_time ?? '', 0, 5) . ($exam->end_time ? ' – ' . substr($exam->end_time, 0, 5) : '');
                        $ttStat = ($attendanceStatsByTimetable ?? [])[$exam->id] ?? ['enrolled' => 0, 'checked_in' => 0, 'submitted' => 0];
                        $scanCount = (int) (($scanCountsByTimetable ?? collect())->get($exam->id, 0));
                        $canStartNow = isset($exam->time_status) && $exam->time_status->can_start_session;
                        $remCount = $ttStat['enrolled'] > 0 ? max(0, $ttStat['enrolled'] - $ttStat['checked_in']) : 0;
                    @endphp
                    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:12px 14px;border-bottom:1px solid var(--line);{{ $isActive ? 'background:rgba(85,117,101,.05);box-shadow:inset 3px 0 0 var(--emerald)' : '' }}">
                        <div style="flex:1;min-width:200px">
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:3px">
                                <strong class="mono" style="font-size:13.5px;font-weight:900;color:var(--navy)">{{ $exam->course_code }}</strong>
                                <span style="font-size:10.5px;font-weight:700;color:var(--ink-4)">{{ $typeLabel }}</span>
                                @if($isActive)<span class="ex-badge APPROVED" style="font-size:9.5px;padding:2px 7px">&#9679; Active</span>@endif
                                @if(isset($exam->time_status))<span style="font-size:11px;font-weight:700;color:{{ $exam->time_status->isOperational() ? 'var(--emerald)' : ($exam->time_status->isHistorical() ? 'var(--ink-4)' : 'var(--ink-3)') }}">&middot; {{ $exam->time_status->relative_label ?: $exam->time_status->badge_label }}</span>@endif
                            </div>
                            <div style="font-size:12.5px;font-weight:700;color:var(--ink);margin-bottom:2px">{{ $exam->course_title ?? 'Assessment' }}</div>
                            <div style="font-size:11.5px;color:var(--ink-3)">
                                {{ $timeStr }} &middot; {{ $exam->venue }}
                                &middot; <strong>{{ $ttStat['checked_in'] }}/{{ $ttStat['enrolled'] }}</strong> verified
                                ({{ $remCount }} remaining) &middot; {{ $ttStat['submitted'] }} submitted
                            </div>
                        </div>
                        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;flex-shrink:0">
                            @if($scanCount > 0)
                                <a class="ex-action secondary" href="{{ route('examiner.assessments.export', ['timetableId' => $exam->id]) }}" style="font-size:11px;min-height:32px;padding:0 10px">Export</a>
                            @endif
                            <a class="ex-action secondary" href="{{ route('examiner.assessments.show', $exam->id) }}" style="font-size:11px;min-height:32px;padding:0 10px">Workspace &rarr;</a>
                            @if(!$isActive && $canStartNow)
                                <button type="button" class="ex-action js-dash-start-sess" data-ttid="{{ $exam->id }}" style="font-size:11.5px;min-height:32px;padding:0 12px">Start Session</button>
                            @elseif(!$isActive)
                                <a class="ex-action secondary" href="{{ route('examiner.today-exams') }}" style="font-size:11px;min-height:32px;padding:0 10px">Today's Exams</a>
                            @else
                                <span style="font-size:11px;font-weight:800;color:var(--emerald)">Scanning Active</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
</section>
@else
<section style="margin-top:20px;padding:14px;border:1px solid var(--line);border-radius:12px;background:var(--bg-2)">
    <p style="margin:0;font-size:13px;color:var(--ink-3)">No assessments scheduled for today. <a href="{{ route('examiner.today-exams') }}" style="color:var(--navy);font-weight:700">Check schedule</a></p>
</section>
@endif

{{-- Upcoming Assigned Assessments (Grouped by Examination Arrangement) --}}
@php
    $todayIds = ($todaysExams ?? collect())->pluck('id')->all();
    $upcomingAssigned = ($assignedAssessments ?? collect())
        ->reject(fn($ex) => in_array((int) $ex->id, array_map('intval', $todayIds), true));
@endphp
<section style="margin-top:20px">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px">
        <h2 style="margin:0;font-size:15px;font-weight:900;color:var(--ink)">Upcoming &amp; Other Assigned Papers</h2>
        <a href="{{ route('examiner.assessments') }}" style="font-size:11.5px;color:var(--navy);font-weight:700;text-decoration:none">{{ ($assignedAssessments ?? collect())->count() }} total assigned &rarr;</a>
    </div>
    @if($upcomingAssigned->isEmpty() && ($assignedAssessments ?? collect())->isEmpty())
        <div class="ex-empty">
            <strong>No papers assigned yet</strong>
            Assessments appear here once the examination office assigns your invigilator account.
        </div>
    @elseif($upcomingAssigned->isEmpty())
        <div style="padding:12px 14px;border:1px solid var(--line);border-radius:12px;background:var(--bg-2)">
            <p style="margin:0;font-size:12px;color:var(--ink-3)">All of your assigned papers are listed in Today's Examination Papers above.</p>
        </div>
    @else
        @php $dashUpGroups = $upcomingAssigned->groupBy(fn ($e) => !empty($e->examination_id) ? ('exam_' . $e->examination_id) : 'standalone'); @endphp
        <div style="display:grid;gap:14px">
            @foreach($dashUpGroups as $duKey => $duItems)
                @php $duFirst = $duItems->first(); @endphp
                <div style="background:#fff;border:1px solid var(--line);border-radius:12px;overflow:hidden">
                    <div style="padding:9px 14px;background:var(--bg);border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">
                        <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap">
                            @if($duKey !== 'standalone')
                                @if(!empty($duFirst->examination_reference))
                                    <span class="mono" style="font-size:10.5px;font-weight:800;padding:2px 7px;border-radius:5px;background:rgba(51,71,95,.09);color:var(--navy)">{{ $duFirst->examination_reference }}</span>
                                @endif
                                <strong style="font-size:13px;color:var(--ink)">{{ $duFirst->examination_title ?? 'Examination' }}</strong>
                            @else
                                <strong style="font-size:13px;color:var(--ink)">Standalone Assigned Papers</strong>
                            @endif
                        </div>
                        <span style="font-size:11px;color:var(--ink-3)">{{ $duItems->count() }} paper{{ $duItems->count() === 1 ? '' : 's' }}</span>
                    </div>
                    @foreach($duItems as $exam)
                        @php
                            $typeLabel = match($exam->assessment_type ?? 'exam') { 'test' => 'Test', 'makeup' => 'Make-up', default => 'Exam' };
                            $timeStr = substr((string)($exam->start_time ?? ''), 0, 5) . (!empty($exam->end_time) ? ' – ' . substr((string) $exam->end_time, 0, 5) : '');
                            $dateStr = !empty($exam->exam_date) ? \Illuminate\Support\Carbon::parse($exam->exam_date)->format('D, d M Y') : 'Date not set';
                            $studentCount = (int) ($exam->student_count ?? 0);
                        @endphp
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:11px 14px;border-bottom:1px solid var(--line)">
                            <div style="flex:1;min-width:200px">
                                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:2px">
                                    <strong class="mono" style="font-size:13px;font-weight:900;color:var(--navy)">{{ $exam->course_code ?? '—' }}</strong>
                                    <span style="font-size:10px;font-weight:700;color:var(--ink-4)">{{ $typeLabel }}</span>
                                </div>
                                <div style="font-size:12px;color:var(--ink-2);font-weight:700;margin-bottom:2px">{{ $exam->course_title ?? 'Course title not set' }}</div>
                                <div style="font-size:11px;color:var(--ink-3)">
                                    {{ $dateStr }}
                                    @if($timeStr) &middot; {{ $timeStr }} @endif
                                    @if(!empty($exam->venue)) &middot; {{ $exam->venue }} @endif
                                    @if($studentCount > 0) &middot; {{ $studentCount }} eligible @endif
                                </div>
                            </div>
                            <a href="{{ route('examiner.assessments.show', $exam->id) }}" class="ex-action secondary" style="min-height:32px;padding:0 12px;font-size:11.5px;flex-shrink:0">Workspace &rarr;</a>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
</section>
@endsection

@push('scripts')
<script>
    const video = document.getElementById('scannerVideo');
    const canvas = document.getElementById('scannerCanvas');
    const stateText = document.getElementById('scannerState');
    const idleText = document.getElementById('scannerIdle');
    const latestResult = document.getElementById('latestResult');
    const startBtn = document.getElementById('startScanner');
    const stopBtn = document.getElementById('stopScanner');
    const retryBtn = document.getElementById('retryScanner');
    const scanFrame = document.querySelector('.scan-frame');
    const scannerStage = document.getElementById('scannerStage');
    const overlay = document.getElementById('verifyOverlay');
    const verifyDocument = document.getElementById('verifyDocument');
    let stream = null;
    let scanning = false;
    let lastPayload = '';
    let verifying = false;
    let lastScanAt = 0;
    let animationFrameId = null;
    let audioContext = null;
    let pendingRawPayload = '';
    let pendingQrData = null;
    let serverReachable = true;

    function setState(message, mode = null) {
        stateText.textContent = message;
        if (mode) scannerStage.dataset.state = mode;
    }
    function showScannerError(message, diagnostic = 'Error') {
        setState(message, 'error');
        setDiagnostic('diagCamera', diagnostic, 'error');
        setScannerControls('error');
        idleText.style.display = '';
    }
    function resetScannerError() {
        scanFrame.classList.remove('detected');
        setDiagnostic('diagScan', 'Waiting for QR');
    }
    function setDiagnostic(id, message, mode = '') {
        const element = document.getElementById(id);
        if (!element) return;
        element.className = `scanner-diagnostic ${mode}`;
        const b = element.querySelector('b');
        if (b) b.textContent = message;
    }
    function updateReaderDiagnostic() {
        const ready = typeof window.jsQR === 'function';
        setDiagnostic('diagLibrary', ready ? 'Reader ready' : 'Reader unavailable', ready ? 'ok' : 'error');
    }
    function setScannerControls(mode) {
        if (!scannerStage) return;
        scannerStage.dataset.state = mode;
        startBtn?.classList.toggle('scanner-control-hidden', mode === 'active');
        stopBtn?.classList.toggle('scanner-control-hidden', mode !== 'active');
        retryBtn?.classList.toggle('scanner-control-hidden', mode !== 'error');
    }
    function normalizeStatus(status) { return String(status || 'REJECTED').toUpperCase(); }
    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, character => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
        })[character]);
    }
    function statusTheme(status) {
        status = normalizeStatus(status);
        if (status === 'APPROVED' || status === 'CONFIRMED') return 'approved';
        if (status === 'SUBMITTED') return 'approved';
        if (status === 'ALREADY_SUBMITTED') return 'duplicate';
        if (status === 'DUPLICATE' || status === 'USED') return 'duplicate';
        return 'rejected';
    }
    function statusMessage(status) {
        const s = normalizeStatus(status);
        if (s === 'APPROVED' || s === 'CONFIRMED') return 'Student identity verified. Cleared for entry.';
        if (s === 'SUBMITTED') return 'Assessment submission recorded. Student may leave the hall.';
        if (s === 'ALREADY_SUBMITTED') return 'This student has already submitted their assessment.';
        if (s === 'DUPLICATE' || s === 'USED') return 'This exam pass has already been used. Possible duplicate entry — verify with admin.';
        if (s === 'ERROR') return 'The QR could not be verified right now. Please try again or contact admin.';
        return 'This QR could not be verified. Check the pass details below.';
    }
    function photoUrl(path) {
        if (!path || /^https?:\/\//i.test(path) || path.includes('..')) return '';
        return `/photo-thumb/${path.replace(/^\/+/, '').split('/').map(encodeURIComponent).join('/')}`;
    }
    function initialsFromName(name) {
        const parts = String(name || 'Student').trim().split(/\s+/).filter(Boolean).slice(0, 2);
        return (parts.map(part => part.charAt(0).toUpperCase()).join('') || 'ST');
    }
    function setConnection(mode, label, sub) {
        const strip = document.getElementById('connectionStrip');
        strip.className = `connection-strip ${mode}`;
        document.getElementById('connectionLabel').textContent = label;
        document.getElementById('connectionSub').textContent = sub;
        setDiagnostic('diagServer', label, mode === 'online' ? 'ok' : (mode === 'slow' || mode === 'pending' ? 'warn' : 'error'));
    }
    function setPending(rawData, qrData, message) {
        pendingRawPayload = rawData || '';
        pendingQrData = qrData || null;
        document.getElementById('pendingMessage').textContent = message;
        document.getElementById('pendingPanel').classList.add('show');
        document.getElementById('retryPendingTop').style.display = '';
        setConnection('pending', 'Pending verification', 'QR captured in memory only. Retry when the server is reachable.');
    }
    function clearPending() {
        pendingRawPayload = '';
        pendingQrData = null;
        document.getElementById('pendingPanel').classList.remove('show');
        document.getElementById('retryPendingTop').style.display = 'none';
        updateConnectionStatus();
    }
    function renderPendingResult(message) {
        latestResult.innerHTML = `
            <div class="ex-record">
                <div class="ex-record-top">
                    <strong>Pending Verification</strong>
                    <span class="ex-badge USED">PENDING</span>
                </div>
                <p class="ex-muted" style="margin:10px 0 0">${message}</p>
            </div>`;
    }
    async function updateConnectionStatus() {
        if (!navigator.onLine) {
            serverReachable = false;
            setConnection('offline', 'Offline — scans cannot be approved', 'Reconnect, then use Retry Verification for a pending QR.');
            return false;
        }
        const started = performance.now();
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 3500);
        try {
            const response = await fetch('/health', { signal: controller.signal, headers: { 'Accept': 'application/json' } });
            clearTimeout(timer);
            const slow = performance.now() - started > 1800;
            serverReachable = response.ok;
            if (!response.ok) {
                setConnection('server-down', 'Server unavailable — retry verification', 'The scanner can detect QR codes, but approval requires the server.');
                return false;
            }
            setConnection(slow ? 'slow' : 'online', slow ? 'Slow network — verification may take longer' : 'Online — verification server reachable', 'Server verification controls approval.');
            return true;
        } catch (_) {
            clearTimeout(timer);
            serverReachable = false;
            setConnection('server-down', 'Server unavailable — retry verification', 'This pass was not approved in this browser session. Retry when the server returns.');
            return false;
        }
    }
    function unlockAudio() {
        try {
            audioContext = audioContext || new (window.AudioContext || window.webkitAudioContext)();
            if (audioContext.state === 'suspended') audioContext.resume().catch(() => {});
        } catch (_) {}
    }
    function tone(freq, start, duration, gainValue = .045) {
        if (!audioContext) return;
        const osc = audioContext.createOscillator();
        const gain = audioContext.createGain();
        osc.type = 'sine';
        osc.frequency.value = freq;
        gain.gain.setValueAtTime(0.0001, audioContext.currentTime + start);
        gain.gain.exponentialRampToValueAtTime(gainValue, audioContext.currentTime + start + .02);
        gain.gain.exponentialRampToValueAtTime(0.0001, audioContext.currentTime + start + duration);
        osc.connect(gain).connect(audioContext.destination);
        osc.start(audioContext.currentTime + start);
        osc.stop(audioContext.currentTime + start + duration + .03);
    }
    function playResultSound(status) {
        try {
            unlockAudio();
            if (!audioContext) return;
            if (statusTheme(status) === 'approved') { tone(660, 0, .12); tone(880, .12, .18); return; }
            if (statusTheme(status) === 'duplicate') { tone(440, 0, .16); tone(440, .22, .16); return; }
            tone(220, 0, .18); tone(170, .18, .24);
        } catch (_) {}
    }
    async function requestCameraStream() {
        try {
            return await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: { ideal: 'environment' },
                    width: { ideal: 1280 },
                    height: { ideal: 720 }
                },
                audio: false
            });
        } catch (firstError) {
            setDiagnostic('diagCamera', 'Trying available camera', 'warn');
            return await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
        }
    }
    async function playVideoPreview() {
        video.setAttribute('playsinline', '');
        video.setAttribute('autoplay', '');
        video.muted = true;
        await Promise.race([
            video.play(),
            new Promise((_, reject) => setTimeout(() => reject(new Error('video_preview_timeout')), 5000))
        ]);
    }
    async function startScanner() {
        unlockAudio();
        resetScannerError();
        startBtn.disabled = true;
        startBtn.textContent = 'Starting...';
        try {
            if (typeof window.jsQR !== 'function') {
                throw new Error('scanner_library_unavailable');
            }
            if (!navigator.mediaDevices?.getUserMedia) {
                throw new Error('camera_api_unavailable');
            }
            if (!window.isSecureContext && !['localhost', '127.0.0.1'].includes(window.location.hostname)) {
                throw new Error('camera_requires_https');
            }
            stopScanner(false);
            setState('Camera starting. Waiting for permission...', 'starting');
            setDiagnostic('diagCamera', 'Requesting permission', 'warn');
            setScannerControls('starting');
            stream = await requestCameraStream();
            const [track] = stream.getVideoTracks();
            if (track?.applyConstraints) {
                track.applyConstraints({
                    advanced: [
                        { focusMode: 'continuous' },
                        { exposureMode: 'continuous' },
                        { whiteBalanceMode: 'continuous' }
                    ]
                }).catch(() => {});
            }
            video.srcObject = stream;
            await playVideoPreview();
            idleText.style.display = 'none';
            scanning = true;
            verifying = false;
            lastPayload = '';
            lastScanAt = 0;
            setState('Camera active, ready to scan.', 'active');
            setDiagnostic('diagCamera', 'Ready', 'ok');
            setDiagnostic('diagScan', 'Waiting for QR');
            setScannerControls('active');
            animationFrameId = requestAnimationFrame(tick);
        } catch (error) {
            stopScanner(false);
            const message = error?.message || '';
            if (message === 'scanner_library_unavailable') {
                setDiagnostic('diagLibrary', 'Reader unavailable', 'error');
                showScannerError('Scanner reader failed to load. Refresh the page and try again.', 'Reader unavailable');
            } else if (message === 'camera_api_unavailable') {
                showScannerError('Your browser does not support camera scanning.', 'Camera unsupported');
            } else if (message === 'camera_requires_https') {
                showScannerError('Camera access requires HTTPS on mobile browsers.', 'HTTPS required');
            } else if (message === 'video_preview_timeout') {
                showScannerError('Camera started, but the video preview could not play. Please try again.', 'Preview blocked');
            } else if (error?.name === 'NotAllowedError' || error?.name === 'SecurityError') {
                showScannerError('Camera permission was denied. Allow camera access in the browser, then restart.', 'Permission denied');
            } else if (error?.name === 'NotFoundError' || error?.name === 'OverconstrainedError') {
                showScannerError('No usable camera is available on this device.', 'Camera unavailable');
            } else {
                showScannerError('The camera could not start. Check browser permissions and try again.', 'Camera unavailable');
            }
        } finally {
            startBtn.disabled = false;
            startBtn.textContent = 'Start Scanner';
        }
    }
    function stopScanner(resetControls = true) {
        scanning = false;
        if (animationFrameId) {
            cancelAnimationFrame(animationFrameId);
            animationFrameId = null;
        }
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
            stream = null;
        }
        video.srcObject = null;
        verifying = false;
        scanFrame.classList.remove('detected');
        idleText.style.display = '';
        idleText.textContent = 'Scanner stopped. Start the camera when you are ready.';
        if (resetControls) setScannerControls('idle');
    }
    function tick() {
        if (!scanning || !video.videoWidth || !video.videoHeight) {
            if (scanning) animationFrameId = requestAnimationFrame(tick);
            return;
        }
        if (verifying || (performance.now() - lastScanAt) < 33) {
            animationFrameId = requestAnimationFrame(tick);
            return;
        }
        lastScanAt = performance.now();
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        const maxScanEdge = 1280;
        const scale = Math.min(1, maxScanEdge / Math.max(video.videoWidth, video.videoHeight));
        canvas.width = Math.max(320, Math.round(video.videoWidth * scale));
        canvas.height = Math.max(240, Math.round(video.videoHeight * scale));
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        const imageData = ctx.getImageData(0, 0, canvas.width, canvas.height);
        if (typeof window.jsQR !== 'function') {
            setState('QR reader could not load. Refresh the page and try again.');
            setDiagnostic('diagLibrary', 'Reader unavailable', 'error');
            stopScanner();
            return;
        }
        const code = window.jsQR(imageData.data, imageData.width, imageData.height, { inversionAttempts: 'attemptBoth' });
        if (code && code.data && code.data !== lastPayload) {
            lastPayload = code.data;
            verifying = true;
            scanFrame.classList.add('detected');
            setState('QR detected. Verifying with the server...', 'verifying');
            setDiagnostic('diagScan', 'QR detected. Checking...', 'warn');
            verifyQr(code.data);
        }
        animationFrameId = requestAnimationFrame(tick);
    }
    async function verifyQr(rawData) {
        let qrData;
        try {
            qrData = JSON.parse(rawData);
        } catch (_) {
            const result = { status: 'INVALID', display_status: 'Invalid QR', student: null, token_id: null, timestamp: new Date().toISOString(), reason: 'Invalid QR code.' };
            renderResult(result);
            prependRecentScan(result);
            showVerificationOverlay(result);
            playResultSound(result.status);
            setState('Invalid QR code. Waiting for another QR.');
            setDiagnostic('diagScan', 'Invalid QR code', 'error');
            verifying = false;
            scanFrame.classList.remove('detected');
            return;
        }
        const requiredFields = ['token_id', 'encrypted_payload', 'hmac_signature', 'session_id'];
        if (!qrData || typeof qrData !== 'object' || !requiredFields.every((field) => qrData[field])) {
            const result = { status: 'INVALID', display_status: 'Invalid QR', student: null, timestamp: new Date().toISOString(), reason: 'Invalid QR code.' };
            renderResult(result);
            prependRecentScan(result);
            showVerificationOverlay(result);
            playResultSound(result.status);
            setState('Invalid QR code. Waiting for another QR.');
            setDiagnostic('diagScan', 'Invalid QR code', 'error');
            verifying = false;
            scanFrame.classList.remove('detected');
            return;
        }
        if (!navigator.onLine) {
            const message = 'QR detected, but verification server is offline. This student is not verified yet.';
            setPending(rawData, qrData, message);
            renderPendingResult(message);
            setState(message);
            verifying = false;
            scanFrame.classList.remove('detected');
            return;
        }
        if (!serverReachable) await updateConnectionStatus();
        try {
            setDiagnostic('diagScan', 'Sending verification...', 'warn');
            const response = await fetch('/examiner/verify', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                body: JSON.stringify({ qr_data: qrData })
            });
            const result = await response.json().catch(() => ({
                status: 'ERROR',
                display_status: 'Error Verifying QR',
                student: null,
                timestamp: new Date().toISOString(),
                reason: 'The verification server returned an unreadable response.'
            }));
            if (response.status === 419) {
                result.status = 'ERROR';
                result.display_status = 'Error Verifying QR';
                result.reason = 'Session expired. Log in again.';
            } else if (response.status === 401 || response.status === 403) {
                result.status = 'ERROR';
                result.display_status = 'Error Verifying QR';
                result.reason = 'Examiner access required. Log in again.';
            } else if (!response.ok) {
                result.status = 'ERROR';
                result.display_status = 'Error Verifying QR';
                result.reason = result.message || result.reason || 'Verification could not be completed.';
            }
            renderResult(result);
            prependRecentScan(result);
            showVerificationOverlay(result);
            playResultSound(result.status);
            setState(result.reason || 'Verification complete. Close the result to scan another QR.');
            setDiagnostic('diagScan', `${decisionLabel(result.status)} response received`, statusTheme(result.status) === 'approved' ? 'ok' : 'warn');
            clearPending();
        } catch (_) {
            const message = 'Verification failed due to network/server issue. This pass was not approved by this browser request. Retry verification when online.';
            setPending(rawData, qrData, message);
            renderPendingResult(message);
            setState(message);
            setDiagnostic('diagScan', 'Verification request failed', 'error');
            verifying = false;
            scanFrame.classList.remove('detected');
        }
    }
    async function retryPendingVerification() {
        if (!pendingRawPayload || !pendingQrData) {
            setState('No pending QR to retry.');
            return;
        }
        const ok = await updateConnectionStatus();
        if (!ok) {
            setState('Verification server is still unavailable. Pending QR remains unverified.');
            return;
        }
        setState('Retrying pending QR with the verification server...');
        await verifyQr(pendingRawPayload);
    }
    function decisionPrefix(status) {
        const s = normalizeStatus(status);
        if (s === 'APPROVED' || s === 'CONFIRMED' || s === 'SUBMITTED') return '✓ ';
        if (s === 'DUPLICATE' || s === 'USED' || s === 'ALREADY_SUBMITTED') return '⚠ ';
        return '✕ ';
    }
    function renderResult(result) {
        const status = normalizeStatus(result.status);
        const theme = statusTheme(status);
        const label = result.display_status || decisionLabel(status);
        const prefix = decisionPrefix(status);
        const student = result.student || {};
        const access = result.exam_access || {};
        const dirLabel = result.direction_label || '';
        const actionMsg = status === 'APPROVED'
            ? 'Allow student entry into hall.'
            : (status === 'SUBMITTED'
                ? 'Script submission confirmed — exit permitted.'
                : (status === 'ALREADY_SUBMITTED'
                    ? 'Already submitted earlier — no action needed.'
                    : (status === 'DUPLICATE'
                        ? 'Already used pass — do not allow duplicate entry.'
                        : (result.message || friendlyAction(result.reason || '')))));
        const src = photoUrl(student.profile_photo_path);
        const initials = initialsFromName(student.full_name || 'Student');
        const links = [
            result.detail_url ? `<a class="ex-action secondary" href="${escapeHtml(result.detail_url)}" style="min-height:30px;padding:0 10px;font-size:11.5px">Inspect Record</a>` : '',
            result.student_url ? `<a class="ex-action secondary" href="${escapeHtml(result.student_url)}" style="min-height:30px;padding:0 10px;font-size:11.5px">Candidate</a>` : '',
        ].filter(Boolean).join('');

        latestResult.innerHTML = `
            <div class="lr-card ${theme}">
                <div class="ex-record-top">
                    <div style="display:flex;align-items:center;gap:8px;min-width:0">
                        <div style="position:relative;width:34px;height:34px;border-radius:8px;background:var(--bg-2);border:1px solid var(--line);overflow:hidden;display:grid;place-items:center;font-size:11px;font-weight:800;flex-shrink:0">
                            <span>${escapeHtml(initials)}</span>
                            ${src ? `<img src="${escapeHtml(src)}" alt="${escapeHtml(student.full_name || 'Student')}" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover" onerror="this.style.display='none'">` : ''}
                        </div>
                        <strong style="font-size:15px">${escapeHtml(prefix + label)}</strong>
                    </div>
                    <span class="ex-badge ${status}">${escapeHtml(prefix + label)}</span>
                </div>
                <div class="lr-directive">${escapeHtml(actionMsg)}</div>
                <div class="result-grid">
                    <div><span>Student</span><b>${escapeHtml(student.full_name || 'Student unavailable')}</b></div>
                    <div><span>Matric</span><b class="ex-mono">${escapeHtml(student.matric_no || 'Unavailable')}</b></div>
                    <div><span>Course / Exam</span><b>${escapeHtml([access.course_code, result.examination_reference].filter(Boolean).join(' · ') || 'Not assigned')}</b></div>
                    <div><span>Direction</span><b>${escapeHtml(dirLabel || 'Scan')}</b></div>
                    <div><span>Venue</span><b>${escapeHtml(access.venue || 'Not assigned')}</b></div>
                    <div><span>Time</span><b class="ex-mono">${escapeHtml(result.time_lagos || new Date(result.timestamp || Date.now()).toLocaleTimeString())}</b></div>
                </div>
                ${links ? `<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:2px">${links}</div>` : ''}
            </div>`;
    }

    function prependRecentScan(result) {
        const list = document.getElementById('recentScanList');
        if (!list) return;
        const empty = document.getElementById('recentEmptyState');
        if (empty) empty.remove();

        const dec = normalizeStatus(result.status);
        const dir = String(result.direction || '').toLowerCase();
        const student = result.student || {};
        const access = result.exam_access || {};
        const name = student.full_name || 'Student unavailable';
        const matric = student.matric_no || 'No matric';
        const course = access.course_code || '';
        const examRef = result.examination_reference || '';
        const cardState = (dec === 'APPROVED' || dec === 'SUBMITTED')
            ? 'is-approved'
            : ((dec === 'DUPLICATE' || dec === 'ALREADY_SUBMITTED') ? 'is-duplicate' : 'is-rejected');
        const outcomePrefix = decisionPrefix(dec);
        const outcomeText = dec === 'DUPLICATE' ? 'ALREADY USED' : (dec === 'APPROVED' ? 'VERIFIED' : (dec === 'SUBMITTED' ? 'EXIT VERIFIED' : dec));
        const src = photoUrl(student.profile_photo_path);
        const initials = initialsFromName(name);
        const rejText = (dec === 'REJECTED' && result.reason)
            ? `<div style="font-size:11.5px;color:var(--red);font-weight:700">Reason: ${escapeHtml(String(result.reason).replace(/_/g, ' '))}</div>`
            : '';

        const article = document.createElement('article');
        article.className = `recent-scan-item ${cardState}`;
        article.dataset.decision = dec;
        article.dataset.direction = dir;
        article.dataset.search = `${name} ${matric} ${course} ${examRef}`.toLowerCase();
        article.innerHTML = `
            <div style="display:flex;align-items:center;gap:9px">
                <div style="position:relative;width:32px;height:32px;border-radius:8px;background:var(--bg-2);border:1px solid var(--line);overflow:hidden;display:grid;place-items:center;font-size:10px;font-weight:800;color:var(--ink-2);flex-shrink:0">
                    <span>${escapeHtml(initials)}</span>
                    ${src ? `<img src="${escapeHtml(src)}" alt="${escapeHtml(name)}" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover" onerror="this.style.display='none'">` : ''}
                </div>
                <div style="min-width:0;flex:1">
                    <strong style="display:block;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;font-size:13px">${escapeHtml(name)}</strong>
                    <div class="recent-scan-meta mono" style="font-size:11px">${escapeHtml(matric)}${course ? ' · ' + escapeHtml(course) : ''}${examRef ? ' · ' + escapeHtml(examRef) : ''}</div>
                </div>
            </div>
            <div class="recent-scan-top">
                <div style="display:flex;gap:5px;align-items:center;flex-wrap:wrap">
                    <span class="ex-badge ${escapeHtml(dec)}">${escapeHtml(outcomePrefix + outcomeText)}</span>
                    ${result.direction_label ? `<span class="rs-dir-pill ${dir === 'exit' ? 'exit' : (dir === 'entry' ? 'entry' : '')}">${escapeHtml(result.direction_label)}</span>` : ''}
                </div>
                <span class="recent-scan-meta mono" style="font-size:10.5px">${escapeHtml(result.time_lagos || 'Just now')}</span>
            </div>
            ${rejText}
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                ${result.detail_url ? `<a class="ex-action secondary" href="${escapeHtml(result.detail_url)}" style="min-height:26px;padding:0 8px;font-size:11px">Inspect</a>` : ''}
                ${result.student_url ? `<a class="ex-action secondary" href="${escapeHtml(result.student_url)}" style="min-height:26px;padding:0 8px;font-size:11px">Candidate</a>` : ''}
            </div>`;
        list.prepend(article);
        const cards = list.querySelectorAll('.recent-scan-item');
        if (cards.length > 12) {
            for (let i = 12; i < cards.length; i++) cards[i].remove();
        }
        applyRecentScanFilters();
    }

    function applyRecentScanFilters() {
        const list = document.getElementById('recentScanList');
        if (!list) return;
        const activeBtn = document.querySelector('.rs-pill.active');
        const mode = activeBtn ? activeBtn.dataset.rsFilter : 'all';
        const q = (document.getElementById('rsSearchInput')?.value || '').trim().toLowerCase();
        let visibleCount = 0;

        list.querySelectorAll('.recent-scan-item').forEach((card) => {
            const dec = (card.dataset.decision || '').toUpperCase();
            const dir = (card.dataset.direction || '').toLowerCase();
            const blob = card.dataset.search || '';
            let matchMode = true;
            if (mode === 'exceptions') matchMode = ['REJECTED', 'DUPLICATE', 'ALREADY_SUBMITTED'].includes(dec);
            else if (mode === 'entry') matchMode = dir === 'entry';
            else if (mode === 'exit') matchMode = dir === 'exit';

            const matchSearch = !q || blob.includes(q);
            const show = matchMode && matchSearch;
            card.hidden = !show;
            if (show) visibleCount++;
        });
        const chip = document.getElementById('recentCountChip');
        if (chip) chip.textContent = `(${visibleCount})`;
    }

    document.querySelectorAll('.rs-pill').forEach((pill) => {
        pill.addEventListener('click', () => {
            document.querySelectorAll('.rs-pill').forEach((p) => p.classList.remove('active'));
            pill.classList.add('active');
            applyRecentScanFilters();
        });
    });
    document.getElementById('rsSearchInput')?.addEventListener('input', applyRecentScanFilters);
    function showVerificationOverlay(result) {
        const status = normalizeStatus(result.status);
        const label = result.display_status || decisionLabel(status);
        const theme = statusTheme(status);
        const student = result.student || {};
        const access = result.exam_access || {};
        verifyDocument.className = `verify-document ${theme}`;
        document.getElementById('verifyStatus').textContent = label;
        document.getElementById('verifyMessage').textContent = result.message || statusMessage(status);
        if (!result.message && result.reason && !['token_already_used'].includes(result.reason)) {
            document.getElementById('verifyMessage').textContent = friendlyReason(result.reason);
        }
        const displayName = student.full_name || 'Student unavailable';
        const photo = document.getElementById('verifyPhoto');
        document.getElementById('verifyInitials').textContent = initialsFromName(displayName);
        // Show the student's profile photo — never the verification selfie.
        // Fall back to the initials placeholder if no profile photo is on file.
        const src = photoUrl(student.profile_photo_path);
        if (src) {
            photo.hidden = false;
            photo.src = src;
            photo.onerror = () => { photo.hidden = true; photo.removeAttribute('src'); };
        } else {
            photo.hidden = true;
            photo.removeAttribute('src');
        }
        document.getElementById('verifyName').textContent = displayName;
        document.getElementById('verifyMatric').textContent = student.matric_no || 'Unavailable';
        const badge = document.getElementById('verifyBadge');
        badge.textContent = label;
        badge.className = `ex-badge ${status}`;
        document.getElementById('verifyDepartment').textContent = student.department || 'Not available';
        document.getElementById('verifyLevel').textContent = student.level || 'Not available';
        document.getElementById('verifyFaculty').textContent = student.faculty || 'Not available';
        document.getElementById('verifySession').textContent = access.session || 'Not available';
        document.getElementById('verifyPayment').textContent = access.payment_status || 'Not verified';
        document.getElementById('verifyQrStatus').textContent = passStatusLabel(result.token_status || status);
        document.getElementById('verifyCourse').textContent = [access.course_code, access.course_title].filter(Boolean).join(' · ') || 'Course not assigned yet';
        document.getElementById('verifyExamDate').textContent = access.exam_date || 'Timetable not assigned yet';
        document.getElementById('verifyExamTime').textContent = [access.start_time, access.end_time].filter(Boolean).join(' - ') || 'Timetable not assigned yet';
        document.getElementById('verifyVenue').textContent = access.venue || 'Hall not assigned yet';
        document.getElementById('verifySeat').textContent = access.seat_number || 'Not assigned yet';
        document.getElementById('verifyTimetable').textContent = access.timetable_status || 'Not assigned yet';
        document.getElementById('verifyAssessmentType').textContent = assessmentTypeLabel(access.assessment_type);
        document.getElementById('verifyDecision').textContent = label;
        document.getElementById('verifyTime').textContent = new Date(result.timestamp || Date.now()).toLocaleString();
        document.getElementById('verifyExaminer').textContent = result.examiner || @json($examiner['full_name'] ?? 'Examiner');
        document.getElementById('verifyCount').textContent = result.scan_count || 0;
        document.getElementById('verifyTrace').textContent = result.trace_id ? `#${result.trace_id}` : 'Not available';
        document.getElementById('verifyReviewLink').href = result.detail_url || `{{ route('examiner.scan-history') }}${result.trace_id ? '?highlight=' + encodeURIComponent(result.trace_id) : ''}`;
        const actionHint = document.getElementById('verifyActionHint');
        if (actionHint) {
            if (status === 'APPROVED') {
                actionHint.textContent = 'Allow student entry. Scan next student when ready.';
                actionHint.style.color = 'var(--result-accent)';
            } else if (status === 'SUBMITTED') {
                actionHint.textContent = 'Submission recorded. Student may exit the hall.';
                actionHint.style.color = 'var(--result-accent)';
            } else if (status === 'ALREADY_SUBMITTED') {
                actionHint.textContent = 'Already submitted. No further action needed.';
                actionHint.style.color = '#8a7555';
            } else if (status === 'DUPLICATE') {
                actionHint.textContent = 'Do not allow entry. Contact admin if this is unexpected.';
                actionHint.style.color = '#8a7555';
            } else {
                actionHint.textContent = friendlyAction(result.reason || '');
                actionHint.style.color = '#8a5b5b';
            }
            actionHint.style.display = 'block';
        }
        overlay.hidden = false;
        overlay.scrollTop = 0;
    }
    function passStatusLabel(value) {
        const normalized = normalizeStatus(value);
        if (normalized === 'UNUSED' || normalized === 'ACTIVE') return 'Generated / Unused';
        if (normalized === 'USED' || normalized === 'DUPLICATE') return 'Used';
        if (normalized === 'REVOKED') return 'Unavailable';
        if (normalized === 'APPROVED') return 'Approved';
        return normalized;
    }
    function decisionLabel(status) {
        const normalized = normalizeStatus(status);
        if (normalized === 'APPROVED') return 'Verified';
        if (normalized === 'SUBMITTED') return 'Submission Confirmed';
        if (normalized === 'ALREADY_SUBMITTED') return 'Already Submitted';
        if (normalized === 'DUPLICATE' || normalized === 'USED') return 'Already Used';
        if (normalized === 'INVALID') return 'Invalid QR';
        if (normalized === 'ERROR') return 'Error Verifying QR';
        return 'Rejected';
    }
    function assessmentTypeLabel(type) {
        if (!type) return 'Exam';
        const map = { exam: 'Exam', test: 'Test', makeup: 'Make-up Test' };
        return map[String(type).toLowerCase()] || String(type);
    }
    function friendlyAction(reason) {
        const actions = {
            invalid_format: 'Ask student to show their QR from the student portal.',
            token_not_found: 'Ask student to show their original QR from the student portal.',
            tampered_token: 'Do not allow entry. Report to admin.',
            token_record_mismatch: 'Do not allow entry. Report to admin immediately.',
            invalid_session: 'Ask student to generate a new QR pass for this session.',
            identity_mismatch: 'Do not allow entry. Verify student identity manually.',
            course_mismatch: 'Student is scanning the wrong course QR. Ask them to select the correct course.',
            payment_not_verified: 'Student must pay school fees first. Direct them to the bursar.',
            course_not_assigned: 'Contact admin — student may not be assigned to this exam.',
            older_qr_format: 'Ask student to generate a new course QR pass from their portal.',
            token_revoked: 'This pass has been revoked. Contact admin before allowing entry.',
            invalid_status: 'Contact admin — this pass has an invalid state.',
            wrong_session: 'Direct student to their correct exam hall. Do not allow entry here.',
            wrong_examiner: 'You are not assigned to this assessment. Contact the admin.',
            no_active_session: 'Go to Today\'s Assessments and start a session before scanning.',
            outside_time_window: 'Scanning is only permitted within 60 minutes of the scheduled exam window.',
            verification_failed: 'Try scanning again. If the issue persists, contact admin.',
            submission_confirmed: 'Submission recorded. Student may leave the hall.',
            already_submitted: 'Student already submitted. No action needed.',
            not_checked_in_for_submission: 'Student has not checked in. Do not allow exit without admin confirmation.'
        };
        return actions[reason] || 'Do not allow entry without admin confirmation.';
    }
    function friendlyReason(reason) {
        const messages = {
            invalid_format: 'This is not a valid exam pass.',
            invalid_session: 'This exam pass is not valid for the active exam session.',
            tampered_token: 'This exam pass could not be verified.',
            identity_mismatch: 'This QR does not match the student or course.',
            course_mismatch: 'This QR does not match the student or course.',
            course_not_assigned: 'This course is not assigned to the student.',
            payment_not_verified: 'A verified session payment could not be confirmed.',
            older_qr_format: 'This QR was generated using an older format. Please generate a new course QR pass.',
            token_not_found: 'This exam pass could not be found.',
            token_revoked: 'This exam pass is unavailable.',
            invalid_status: 'This exam pass is unavailable.',
            no_active_session: 'No active exam session. Start a session from Today\'s Assessments.',
            outside_time_window: 'This scan was attempted outside the scheduled exam hours.',
            verification_failed: 'The QR could not be verified right now. Please try again.'
        };
        return messages[reason] || String(reason || 'Verification failed. Access denied.');
    }
    function closeOverlay() {
        overlay.hidden = true;
        verifying = false;
        lastPayload = '';
        scanFrame.classList.remove('detected');
        if (scanning) setState('Camera active, ready to scan.', 'active');
    }
    startBtn?.addEventListener('click', startScanner);
    stopBtn?.addEventListener('click', () => { stopScanner(); setState('Camera stopped. Start again when ready.', 'idle'); });
    retryBtn?.addEventListener('click', startScanner);
    document.getElementById('retryPending')?.addEventListener('click', retryPendingVerification);
    document.getElementById('retryPendingTop')?.addEventListener('click', retryPendingVerification);
    document.getElementById('clearPending')?.addEventListener('click', clearPending);
    window.addEventListener('online', updateConnectionStatus);
    window.addEventListener('offline', updateConnectionStatus);
    document.getElementById('verifyClose')?.addEventListener('click', closeOverlay);
    document.getElementById('verifyCloseTop')?.addEventListener('click', closeOverlay);
    overlay?.addEventListener('click', event => { if (event.target === overlay) closeOverlay(); });
    window.addEventListener('keydown', event => {
        if (event.key === 'Escape' && overlay && !overlay.hidden) closeOverlay();
    });
    window.addEventListener('beforeunload', stopScanner);
    setInterval(updateConnectionStatus, 15000);
    window.addEventListener('cernix:scanner-ready', updateReaderDiagnostic);
    window.addEventListener('load', updateReaderDiagnostic);
    if (scannerStage) {
        updateReaderDiagnostic();
        setScannerControls('idle');
        scannerStage.dataset.state = 'idle';
        updateConnectionStatus();
    }

    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('autostart') === '1' && startBtn) {
        setTimeout(function() {
            startScanner().catch(function() {});
        }, 300);
    }

    // Session stop button — two-step inline confirm (no browser confirm())
    const stopSessBtn = document.getElementById('stopSessBtn');
    if (stopSessBtn) {
        stopSessBtn.addEventListener('click', function() {
            if (stopSessBtn.dataset.confirming) return;
            stopSessBtn.dataset.confirming = '1';
            var origText = stopSessBtn.textContent;
            stopSessBtn.textContent = 'End session?';
            stopSessBtn.style.opacity = '.7';

            var yesBtn = document.createElement('button');
            yesBtn.type = 'button';
            yesBtn.textContent = 'Yes, End';
            yesBtn.className = stopSessBtn.className;
            yesBtn.style.cssText = 'background:var(--red);border-color:var(--red);color:#fff;margin-left:6px';

            var cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.textContent = 'Cancel';
            cancelBtn.className = stopSessBtn.className;
            cancelBtn.style.cssText = 'margin-left:4px;opacity:.7';

            stopSessBtn.after(cancelBtn);
            stopSessBtn.after(yesBtn);

            cancelBtn.addEventListener('click', function() {
                stopSessBtn.textContent = origText;
                stopSessBtn.style.opacity = '';
                delete stopSessBtn.dataset.confirming;
                yesBtn.remove(); cancelBtn.remove();
            });

            yesBtn.addEventListener('click', async function() {
                yesBtn.disabled = true; cancelBtn.remove();
                stopSessBtn.textContent = 'Ending...';
                stopSessBtn.style.opacity = '';
                try {
                    await fetch('{{ route('examiner.scan-session.stop') }}', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    });
                } catch (_) {}
                location.reload();
            });
        });
    }

    // Inline start session from Today's Assessments cards on dashboard
    document.querySelectorAll('.js-dash-start-sess').forEach(btn => {
        btn.addEventListener('click', async function() {
            const ttid = this.dataset.ttid;
            if (!ttid) return;
            this.disabled = true;
            this.textContent = 'Starting...';
            try {
                const res = await fetch('{{ route('examiner.scan-session.start') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({ timetable_id: parseInt(ttid, 10) })
                });
                const payload = await res.json().catch(() => ({}));
                if (res.ok && payload.success) {
                    window.location.href = '{{ route('examiner.dashboard') }}?autostart=1';
                    return;
                }
            } catch (_) {}
            window.location.href = '{{ route('examiner.today-exams') }}';
        });
    });

    // Elapsed time display for active session
    const elapsedEl = document.getElementById('sessionElapsed');
    if (elapsedEl) {
        const sessionStart = new Date();
        function updateElapsed() {
            const mins = Math.floor((Date.now() - sessionStart.getTime()) / 60000);
            elapsedEl.textContent = mins < 1 ? 'just started' : mins + ' min' + (mins !== 1 ? 's' : '') + ' elapsed';
        }
        updateElapsed();
        setInterval(updateElapsed, 30000);
    }
</script>
@endpush
