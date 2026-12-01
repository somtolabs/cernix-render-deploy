@extends('layouts.admin-control')

@section('admin-title', ($exam->title ?? 'Examination') . ' — Examination Workspace')

@section('admin-content')
@php
    $typeLabels = ['exam' => 'Regular Examination', 'test' => 'In-Semester Test', 'makeup' => 'Make-up Examination'];
    $typeLabel  = $typeLabels[$exam->assessment_type ?? 'exam'] ?? 'Examination';
    $typeParam  = match($exam->assessment_type ?? 'exam') { 'makeup' => 'makeup', 'test' => 'test', default => 'exam' };
    $defDept    = old('department_id', $exam->default_department_id ?? '');
    $defLevel   = old('level', $exam->default_level ?? '400');
    $defDate    = old('exam_date', $exam->default_exam_date ?? '');
    $defStart   = old('start_time', !empty($exam->default_start_time) ? substr((string) $exam->default_start_time, 0, 5) : '');
    $defEnd     = old('end_time', !empty($exam->default_end_time) ? substr((string) $exam->default_end_time, 0, 5) : '');
    $defVenue   = old('venue', $exam->default_venue ?? '');
    $defExamId  = old('examiner_id', $exam->default_examiner_id ?? '');
@endphp

<style>
    .ex-crumb { display:flex; align-items:center; gap:6px; font-size:11px; font-weight:800; color:var(--ink-4); text-transform:uppercase; letter-spacing:.09em; margin-bottom:6px; flex-wrap:wrap; }
    .ex-crumb a { color:var(--navy); text-decoration:none; }
    .ex-crumb a:hover { text-decoration:underline; }
    .ex-ref-chip { display:inline-block; font-family:'JetBrains Mono',monospace; font-size:11px; font-weight:800; padding:2px 8px; border-radius:6px; background:rgba(51,71,95,.09); color:var(--navy); border:1px solid rgba(51,71,95,.2); }

    .ex-kpi-strip { display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); border:1px solid var(--line); border-radius:12px; background:#fff; overflow:hidden; margin-bottom:18px; }
    .ex-kpi-cell { padding:13px 16px; border-right:1px solid var(--line); min-width:0; }
    .ex-kpi-cell:last-child { border-right:0; }
    .ex-kpi-label { font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.08em; color:var(--ink-4); }
    .ex-kpi-val { font-family:'JetBrains Mono',monospace; font-size:21px; font-weight:900; color:var(--ink); margin-top:3px; line-height:1.15; }
    .ex-kpi-sub { font-size:11px; color:var(--ink-3); margin-top:2px; }

    .ex-table-wrap { overflow-x:auto; border:1px solid var(--line); border-radius:12px; background:#fff; }
    .ex-table { width:100%; border-collapse:collapse; font-size:12.5px; min-width:740px; }
    .ex-table th { padding:10px 14px; text-align:left; font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.08em; color:var(--ink-4); background:var(--bg); border-bottom:1px solid var(--line); }
    .ex-table td { padding:11px 14px; border-bottom:1px solid var(--line); vertical-align:middle; color:var(--ink); }
    .ex-table tr:last-child td { border-bottom:0; }

    .ex-mobile-list { display:none; }
    .ex-mobile-card { background:#fff; border:1px solid var(--line); border-radius:12px; padding:13px; display:grid; gap:8px; }

    .ex-form-grid { display:grid; grid-template-columns:repeat(12, minmax(0, 1fr)); gap:12px; }
    .ex-c12 { grid-column:span 12; }
    .ex-c6 { grid-column:span 12; }
    .ex-c4 { grid-column:span 12; }
    .ex-c3 { grid-column:span 12; }
    @media (min-width:680px) {
        .ex-c6 { grid-column:span 6; }
        .ex-c4 { grid-column:span 4; }
        .ex-c3 { grid-column:span 3; }
    }
    .ex-field label { display:block; font-size:11px; font-weight:800; text-transform:uppercase; letter-spacing:.06em; color:var(--ink-3); margin-bottom:4px; }
    .ex-field input, .ex-field select, .ex-field textarea { width:100%; box-sizing:border-box; padding:8px 11px; border:1px solid var(--line-2); border-radius:8px; font-size:13px; background:#fff; color:var(--ink); min-height:38px; }
    .ex-field .helper { margin:3px 0 0; font-size:11px; color:var(--ink-4); }

    @media (max-width:760px) {
        .ex-kpi-strip { grid-template-columns:repeat(2, minmax(0, 1fr)); }
        .ex-kpi-cell:nth-child(2n) { border-right:0; }
        .ex-kpi-cell:nth-child(-n+2) { border-bottom:1px solid var(--line); }
        .ex-table-wrap { display:none; }
        .ex-mobile-list { display:grid; gap:10px; }
    }
    @media (max-width:400px) {
        .ex-kpi-strip { grid-template-columns:1fr; }
        .ex-kpi-cell { border-right:0; border-bottom:1px solid var(--line); }
        .ex-kpi-cell:last-child { border-bottom:0; }
    }
</style>

<div class="ex-crumb">
    <a href="{{ route('admin.dashboard') }}">Dashboard</a>
    <span>/</span>
    <a href="{{ route('admin.timetable', ['type' => $typeParam]) }}">Examinations</a>
    <span>/</span>
    <span>{{ $exam->title }}</span>
</div>

<div class="admin-page-head">
    <div style="min-width:0">
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:4px">
            <span class="ex-ref-chip">{{ $exam->reference_code }}</span>
            <span class="admin-status blue">{{ $typeLabel }}</span>
            @if(($summary['operational_courses'] ?? 0) > 0)
                <span class="admin-status green">Current Examination ({{ $summary['operational_courses'] }} active)</span>
            @elseif(($summary['upcoming_courses'] ?? 0) > 0)
                <span class="admin-status amber">Upcoming Examinations ({{ $summary['upcoming_courses'] }})</span>
            @elseif(($summary['recent_courses'] ?? 0) > 0)
                <span class="admin-status blue">Recently Completed</span>
            @elseif($summary['has_all_elapsed'] ?? false)
                <span class="admin-status neutral">Historical / Previous</span>
            @else
                <span class="admin-status {{ $exam->status === 'active' ? 'green' : ($exam->status === 'cancelled' ? 'red' : 'neutral') }}">{{ ucfirst($exam->status) }}</span>
            @endif
            @if(!empty($exam->shared_rrr_reference))
                <span class="admin-status green mono">Shared RRR: {{ $exam->shared_rrr_reference }}</span>
            @elseif(($exam->payment_required ?? null) === 0 || ($exam->payment_required ?? null) === false)
                <span class="admin-status neutral">Payment Not Required</span>
            @endif
        </div>
        <h1>{{ $exam->title }}</h1>
        <p>
            {{ $exam->semester ?? 'Session' }} {{ $exam->academic_year ?? '' }}
            @if(!empty($exam->description)) &middot; {{ $exam->description }} @endif
        </p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="admin-action ghost" href="{{ route('admin.attendance', ['tab' => 'assessments', 'examination_id' => $exam->id]) }}">Attendance Report &rarr;</a>
        <a class="admin-action ghost" href="{{ route('admin.timetable', ['type' => $typeParam]) }}">&larr; Back to {{ $typeLabel }}s</a>
    </div>
</div>

@if(session('status'))
    <div class="admin-notice" style="margin-bottom:16px;border-left:3px solid var(--emerald)">{{ session('status') }}</div>
@endif

@if($errors->any())
    <div class="admin-notice" style="margin-bottom:16px;border-left:3px solid var(--red)">
        @foreach($errors->all() as $err)
            <div>{{ $err }}</div>
        @endforeach
    </div>
@endif

{{-- Aggregated Examination KPI Strip (Separates Course Registrations vs Unique Students) --}}
<div class="ex-kpi-strip" aria-label="Examination aggregate metrics">
    <div class="ex-kpi-cell">
        <div class="ex-kpi-label">Course Assessments</div>
        <div class="ex-kpi-val" style="color:var(--navy)">{{ $summary['courses_count'] }}</div>
        <div class="ex-kpi-sub">{{ $summary['confirmed_courses'] }} of {{ $summary['courses_count'] }} registers confirmed</div>
    </div>
    <div class="ex-kpi-cell">
        <div class="ex-kpi-label">Unique Candidates</div>
        <div class="ex-kpi-val">{{ $summary['unique_candidates'] }}</div>
        <div class="ex-kpi-sub">Distinct matric numbers across courses</div>
    </div>
    <div class="ex-kpi-cell">
        <div class="ex-kpi-label">Course Registrations</div>
        <div class="ex-kpi-val">{{ $summary['total_course_registrations'] }}</div>
        <div class="ex-kpi-sub">Sum of independent course rosters</div>
    </div>
    <div class="ex-kpi-cell">
        <div class="ex-kpi-label">Attendance &amp; Scripts</div>
        <div class="ex-kpi-val" style="color:var(--emerald)">{{ $summary['unique_present'] }}</div>
        <div class="ex-kpi-sub">{{ $summary['total_course_attendances'] }} check-ins &middot; {{ $summary['total_submitted'] }} submitted</div>
    </div>
</div>

{{-- Course Assessments belonging to this Examination --}}
<section class="admin-section" style="margin-bottom:20px">
    <div class="admin-section-head">
        <h2>Course Assessments ({{ $courses->count() }})</h2>
        <span>Each course maintains its own roster, schedule, venue, invigilator, and QR verification</span>
    </div>
    <div class="admin-section-body">
        @if($courses->isEmpty())
            <div class="admin-empty" style="text-align:center;padding:28px 16px">
                <strong>No course assessments linked yet</strong>
                <span style="display:block;margin-top:4px;font-size:12.5px;color:var(--ink-3)">Add one or more independent course papers to <b>{{ $exam->title }}</b> below.</span>
            </div>
        @else
            <div class="ex-table-wrap">
                <table class="ex-table">
                    <thead>
                        <tr>
                            <th>Course Paper</th>
                            <th>Department &amp; Level</th>
                            <th>Schedule &amp; Venue</th>
                            <th>Examiner</th>
                            <th>Candidates &amp; Register</th>
                            <th>Attendance</th>
                            <th style="text-align:right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($courses as $c)
                            @php
                                $regConfirmed = ($c->register_status ?? 'incomplete') === 'confirmed';
                                $tStr = substr((string) $c->start_time, 0, 5) . ($c->end_time ? '–' . substr((string) $c->end_time, 0, 5) : ' (No End Time)');
                                $cts = $c->time_status ?? null;
                                $ctsColor = match($cts?->state) {
                                    'in_progress', 'early_scanning' => 'green',
                                    'late_scanning', 'upcoming' => 'amber',
                                    'completed', 'ended' => 'blue',
                                    'cancelled', 'invalid_schedule' => 'red',
                                    default => 'neutral',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                                        <strong class="mono" style="color:var(--navy);font-size:13px">{{ $c->course_code }}</strong>
                                        @if($cts)
                                            <span class="admin-status {{ $ctsColor }}" style="font-size:10px">{{ $cts->badge_label }}</span>
                                        @endif
                                    </div>
                                    <div style="font-size:12px;color:var(--ink-2);margin-top:2px">{{ $c->course_title ?: 'Untitled paper' }}</div>
                                </td>
                                <td>
                                    <div>{{ $c->dept_name ?? 'N/A' }}</div>
                                    <div style="font-size:11px;color:var(--ink-3)">{{ $c->level }} Level</div>
                                </td>
                                <td>
                                    <div class="mono" style="font-size:12px">{{ \Illuminate\Support\Carbon::parse($c->exam_date, \App\Services\AssessmentTimeService::TIMEZONE)->format('d M Y') }} &middot; {{ $tStr }}</div>
                                    <div style="font-size:11.5px;color:var(--ink-3);margin-top:2px">{{ $c->venue }}@if($cts?->relative_label) &middot; {{ $cts->relative_label }}@endif</div>
                                </td>
                                <td>{{ $c->examiner_name ?? 'Unassigned' }}</td>
                                <td>
                                    <span class="mono" style="font-weight:700">{{ $c->eligible_count }}</span> eligible
                                    <div style="margin-top:3px">
                                        <span class="admin-status {{ $regConfirmed ? 'green' : 'amber' }}" style="font-size:10px">{{ $regConfirmed ? 'Confirmed' : 'Incomplete' }}</span>
                                    </div>
                                </td>
                                <td>
                                    <span class="mono">{{ $c->present_count }}</span> {{ $cts?->hasElapsed() ? 'was present' : 'present' }} &middot; <span class="mono" style="color:var(--emerald)">{{ $c->submitted_count }}</span> sub.
                                </td>
                                <td style="text-align:right;white-space:nowrap">
                                    <a class="admin-action ghost" href="{{ route('admin.attendance', ['timetable_id' => $c->id, 'examination_id' => $exam->id]) }}" style="min-height:30px;padding:0 10px;font-size:11px">Attendance</a>
                                    <a class="admin-action {{ $regConfirmed ? 'ghost' : '' }}" href="{{ route('admin.timetable', ['edit' => $c->id, 'type' => $typeParam]) }}" style="min-height:30px;padding:0 10px;font-size:11px">Roster &amp; Edit</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="ex-mobile-list">
                @foreach($courses as $c)
                    @php
                        $regConfirmed = ($c->register_status ?? 'incomplete') === 'confirmed';
                        $cts = $c->time_status ?? null;
                        $ctsColor = match($cts?->state) {
                            'in_progress', 'early_scanning' => 'green',
                            'late_scanning', 'upcoming' => 'amber',
                            'completed', 'ended' => 'blue',
                            'cancelled', 'invalid_schedule' => 'red',
                            default => 'neutral',
                        };
                    @endphp
                    <div class="ex-mobile-card">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px">
                            <div>
                                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                                    <strong class="mono" style="color:var(--navy);font-size:13.5px">{{ $c->course_code }}</strong>
                                    @if($cts)
                                        <span class="admin-status {{ $ctsColor }}" style="font-size:10px">{{ $cts->badge_label }}</span>
                                    @endif
                                </div>
                                <div style="font-size:12.5px;font-weight:700;color:var(--ink)">{{ $c->course_title ?: 'Untitled paper' }}</div>
                            </div>
                            <span class="admin-status {{ $regConfirmed ? 'green' : 'amber' }}">{{ $regConfirmed ? 'Confirmed' : 'Incomplete' }}</span>
                        </div>
                        <div style="font-size:11.5px;color:var(--ink-3)">
                            {{ $c->dept_name ?? 'N/A' }} ({{ $c->level }}L) &middot; {{ \Illuminate\Support\Carbon::parse($c->exam_date, \App\Services\AssessmentTimeService::TIMEZONE)->format('d M Y') }} {{ substr((string) $c->start_time, 0, 5) }}&ndash;{{ $c->end_time ? substr((string) $c->end_time, 0, 5) : 'TBA' }} &middot; {{ $c->venue }}@if($cts?->relative_label) &middot; {{ $cts->relative_label }}@endif
                        </div>
                        <div style="font-size:11.5px;color:var(--ink-2)">
                            {{ $c->eligible_count }} eligible &middot; {{ $c->present_count }} {{ $cts?->hasElapsed() ? 'was present' : 'present' }} &middot; {{ $c->submitted_count }} submitted &middot; Examiner: {{ $c->examiner_name ?? 'Unassigned' }}
                        </div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            <a class="admin-action ghost" href="{{ route('admin.attendance', ['timetable_id' => $c->id, 'examination_id' => $exam->id]) }}" style="flex:1;justify-content:center;min-height:34px;font-size:11.5px">Attendance</a>
                            <a class="admin-action" href="{{ route('admin.timetable', ['edit' => $c->id, 'type' => $typeParam]) }}" style="flex:1;justify-content:center;min-height:34px;font-size:11.5px">Roster &amp; Edit</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>

{{-- Add Course to this Examination (inherits parent defaults cleanly with full per-course override) --}}
<section class="admin-section" style="margin-bottom:20px" id="add-course-panel">
    <div class="admin-section-head">
        <h2>+ Add Course Assessment to {{ $exam->reference_code }}</h2>
        <span>Defaults pre-filled from examination arrangement — override any field independently</span>
    </div>
    <div class="admin-section-body">
        <form method="POST" action="{{ route('admin.timetable.store') }}">
            @csrf
            <input type="hidden" name="exam_session_id" value="{{ $exam->exam_session_id }}">
            <input type="hidden" name="examination_id" value="{{ $exam->id }}">
            <input type="hidden" name="assessment_type" value="{{ $exam->assessment_type ?? 'exam' }}">
            <input type="hidden" name="status" value="scheduled">
            <input type="hidden" name="return_to" value="examination">

            <div class="ex-form-grid">
                <div class="ex-field ex-c3">
                    <label>Course Code <span style="color:var(--red)">*</span></label>
                    <input name="course_code" class="mono" placeholder="e.g. CSC403" value="{{ old('course_code') }}" required style="text-transform:uppercase">
                    <p class="helper">Unique to this paper, not the exam reference.</p>
                </div>
                <div class="ex-field ex-c6">
                    <label>Paper / Course Title</label>
                    <input name="course_title" placeholder="e.g. Compiler Construction" value="{{ old('course_title') }}">
                </div>
                <div class="ex-field ex-c3">
                    <label>Level <span style="color:var(--red)">*</span></label>
                    <select name="level" required>
                        @foreach(['100','200','300','400','500'] as $lvl)
                            <option value="{{ $lvl }}" @selected((string)$defLevel === (string)$lvl)>{{ $lvl }} Level</option>
                        @endforeach
                    </select>
                </div>
                <div class="ex-field ex-c6">
                    <label>Department <span style="color:var(--red)">*</span></label>
                    <select name="department_id" required>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->dept_id }}" @selected((string)$defDept === (string)$dept->dept_id)>{{ $dept->dept_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ex-field ex-c3">
                    <label>Exam Date <span style="color:var(--red)">*</span></label>
                    <input type="date" name="exam_date" value="{{ $defDate }}" required>
                </div>
                <div class="ex-field ex-c3">
                    <label>Venue / Hall <span style="color:var(--red)">*</span></label>
                    <input name="venue" value="{{ $defVenue }}" placeholder="e.g. CBT Hall A" required>
                </div>
                <div class="ex-field ex-c3">
                    <label>Start Time <span style="color:var(--red)">*</span></label>
                    <input type="time" name="start_time" value="{{ $defStart }}" required>
                </div>
                <div class="ex-field ex-c3">
                    <label>End Time <span style="color:var(--red)">*</span></label>
                    <input type="time" name="end_time" value="{{ $defEnd }}" required>
                </div>
                @if($hasExaminerId)
                <div class="ex-field ex-c6">
                    <label>Assigned Examiner <span style="color:var(--red)">*</span></label>
                    <select name="examiner_id" required>
                        <option value="">&mdash; Select examiner &mdash;</option>
                        @foreach($examiners as $ex)
                            <option value="{{ $ex->examiner_id }}" @selected((string)$defExamId === (string)$ex->examiner_id)>{{ $ex->full_name }} ({{ $ex->username }})</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="ex-field ex-c6">
                    <label>Candidate Roster Source</label>
                    <select name="enrollment_mode">
                        <option value="all">Load matching department/level cohort &amp; review</option>
                        <option value="manual" selected>Manual / custom candidate upload on course roster page</option>
                    </select>
                    <p class="helper">Adding one course does not automatically enrol students into sibling courses.</p>
                </div>
                <div class="ex-field ex-c6" style="display:flex;align-items:flex-end;gap:12px">
                    <label style="display:flex;align-items:center;gap:8px;text-transform:none;letter-spacing:0;font-size:12.5px;color:var(--ink);margin:0;cursor:pointer">
                        <input type="checkbox" name="open_roster" value="1" style="width:auto;min-height:0">
                        Open course candidate roster immediately after saving
                    </label>
                </div>
            </div>

            <div style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap">
                <button type="submit" class="admin-action">Add Course to {{ $exam->reference_code }}</button>
            </div>
        </form>
    </div>
</section>

{{-- Edit Shared Configuration, Payment Settings & Parent Defaults --}}
<section class="admin-section">
    <div class="admin-section-head">
        <h2>Overall Examination Settings &amp; Shared Remita Configuration</h2>
        <span>Applies across the examination arrangement; individual papers remain independently configurable</span>
    </div>
    <div class="admin-section-body">
        <form method="POST" action="{{ route('admin.examinations.update', $exam->id) }}">
            @csrf @method('PUT')
            @php
                $curPayRule = old('payment_required', ($exam->payment_required ?? null) === null ? 'inherit' : ((int) $exam->payment_required === 1 ? '1' : '0'));
            @endphp
            <div class="ex-form-grid">
                <div class="ex-field ex-c4">
                    <label>Examination Reference <span style="color:var(--red)">*</span></label>
                    <input name="reference_code" class="mono" value="{{ old('reference_code', $exam->reference_code) }}" required style="text-transform:uppercase">
                </div>
                <div class="ex-field ex-c6">
                    <label>Examination Title <span style="color:var(--red)">*</span></label>
                    <input name="title" value="{{ old('title', $exam->title) }}" required>
                </div>
                <div class="ex-field ex-c4">
                    <label>Status</label>
                    <select name="status">
                        @foreach(['scheduled', 'active', 'completed', 'cancelled'] as $st)
                            <option value="{{ $st }}" @selected($exam->status === $st)>{{ ucfirst($st) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ex-field ex-c4">
                    <label>Shared Fee Policy</label>
                    <select name="payment_required">
                        <option value="inherit" @selected((string)$curPayRule === 'inherit')>Follow Category Policy</option>
                        <option value="1" @selected((string)$curPayRule === '1')>Payment Required Across Papers</option>
                        <option value="0" @selected((string)$curPayRule === '0')>Payment Not Required</option>
                    </select>
                    <p class="helper">QR Access IDs remain strictly course-specific regardless of fee sharing.</p>
                </div>
                <div class="ex-field ex-c4">
                    <label>Shared Remita RRR Reference</label>
                    <input name="shared_rrr_reference" class="mono" value="{{ old('shared_rrr_reference', $exam->shared_rrr_reference ?? '') }}" placeholder="e.g. TEST-DEMO or shared RRR" style="text-transform:uppercase">
                    <p class="helper">Optional examination-level RRR inherited by papers in this sitting.</p>
                </div>
                <div class="ex-field ex-c4">
                    <label>Remita Service Type ID</label>
                    <input name="remita_service_type_id" class="mono" value="{{ old('remita_service_type_id', $exam->remita_service_type_id ?? '') }}" placeholder="Optional service type">
                </div>
                <div class="ex-field ex-c4">
                    <label>Examination Fee Override (₦)</label>
                    <input type="number" step="0.01" min="0" name="expected_fee_amount" value="{{ old('expected_fee_amount', $exam->expected_fee_amount ?? '') }}" placeholder="Department default">
                </div>
                <div class="ex-field ex-c4">
                    <label>Default Department</label>
                    <select name="default_department_id">
                        <option value="">None (specify per course)</option>
                        @foreach($departments as $dept)
                            <option value="{{ $dept->dept_id }}" @selected((string)$exam->default_department_id === (string)$dept->dept_id)>{{ $dept->dept_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ex-field ex-c4">
                    <label>Default Level</label>
                    <select name="default_level">
                        <option value="">None</option>
                        @foreach(['100','200','300','400','500'] as $lvl)
                            <option value="{{ $lvl }}" @selected((string)$exam->default_level === (string)$lvl)>{{ $lvl }} Level</option>
                        @endforeach
                    </select>
                </div>
                <div class="ex-field ex-c4">
                    <label>Default Venue</label>
                    <input name="default_venue" value="{{ old('default_venue', $exam->default_venue) }}" placeholder="Optional default hall">
                </div>
                <div class="ex-field ex-c4">
                    <label>Default Exam Date</label>
                    <input type="date" name="default_exam_date" value="{{ old('default_exam_date', $exam->default_exam_date) }}">
                </div>
                <div class="ex-field ex-c4">
                    <label>Default Start Time</label>
                    <input type="time" name="default_start_time" value="{{ old('default_start_time', !empty($exam->default_start_time) ? substr((string)$exam->default_start_time, 0, 5) : '') }}">
                </div>
                <div class="ex-field ex-c4">
                    <label>Default End Time</label>
                    <input type="time" name="default_end_time" value="{{ old('default_end_time', !empty($exam->default_end_time) ? substr((string)$exam->default_end_time, 0, 5) : '') }}">
                </div>
            </div>
            <div style="margin-top:14px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <button type="submit" class="admin-action">Save Examination Defaults</button>
        </form>
                <form method="POST" action="{{ route('admin.examinations.destroy', $exam->id) }}">
                    @csrf @method('DELETE')
                    <button type="button" class="admin-action ghost" data-confirm-action="Remove Grouping" style="color:var(--red);border-color:rgba(138,91,91,.3)">Remove Grouping (Keep Courses)</button>
                </form>
            </div>
    </div>
</section>
@endsection
