@extends('layouts.admin-control')

@php
    $typeLabels = [
        'exam'   => 'Regular Examinations',
        'test'   => 'In-Semester Tests',
        'makeup' => 'Make-up Examinations',
    ];
    $typeHeading = $typeLabels[$typeFilter ?? ''] ?? 'All Assessments';
    $isTestView   = in_array($typeFilter, ['test', 'makeup'], true);
    $isExamView   = $typeFilter === 'exam';
    $isMakeupView = $typeFilter === 'makeup';
    $hasRosterTable = \Illuminate\Support\Facades\Schema::hasTable('timetable_students');
    $typeLabel = fn($t) => match($t ?? 'exam') { 'test' => 'Test', 'makeup' => 'Make-up', default => 'Regular Exam' };
    $hasFormErrors = $errors->any() && !$editEntry;
    $createCta = $isExamView ? 'Schedule Exam' : ($isMakeupView ? 'Schedule Make-up' : ($isTestView ? 'Schedule Test' : 'Schedule Assessment'));
@endphp

@section('admin-title', $editEntry ? ($editEntry->course_code . ' — ' . $typeHeading) : $typeHeading)

@section('admin-content')
<style>
    /* ── Header & Toolbar ─────────────────────────────────── */
    .tt-breadcrumb { display:flex; align-items:center; gap:6px; font-size:11px; font-weight:800; color:var(--ink-4); text-transform:uppercase; letter-spacing:.09em; margin-bottom:6px; flex-wrap:wrap; }
    .tt-breadcrumb a { color:var(--navy); text-decoration:none; }
    .tt-breadcrumb a:hover { text-decoration:underline; }
    .tt-header-bar { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap; margin-bottom:20px; }
    .tt-toolbar { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
    .tt-btn-primary {
        display:inline-flex; align-items:center; gap:7px; min-height:38px; padding:0 15px;
        background:var(--navy); color:#fff; border:1px solid var(--navy); border-radius:9px;
        font-size:12.5px; font-weight:800; cursor:pointer; text-decoration:none;
        transition:background .14s ease;
    }
    .tt-btn-primary:hover { background:var(--navy-2); color:#fff; }
    .tt-btn-secondary {
        display:inline-flex; align-items:center; gap:7px; min-height:38px; padding:0 14px;
        background:#fff; color:var(--ink-2); border:1px solid var(--line-2); border-radius:9px;
        font-size:12.5px; font-weight:700; cursor:pointer; text-decoration:none;
        transition:background .14s ease, border-color .14s ease;
    }
    .tt-btn-secondary:hover, .tt-btn-secondary.active { background:var(--bg); border-color:var(--navy); color:var(--navy); }

    /* ── Regular Exam Operations Workspace Strip ──────────── */
    .tt-ops-shell {
        background:#fff; border:1px solid var(--line); border-radius:12px;
        margin-bottom:20px; overflow:hidden;
    }
    .tt-ops-top {
        padding:12px 18px; border-bottom:1px solid var(--line); background:var(--bg);
        display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;
    }
    .tt-ops-session { display:flex; align-items:center; gap:8px; flex-wrap:wrap; font-size:12.5px; color:var(--ink); font-weight:700; }
    .tt-ops-stats { display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); }
    @media (min-width:720px) { .tt-ops-stats { grid-template-columns:repeat(4, minmax(0, 1fr)); } }
    .tt-ops-cell { padding:13px 16px; border-right:1px solid var(--line); border-bottom:1px solid var(--line); min-width:0; }
    @media (min-width:720px) { .tt-ops-cell { border-bottom:0; } }
    .tt-ops-cell:nth-child(2n) { border-right:0; }
    @media (min-width:720px) {
        .tt-ops-cell:nth-child(2n) { border-right:1px solid var(--line); }
        .tt-ops-cell:last-child { border-right:0; }
    }
    .tt-ops-label { display:block; font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.08em; color:var(--ink-4); }
    .tt-ops-val { display:block; font-size:20px; font-weight:900; color:var(--navy); font-family:'JetBrains Mono',monospace; margin-top:4px; line-height:1.1; }
    .tt-ops-sub { display:block; font-size:11px; color:var(--ink-3); margin-top:3px; }

    /* ── Type / Category Callout (Make-up & Test) ─────────── */
    .tt-context-note {
        padding:11px 15px; border-left:3px solid var(--navy); background:#fff;
        border-top:1px solid var(--line); border-right:1px solid var(--line); border-bottom:1px solid var(--line);
        border-radius:0 10px 10px 0; margin-bottom:18px;
        display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
        font-size:12.5px; color:var(--ink-2);
    }

    /* ── Progressive Panels & Guided Stepper ──────────────── */
    .tt-panel { background:#fff; border:1px solid var(--line); border-radius:14px; overflow:hidden; margin-bottom:20px; }
    .tt-panel-head {
        display:flex; align-items:center; justify-content:space-between; gap:12px;
        padding:15px 20px; border-bottom:1px solid var(--line); background:var(--bg);
        cursor:pointer; user-select:none; flex-wrap:wrap;
    }
    .tt-panel-head:hover { background:rgba(51,71,95,.03); }
    .tt-panel-head-left { display:flex; align-items:center; gap:12px; min-width:0; flex:1 1 auto; }
    .tt-panel-icon { width:34px; height:34px; border-radius:8px; background:#fff; border:1px solid var(--line); color:var(--navy); display:grid; place-items:center; flex-shrink:0; }
    .tt-panel-head h2 { margin:0; font-size:14.5px; font-weight:900; color:var(--ink); }
    .tt-panel-head p { margin:2px 0 0; font-size:12px; color:var(--ink-3); }
    .tt-panel-toggle-btn { display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:800; color:var(--navy); }
    .tt-panel-toggle-btn svg { transition:transform .18s ease; }
    .tt-panel.collapsed .tt-panel-body { display:none; }
    .tt-panel.collapsed .tt-panel-head { border-bottom:0; }
    .tt-panel.collapsed .tt-panel-toggle-btn svg { transform:rotate(-90deg); }
    .tt-panel-body { padding:20px; }

    /* Stepper */
    .tt-stepper { display:grid; grid-template-columns:1fr; gap:8px; margin-bottom:18px; }
    @media (min-width:680px) { .tt-stepper { grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    .tt-step-btn {
        display:flex; align-items:center; gap:10px; text-align:left; width:100%;
        padding:10px 12px; border:1px solid var(--line); border-radius:10px;
        background:var(--bg); cursor:pointer; transition:border-color .14s, background .14s;
    }
    .tt-step-btn:hover { border-color:var(--line-2); }
    .tt-step-btn.active { border-color:var(--navy); background:#fff; box-shadow:0 0 0 2px rgba(51,71,95,.08); }
    .tt-step-btn.done .tt-step-num { background:var(--emerald); color:#fff; }
    .tt-step-num {
        width:24px; height:24px; border-radius:50%; flex-shrink:0; display:grid; place-items:center;
        background:var(--line); color:var(--ink-2); font-size:11px; font-weight:900;
    }
    .tt-step-btn.active .tt-step-num { background:var(--navy); color:#fff; }
    .tt-step-copy { min-width:0; }
    .tt-step-copy b { display:block; font-size:12.5px; font-weight:800; color:var(--ink); }
    .tt-step-copy span { display:block; font-size:11px; color:var(--ink-3); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .tt-step-pane { display:none; }
    .tt-step-pane.active { display:block; }
    .tt-step-nav {
        display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;
        padding-top:16px; margin-top:16px; border-top:1px solid var(--line);
    }

    /* Form Groups & Inputs */
    .tt-form-group { background:rgba(245,245,242,.55); border:1px solid var(--line); border-radius:12px; padding:16px 18px; }
    .tt-form-group-head { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:14px; padding-bottom:10px; border-bottom:1px solid var(--line); }
    .tt-form-group-title { font-size:13px; font-weight:800; color:var(--ink); }
    .tt-form-group-desc { font-size:11.5px; color:var(--ink-3); }
    .tt-context-strip { display:flex; align-items:center; gap:10px; flex-wrap:wrap; padding:10px 12px; border:1px solid var(--line); border-radius:9px; background:#fff; font-size:12px; color:var(--ink-3); }
    .tt-duration-pill { display:inline-flex; padding:3px 10px; border-radius:999px; background:rgba(51,71,95,.09); color:var(--navy); font-size:11px; font-weight:800; font-family:'JetBrains Mono',monospace; }
    .tt-duration-pill.bad { background:rgba(138,91,91,.11); color:var(--red); }
    .tt-advanced-details { margin-top:14px; padding-top:12px; border-top:1px solid var(--line); }
    .tt-advanced-details summary { font-size:12px; font-weight:800; color:var(--navy); cursor:pointer; user-select:none; }

    .tt-grid { display:grid; grid-template-columns:repeat(12, minmax(0, 1fr)); gap:14px; }
    .tt-col-12, .tt-col-6, .tt-col-4, .tt-col-3 { grid-column:span 12; }
    @media (min-width:600px) and (max-width:899px) { .tt-col-6, .tt-col-4, .tt-col-3 { grid-column:span 6; } }
    @media (min-width:900px) { .tt-col-6 { grid-column:span 6; } .tt-col-4 { grid-column:span 4; } .tt-col-3 { grid-column:span 3; } }
    .tt-field { min-width:0; display:flex; flex-direction:column; }
    .tt-field label { display:flex; align-items:center; justify-content:space-between; margin-bottom:6px; color:var(--ink-3); font-size:10.5px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
    .tt-field label .req { color:var(--red); margin-left:3px; }
    .tt-field input, .tt-field select {
        width:100%; min-width:0; max-width:100%; min-height:42px; height:42px; padding:0 12px;
        border:1px solid var(--line-2); border-radius:9px; background:#fff; color:var(--ink);
        font-size:13px; font-family:'Inter',system-ui,sans-serif; box-sizing:border-box;
    }
    .tt-field select {
        appearance:none; -webkit-appearance:none; padding-right:30px;
        background-image:linear-gradient(45deg, transparent 50%, var(--ink-3) 50%), linear-gradient(135deg, var(--ink-3) 50%, transparent 50%);
        background-position:calc(100% - 14px) 17px, calc(100% - 9px) 17px;
        background-size:5px 5px, 5px 5px; background-repeat:no-repeat;
    }
    .tt-field input:focus, .tt-field select:focus { outline:none; border-color:var(--navy); box-shadow:0 0 0 3px rgba(51,71,95,.09); }
    .tt-field p.helper { margin:5px 0 0; font-size:11px; color:var(--ink-3); line-height:1.45; }

    /* Mode cards & Review summary */
    .tt-mode-grid { display:grid; grid-template-columns:1fr; gap:10px; }
    @media (min-width:800px) { .tt-mode-grid { grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    .tt-mode-card {
        display:flex; flex-direction:column; padding:13px 14px; border:1px solid var(--line);
        border-radius:10px; background:#fff; cursor:pointer; transition:border-color .14s, background .14s;
    }
    .tt-mode-card.selected { border-color:var(--navy); background:rgba(51,71,95,.035); box-shadow:0 0 0 2px rgba(51,71,95,.08); }
    .tt-mode-header { display:flex; align-items:center; gap:8px; margin-bottom:5px; }
    .tt-mode-header input { margin:0; accent-color:var(--navy); }
    .tt-mode-title { font-size:13px; font-weight:800; color:var(--ink); }
    .tt-mode-desc { font-size:11.5px; color:var(--ink-3); line-height:1.45; margin:0; }

    .tt-review-box { background:#fff; border:1px solid var(--line); border-radius:12px; padding:16px 18px; }
    .tt-review-head { display:flex; align-items:baseline; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:12px; padding-bottom:10px; border-bottom:1px solid var(--line); }
    .tt-review-head b { font-size:13px; font-weight:800; color:var(--navy); }
    .tt-review-head span { font-size:11.5px; color:var(--ink-3); }
    .tt-review-grid { display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); gap:10px 16px; }
    @media (min-width:720px) { .tt-review-grid { grid-template-columns:repeat(3, minmax(0, 1fr)); } }
    @media (max-width:440px) { .tt-review-grid { grid-template-columns:1fr; } }
    .tt-review-grid span { display:block; font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.08em; color:var(--ink-4); }
    .tt-review-grid b { display:block; font-size:12.5px; font-weight:700; color:var(--ink); margin-top:2px; overflow-wrap:anywhere; }

    /* Edit Workspace Banner & Roster */
    .tt-edit-banner {
        display:flex; align-items:center; justify-content:space-between; gap:12px; padding:14px 18px;
        border-radius:12px; background:#fff; border:1px solid var(--navy); margin-bottom:18px; flex-wrap:wrap;
    }
    .tt-edit-banner-info { display:flex; align-items:center; gap:10px; min-width:0; }
    .tt-edit-tag { padding:3px 9px; border-radius:6px; background:var(--navy); color:#fff; font-size:10px; font-weight:900; letter-spacing:.07em; text-transform:uppercase; flex-shrink:0; }
    .tt-roster-split { display:grid; grid-template-columns:1fr; gap:14px; margin-bottom:18px; }
    @media (min-width:800px) { .tt-roster-split { grid-template-columns:1fr 1fr; } }
    .tt-roster-box { background:var(--bg); border:1px solid var(--line); border-radius:10px; padding:15px; }
    .tt-roster-box h4 { margin:0 0 5px; font-size:12.5px; font-weight:800; color:var(--ink); }
    .tt-roster-box p { margin:0 0 11px; font-size:11.5px; color:var(--ink-3); line-height:1.45; }
    .tt-roster-quick-add { display:flex; gap:8px; flex-wrap:wrap; }
    .tt-roster-preview-box { background:#fff; border:1px solid var(--navy); border-radius:12px; padding:15px 16px; margin-bottom:18px; }
    .tt-csv-preview-card { border:1px solid var(--line); border-radius:10px; overflow:hidden; background:#fff; }
    .tt-csv-preview-head { display:flex; align-items:center; justify-content:space-between; padding:10px 14px; background:var(--bg); border-bottom:1px solid var(--line); font-size:10.5px; font-weight:800; color:var(--ink-3); text-transform:uppercase; letter-spacing:.06em; }
    .tt-csv-preview-scroll { max-height:220px; overflow:auto; }
    .tt-csv-table { width:100%; border-collapse:collapse; font-size:12px; min-width:560px; }
    .tt-csv-table th { background:var(--bg); color:var(--ink-3); font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.08em; padding:8px 12px; border-bottom:1px solid var(--line); text-align:left; white-space:nowrap; }
    .tt-csv-table td { padding:8px 12px; border-bottom:1px solid var(--line); color:var(--ink); font-family:'JetBrains Mono',monospace; font-size:11.5px; }

    /* Filters & Assessment List */
    .tt-filter-card { background:#fff; border:1px solid var(--line); border-radius:12px; padding:14px 16px; margin-bottom:16px; }
    .tt-filter-grid { display:grid; grid-template-columns:repeat(12, minmax(0, 1fr)); gap:12px; }
    .tt-card-grid { display:grid; grid-template-columns:1fr; gap:12px; }
    @media (min-width:860px) { .tt-card-grid { grid-template-columns:repeat(2, minmax(0, 1fr)); } }
    .tt-card { background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden; display:flex; flex-direction:column; }
    .tt-card.needs-endtime { border-color:var(--amber); }
    .tt-card-head { display:flex; align-items:flex-start; justify-content:space-between; gap:10px; padding:13px 16px; border-bottom:1px solid var(--line); background:var(--bg); flex-wrap:wrap; }
    .tt-card-title { margin:0; font-size:13.5px; font-weight:800; color:var(--ink); line-height:1.35; }
    .tt-card-title span { font-family:'JetBrains Mono',monospace; color:var(--navy); margin-right:6px; font-weight:700; }
    .tt-card-subtitle { margin:2px 0 0; font-size:11.5px; color:var(--ink-3); }
    .tt-card-meta-grid { display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); }
    @media (max-width:400px) { .tt-card-meta-grid { grid-template-columns:1fr; } .tt-card-stat { border-right:0 !important; } }
    .tt-card-stat { padding:10px 16px; border-right:1px solid var(--line); border-bottom:1px solid var(--line); min-width:0; overflow-wrap:break-word; }
    .tt-card-stat:nth-child(2n) { border-right:0; }
    .tt-card-stat span { display:block; font-size:9.5px; font-weight:800; text-transform:uppercase; letter-spacing:.08em; color:var(--ink-4); margin-bottom:3px; }
    .tt-card-stat b { display:block; font-size:12.5px; font-weight:700; color:var(--ink); line-height:1.3; }
    .tt-card-foot { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:10px 16px; background:#fff; margin-top:auto; flex-wrap:wrap; }
    .tt-card-foot-meta { font-size:11.5px; color:var(--ink-3); }
    .tt-card-actions { display:flex; align-items:center; gap:6px; flex-wrap:wrap; }

    @media (max-width:767px) { .tt-roster-table-wrap { display:none !important; } .tt-roster-cards { display:flex !important; } }
    @media (max-width:600px) {
        .tt-panel-body { padding:14px 12px; }
        .tt-form-group { padding:12px; }
        .tt-header-bar { flex-direction:column; gap:12px; }
        .tt-toolbar { width:100%; }
        .tt-toolbar > * { flex:1 1 auto; justify-content:center; }
        .tt-card-actions { width:100%; }
        .tt-card-actions .admin-action { flex:1 1 auto; }
    }
</style>

{{-- ─── Page Header & Contextual Navigation ────────────────────────────── --}}
@if($editEntry)
    <div class="tt-breadcrumb">
        <a href="{{ route('admin.dashboard') }}">Dashboard</a>
        <span>/</span>
        <a href="{{ route('admin.timetable', $typeFilter ? ['type' => $typeFilter] : []) }}">{{ $typeHeading }}</a>
        @if(!empty($editEntry->examination_id) && !empty($editEntry->examination_title))
            <span>/</span>
            <a href="{{ route('admin.examinations.show', $editEntry->examination_id) }}">{{ $editEntry->examination_title }}</a>
        @endif
        <span>/</span>
        <span>{{ $editEntry->course_code }}</span>
    </div>
@endif

<div class="tt-header-bar">
    <div>
        <div class="cx-eyebrow">
            @if($editEntry)
                Assessment Workspace
            @elseif($isExamView)
                Primary Academic Schedule
            @elseif($isMakeupView)
                Targeted Assessment
            @elseif($isTestView)
                Continuous Assessment
            @else
                Assessment Schedule
            @endif
        </div>
        <h1 style="margin:0;font-size:clamp(25px, 4vw, 36px);font-weight:900;letter-spacing:-.03em;color:var(--ink)">
            {{ $editEntry ? ($editEntry->course_code . ' — ' . ($editEntry->course_title ?: 'Assessment Setup')) : $typeHeading }}
        </h1>
        <p style="margin:6px 0 0;font-size:13px;color:var(--ink-3);max-width:680px;line-height:1.5">
            @if($editEntry)
                Configure schedule parameters and confirm the eligible candidate register for this assessment.
            @elseif($isMakeupView)
                Targeted re-sit and make-up assessments. Always exempt from school fee checks and scoped to explicit candidate rosters.
            @elseif($isTestView)
                In-semester tests managed per course and invigilator. Automatically exempt from school fee checks.
            @elseif($isExamView)
                Primary semester examination operations. Every examination requires a confirmed candidate register before verification begins.
            @else
                Manage regular examinations, continuous assessment tests, and make-up sessions across active semesters.
            @endif
        </p>
    </div>

    <div class="tt-toolbar">
        @if(!$editEntry)
            <button type="button" class="tt-btn-primary" id="toggleCreatePanelBtn">{{ $createCta }}</button>
            @if(($hasExaminations ?? false))
                <button type="button" class="tt-btn-secondary" id="toggleExamCreateBtn">New Examination</button>
            @endif
            <button type="button" class="tt-btn-secondary" id="toggleImportPanelBtn">Bulk CSV Import</button>
        @else
            @if(!empty($editEntry->examination_id))
                <a class="tt-btn-secondary" href="{{ route('admin.examinations.show', $editEntry->examination_id) }}">&larr; {{ $editEntry->examination_reference ?? 'Examination' }}</a>
            @endif
            <a class="tt-btn-secondary" href="{{ route('admin.attendance', ['timetable_id' => $editEntry->{$timetableKey}]) }}">Attendance Log &rarr;</a>
            <a class="tt-btn-secondary" href="{{ route('admin.timetable', $typeFilter ? ['type' => $typeFilter] : []) }}">&larr; Back to {{ $typeHeading }}</a>
        @endif
    </div>
</div>

{{-- ─── Missing End-Time Integrity Notice (Preserved) ─────────────────── --}}
@if(($missingEndTimeCount ?? 0) > 0)
    <div class="admin-notice warn" style="margin-bottom:16px">
        <strong>Action Required:</strong> {{ $missingEndTimeCount }} timetable record(s) have no end time recorded. Scanning is blocked for these assessments until an end time is set. Edit the highlighted entries below to set an end time.
    </div>
@endif

@if(!$editEntry && ($registerIncompleteCount ?? 0) > 0)
    @php $firstIncomplete = $entries->getCollection()->first(fn($e) => ($e->register_status ?? 'incomplete') !== 'confirmed'); @endphp
    <div class="admin-notice warn" style="margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
        <div>
            <strong>Register Confirmation Needed:</strong> {{ $registerIncompleteCount }} scheduled assessment{{ $registerIncompleteCount !== 1 ? 's' : '' }} {{ $registerIncompleteCount !== 1 ? 'have' : 'has' }} an incomplete candidate register. Students cannot generate QR passes until candidates are enrolled and the register is confirmed.
        </div>
        @if($firstIncomplete)
            <a class="admin-action" href="{{ route('admin.timetable', array_filter(['edit' => $firstIncomplete->{$timetableKey}, 'type' => $typeFilter])) }}" style="flex-shrink:0">
                Review {{ $firstIncomplete->course_code }} &rarr;
            </a>
        @endif
    </div>
@endif

{{-- ─── Regular Examinations Dedicated Readiness Strip ────────────────── --}}
@if($isExamView && !$editEntry && isset($examWorkspaceMetrics))
    <section class="tt-ops-shell" aria-label="Regular examination session readiness">
        <div class="tt-ops-top">
            <div class="tt-ops-session">
                <span class="admin-status green">Active Session</span>
                <span>{{ $activeSession->semester ?? 'Current Semester' }} &mdash; {{ $activeSession->academic_year ?? '' }}</span>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <a class="admin-action ghost" href="{{ route('admin.attendance', ['type' => 'exam']) }}">Exam Attendance &rarr;</a>
                <a class="admin-action ghost" href="{{ route('admin.live-sessions') }}">Live Halls &rarr;</a>
            </div>
        </div>
        <div class="tt-ops-stats">
            <div class="tt-ops-cell">
                <span class="tt-ops-label">Scheduled Exams</span>
                <span class="tt-ops-val">{{ $examWorkspaceMetrics['total_exams'] ?? 0 }}</span>
                <span class="tt-ops-sub">{{ $examWorkspaceMetrics['today_exams'] ?? 0 }} scheduled today</span>
            </div>
            <div class="tt-ops-cell">
                <span class="tt-ops-label">Register Readiness</span>
                <span class="tt-ops-val" style="color:{{ ($examWorkspaceMetrics['incomplete_registers'] ?? 0) === 0 ? 'var(--emerald)' : 'var(--amber)' }}">
                    {{ $examWorkspaceMetrics['confirmed_registers'] ?? 0 }} / {{ $examWorkspaceMetrics['total_exams'] ?? 0 }}
                </span>
                <span class="tt-ops-sub">{{ $examWorkspaceMetrics['incomplete_registers'] ?? 0 }} awaiting confirmation</span>
            </div>
            <div class="tt-ops-cell">
                <span class="tt-ops-label">Enrolled Candidates</span>
                <span class="tt-ops-val">{{ number_format($examWorkspaceMetrics['total_candidates'] ?? 0) }}</span>
                <span class="tt-ops-sub">Across confirmed &amp; draft registers</span>
            </div>
            <div class="tt-ops-cell">
                <span class="tt-ops-label">Attendance Tracker</span>
                <span class="tt-ops-val" style="color:var(--emerald)">{{ $examWorkspaceMetrics['live_checked_in'] ?? 0 }}</span>
                <span class="tt-ops-sub">{{ $examWorkspaceMetrics['live_submitted'] ?? 0 }} submitted &middot; {{ $examWorkspaceMetrics['live_flagged'] ?? 0 }} flagged</span>
            </div>
        </div>
    </section>
@elseif(($isMakeupView || $isTestView) && !$editEntry)
    <div class="tt-context-note">
        <div>
            <strong>{{ $isMakeupView ? 'Make-up Workflow:' : 'Test Workflow:' }}</strong>
            {{ $isMakeupView
                ? 'Designed for selected re-sit or supplementary students. Payment checks are bypassed automatically.'
                : 'Designed for continuous assessment tests. Payment checks are bypassed automatically.' }}
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="admin-action ghost" href="{{ route('admin.timetable', ['type' => 'exam']) }}">Regular Exams</a>
            <a class="admin-action ghost" href="{{ route('admin.timetable', ['type' => $isMakeupView ? 'test' : 'makeup']) }}">{{ $isMakeupView ? 'Switch to Tests' : 'Switch to Make-ups' }}</a>
        </div>
    </div>
@endif

{{-- ─── Edit Mode Summary Strip ───────────────────────────────────────── --}}
@if($editEntry)
    <div class="tt-edit-banner">
        <div class="tt-edit-banner-info">
            <span class="tt-edit-tag">{{ $typeLabel($editEntry->assessment_type ?? 'exam') }}</span>
            <div style="min-width:0">
                <strong style="color:var(--navy);font-size:13.5px;display:block">{{ $editEntry->course_code }} &middot; {{ $editEntry->course_title ?: 'Untitled Assessment' }}</strong>
                <span style="display:block;font-size:11.5px;color:var(--ink-3)">
                    {{ $editEntry->dept_name ?? 'Department' }} &middot; {{ $editEntry->level }} Level
                    @if(!empty($editEntry->semester)) &middot; {{ $editEntry->semester }} {{ $editEntry->academic_year }} @endif
                </span>
            </div>
        </div>
        <span class="admin-status {{ ($editEntry->register_status ?? 'incomplete') === 'confirmed' ? 'green' : 'amber' }}">
            {{ ($editEntry->register_status ?? 'incomplete') === 'confirmed' ? 'Register Confirmed' : 'Register Incomplete' }}
        </span>
    </div>
@endif

{{-- ─── 3-Step Creation / Configuration Form ──────────────────────────── --}}
@include('admin.timetable.partials._schedule-form')

@if(!$editEntry && ($hasExaminations ?? false))
    @include('admin.timetable.partials._examination-create')
@endif

{{-- ─── Candidate Register & Importer (Focused Edit Workspace) ────────── --}}
@if($editEntry && $hasRosterTable)
    @include('admin.timetable.partials._roster-workspace')
@endif

{{-- ─── Bulk CSV Importer & Schedule Listing (Hidden during single-entry edit) --}}
@if(!$editEntry)
    @include('admin.timetable.partials._bulk-import')

    @if(($hasExaminations ?? false) && ($examinations ?? collect())->isNotEmpty())
        @php
            $examBuckets = [
                ['title' => 'Current & Upcoming Examinations', 'items' => $examinations->filter(fn ($g) => in_array($g->temporal_tier ?? 'upcoming', [\App\Services\AssessmentTimeService::TIER_CURRENT, \App\Services\AssessmentTimeService::TIER_UPCOMING], true))->values(), 'collapsible' => false],
                ['title' => 'Recently Completed Examinations', 'items' => $examinations->filter(fn ($g) => ($g->temporal_tier ?? '') === \App\Services\AssessmentTimeService::TIER_RECENTLY_COMPLETED)->values(), 'collapsible' => false],
                ['title' => 'Previous / Historical Examinations', 'items' => $examinations->filter(fn ($g) => ($g->temporal_tier ?? '') === \App\Services\AssessmentTimeService::TIER_HISTORICAL)->values(), 'collapsible' => true],
            ];
        @endphp
        <section class="admin-section" style="margin-top:4px;margin-bottom:20px">
            <div class="admin-section-head">
                <h2>Examination Arrangements ({{ $examinations->count() }})</h2>
                <span>Overall examinations holding shared payment &amp; default settings &middot; papers keep independent rosters and schedules</span>
            </div>
            <div class="admin-section-body" style="display:grid;gap:14px">
                @foreach($examBuckets as $eb)
                    @if($eb['items']->isEmpty()) @continue @endif
                    @if($eb['collapsible'])
                        <details style="border:1px solid var(--line);border-radius:10px;background:var(--bg);padding:10px 14px">
                            <summary style="font-size:12px;font-weight:800;color:var(--ink-2);cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center">
                                <span>{{ $eb['title'] }} ({{ $eb['items']->count() }})</span>
                                <span style="font-size:11px;color:var(--ink-3);font-weight:600">Show / Hide</span>
                            </summary>
                            <div style="display:grid;gap:10px;margin-top:10px">
                    @else
                        <div style="display:grid;gap:10px">
                            <div style="font-size:11px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-3)">{{ $eb['title'] }} ({{ $eb['items']->count() }})</div>
                    @endif
                    @foreach($eb['items'] as $exGrp)
                        @php $isHistEx = in_array($exGrp->temporal_tier ?? '', [\App\Services\AssessmentTimeService::TIER_RECENTLY_COMPLETED, \App\Services\AssessmentTimeService::TIER_HISTORICAL], true); @endphp
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 14px;border:1px solid var(--line);border-radius:10px;background:{{ $isHistEx ? 'var(--bg)' : '#fff' }}">
                            <div style="min-width:0;flex:1 1 240px">
                                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                                    <span class="mono" style="font-size:11px;font-weight:800;padding:2px 7px;border-radius:6px;background:rgba(51,71,95,.09);color:var(--navy)">{{ $exGrp->reference_code }}</span>
                                    <strong style="font-size:14px;color:var(--ink)">{{ $exGrp->title }}</strong>
                                    @if(!empty($exGrp->tier_label))
                                        <span class="admin-status {{ ($exGrp->temporal_tier ?? '') === 'current' ? 'green' : (($exGrp->temporal_tier ?? '') === 'upcoming' ? 'amber' : 'neutral') }}" style="font-size:10px">{{ $exGrp->tier_label }}</span>
                                    @endif
                                </div>
                                <div style="font-size:12px;color:var(--ink-3);margin-top:4px">
                                    {{ $exGrp->semester }} {{ $exGrp->academic_year }}
                                    &middot; <strong>{{ $exGrp->courses_count }}</strong> course paper{{ $exGrp->courses_count === 1 ? '' : 's' }}
                                    ({{ $exGrp->confirmed_count }} confirmed)
                                    &middot; <strong>{{ $exGrp->unique_candidates }}</strong> unique student{{ $exGrp->unique_candidates === 1 ? '' : 's' }}
                                    ({{ $exGrp->total_registrations }} course registration{{ $exGrp->total_registrations === 1 ? '' : 's' }})
                                </div>
                            </div>
                            <div style="display:flex;gap:8px;flex-wrap:wrap">
                                <a class="admin-action ghost" href="{{ route('admin.timetable', array_filter(['type' => $typeFilter, 'examination_id' => $exGrp->id])) }}" style="min-height:32px;padding:0 11px;font-size:11.5px">Filter Courses</a>
                                <a class="admin-action" href="{{ route('admin.examinations.show', $exGrp->id) }}" style="min-height:32px;padding:0 12px;font-size:11.5px">Manage Examination &rarr;</a>
                            </div>
                        </div>
                    @endforeach
                    @if($eb['collapsible'])
                            </div>
                        </details>
                    @else
                        </div>
                    @endif
                @endforeach
            </div>
        </section>
    @endif

    <section class="admin-section" style="margin-top:4px">
        <div class="admin-section-head">
            <h2>{{ $typeHeading }} Records</h2>
            <span>{{ $entries->total() }} scheduled assessment{{ $entries->total() !== 1 ? 's' : '' }}</span>
        </div>
        <div class="admin-section-body">
            <div class="tt-filter-card">
                <form method="GET" class="tt-filter-grid">
                    @if($typeFilter)
                        <input type="hidden" name="type" value="{{ $typeFilter }}">
                    @else
                        <div class="tt-field tt-col-3">
                            <label>Category</label>
                            <select name="type">
                                <option value="">All Categories</option>
                                <option value="exam" @selected(request('type') === 'exam')>Regular Exam</option>
                                <option value="test" @selected(request('type') === 'test')>In-Semester Test</option>
                                <option value="makeup" @selected(request('type') === 'makeup')>Make-up</option>
                            </select>
                        </div>
                    @endif

                    <div class="tt-field tt-col-3">
                        <label>Session</label>
                        <select name="session_id">
                            <option value="">All Sessions</option>
                            @foreach($sessions as $session)
                                <option value="{{ $session->session_id }}" @selected(request('session_id') == $session->session_id)>
                                    {{ $session->semester }} &mdash; {{ $session->academic_year }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="tt-field tt-col-3">
                        <label>Department</label>
                        <select name="department_id">
                            <option value="">All Departments</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->dept_id }}" @selected(request('department_id') == $department->dept_id)>
                                    {{ $department->dept_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="tt-field tt-col-3">
                        <label>Level</label>
                        <select name="level">
                            <option value="">All Levels</option>
                            @foreach(['100','200','300','400','500'] as $level)
                                <option value="{{ $level }}" @selected(request('level') === $level)>{{ $level }} Level</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="tt-field {{ $typeFilter ? 'tt-col-6' : 'tt-col-6' }}">
                        <label>Date</label>
                        <input name="date" value="{{ request('date') }}" type="date">
                    </div>

                    <div class="tt-field {{ $typeFilter ? 'tt-col-6' : 'tt-col-6' }}" style="justify-content:flex-end">
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            <button class="admin-action" type="submit" style="flex:1">Apply Filters</button>
                            <a class="admin-action ghost" href="{{ route('admin.timetable', $typeFilter ? ['type' => $typeFilter] : []) }}">Reset</a>
                        </div>
                    </div>
                </form>
            </div>

            @php
                $entryColl = $entries->getCollection();
                $ttSections = [
                    ['title' => 'Current & Active Window', 'items' => $entryColl->filter(fn ($e) => $e->time_status?->isOperational() ?? false)->values(), 'collapsible' => false],
                    ['title' => 'Upcoming Examinations', 'items' => $entryColl->filter(fn ($e) => ($e->time_status?->isUpcoming() ?? false) || ($e->time_status?->isInvalidSchedule() ?? false))->values(), 'collapsible' => false],
                    ['title' => 'Recently Completed', 'items' => $entryColl->filter(fn ($e) => $e->time_status?->isRecentlyCompleted() ?? false)->values(), 'collapsible' => false],
                    ['title' => 'Previous / Historical Examinations', 'items' => $entryColl->filter(fn ($e) => $e->time_status?->isOldHistorical() ?? false)->values(), 'collapsible' => $entryColl->contains(fn ($e) => $e->time_status?->isActiveOrUpcoming() ?? false)],
                ];
            @endphp

            @if($entryColl->isEmpty())
                <div class="admin-empty" style="text-align:center;padding:38px 20px">
                    <strong>No {{ strtolower($typeHeading) }} scheduled yet</strong>
                    Use "{{ $createCta }}" above to configure a new assessment, or import a timetable CSV batch.
                </div>
            @else
                @foreach($ttSections as $ttSec)
                    @if($ttSec['items']->isEmpty()) @continue @endif
                    @if($ttSec['collapsible'])
                        <details style="margin-top:16px;border:1px solid var(--line);border-radius:12px;background:var(--bg);padding:12px 14px">
                            <summary style="font-size:12.5px;font-weight:800;color:var(--ink-2);cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center">
                                <span>{{ $ttSec['title'] }} ({{ $ttSec['items']->count() }})</span>
                                <span style="font-size:11px;color:var(--ink-3);font-weight:600">Show / Hide</span>
                            </summary>
                            <div class="tt-card-grid" style="margin-top:12px">
                    @else
                        <div style="margin-top:12px">
                            <h3 style="font-size:11px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-3);margin:0 0 10px">{{ $ttSec['title'] }} ({{ $ttSec['items']->count() }})</h3>
                            <div class="tt-card-grid">
                    @endif
                    @foreach($ttSec['items'] as $entry)
                    @php
                        $ts = $entry->time_status ?? null;
                        $statusColour = match($ts?->state ?? $entry->status) {
                            'in_progress', 'early_scanning', 'active' => 'green',
                            'late_scanning', 'upcoming' => 'amber',
                            'completed', 'ended' => 'blue',
                            'cancelled', 'invalid_schedule' => 'red',
                            default => 'amber',
                        };
                        $statusDisplay = $ts?->badge_label ?? ucfirst($entry->status);
                        $entryType = $entry->assessment_type ?? 'exam';
                        $paymentLabel = in_array($entryType, ['test', 'makeup'], true)
                            ? 'Fee exempt'
                            : (($entry->payment_required ?? null) === null
                                ? 'Inherits default'
                                : ((int) $entry->payment_required === 1 ? 'Required' : 'Exempt'));
                        $examinerName = ($hasExaminerId ?? false) && !empty($entry->examiner_name) ? $entry->examiner_name : null;
                        $formattedDate = $entry->exam_date
                            ? \Illuminate\Support\Carbon::parse($entry->exam_date, \App\Services\AssessmentTimeService::TIMEZONE)->format('D, d M Y')
                            : '—';
                        $hasMissingEndTime = empty($entry->end_time);
                        $timeRange = substr($entry->start_time, 0, 5) . ($hasMissingEndTime ? ' (Missing End Time)' : ' – ' . substr($entry->end_time, 0, 5));
                    @endphp
                    <article class="tt-card {{ $hasMissingEndTime ? 'needs-endtime' : '' }}">
                        <div class="tt-card-head">
                            <div style="min-width:0">
                                <h3 class="tt-card-title">
                                    <span>{{ $entry->course_code }}</span>{{ $entry->course_title ?: 'Untitled Assessment' }}
                                </h3>
                                <p class="tt-card-subtitle">
                                    {{ $entry->dept_name }} &middot; {{ $entry->level }} Level &middot; {{ $typeLabel($entryType) }}
                                    @if(!empty($entry->examination_id) && !empty($entry->examination_reference))
                                        &middot; <a href="{{ route('admin.examinations.show', $entry->examination_id) }}" style="color:var(--navy);font-weight:700;text-decoration:none">{{ $entry->examination_reference }} ({{ \Illuminate\Support\Str::limit($entry->examination_title, 26) }})</a>
                                    @endif
                                    @if($ts?->relative_label)
                                        &middot; <strong style="color:{{ $ts->isOperational() ? 'var(--emerald)' : ($ts->isHistorical() ? 'var(--ink-4)' : 'var(--navy)') }}">{{ $ts->relative_label }}</strong>
                                    @endif
                                </p>
                            </div>
                            <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                                <span class="admin-status {{ ($entry->register_status ?? 'incomplete') === 'confirmed' ? 'green' : 'amber' }}">
                                    {{ ($entry->register_status ?? 'incomplete') === 'confirmed' ? 'Confirmed' : 'Incomplete' }}
                                </span>
                                @if($hasMissingEndTime)
                                    <span class="admin-status red">No End Time</span>
                                @endif
                                <span class="admin-status {{ $statusColour }}">{{ $statusDisplay }}</span>
                            </div>
                        </div>

                        <div class="tt-card-meta-grid">
                            <div class="tt-card-stat">
                                <span>Date</span>
                                <b>{{ $formattedDate }}</b>
                            </div>
                            <div class="tt-card-stat">
                                <span>Time</span>
                                <b>{{ $timeRange }}</b>
                            </div>
                            <div class="tt-card-stat">
                                <span>Venue</span>
                                <b>{{ $entry->venue }}</b>
                            </div>
                            <div class="tt-card-stat">
                                <span>Session</span>
                                <b>{{ $entry->semester }} {{ $entry->academic_year }}</b>
                            </div>
                        </div>

                        <div class="tt-card-foot">
                            <div class="tt-card-foot-meta">
                                @if(($hasExaminerId ?? false))
                                    <span>Invigilator: <strong>{{ $examinerName ?: 'Unassigned' }}</strong></span> &middot;
                                @endif
                                <span>Fee: <strong>{{ $paymentLabel }}</strong></span>
                            </div>
                            <div class="tt-card-actions">
                                <a class="admin-action ghost" href="{{ route('admin.attendance', ['timetable_id' => $entry->{$timetableKey}]) }}">Attendance</a>
                                <a class="admin-action {{ ($entry->register_status ?? 'incomplete') === 'confirmed' ? 'ghost' : '' }}" href="{{ route('admin.timetable', array_filter(['edit' => $entry->{$timetableKey}, 'type' => $typeFilter])) }}">
                                    {{ ($entry->register_status ?? 'incomplete') === 'confirmed' ? 'Manage & Roster' : 'Confirm Register' }}
                                </a>
                                <form method="POST" action="{{ route('admin.timetable.destroy', $entry->{$timetableKey}) }}" style="display:inline">
                                    @csrf @method('DELETE')
                                    <button class="admin-action ghost" type="button" data-confirm-action="Delete" style="color:var(--red);border-color:rgba(138,91,91,.22)">Delete</button>
                                </form>
                            </div>
                        </div>
                    </article>
                @endforeach
                    @if($ttSec['collapsible'])
                            </div>
                        </details>
                    @else
                            </div>
                        </div>
                    @endif
                @endforeach
            @endif

            @if($entries->hasPages())
                <div style="margin-top:18px">{{ $entries->links() }}</div>
            @endif
        </div>
    </section>
@endif
@endsection

@push('admin-scripts')
<script>
(function () {
    // ── Progressive disclosure toggles ────────────────────
    const createPanel = document.getElementById('createSchedulePanel');
    const toggleCreateBtn = document.getElementById('toggleCreatePanelBtn');
    const createToggleHead = document.getElementById('createPanelToggle');
    const cancelCreateBtn = document.getElementById('cancelCreatePanelBtn');

    const importPanel = document.getElementById('bulkImportPanel');
    const toggleImportBtn = document.getElementById('toggleImportPanelBtn');
    const importToggleHead = document.getElementById('importPanelToggle');
    const cancelImportBtn = document.getElementById('cancelImportPanelBtn');

    function togglePanel(panel, btn, openText, closeText) {
        if (!panel) return;
        const isCollapsed = panel.classList.contains('collapsed');
        panel.classList.toggle('collapsed', !isCollapsed);
        if (btn) btn.classList.toggle('active', isCollapsed);
        const txt = panel.querySelector('.toggle-text');
        if (txt) txt.textContent = isCollapsed ? (closeText || 'Collapse') : (openText || 'Expand');
        if (isCollapsed) panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    toggleCreateBtn?.addEventListener('click', () => togglePanel(createPanel, toggleCreateBtn, 'Open Setup', 'Collapse'));
    createToggleHead?.addEventListener('click', () => togglePanel(createPanel, toggleCreateBtn, 'Open Setup', 'Collapse'));
    cancelCreateBtn?.addEventListener('click', () => {
        createPanel?.classList.add('collapsed');
        toggleCreateBtn?.classList.remove('active');
    });

    toggleImportBtn?.addEventListener('click', () => togglePanel(importPanel, toggleImportBtn, 'Expand Importer', 'Collapse'));
    importToggleHead?.addEventListener('click', () => togglePanel(importPanel, toggleImportBtn, 'Expand Importer', 'Collapse'));
    cancelImportBtn?.addEventListener('click', () => {
        importPanel?.classList.add('collapsed');
        toggleImportBtn?.classList.remove('active');
    });

    // ── 3-Step Assessment Setup Stepper ───────────────────
    const stepBtns = Array.from(document.querySelectorAll('[data-tt-step-target]'));
    const stepPanes = Array.from(document.querySelectorAll('[data-tt-step-pane]'));

    function goToStep(stepNum) {
        const target = String(stepNum);
        stepPanes.forEach(p => p.classList.toggle('active', p.dataset.ttStepPane === target));
        stepBtns.forEach(b => {
            const num = Number(b.dataset.ttStepTarget);
            b.classList.toggle('active', String(num) === target);
            b.classList.toggle('done', num < Number(target));
        });
        syncReviewSummary();
    }

    stepBtns.forEach(btn => btn.addEventListener('click', () => goToStep(btn.dataset.ttStepTarget)));
    document.querySelectorAll('[data-tt-next]').forEach(btn => {
        btn.addEventListener('click', () => {
            const currentPane = btn.closest('[data-tt-step-pane]');
            if (currentPane) {
                const required = currentPane.querySelectorAll('[required]');
                for (const input of required) {
                    if (!input.reportValidity()) return;
                }
            }
            goToStep(btn.dataset.ttNext);
        });
    });
    document.querySelectorAll('[data-tt-prev]').forEach(btn => {
        btn.addEventListener('click', () => goToStep(btn.dataset.ttPrev));
    });

    // ── Live Duration & Payment Hint Sync ─────────────────
    const startInput = document.getElementById('fieldStartTime');
    const endInput = document.getElementById('fieldEndTime');
    const durationBadge = document.getElementById('liveDurationBadge');
    const typeField = document.getElementById('fieldAssessmentType');
    const paymentExemptHint = document.getElementById('paymentExemptHint');
    const typeHelperText = document.getElementById('typeHelperText');

    function calcDurationText() {
        if (!startInput?.value || !endInput?.value) {
            if (durationBadge) {
                durationBadge.textContent = 'Duration: —';
                durationBadge.classList.remove('bad');
            }
            return '—';
        }
        const [sh, sm] = startInput.value.split(':').map(Number);
        const [eh, em] = endInput.value.split(':').map(Number);
        const mins = (eh * 60 + em) - (sh * 60 + sm);
        if (mins <= 0) {
            if (durationBadge) {
                durationBadge.textContent = 'End time must be after start time';
                durationBadge.classList.add('bad');
            }
            return 'Invalid time range';
        }
        const hrs = Math.floor(mins / 60);
        const rem = mins % 60;
        const label = (hrs > 0 ? hrs + 'h ' : '') + (rem > 0 ? rem + 'm ' : '') + '(' + mins + ' mins)';
        if (durationBadge) {
            durationBadge.textContent = 'Duration: ' + label;
            durationBadge.classList.remove('bad');
        }
        return label;
    }

    function syncTypeNotes() {
        if (!typeField) return;
        const t = typeField.value;
        const exempt = t === 'test' || t === 'makeup';
        if (paymentExemptHint) paymentExemptHint.style.display = exempt ? '' : 'none';
        if (typeHelperText) {
            typeHelperText.textContent = t === 'makeup'
                ? 'Fee-exempt targeted assessment. Ideal for carry-over or missed-test rosters.'
                : 'Fee-exempt continuous assessment test managed with its own schedule and register.';
        }
    }

    function syncReviewSummary() {
        const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val || '—'; };
        const code = (document.getElementById('fieldCourseCode')?.value || '').toUpperCase().trim();
        const title = document.getElementById('fieldCourseTitle')?.value.trim();
        setTxt('revCourse', code ? (title ? `${code} — ${title}` : code) : 'Not entered');

        const typeVal = typeField?.value || 'exam';
        const typeText = typeVal === 'test' ? 'In-Semester Test (Fee-exempt)'
            : (typeVal === 'makeup' ? 'Make-up Examination (Fee-exempt)' : 'Regular Examination');
        setTxt('revType', typeText);

        const deptSel = document.getElementById('fieldDepartmentId');
        const deptTxt = deptSel?.options[deptSel.selectedIndex]?.text || '';
        const lvl = document.getElementById('fieldLevel')?.value || '';
        setTxt('revCohort', [deptTxt, lvl ? `${lvl} Level` : ''].filter(Boolean).join(' · '));

        const dateVal = document.getElementById('fieldExamDate')?.value || '';
        const dur = calcDurationText();
        const timeStr = (startInput?.value && endInput?.value) ? `${startInput.value}–${endInput.value}` : '';
        setTxt('revTiming', [dateVal, timeStr, dur !== '—' ? dur : ''].filter(Boolean).join(' · ') || 'Not scheduled');

        setTxt('revVenue', document.getElementById('fieldVenue')?.value.trim() || 'Not specified');

        const exSel = document.getElementById('fieldExaminerId');
        const exTxt = exSel && exSel.value ? exSel.options[exSel.selectedIndex]?.text : 'Unassigned';
        setTxt('revExaminer', exTxt);
    }

    startInput?.addEventListener('input', () => { calcDurationText(); syncReviewSummary(); });
    endInput?.addEventListener('input', () => { calcDurationText(); syncReviewSummary(); });
    typeField?.addEventListener('change', () => { syncTypeNotes(); syncReviewSummary(); });
    document.getElementById('timetableEntryForm')?.addEventListener('input', syncReviewSummary);
    calcDurationText();
    syncTypeNotes();
    syncReviewSummary();

    // ── Roster Mode Radio Selection Cards ─────────────────
    const modeCards = [
        { card: document.getElementById('modeAllCard'), radio: document.getElementById('modeAllRadio') },
        { card: document.getElementById('modeManualCard'), radio: document.getElementById('modeManualRadio') },
        { card: document.getElementById('modeCsvCard'), radio: document.getElementById('modeCsvRadio') }
    ];
    const rosterCsvWrap = document.getElementById('createRosterCsvWrap');
    const confirmRegisterNowWrap = document.getElementById('confirmRegisterNowWrap');

    function syncModeCards() {
        modeCards.forEach(item => {
            if (!item.card || !item.radio) return;
            item.card.classList.toggle('selected', item.radio.checked);
        });
        const allRadio = document.getElementById('modeAllRadio');
        const csvRadio = document.getElementById('modeCsvRadio');
        if (confirmRegisterNowWrap) {
            confirmRegisterNowWrap.style.display = (allRadio && allRadio.checked) ? 'block' : 'none';
        }
        if (rosterCsvWrap) {
            rosterCsvWrap.style.display = (csvRadio && csvRadio.checked) ? 'block' : 'none';
        }
    }
    modeCards.forEach(item => {
        if (!item.card || !item.radio) return;
        item.card.addEventListener('click', e => {
            if (e.target.tagName !== 'INPUT') item.radio.checked = true;
            syncModeCards();
        });
        item.radio.addEventListener('change', syncModeCards);
    });

    // ── Timetable Bulk CSV Preview ────────────────────────
    const csvInput = document.getElementById('csvFileInput');
    const importBtn = document.getElementById('csvImportBtn');
    const previewWrap = document.getElementById('csvPreviewWrap');
    const previewHead = document.getElementById('csvPreviewHead');
    const previewBody = document.getElementById('csvPreviewBody');
    const importInfo = document.getElementById('csvImportInfo');

    csvInput?.addEventListener('change', function () {
        const file = this.files && this.files[0];
        if (!file) {
            if (previewWrap) previewWrap.style.display = 'none';
            if (importBtn) importBtn.disabled = true;
            return;
        }
        const reader = new FileReader();
        reader.onload = function (e) {
            const rows = parseCsv(e.target.result);
            if (rows.length < 2) {
                if (importInfo) importInfo.textContent = 'File appears empty or missing data rows.';
                if (previewWrap) previewWrap.style.display = 'block';
                if (importBtn) importBtn.disabled = true;
                return;
            }
            const headers = rows[0];
            const dataRows = rows.slice(1, 6);
            if (previewHead) previewHead.innerHTML = '<tr>' + headers.map(h => '<th>' + esc(h) + '</th>').join('') + '</tr>';
            if (previewBody) {
                previewBody.innerHTML = dataRows.map(row => '<tr>' + headers.map((_, i) => '<td>' + esc(row[i] ?? '') + '</td>').join('') + '</tr>').join('');
            }
            const total = rows.length - 1;
            if (importInfo) importInfo.textContent = total + ' data row' + (total !== 1 ? 's' : '') + ' detected';
            if (previewWrap) previewWrap.style.display = 'block';
            if (importBtn) importBtn.disabled = false;
        };
        reader.readAsText(file);
    });

    function parseCsv(text) {
        const rows = [];
        const lines = text.replace(/\r\n/g, '\n').replace(/\r/g, '\n').trim().split('\n');
        for (let l = 0; l < lines.length; l++) {
            if (!lines[l].trim()) continue;
            const row = [];
            let cur = '', inQ = false;
            const line = lines[l];
            for (let i = 0; i < line.length; i++) {
                const c = line[i];
                if (c === '"') {
                    if (inQ && line[i + 1] === '"') { cur += '"'; i++; }
                    else { inQ = !inQ; }
                } else if (c === ',' && !inQ) {
                    row.push(cur); cur = '';
                } else {
                    cur += c;
                }
            }
            row.push(cur);
            rows.push(row);
        }
        return rows;
    }

    function esc(str) {
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // ── Multi-Course Examination Arrangement Toggles & Dynamic Course Rows ──
    const examCreatePanel = document.getElementById('createExaminationPanel');
    const toggleExamCreateBtn = document.getElementById('toggleExamCreateBtn');
    const examCreateHead = document.getElementById('examCreatePanelToggle');
    const cancelExamCreateBtn = document.getElementById('cancelExamCreateBtn');

    toggleExamCreateBtn?.addEventListener('click', () => togglePanel(examCreatePanel, toggleExamCreateBtn, 'Open Multi-Course Setup', 'Collapse'));
    examCreateHead?.addEventListener('click', () => togglePanel(examCreatePanel, toggleExamCreateBtn, 'Open Multi-Course Setup', 'Collapse'));
    cancelExamCreateBtn?.addEventListener('click', () => {
        examCreatePanel?.classList.add('collapsed');
        toggleExamCreateBtn?.classList.remove('active');
    });

    const addCourseBtn = document.getElementById('addExamCourseRowBtn');
    const coursesContainer = document.getElementById('multiExamCoursesList');
    let nextCourseIdx = 1;
    addCourseBtn?.addEventListener('click', () => {
        if (!coursesContainer) return;
        const first = coursesContainer.querySelector('.multi-course-item');
        if (!first) return;
        const clone = first.cloneNode(true);
        const idx = nextCourseIdx++;
        clone.dataset.idx = String(idx);
        clone.querySelectorAll('input, select').forEach(el => {
            if (el.name) el.name = el.name.replace(/courses\[\d+\]/, 'courses[' + idx + ']');
            if (el.tagName === 'INPUT') el.value = '';
            if (el.tagName === 'SELECT') el.selectedIndex = el.name?.includes('enrollment_mode') ? 1 : 0;
        });
        const removeBar = document.createElement('div');
        removeBar.style.cssText = 'display:flex;justify-content:flex-end;margin-top:8px';
        const remBtn = document.createElement('button');
        remBtn.type = 'button';
        remBtn.className = 'admin-action ghost';
        remBtn.style.cssText = 'min-height:28px;padding:0 10px;font-size:11px;color:var(--red);border-color:rgba(138,91,91,.3)';
        remBtn.textContent = 'Remove Course';
        remBtn.addEventListener('click', () => clone.remove());
        removeBar.appendChild(remBtn);
        clone.appendChild(removeBar);
        coursesContainer.appendChild(clone);
    });
})();
</script>
@endpush
