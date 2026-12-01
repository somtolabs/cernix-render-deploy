@extends('layouts.admin-control')

@section('admin-title', 'Attendance & Verification')

@section('admin-content')
@php
    $tab = $activeTab ?? 'hierarchy';
    $activeDept = trim((string) ($filters['department'] ?? ''));
    $activeLevel = trim((string) ($filters['level'] ?? ''));

    $baseQuery = array_filter([
        'session_id'   => $selectedSessionId ?: null,
        'timetable_id' => $selectedTimetableId ?: null,
        'department'   => $activeDept ?: null,
        'level'        => $activeLevel ?: null,
        'status'       => $filters['status'] ?? null,
        'q'            => $filters['q'] ?? null,
    ], fn ($v) => $v !== null && $v !== '');

    $verSum = $verificationData['overall_summary'] ?? [
        'total_scans' => 0, 'approved_scans' => 0, 'entry_scans' => 0,
        'exit_scans' => 0, 'repeated_scans' => 0, 'rejected_scans' => 0, 'total_students' => 0,
    ];
    $assOverview = $assessmentOverview ?? ['assessments' => [], 'totals' => ['assessments' => 0, 'eligible' => 0, 'present' => 0, 'submitted' => 0]];
    $pct = ($summary['total_present'] > 0)
        ? round(($summary['submitted'] / $summary['total_present']) * 100)
        : 0;
@endphp

<style>
    .att-header-actions { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }

    /* Workspace Navigation Tabs */
    .att-ws-tabs {
        display:flex; gap:6px; flex-wrap:wrap; align-items:center;
        margin-bottom:14px; border-bottom:1px solid var(--line); padding-bottom:10px;
    }
    .att-ws-tab {
        display:inline-flex; align-items:center; gap:6px;
        min-height:36px; padding:0 13px; border-radius:8px;
        font-size:12.5px; font-weight:800; text-decoration:none;
        color:var(--ink-2); background:#fff; border:1px solid var(--line);
        transition:border-color .14s, background .14s, color .14s;
    }
    .att-ws-tab:hover { border-color:var(--navy); color:var(--navy); }
    .att-ws-tab.active { background:var(--navy); color:#fff; border-color:var(--navy); }
    .att-ws-count {
        font-family:'JetBrains Mono',monospace; font-size:10.5px; opacity:.82;
    }

    /* Breadcrumb trail */
    .att-crumb {
        display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;
        padding:10px 14px; margin-bottom:14px; border-radius:10px;
        background:#fff; border:1px solid var(--line); font-size:12.5px;
    }
    .att-crumb-trail { display:flex; align-items:center; gap:6px; flex-wrap:wrap; min-width:0; }
    .att-crumb-link { color:var(--navy); font-weight:700; text-decoration:none; }
    .att-crumb-link:hover { text-decoration:underline; }
    .att-crumb-sep { color:var(--ink-4); }
    .att-crumb-current { font-weight:800; color:var(--ink); }

    /* Filter Bar */
    .att-filter-bar {
        background:#fff; border:1px solid var(--line); border-radius:12px;
        padding:14px 16px; margin-bottom:14px;
    }
    .att-filter-grid {
        display:grid; grid-template-columns:repeat(12, minmax(0, 1fr));
        gap:10px; align-items:flex-end;
    }
    .att-fg { display:grid; gap:4px; min-width:0; }
    .att-fg.col-sess  { grid-column:span 3; }
    .att-fg.col-exam  { grid-column:span 4; }
    .att-fg.col-dept  { grid-column:span 3; }
    .att-fg.col-lvl   { grid-column:span 2; }
    .att-fg.col-st    { grid-column:span 3; }
    .att-fg.col-q     { grid-column:span 6; }
    .att-fg.col-act   { grid-column:span 3; display:flex; gap:8px; }
    .att-fg label {
        font-size:10px; font-weight:800; text-transform:uppercase;
        letter-spacing:.08em; color:var(--ink-4);
    }
    .att-select, .att-input {
        width:100%; min-height:38px; padding:0 10px;
        border:1px solid var(--line-2); border-radius:8px;
        background:#fff; color:var(--ink); font-size:12.5px; box-sizing:border-box;
    }
    .att-select:focus, .att-input:focus { outline:none; border-color:var(--navy); }

    /* Compact Grouped Metrics Strip */
    .att-kpi-grid {
        display:grid; grid-template-columns:repeat(4, minmax(0, 1fr));
        border:1px solid var(--line); border-radius:12px; overflow:hidden;
        background:#fff; margin-bottom:14px;
    }
    .att-kpi-cell {
        padding:12px 14px; border-right:1px solid var(--line); min-width:0;
    }
    .att-kpi-cell:last-child { border-right:0; }
    .att-kpi-lbl {
        display:block; font-size:10px; font-weight:900; text-transform:uppercase;
        letter-spacing:.08em; color:var(--ink-4);
    }
    .att-kpi-val {
        display:block; margin-top:4px; font-size:21px; font-weight:900;
        line-height:1.05; font-family:'JetBrains Mono',monospace; color:var(--navy);
    }
    .att-kpi-val.emerald { color:var(--emerald); }
    .att-kpi-val.amber { color:var(--amber); }
    .att-kpi-sub { display:block; margin-top:3px; font-size:11px; color:var(--ink-3); }

    /* Inline Progress Bar */
    .att-mini-track {
        width:100%; max-width:96px; height:5px; border-radius:999px;
        background:var(--line); overflow:hidden; display:inline-block; vertical-align:middle;
    }
    .att-mini-fill { height:100%; background:var(--emerald); border-radius:999px; }

    /* Level Tabs Ribbon inside Selected Dept */
    .att-level-tabs {
        display:flex; gap:6px; flex-wrap:wrap; margin-bottom:14px;
        padding:10px 12px; background:#fff; border:1px solid var(--line); border-radius:10px;
    }
    .att-level-tab {
        display:inline-flex; align-items:center; gap:6px;
        padding:5px 11px; border-radius:8px; font-size:12px; font-weight:700;
        border:1px solid var(--line); background:var(--bg); color:var(--ink-2);
        text-decoration:none; white-space:nowrap;
    }
    .att-level-tab:hover { border-color:var(--navy); color:var(--navy); }
    .att-level-tab.active { background:var(--navy); color:#fff; border-color:var(--navy); }

    /* Clean Institutional Tables (Desktop) + Structured Cards (Mobile) */
    .att-panel {
        background:#fff; border:1px solid var(--line); border-radius:12px;
        overflow:hidden; margin-bottom:14px;
    }
    .att-panel-head {
        display:flex; justify-content:space-between; align-items:center;
        gap:10px; flex-wrap:wrap; padding:12px 16px;
        border-bottom:1px solid var(--line); background:var(--bg);
    }
    .att-panel-head h2 { margin:0; font-size:13px; font-weight:900; color:var(--ink); }
    .att-panel-head span { font-size:11.5px; color:var(--ink-3); }

    .att-table-wrap { overflow-x:auto; }
    .att-table { width:100%; border-collapse:collapse; font-size:12.5px; }
    .att-table th {
        text-align:left; padding:10px 14px; font-size:10px; font-weight:900;
        text-transform:uppercase; letter-spacing:.08em; color:var(--ink-4);
        border-bottom:1px solid var(--line); background:#fff; white-space:nowrap;
    }
    .att-table td {
        padding:11px 14px; border-bottom:1px solid var(--line);
        vertical-align:middle; color:var(--ink);
    }
    .att-table tr:last-child td { border-bottom:0; }
    .att-table tr:hover td { background:rgba(245,245,242,.5); }

    .att-stu-cell { display:flex; align-items:center; gap:10px; min-width:0; }
    .att-stu-avatar {
        width:34px; height:34px; border-radius:999px; background:var(--navy); color:#fff;
        display:grid; place-items:center; font-size:11px; font-weight:800; flex-shrink:0;
        overflow:hidden; position:relative;
    }
    .att-stu-avatar img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .att-stu-name { font-weight:800; font-size:13px; color:var(--ink); display:block; overflow-wrap:anywhere; }
    .att-stu-matric { font-family:'JetBrains Mono',monospace; font-size:11px; color:var(--navy); font-weight:700; }

    .att-lvl-chip {
        display:inline-flex; align-items:center; padding:3px 8px; border-radius:6px;
        background:var(--bg); border:1px solid var(--line-2); font-size:11px; font-weight:700;
        color:var(--ink-2); text-decoration:none; font-family:'JetBrains Mono',monospace;
    }
    .att-lvl-chip:hover { border-color:var(--navy); color:var(--navy); }

    .att-badge {
        display:inline-flex; align-items:center; padding:3px 8px; border-radius:999px;
        font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.04em; white-space:nowrap;
    }
    .att-badge.submitted, .att-badge.APPROVED { background:rgba(85,117,101,.13); color:var(--emerald); }
    .att-badge.checked_in, .att-badge.DUPLICATE { background:rgba(138,117,85,.13); color:var(--amber); }
    .att-badge.flagged, .att-badge.REJECTED { background:rgba(138,91,91,.13); color:var(--red); }
    .att-badge.not_checked_in { background:rgba(51,71,95,.07); color:var(--ink-3); }

    /* Mobile Directory / Hierarchy Responsive Conversion */
    @media (max-width: 960px) {
        .att-fg.col-sess, .att-fg.col-exam, .att-fg.col-dept { grid-column:span 6; }
        .att-fg.col-lvl, .att-fg.col-st { grid-column:span 6; }
        .att-fg.col-q { grid-column:span 8; }
        .att-fg.col-act { grid-column:span 4; }
        .att-kpi-grid { grid-template-columns:repeat(2, minmax(0, 1fr)); }
        .att-kpi-cell:nth-child(2n) { border-right:0; }
        .att-kpi-cell { border-bottom:1px solid var(--line); }
        .att-kpi-cell:nth-last-child(-n+2) { border-bottom:0; }
    }
    @media (max-width: 720px) {
        .att-table-responsive thead { display:none; }
        .att-table-responsive,
        .att-table-responsive tbody,
        .att-table-responsive tr,
        .att-table-responsive td { display:block; width:100%; box-sizing:border-box; }
        .att-table-responsive tr {
            padding:12px 14px; border-bottom:1px solid var(--line);
            display:grid; gap:7px;
        }
        .att-table-responsive td {
            border:0; padding:0; display:flex; justify-content:space-between;
            align-items:center; gap:10px; flex-wrap:wrap;
        }
        .att-table-responsive td[data-label]::before {
            content:attr(data-label); font-size:10px; font-weight:800;
            text-transform:uppercase; letter-spacing:.06em; color:var(--ink-4);
        }
        .att-table-responsive td.att-td-primary { display:block; padding-bottom:4px; }
        .att-table-responsive td.att-td-primary::before { display:none; }
    }
    @media (max-width: 540px) {
        .att-filter-grid { grid-template-columns:1fr; }
        .att-fg.col-sess, .att-fg.col-exam, .att-fg.col-dept, .att-fg.col-lvl,
        .att-fg.col-st, .att-fg.col-q, .att-fg.col-act { grid-column:1 / -1; }
        .att-kpi-grid { grid-template-columns:1fr; }
        .att-kpi-cell { border-right:0; border-bottom:1px solid var(--line); }
        .att-kpi-cell:last-child { border-bottom:0; }
    }
</style>

{{-- Page Header --}}
<div class="admin-page-head">
    <div>
        <div class="cx-eyebrow">Institutional Attendance &amp; Scan Trace</div>
        <h1>Attendance Management</h1>
        <p>Unified Department &rarr; Academic Level &rarr; Assessment &rarr; Student workspace with integrated verification activity.</p>
    </div>
    <div class="att-header-actions">
        <a class="admin-action ghost" href="{{ route('admin.student-trace') }}">Student Activity</a>
        <a class="admin-action ghost" href="{{ route('admin.timetable', ['type' => 'exam']) }}">Assessments</a>
    </div>
</div>

{{-- Workspace Section Tabs --}}
<nav class="att-ws-tabs" aria-label="Attendance and Verification views">
    <a class="att-ws-tab {{ $tab === 'hierarchy' ? 'active' : '' }}"
       href="{{ route('admin.attendance', array_merge($baseQuery, ['tab' => 'hierarchy'])) }}">
        Institutional Hierarchy
        <span class="att-ws-count">{{ $totalStudentsCount }}</span>
    </a>
    <a class="att-ws-tab {{ $tab === 'assessments' ? 'active' : '' }}"
       href="{{ route('admin.attendance', array_merge($baseQuery, ['tab' => 'assessments'])) }}">
        Assessment Attendance
        <span class="att-ws-count">{{ $assOverview['totals']['assessments'] }}</span>
    </a>
    <a class="att-ws-tab {{ $tab === 'verification' ? 'active' : '' }}"
       href="{{ route('admin.attendance', array_merge($baseQuery, ['tab' => 'verification'])) }}">
        Verification Activity
        <span class="att-ws-count">{{ number_format($verSum['total_scans']) }}</span>
    </a>
    <a class="att-ws-tab {{ $tab === 'feed' ? 'active' : '' }}"
       href="{{ route('admin.attendance', array_merge($baseQuery, ['tab' => 'feed'])) }}">
        Chronological Feed
    </a>
</nav>

{{-- Context Breadcrumb --}}
<nav class="att-crumb" aria-label="Attendance hierarchy breadcrumb">
    <div class="att-crumb-trail">
        @if($activeDept === '' && $activeLevel === '' && !$selectedTimetable)
            <span class="att-crumb-current">All Departments ({{ count($departmentDirectory) }})</span>
        @else
            <a class="att-crumb-link" href="{{ route('admin.attendance', array_filter(['tab' => $tab, 'session_id' => $selectedSessionId ?: null])) }}">All Departments</a>
            @if($activeDept !== '')
                <span class="att-crumb-sep">/</span>
                @if($activeLevel !== '' || $selectedTimetable)
                    <a class="att-crumb-link" href="{{ route('admin.attendance', array_filter(['tab' => $tab, 'session_id' => $selectedSessionId ?: null, 'department' => $activeDept])) }}">{{ $activeDept }}</a>
                @else
                    <span class="att-crumb-current">{{ $activeDept }}</span>
                @endif
            @endif
            @if($activeLevel !== '')
                <span class="att-crumb-sep">/</span>
                <span class="att-crumb-current">{{ is_numeric($activeLevel) ? $activeLevel . ' Level' : ucfirst($activeLevel) }}</span>
            @endif
            @if($selectedTimetable)
                <span class="att-crumb-sep">/</span>
                <span class="att-crumb-current">{{ $selectedTimetable->course_code }}</span>
            @endif
        @endif
    </div>
    @if($activeDept !== '' || $activeLevel !== '' || $selectedTimetable)
        <a class="admin-action ghost" style="min-height:28px;padding:0 10px;font-size:11px"
           href="{{ route('admin.attendance', array_filter(['tab' => $tab, 'session_id' => $selectedSessionId ?: null])) }}">
            Reset Scope
        </a>
    @endif
</nav>

{{-- Unified Filters --}}
<form class="att-filter-bar" method="GET" action="{{ route('admin.attendance') }}">
    <input type="hidden" name="tab" value="{{ $tab }}">
    <div class="att-filter-grid">
        <div class="att-fg col-sess">
            <label for="att_session">Academic Session</label>
            <select class="att-select" id="att_session" name="session_id" onchange="this.form.submit()">
                @foreach($sessions as $s)
                    <option value="{{ $s->session_id }}" @selected($selectedSessionId == $s->session_id)>
                        {{ $s->semester }} {{ $s->academic_year }} @if($s->is_active)(Active)@endif
                    </option>
                @endforeach
            </select>
        </div>

        <div class="att-fg col-exam">
            <label for="att_timetable">Assessment</label>
            <select class="att-select" id="att_timetable" name="timetable_id" onchange="this.form.submit()">
                <option value="">All assessments in session</option>
                @foreach($timetables as $tt)
                    @php $ttStateTag = ($tt->time_status ?? null)?->hasElapsed() ? 'Ended' : (($tt->time_status ?? null)?->isOperational() ? 'Active' : 'Upcoming'); @endphp
                    <option value="{{ $tt->id }}" @selected($selectedTimetableId == $tt->id)>
                        {{ $tt->course_code }} &mdash; {{ Str::limit($tt->course_title, 28) }} ({{ ucfirst($tt->assessment_type ?? 'exam') }} · {{ $ttStateTag }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="att-fg col-dept">
            <label for="att_dept">Department</label>
            <select class="att-select" id="att_dept" name="department" onchange="this.form.submit()">
                <option value="">All Departments</option>
                @foreach($departments as $dept)
                    <option value="{{ $dept }}" @selected($activeDept === $dept)>{{ $dept }}</option>
                @endforeach
            </select>
        </div>

        <div class="att-fg col-lvl">
            <label for="att_level">Level</label>
            <select class="att-select" id="att_level" name="level" onchange="this.form.submit()">
                <option value="">All Levels</option>
                @foreach(['100' => '100 Level', '200' => '200 Level', '300' => '300 Level', '400' => '400 Level', '500' => '500 Level', 'unassigned' => 'Unassigned'] as $lv => $ll)
                    <option value="{{ $lv }}" @selected($activeLevel === $lv)>{{ $ll }}</option>
                @endforeach
            </select>
        </div>

        @if(in_array($tab, ['verification', 'feed'], true))
            <div class="att-fg col-st">
                <label for="att_outcome">Scan Outcome</label>
                <select class="att-select" id="att_outcome" name="outcome_type" onchange="this.form.submit()">
                    <option value="">All Outcomes</option>
                    <option value="entry" @selected(($filters['outcome_type'] ?? '') === 'entry')>Approved Entry</option>
                    <option value="exit" @selected(($filters['outcome_type'] ?? '') === 'exit')>Approved Exit / Departure</option>
                    <option value="duplicate" @selected(($filters['outcome_type'] ?? '') === 'duplicate')>Duplicate Attempt</option>
                    <option value="rejected" @selected(($filters['outcome_type'] ?? '') === 'rejected')>Rejected / Failed</option>
                </select>
            </div>
        @else
            <div class="att-fg col-st">
                <label for="att_status">Attendance Status</label>
                <select class="att-select" id="att_status" name="status" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="checked_in" @selected(($filters['status'] ?? '') === 'checked_in')>Checked In (Writing)</option>
                    <option value="submitted" @selected(($filters['status'] ?? '') === 'submitted')>Submitted</option>
                    <option value="flagged" @selected(($filters['status'] ?? '') === 'flagged')>Flagged</option>
                    @if($selectedTimetableId)
                        <option value="not_checked_in" @selected(($filters['status'] ?? '') === 'not_checked_in')>Yet to Appear</option>
                    @endif
                </select>
            </div>
        @endif

        <div class="att-fg col-q">
            <label for="att_q">Search Student, Matric, or Course</label>
            <input type="text" class="att-input" id="att_q" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Name, matric number, or course code...">
        </div>

        <div class="att-fg col-act">
            <button class="admin-action" type="submit" style="min-height:38px;flex:1;justify-content:center">Filter</button>
            <a class="admin-action ghost" href="{{ route('admin.attendance', ['session_id' => $selectedSessionId, 'tab' => $tab]) }}" style="min-height:38px">Reset</a>
        </div>
    </div>
</form>

{{-- Context-Aware Operational KPI Strip --}}
<div class="att-kpi-grid">
    <div class="att-kpi-cell">
        <span class="att-kpi-lbl">{{ $selectedTimetable ? 'Eligible Roster Candidates' : 'Tracked Attendance Records' }}</span>
        <span class="att-kpi-val">{{ number_format($summary['total_candidates']) }}</span>
        <span class="att-kpi-sub">
            {{ $selectedTimetable ? $selectedTimetable->course_code . ' confirmed roster' : count($departmentDirectory) . ' department(s) active' }}
        </span>
    </div>
    @php $selHasElapsed = $selectedTimetable?->time_status?->hasElapsed() ?? false; @endphp
    <div class="att-kpi-cell">
        <span class="att-kpi-lbl">{{ $selHasElapsed ? 'Was Present (Historical)' : 'Present & Writing' }}</span>
        <span class="att-kpi-val emerald">{{ number_format($summary['total_present']) }}</span>
        <span class="att-kpi-sub">
            {{ number_format($summary['checked_in']) }} {{ $selHasElapsed ? 'was writing (no exit)' : 'in hall' }}
            &middot; {{ number_format($summary['yet_to_appear']) }} {{ $selHasElapsed ? 'not checked in' : 'yet to appear' }}
        </span>
    </div>
    <div class="att-kpi-cell">
        <span class="att-kpi-lbl">Submission Progress</span>
        <span class="att-kpi-val">{{ $pct }}%</span>
        <span class="att-kpi-sub">{{ number_format($summary['submitted']) }}/{{ number_format($summary['total_present']) }} submitted @if($summary['flagged'] > 0)&middot; <strong style="color:var(--red)">{{ $summary['flagged'] }} flagged</strong>@endif</span>
    </div>
    <div class="att-kpi-cell">
        <span class="att-kpi-lbl">Verification Scans</span>
        <span class="att-kpi-val {{ ($verSum['repeated_scans'] + $verSum['rejected_scans']) > 0 ? 'amber' : '' }}">{{ number_format($verSum['total_scans']) }}</span>
        <span class="att-kpi-sub">
            {{ number_format($verSum['entry_scans'] ?? 0) }} entry &middot; {{ number_format($verSum['exit_scans'] ?? 0) }} exit
            @if(($verSum['repeated_scans'] + $verSum['rejected_scans']) > 0)
                &middot; <a href="{{ route('admin.attendance', array_merge($baseQuery, ['tab' => 'verification'])) }}" style="color:var(--red);font-weight:700;text-decoration:none">{{ $verSum['repeated_scans'] + $verSum['rejected_scans'] }} exceptions</a>
            @endif
        </span>
    </div>
</div>

@if($tab === 'hierarchy')
    {{-- ─── TAB 1: Department -> Level -> Student Directory ─── --}}
    @if(!empty($departmentDirectory) && ($activeDept === '' || count($departmentDirectory) > 1))
        <section class="att-panel">
            <div class="att-panel-head">
                <h2>Departments Overview</h2>
                <span>{{ count($departmentDirectory) }} department{{ count($departmentDirectory) !== 1 ? 's' : '' }} &middot; Select to drill down</span>
            </div>
            <div class="att-table-wrap">
                <table class="att-table att-table-responsive">
                    <thead>
                        <tr>
                            <th>Department</th>
                            <th>Academic Levels</th>
                            <th>Assessments</th>
                            <th>Present / Tracked</th>
                            <th>Submission Rate</th>
                            <th style="text-align:right">Drill-Down</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($departmentDirectory as $dir)
                            <tr>
                                <td class="att-td-primary">
                                    <span class="att-stu-name">{{ $dir['department_name'] }}</span>
                                    <span class="att-kpi-sub" style="margin-top:1px">{{ $dir['faculty'] ?: 'Institutional Faculty' }}</span>
                                </td>
                                <td data-label="Levels">
                                    <div style="display:flex;gap:5px;flex-wrap:wrap">
                                        @foreach($dir['levels'] as $lvl)
                                            <a class="att-lvl-chip"
                                               href="{{ route('admin.attendance', array_filter(['session_id' => $selectedSessionId ?: null, 'timetable_id' => $selectedTimetableId ?: null, 'department' => $dir['department_name'], 'level' => $lvl['raw_level']])) }}">
                                                {{ $lvl['level_key'] }} ({{ $lvl['total'] }})
                                            </a>
                                        @endforeach
                                    </div>
                                </td>
                                <td data-label="Assessments">
                                    <strong>{{ $dir['assessments_count'] ?? 0 }}</strong>
                                    @if(!empty($dir['assessment_codes']))
                                        <span class="att-kpi-sub mono">{{ implode(', ', array_slice($dir['assessment_codes'], 0, 2)) }}{{ count($dir['assessment_codes']) > 2 ? '…' : '' }}</span>
                                    @endif
                                </td>
                                <td data-label="Present">
                                    <strong>{{ number_format($dir['total_present']) }} / {{ number_format($dir['total_candidates']) }}</strong>
                                    @if($dir['needs_attention'])
                                        <span class="att-kpi-sub" style="color:var(--amber);font-weight:700">{{ $dir['checked_in'] }} still writing</span>
                                    @endif
                                </td>
                                <td data-label="Submitted">
                                    <span class="mono" style="font-weight:800;margin-right:6px">{{ $dir['submit_rate'] }}%</span>
                                    <span class="att-mini-track"><span class="att-mini-fill" style="width:{{ $dir['submit_rate'] }}%"></span></span>
                                </td>
                                <td style="text-align:right">
                                    <a class="admin-action ghost" style="min-height:30px;padding:0 10px;font-size:11.5px"
                                       href="{{ route('admin.attendance', array_filter(['session_id' => $selectedSessionId ?: null, 'timetable_id' => $selectedTimetableId ?: null, 'department' => $dir['department_name']])) }}">
                                        Open Dept &rarr;
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if($activeDept !== '' && !empty($departmentLevels))
        <div class="att-level-tabs" role="navigation" aria-label="Academic levels in {{ $activeDept }}">
            <a class="att-level-tab {{ $activeLevel === '' ? 'active' : '' }}"
               href="{{ route('admin.attendance', array_filter(['session_id' => $selectedSessionId ?: null, 'timetable_id' => $selectedTimetableId ?: null, 'department' => $activeDept])) }}">
                All Levels
            </a>
            @foreach($departmentLevels as $dl)
                @php $isCurLvl = $activeLevel !== '' && ((string) $activeLevel === (string) $dl['raw_level']); @endphp
                <a class="att-level-tab {{ $isCurLvl ? 'active' : '' }}"
                   href="{{ route('admin.attendance', array_filter(['session_id' => $selectedSessionId ?: null, 'timetable_id' => $selectedTimetableId ?: null, 'department' => $activeDept, 'level' => $dl['raw_level']])) }}">
                    {{ $dl['level_label'] }}
                    <span class="att-ws-count">{{ $dl['submitted'] }}/{{ $dl['total'] }}</span>
                </a>
            @endforeach
        </div>
    @endif

    @forelse($hierarchy as $deptName => $deptData)
        @foreach($deptData['levels'] as $lvlKey => $lvlData)
            <section class="att-panel">
                <div class="att-panel-head">
                    <div>
                        <h2>{{ $deptName }} &middot; {{ $lvlData['level_label'] }}</h2>
                        <span>{{ $lvlData['summary']['total_candidates'] }} candidate{{ $lvlData['summary']['total_candidates'] === 1 ? '' : 's' }} &middot; {{ $lvlData['summary']['submitted'] }} submitted &middot; {{ $lvlData['summary']['checked_in'] }} checked in</span>
                    </div>
                    <a class="admin-action ghost" style="min-height:28px;padding:0 10px;font-size:11px"
                       href="{{ route('admin.attendance', ['session_id' => $selectedSessionId, 'department' => $deptName, 'level' => $lvlData['raw_level'] ?? $lvlKey, 'tab' => 'verification']) }}">
                        View Scans &rarr;
                    </a>
                </div>
                <div class="att-table-wrap">
                    <table class="att-table att-table-responsive">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Assessment</th>
                                <th>Check-in / Verification</th>
                                <th>Status</th>
                                <th style="text-align:right">Inspect</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($lvlData['students'] as $st)
                                @php
                                    $initials = collect(explode(' ', trim((string) ($st['full_name'] ?? 'ST'))))->filter()->take(2)->map(fn($w) => strtoupper(substr($w, 0, 1)))->implode('') ?: 'ST';
                                    $scanList = $st['scans'] ?? [];
                                    $entryScan = collect($scanList)->first(fn ($sc) => $sc['decision'] === 'APPROVED' && !in_array(strtolower((string) ($sc['scan_classification'] ?? '')), ['departure', 'exit', 'late_exit', 'submission'], true));
                                    $exitScan = collect($scanList)->first(fn ($sc) => $sc['decision'] === 'APPROVED' && in_array(strtolower((string) ($sc['scan_classification'] ?? '')), ['departure', 'exit', 'late_exit', 'submission'], true));
                                    $excpCount = collect($scanList)->whereIn('decision', ['DUPLICATE', 'REJECTED'])->count();
                                    $recUrl = route('admin.students.show', array_filter([
                                        'student'      => $st['matric_no'],
                                        'from'         => 'attendance',
                                        'session_id'   => $selectedSessionId ?: null,
                                        'timetable_id' => $selectedTimetableId ?: null,
                                        'department'   => $activeDept ?: $deptName,
                                        'level'        => $activeLevel ?: ($st['level'] ?? null),
                                        'q'            => $filters['q'] ?? null,
                                    ], fn ($v) => $v !== null && $v !== ''));
                                @endphp
                                <tr>
                                    <td class="att-td-primary">
                                        <div class="att-stu-cell">
                                            <span class="att-stu-avatar">
                                                {{ $initials }}
                                                @if(!empty($st['profile_photo_path']))
                                                    <img src="/photo-thumb/{{ ltrim($st['profile_photo_path'], '/') }}" alt="" onerror="this.remove()">
                                                @endif
                                            </span>
                                            <div style="min-width:0">
                                                <span class="att-stu-name">{{ $st['full_name'] }}</span>
                                                <span class="att-stu-matric">{{ $st['matric_no'] }}</span>
                                                @if(!$st['is_registry_verified'])
                                                    <span style="font-size:10px;color:var(--red);font-weight:700;margin-left:4px">Registry Unverified</span>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td data-label="Assessment">
                                        @if(!empty($st['course_code']))
                                            <strong class="mono">{{ $st['course_code'] }}</strong>
                                            @if(!empty($st['exam_date']))
                                                <span class="att-kpi-sub">{{ \Carbon\Carbon::parse($st['exam_date'])->format('d M') }}</span>
                                            @endif
                                        @else
                                            <span class="att-kpi-sub">Session summary</span>
                                        @endif
                                        @if(!empty($st['candidate_type']))
                                            <span class="att-kpi-sub">{{ ucfirst(str_replace('_', ' ', (string) $st['candidate_type'])) }}</span>
                                        @endif
                                        @if(($st['checkin_method'] ?? '') === 'assisted')
                                            <span class="att-kpi-sub" style="color:var(--amber);font-weight:700">Assisted: {{ $st['assisted_reason'] ?: 'Manual' }}</span>
                                        @endif
                                    </td>
                                    <td data-label="Verification">
                                        <div style="font-size:12px">
                                            @if(!empty($st['checked_in_at']))
                                                <span>In: <strong class="mono">{{ \Carbon\Carbon::parse($st['checked_in_at'])->format('H:i') }}</strong></span>
                                            @elseif($entryScan)
                                                <span>Scan In: <strong class="mono">{{ \Carbon\Carbon::parse($entryScan['timestamp'])->format('H:i') }}</strong></span>
                                            @else
                                                <span style="color:var(--ink-4)">No entry</span>
                                            @endif
                                            @if(!empty($st['submitted_at']))
                                                &middot; <span style="color:var(--emerald)">Out: <strong class="mono">{{ \Carbon\Carbon::parse($st['submitted_at'])->format('H:i') }}</strong></span>
                                            @elseif($exitScan)
                                                &middot; <span style="color:var(--emerald)">Exit: <strong class="mono">{{ \Carbon\Carbon::parse($exitScan['timestamp'])->format('H:i') }}</strong></span>
                                            @endif
                                        </div>
                                        @if($excpCount > 0)
                                            <span class="att-kpi-sub" style="color:var(--red);font-weight:700">{{ $excpCount }} repeated/rejected scan{{ $excpCount === 1 ? '' : 's' }}</span>
                                        @endif
                                    </td>
                                    <td data-label="Status">
                                        <span class="att-badge {{ $st['status'] }}">{{ $st['status_label'] }}</span>
                                    </td>
                                    <td style="text-align:right">
                                        <a class="admin-action ghost" href="{{ $recUrl }}" style="min-height:30px;padding:0 10px;font-size:11.5px">Record &amp; Activity</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    @empty
        <section class="att-panel" style="padding:36px 20px;text-align:center">
            <strong style="display:block;color:var(--ink);font-size:14px">No Attendance Records Found</strong>
            <span style="display:block;margin-top:4px;font-size:12.5px;color:var(--ink-3)">Adjust your filters or select an assessment with check-ins.</span>
        </section>
    @endforelse

@elseif($tab === 'assessments')
    {{-- ─── TAB 2: Overall Examination Summary + Course-Level Attendance ─── --}}
    @if(!empty($examinationOverview))
    <section class="att-panel" style="margin-bottom:16px">
        <div class="att-panel-head">
            <div>
                <h2>Examination Arrangements Summary</h2>
                <span>Distinguishes unique students enrolled across an examination from total course seat registrations</span>
            </div>
            @if(!empty($filters['examination_id']))
                <a class="admin-action ghost" style="min-height:28px;padding:0 10px;font-size:11px"
                   href="{{ route('admin.attendance', ['session_id' => $selectedSessionId, 'tab' => 'assessments']) }}">Show All Courses</a>
            @endif
        </div>
        <div class="att-table-wrap">
            <table class="att-table att-table-responsive">
                <thead>
                    <tr>
                        <th>Examination</th>
                        <th>Courses</th>
                        <th>Unique Students</th>
                        <th>Course Registrations</th>
                        <th>Attendance</th>
                        <th>Scans</th>
                        <th style="text-align:right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($examinationOverview as $exRow)
                        <tr>
                            <td class="att-td-primary">
                                <span class="att-stu-name"><span class="mono" style="color:var(--navy)">{{ $exRow['reference_code'] }}</span> &middot; {{ $exRow['title'] }}</span>
                            </td>
                            <td data-label="Courses"><strong class="mono">{{ $exRow['courses_count'] }}</strong> <span style="font-size:11px;color:var(--ink-3)">({{ $exRow['confirmed_courses'] }} conf.)</span></td>
                            <td data-label="Unique Students"><strong class="mono">{{ number_format($exRow['unique_students']) }}</strong> <span style="font-size:11px;color:var(--ink-3)">distinct</span></td>
                            <td data-label="Registrations"><span class="mono">{{ number_format($exRow['total_course_registrations']) }}</span></td>
                            <td data-label="Attendance"><strong class="mono">{{ $exRow['unique_present'] }}</strong> unique &middot; <span class="mono">{{ $exRow['total_course_attendances'] }}</span> check-ins</td>
                            <td data-label="Scans"><span class="mono">{{ $exRow['entry_scans'] }} in</span> &middot; <span class="mono">{{ $exRow['exit_scans'] }} out</span></td>
                            <td style="text-align:right;white-space:nowrap">
                                <a class="admin-action ghost" style="min-height:28px;padding:0 9px;font-size:11px" href="{{ route('admin.attendance', ['session_id' => $selectedSessionId, 'tab' => 'assessments', 'examination_id' => $exRow['id']]) }}">Filter Courses</a>
                                <a class="admin-action ghost" style="min-height:28px;padding:0 9px;font-size:11px" href="{{ route('admin.examinations.show', $exRow['id']) }}">Workspace</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
    @endif

    <section class="att-panel">
        <div class="att-panel-head">
            <h2>Assessment Attendance &amp; Scan Overview</h2>
            <span>Roster eligibility vs. actual check-in, submission, and scan logs</span>
        </div>
        <div class="att-table-wrap">
            <table class="att-table att-table-responsive">
                <thead>
                    <tr>
                        <th>Assessment</th>
                        <th>Department &amp; Level</th>
                        <th>Eligible</th>
                        <th>Present / Submitted</th>
                        <th>Verification Scans</th>
                        <th style="text-align:right">Inspect</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($assOverview['assessments'] as $row)
                        <tr>
                            <td class="att-td-primary">
                                <span class="att-stu-name"><span class="mono" style="color:var(--navy)">{{ $row['course_code'] }}</span> &middot; {{ $row['course_title'] ?: 'Course title pending' }}</span>
                                <span class="att-kpi-sub">
                                    {{ \Carbon\Carbon::parse($row['exam_date'])->format('d M Y') }} &middot; {{ substr((string) $row['start_time'], 0, 5) }} &middot; {{ $row['venue'] }}
                                    @if(!empty($row['examination_reference']))
                                        &middot; <a href="{{ route('admin.examinations.show', $row['examination_id']) }}" style="color:var(--navy);font-weight:700;text-decoration:none">{{ $row['examination_reference'] }}</a>
                                    @endif
                                </span>
                            </td>
                            <td data-label="Dept / Level">
                                <strong>{{ $row['department'] }}</strong>
                                <span class="att-kpi-sub">
                                    {{ $row['level'] }} Level &middot; Register: {{ ucfirst($row['register_status']) }}
                                    @if(!empty($row['tier_label'])) &middot; <strong>{{ $row['tier_label'] }}</strong> @endif
                                </span>
                            </td>
                            <td data-label="Eligible" class="mono"><strong>{{ number_format($row['eligible']) }}</strong></td>
                            <td data-label="Attendance">
                                <strong class="mono">{{ $row['present'] }}</strong> {{ !empty($row['has_elapsed']) ? 'was present' : 'present' }} &middot; <strong class="mono" style="color:var(--emerald)">{{ $row['submitted'] }}</strong> sub
                                @if($row['yet_to_appear'] > 0)
                                    <span class="att-kpi-sub">{{ $row['yet_to_appear'] }} {{ !empty($row['has_elapsed']) ? 'not checked in' : 'absent' }}</span>
                                @endif
                            </td>
                            <td data-label="Scans">
                                <span class="mono">{{ $row['entry_scans'] }} in</span> &middot;
                                <span class="mono">{{ $row['exit_scans'] }} out</span>
                                @if($row['duplicate_scans'] + $row['rejected_scans'] > 0)
                                    <span class="att-kpi-sub" style="color:var(--red);font-weight:700">{{ $row['duplicate_scans'] }} dup &middot; {{ $row['rejected_scans'] }} rej</span>
                                @endif
                            </td>
                            <td style="text-align:right">
                                <div style="display:inline-flex;gap:6px;flex-wrap:wrap">
                                    <a class="admin-action ghost" style="min-height:28px;padding:0 9px;font-size:11px"
                                       href="{{ route('admin.attendance', ['session_id' => $selectedSessionId, 'timetable_id' => $row['id'], 'tab' => 'hierarchy']) }}">
                                        Candidates
                                    </a>
                                    <a class="admin-action ghost" style="min-height:28px;padding:0 9px;font-size:11px"
                                       href="{{ route('admin.attendance', ['session_id' => $selectedSessionId, 'timetable_id' => $row['id'], 'tab' => 'verification']) }}">
                                        Scans
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="text-align:center;padding:30px;color:var(--ink-3)">No assessments match your current session or filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

@elseif($tab === 'verification')
    {{-- ─── TAB 3: Integrated Department -> Level -> Assessment -> Student -> Scans ─── --}}
    @php $verHierarchy = $verificationData['hierarchy'] ?? []; @endphp
    @forelse($verHierarchy as $deptName => $deptData)
        @foreach($deptData['levels'] as $lvlKey => $lvlData)
            <section class="att-panel">
                <div class="att-panel-head">
                    <div>
                        <h2>{{ $deptName }} &middot; {{ $lvlData['level_label'] }}</h2>
                        <span>{{ $lvlData['summary']['total_students'] }} student{{ $lvlData['summary']['total_students'] === 1 ? '' : 's' }} &middot; {{ $lvlData['summary']['total_scans'] }} scan{{ $lvlData['summary']['total_scans'] === 1 ? '' : 's' }} ({{ $lvlData['summary']['entry_scans'] ?? 0 }} entry &middot; {{ $lvlData['summary']['exit_scans'] ?? 0 }} exit &middot; {{ $lvlData['summary']['repeated_scans'] }} repeated &middot; {{ $lvlData['summary']['rejected_scans'] }} rejected)</span>
                    </div>
                </div>

                @foreach($lvlData['assessments'] ?? [] as $assess)
                    <div style="border-top:1px solid var(--line);background:rgba(245,245,242,.55);padding:9px 16px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap">
                        <div>
                            <strong class="mono" style="color:var(--navy);font-size:12.5px">{{ $assess['course_code'] }}</strong>
                            <span style="font-size:12.5px;font-weight:700;color:var(--ink);margin-left:6px">{{ $assess['course_title'] }}</span>
                            @if(!empty($assess['venue']))<span style="font-size:11.5px;color:var(--ink-3);margin-left:6px">&middot; {{ $assess['venue'] }}</span>@endif
                        </div>
                        <span style="font-size:11px;color:var(--ink-3);font-weight:700">
                            {{ $assess['summary']['students'] }} student{{ $assess['summary']['students'] === 1 ? '' : 's' }} &middot;
                            {{ $assess['summary']['scans'] }} event{{ $assess['summary']['scans'] === 1 ? '' : 's' }}
                        </span>
                    </div>

                    @foreach($assess['students'] as $st)
                        <div style="border-top:1px solid var(--line);padding:12px 16px">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:8px">
                                <div>
                                    <strong style="font-size:13px;color:var(--ink)">{{ $st['full_name'] }}</strong>
                                    <span class="mono" style="font-size:11.5px;color:var(--navy);font-weight:700;margin-left:6px">{{ $st['matric_no'] }}</span>
                                    <span style="font-size:11px;color:var(--ink-4);margin-left:6px">&middot; {{ count($st['scans']) }} scan{{ count($st['scans']) === 1 ? '' : 's' }}</span>
                                </div>
                                @if(!str_starts_with($st['matric_no'], 'Unknown'))
                                    <a class="admin-action ghost" style="min-height:26px;padding:0 9px;font-size:11px"
                                       href="{{ route('admin.students.show', ['student' => $st['matric_no'], 'from' => 'attendance', 'tab' => 'verification', 'department' => $activeDept ?: $deptName, 'level' => $st['level'] ?? null]) }}">
                                        Student Activity
                                    </a>
                                @endif
                            </div>

                            <div style="display:grid;gap:6px">
                                @foreach($st['scans'] as $sc)
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:7px 10px;border-radius:8px;border:1px solid var(--line);background:var(--bg)">
                                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                                            <span class="att-badge {{ $sc['decision'] }}">{{ $sc['decision'] === 'DUPLICATE' ? 'Repeated' : $sc['decision'] }}</span>
                                            <strong style="font-size:12px;color:var(--ink)">{{ $sc['scan_direction'] ?? ucfirst((string) ($sc['scan_classification'] ?? 'regular')) }}</strong>
                                            <span class="mono" style="font-size:11.5px;color:var(--ink-3)">{{ \Carbon\Carbon::parse($sc['timestamp'])->format('d M Y, H:i:s') }}</span>
                                        </div>
                                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;font-size:11.5px;color:var(--ink-3)">
                                            <span>By {{ $sc['examiner_name'] }}</span>
                                            @if(!empty($sc['rejection_reason']))
                                                <span style="color:var(--red);font-weight:700">Reason: {{ str_replace('_', ' ', $sc['rejection_reason']) }}</span>
                                            @endif
                                            <a class="admin-action ghost" style="min-height:24px;padding:0 8px;font-size:10.5px"
                                               href="{{ route('admin.scan-logs.show', $sc['log_id']) }}">
                                                Trace #{{ $sc['log_id'] }}
                                            </a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                @endforeach
            </section>
        @endforeach
    @empty
        <section class="att-panel" style="padding:36px 20px;text-align:center">
            <strong style="display:block;color:var(--ink);font-size:14px">No Verification Scans Found</strong>
            <span style="display:block;margin-top:4px;font-size:12.5px;color:var(--ink-3)">No verification scans match the selected filters.</span>
        </section>
    @endforelse

@else
    {{-- ─── TAB 4: Chronological Scan Event Feed ─── --}}
    <section class="att-panel">
        <div class="att-panel-head">
            <h2>Chronological Verification Feed</h2>
            <span>{{ $verificationLogs->total() }} event{{ $verificationLogs->total() === 1 ? '' : 's' }} newest first</span>
        </div>
        <div class="att-table-wrap">
            <table class="att-table att-table-responsive">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>Student</th>
                        <th>Course</th>
                        <th>Outcome &amp; Type</th>
                        <th>Examiner</th>
                        <th style="text-align:right">Trace</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($verificationLogs as $log)
                        @php
                            $cls = strtolower((string) ($log->scan_classification ?? 'regular'));
                            $dir = ($log->decision === 'APPROVED' && in_array($cls, ['departure', 'exit', 'late_exit', 'submission'], true)) ? 'Exit' : ($log->decision === 'APPROVED' ? 'Entry' : ucfirst($cls));
                        @endphp
                        <tr>
                            <td class="att-td-primary mono" style="font-size:11.5px;color:var(--ink-2)">{{ $log->timestamp }}</td>
                            <td data-label="Student">
                                <strong>{{ $log->student_name ?? 'Unavailable' }}</strong>
                                <span class="att-kpi-sub mono">{{ $log->matric_no ?? '—' }}</span>
                            </td>
                            <td data-label="Course">
                                <strong class="mono">{{ $log->course_code ?? '—' }}</strong>
                            </td>
                            <td data-label="Outcome">
                                <span class="att-badge {{ $log->decision }}">{{ $log->decision === 'DUPLICATE' ? 'Repeated' : $log->decision }}</span>
                                <span style="font-size:11.5px;color:var(--ink-3);margin-left:4px">{{ $dir }}</span>
                            </td>
                            <td data-label="Examiner">{{ $log->examiner_name ?? $log->examiner_username ?? '—' }}</td>
                            <td style="text-align:right">
                                <a class="admin-action ghost" style="min-height:28px;padding:0 9px;font-size:11px" href="{{ route('admin.scan-logs.show', $log->log_id) }}">Trace &rarr;</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="text-align:center;padding:30px;color:var(--ink-3)">No scan records available.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($verificationLogs->hasPages())
            <div style="padding:12px 16px;border-top:1px solid var(--line)">{{ $verificationLogs->links() }}</div>
        @endif
    </section>
@endif
@endsection
