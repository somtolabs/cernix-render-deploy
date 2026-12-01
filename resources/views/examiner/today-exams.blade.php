@extends('layouts.examiner-portal', ['title' => "Today's Assessments"])

@section('examiner-content')
<style>
    /* --- Per-exam card --- */
    .te-card {
        border: 1px solid var(--line);
        border-radius: 14px;
        background: #fff;
        overflow: hidden;
        margin-bottom: 16px;
    }
    .te-card.active-session { border-color: rgba(5,150,105,.35); }

    /* Card header */
    .te-card-head {
        padding: 18px 20px 14px;
        border-bottom: 1px solid var(--line);
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 14px;
        flex-wrap: wrap;
    }
    .te-course-code {
        font-size: 22px;
        font-weight: 900;
        color: var(--ink);
        letter-spacing: -.01em;
        line-height: 1.1;
    }
    .te-course-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 6px 14px;
        margin-top: 5px;
    }
    .te-meta-item {
        font-size: 13px;
        color: var(--ink-3);
        line-height: 1.4;
    }
    .te-meta-item b { color: var(--ink-2); font-weight: 700; }
    .te-head-actions {
        display: flex;
        gap: 8px;
        align-items: center;
        flex-shrink: 0;
        flex-wrap: wrap;
    }
    .te-active-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 10px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .09em;
        color: var(--emerald);
        padding: 4px 10px;
        border-radius: 999px;
        background: rgba(5,150,105,.1);
        border: 1px solid rgba(5,150,105,.25);
        white-space: nowrap;
    }
    .te-active-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: var(--emerald);
        flex-shrink: 0;
    }

    /* Per-exam inline stat strip */
    .te-stat-strip {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(90px, 1fr));
        border-bottom: 1px solid var(--line);
        background: rgba(235,241,255,.18);
    }
    .te-stat-cell {
        padding: 10px 14px;
        border-right: 1px solid var(--line);
        min-width: 0;
    }
    .te-stat-cell:last-child { border-right: none; }
    @media (max-width: 480px) {
        .te-stat-strip {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .te-stat-cell {
            border-bottom: 1px solid var(--line);
        }
        .te-stat-cell:nth-child(2n) {
            border-right: 0;
        }
    }
    @media (max-width: 340px) {
        .te-stat-strip {
            grid-template-columns: 1fr;
        }
        .te-stat-cell {
            border-right: 0;
        }
    }
    .te-stat-label {
        display: block;
        font-size: 10px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .08em;
        color: var(--ink-4);
        margin-bottom: 4px;
    }
    .te-stat-num {
        display: block;
        font-family: 'JetBrains Mono', monospace;
        font-size: 20px;
        font-weight: 900;
        color: var(--ink);
        line-height: 1.1;
    }
    .te-stat-num.green { color: var(--emerald); }
    .te-stat-num.amber { color: var(--amber); }
    .te-stat-num.red   { color: var(--red); }

    /* Attendance section heading */
    .te-att-heading {
        padding: 14px 20px 10px;
        font-size: 11px;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: .08em;
        color: var(--ink-3);
        border-bottom: 1px solid var(--line);
    }

    /* Progress bar */
    .te-progress-bar { height: 4px; background: var(--line); border-radius: 999px; overflow: hidden; margin: 0; }
    .te-progress-fill { height: 100%; background: var(--emerald); border-radius: 999px; transition: width .4s ease; }

    /* Attendance rows — Apple-style standalone cards */
    .att-list { padding: 12px 20px 20px; display: grid; gap: 10px; }
    .att-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 14px 16px;
        background: #fff;
        border: 1px solid var(--line);
        border-radius: 14px;
        box-shadow: 0 1px 2px rgba(14,18,38,.03), 0 6px 16px -12px rgba(14,18,38,.10);
        flex-wrap: wrap;
        transition: box-shadow .18s ease;
    }
    .att-row:hover { box-shadow: 0 1px 2px rgba(14,18,38,.04), 0 10px 22px -12px rgba(14,18,38,.14); }
    .att-identity { display: flex; align-items: center; gap: 12px; min-width: 0; flex: 1 1 180px; }
    .att-avatar {
        width: 42px; height: 42px; border-radius: 12px; flex-shrink: 0;
        background: var(--navy); color: #fff;
        display: grid; place-items: center;
        font-size: 13px; font-weight: 900; letter-spacing: -.01em;
        overflow: hidden; position: relative;
    }
    .att-avatar img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: center; border-radius: inherit; }
    .att-info { min-width: 0; }
    .att-name {
        font-size: 13px;
        font-weight: 900;
        color: var(--ink);
        overflow-wrap: break-word;
        line-height: 1.3;
    }
    .att-matric {
        font-family: 'JetBrains Mono', monospace;
        font-size: 10.5px;
        color: var(--ink-3);
        margin-top: 1px;
        letter-spacing: .03em;
    }
    .att-dept {
        font-size: 10.5px;
        color: var(--ink-4);
        margin-top: 1px;
        line-height: 1.3;
    }
    .att-time {
        font-size: 10.5px;
        color: var(--ink-4);
        margin-top: 2px;
    }
    .att-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-shrink: 0;
    }

    @media (max-width: 540px) {
        .te-card-head {
            flex-direction: column;
            gap: 12px;
            padding: 14px 16px;
        }
        .te-head-actions {
            width: 100%;
        }
        .te-head-actions > * {
            flex: 1 1 auto;
            text-align: center;
            justify-content: center;
        }
        .att-list {
            padding: 10px 12px 16px;
            gap: 8px;
        }
        .att-row {
            padding: 12px 14px;
            gap: 10px;
        }
        .att-actions {
            width: 100%;
            padding-top: 8px;
            border-top: 1px solid var(--line);
        }
        .att-actions > * {
            width: 100%;
            text-align: center;
            justify-content: center;
            min-height: 38px;
        }
    }
    .att-submit-btn {
        min-height: 34px;
        padding: 0 14px;
        border-radius: 8px;
        border: 1px solid var(--emerald);
        background: transparent;
        color: var(--emerald);
        font-size: 12px;
        font-weight: 900;
        cursor: pointer;
        transition: background .15s, color .15s;
    }
    .att-submit-btn:hover:not(:disabled) {
        background: var(--emerald);
        color: #fff;
    }
    .att-submit-btn:disabled { opacity: .4; cursor: not-allowed; }
    .att-submit-btn.done {
        background: var(--emerald);
        color: #fff;
        border-color: var(--emerald);
        pointer-events: none;
    }
    .att-flagged {
        font-size: 11px;
        font-weight: 900;
        color: var(--amber);
        padding: 5px 10px;
        border-radius: 999px;
        background: rgba(180,83,9,.09);
        border: 1px solid rgba(180,83,9,.2);
        text-transform: uppercase;
        letter-spacing: .06em;
    }
    .te-empty-state {
        padding: 28px 20px;
        color: var(--ink-3);
        font-size: 13px;
        line-height: 1.6;
        border-left: 3px solid var(--line-2);
        margin: 16px 20px;
        background: rgba(95,112,130,.04);
    }
    .te-empty-state strong {
        display: block;
        color: var(--ink-2);
        font-weight: 900;
        margin-bottom: 4px;
    }

    @media (max-width: 640px) {
        .te-card-head { flex-direction: column; gap: 10px; }
        .te-course-code { font-size: 18px; }
        .att-row { flex-direction: column; align-items: flex-start; gap: 8px; }
        .att-actions { margin-top: 2px; }
        .te-stat-strip { flex-wrap: wrap; }
        .te-stat-cell { flex: 1 1 45%; }
    }
    @media (max-width: 390px) {
        .te-stat-cell { flex: 1 1 100%; }
    }
</style>

<div class="ex-page-head">
    <div>
        <div class="cx-eyebrow">Attendance &amp; Sessions</div>
        <h1 class="ex-title">Today's Assessments</h1>
        <p class="ex-subtitle">Start a session to enable scanning. Attendance updates as students check in.</p>
    </div>
</div>

@if($todaysExams->isNotEmpty())
@php
    $globalTotal = 0;
    $globalSubmitted = 0;
    $globalCheckedIn = 0;
    foreach($todaysExams as $ex) {
        $sum = $attendanceSummary->get($ex->id, collect());
        $globalTotal += ($sum->firstWhere('status', 'checked_in')?->cnt ?? 0) + ($sum->firstWhere('status', 'submitted')?->cnt ?? 0) + ($sum->firstWhere('status', 'flagged')?->cnt ?? 0);
        $globalSubmitted += ($sum->firstWhere('status', 'submitted')?->cnt ?? 0);
        $globalCheckedIn += ($sum->firstWhere('status', 'checked_in')?->cnt ?? 0);
    }
        $globalNotSubmitted = $globalTotal - $globalSubmitted;
        $hasLiveToday = $todaysExams->contains(fn ($e) => ! ($e->time_status?->hasElapsed() ?? false));
@endphp
<div class="stat-row" style="margin-bottom:20px">
    <div class="stat-cell">
        <div class="stat-cell-label">{{ $hasLiveToday ? 'Total Present' : 'Attended Today' }}</div>
        <div class="stat-cell-value">{{ $globalTotal }}</div>
        <div class="stat-cell-sub">across {{ $todaysExams->count() }} assessment{{ $todaysExams->count() !== 1 ? 's' : '' }} today</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Submitted</div>
        <div class="stat-cell-value" style="color:var(--emerald)">{{ $globalSubmitted }}</div>
        <div class="stat-cell-sub">paper hand-in confirmed</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Not Submitted</div>
        <div class="stat-cell-value" style="{{ $globalNotSubmitted > 0 ? 'color:var(--amber)' : 'color:var(--emerald)' }}">{{ $globalNotSubmitted }}</div>
        <div class="stat-cell-sub">{{ $hasLiveToday ? 'still writing or pending exit' : 'unconfirmed script exits' }}</div>
    </div>
</div>
@endif

@if($todaysExams->isEmpty())
    <div class="ex-empty">
        <strong>No assessments assigned for today</strong>
        Your assessments will appear here once the admin has added them to the timetable and assigned you as invigilator. When an assessment is scheduled, start its session here before scanning student QR passes.
    </div>
@else
    @php
        $activeOrUpcomingToday = $todaysExams->filter(fn ($e) => ! ($e->time_status?->hasElapsed() ?? false))->values();
        $completedEarlierToday = $todaysExams->filter(fn ($e) => $e->time_status?->hasElapsed() ?? false)->values();
        $todayBuckets = [
            ['title' => 'Current & Upcoming Today', 'items' => $activeOrUpcomingToday, 'collapsible' => false],
            ['title' => 'Recently Completed Earlier Today', 'items' => $completedEarlierToday, 'collapsible' => $activeOrUpcomingToday->isNotEmpty()],
        ];
    @endphp
    @foreach($todayBuckets as $bucket)
        @if($bucket['items']->isEmpty()) @continue @endif
        @if($bucket['collapsible'])
            <details style="margin-top:20px;border:1px solid var(--line);border-radius:12px;padding:12px 14px;background:var(--bg)">
                <summary style="font-size:13px;font-weight:800;color:var(--ink-2);cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center">
                    <span>{{ $bucket['title'] }} ({{ $bucket['items']->count() }})</span>
                    <span style="font-size:11px;color:var(--ink-3);font-weight:600">Show / Hide</span>
                </summary>
                <div style="margin-top:12px">
        @elseif($completedEarlierToday->isNotEmpty() || $activeOrUpcomingToday->isNotEmpty())
            <h2 style="font-size:12px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-3);margin:0 0 10px">{{ $bucket['title'] }} ({{ $bucket['items']->count() }})</h2>
        @endif

        @php
            $todayGroups = $bucket['items']->groupBy(fn ($e) => !empty($e->examination_id) ? ('exam_' . $e->examination_id) : 'standalone');
        @endphp
        @foreach($todayGroups as $tgKey => $tgItems)
        @php $firstEx = $tgItems->first(); @endphp
        @if($tgKey !== 'standalone')
            <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin:18px 0 10px;padding-bottom:6px;border-bottom:1px solid var(--line-2)">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    @if(!empty($firstEx->examination_reference))
                        <span class="mono" style="font-size:11px;font-weight:800;color:var(--navy);padding:2px 8px;border-radius:5px;background:rgba(51,71,95,.09)">{{ $firstEx->examination_reference }}</span>
                    @endif
                    <strong style="font-size:13.5px;color:var(--ink)">{{ $firstEx->examination_title ?? 'Examination Arrangement' }}</strong>
                </div>
                <span style="font-size:11.5px;color:var(--ink-3)">{{ $tgItems->count() }} paper{{ $tgItems->count() === 1 ? '' : 's' }} today</span>
            </div>
        @endif
        @foreach($tgItems as $exam)
        @php
            $summary   = $attendanceSummary->get($exam->id, collect());
            $checkedIn = $checkedInStudents->get($exam->id, collect());
            $cntIn     = $summary->firstWhere('status', 'checked_in')?->cnt ?? 0;
            $cntSub    = $summary->firstWhere('status', 'submitted')?->cnt ?? 0;
            $cntFlagged = $summary->firstWhere('status', 'flagged')?->cnt ?? 0;
            $total     = $cntIn + $cntSub + $cntFlagged;
            $isActive  = (int)($activeTimetableId ?? 0) === (int)$exam->id;
            $expected  = (int)($expectedCounts[$exam->id] ?? 0);
            $absent    = $expected > 0 ? max(0, $expected - $total) : null;
            $timeStr   = substr((string) $exam->start_time, 0, 5) . ($exam->end_time ? ' – ' . substr((string) $exam->end_time, 0, 5) : '');
        @endphp
        <div class="te-card{{ $isActive ? ' active-session' : '' }}">

            {{-- Card header --}}
            <div class="te-card-head">
                <div style="min-width:0">
                    @if($isActive)
                        <div class="te-active-pill" style="margin-bottom:8px">
                            <span class="te-active-dot"></span>
                            Active Session
                        </div>
                    @endif
                    <div class="te-course-code">{{ $exam->course_code }} &mdash; {{ $exam->course_title }}</div>
                    @if(!empty($exam->examination_title))
                        <div style="font-size:11.5px;font-weight:700;color:var(--navy);margin-top:2px">
                            Examination: {{ $exam->examination_title }}@if(!empty($exam->examination_reference)) ({{ $exam->examination_reference }})@endif
                        </div>
                    @endif
                    <div class="te-course-meta">
                        <span class="te-meta-item">
                            <b>{{ $exam->dept_name ?? 'Dept not assigned' }}</b>
                        </span>
                        <span class="te-meta-item">Level {{ $exam->level }}</span>
                        <span class="te-meta-item" style="font-family:'JetBrains Mono',monospace">{{ $timeStr }}</span>
                        <span class="te-meta-item">{{ $exam->venue }}</span>
                        @if($expected > 0)
                            <span class="te-meta-item" style="color:var(--emerald);font-weight:700">
                                {{ $expected }} student{{ $expected !== 1 ? 's' : '' }} registered
                            </span>
                        @endif
                        @php $assessTypeLabel = match(\App\Services\AssessmentTimeService::normalizeType($exam->assessment_type ?? null)) { 'test' => 'Test', 'makeup' => 'Make-up', default => 'Exam' }; @endphp
                        <span class="te-meta-item" style="font-weight:800;color:var(--ink-2)">{{ $assessTypeLabel }}</span>
                        @if(isset($exam->time_status) && $exam->time_status->relative_label)
                            <span class="te-meta-item" style="font-weight:800;color:{{ $exam->time_status->isOperational() ? 'var(--emerald)' : ($exam->time_status->isHistorical() ? 'var(--ink-4)' : 'var(--navy)') }}">{{ $exam->time_status->relative_label }}</span>
                        @endif
                    </div>
                </div>
                <div class="te-head-actions">
                    @if($isActive)
                        <button type="button" class="ex-action secondary js-stop-sess"
                                style="border-color:var(--emerald);color:var(--emerald)">End Session</button>
                    @elseif(isset($exam->time_status) && $exam->time_status->can_start_session)
                        <button type="button" class="ex-action js-start-sess"
                                data-ttid="{{ $exam->id }}"
                                data-course="{{ $exam->course_code }}">Start Session</button>
                    @else
                        <button type="button" class="ex-action secondary" disabled style="opacity:.6;cursor:not-allowed"
                                title="{{ $exam->time_status?->explanation ?? 'Scanning is not permitted at this time' }}">
                            {{ $exam->time_status?->badge_label ?? 'Session Unavailable' }}
                        </button>
                    @endif
                    <a class="ex-action secondary" href="{{ route('examiner.assessments.show', $exam->id) }}">Workspace &rarr;</a>
                    @php $scanCount = (int) (($scanCountsByTimetable ?? collect())->get($exam->id, 0)); @endphp
                    @if($scanCount > 0)
                        <a class="ex-action secondary" href="{{ route('examiner.assessments.export', ['timetableId' => $exam->id]) }}">Export Report</a>
                    @else
                        <span style="font-size:11px;color:var(--ink-4);font-weight:700">No records yet</span>
                    @endif
                    @if(isset($exam->time_status))
                        <span class="ex-badge" style="font-size:11px;font-weight:700;
                            @if($exam->time_status->isEarlyScanning()) background:rgba(51,71,95,.1);color:var(--navy);border:1px solid rgba(51,71,95,.22);
                            @elseif($exam->time_status->isInProgress()) background:rgba(85,117,101,.14);color:var(--emerald);border:1px solid rgba(85,117,101,.28);
                            @elseif($exam->time_status->isLateScanning()) background:rgba(166,118,59,.14);color:var(--amber);border:1px solid rgba(166,118,59,.28);
                            @elseif($exam->time_status->isUpcoming()) background:var(--bg-2);color:var(--ink-3);border:1px solid var(--line);
                            @elseif($exam->time_status->isEnded()) background:var(--bg-2);color:var(--ink-3);border:1px solid var(--line);
                            @elseif($exam->time_status->isInvalidSchedule()) background:rgba(138,91,91,.12);color:var(--red);border:1px solid rgba(138,91,91,.28);
                            @else background:var(--bg-2);color:var(--ink-3); @endif">
                            {{ $exam->time_status->badge_label }}
                        </span>
                    @endif
                    <span class="ex-badge {{ $isActive ? 'active' : '' }}">{{ ucfirst($exam->status ?? 'scheduled') }}</span>
                </div>
            </div>

            {{-- Inline stat strip --}}
            @php $examElapsed = $exam->time_status?->hasElapsed() ?? false; @endphp
            <div class="te-stat-strip">
                @if($expected > 0)
                <div class="te-stat-cell">
                    <span class="te-stat-label">Expected</span>
                    <span class="te-stat-num">{{ $expected }}</span>
                </div>
                @endif
                <div class="te-stat-cell">
                    <span class="te-stat-label">{{ $examElapsed ? 'Was Present' : 'Present' }}</span>
                    <span class="te-stat-num">{{ $total }}</span>
                </div>
                <div class="te-stat-cell">
                    <span class="te-stat-label">Submitted</span>
                    <span class="te-stat-num green">{{ $cntSub }}</span>
                </div>
                <div class="te-stat-cell">
                    <span class="te-stat-label">{{ $examElapsed ? 'Was Writing (No Exit)' : 'Still Writing' }}</span>
                    <span class="te-stat-num {{ ($total - $cntSub) > 0 ? 'amber' : '' }}">{{ $total - $cntSub }}</span>
                </div>
                @if($absent !== null)
                <div class="te-stat-cell">
                    <span class="te-stat-label">{{ $examElapsed ? 'Not Checked In' : 'Absent' }}</span>
                    <span class="te-stat-num {{ $absent > 0 ? 'red' : '' }}">{{ $absent }}</span>
                </div>
                @endif
                @if($cntFlagged > 0)
                <div class="te-stat-cell">
                    <span class="te-stat-label">Flagged</span>
                    <span class="te-stat-num amber">{{ $cntFlagged }}</span>
                </div>
                @endif
            </div>
            @if($expected > 0 && $total > 0)
            <div class="te-progress-bar">
                <div class="te-progress-fill" style="width:{{ min(100, round(($total / $expected) * 100)) }}%"></div>
            </div>
            @endif

            {{-- Attendance list --}}
            @if($checkedIn->isNotEmpty())
                <div class="te-att-heading">
                    {{ $examElapsed ? "Historical Attendance — {$total} attended" : "Roster — {$total} present" }}
                    @if($expected > 0) &middot; {{ $expected }} registered @endif
                </div>
                <div class="att-list">
                    @foreach($checkedIn as $att)
                        @php
                            $attStatus   = $att->status ?? 'checked_in';
                            $checkedInAt = $att->checked_in_at ?? null;
                            $isLate      = false;
                            if ($checkedInAt && !empty($exam->start_time)) {
                                try {
                                    $tzLagos = \App\Services\AssessmentTimeService::TIMEZONE;
                                    $examDateClean = substr((string) ($exam->exam_date ?? ''), 0, 10) ?: \Carbon\Carbon::now($tzLagos)->toDateString();
                                    $graceCutoff = \Carbon\Carbon::parse($examDateClean . ' ' . $exam->start_time, $tzLagos)->addMinutes(15);
                                    $isLate = \Carbon\Carbon::parse($checkedInAt)->setTimezone($tzLagos)->gt($graceCutoff);
                                } catch (\Throwable $e) {
                                    $isLate = false;
                                }
                            }
                        @endphp
                        @php
                            $attInitials = implode('', array_map(fn($p) => strtoupper(substr($p, 0, 1)), array_filter(explode(' ', $att->full_name ?? ''))));
                            $attInitials = substr($attInitials ?: 'ST', 0, 2);
                            // Profile photo only — never the verification selfie.
                            $attPhotoPath = $att->profile_photo_path ?? null;
                            $attPhotoUrl  = $attPhotoPath ? '/photo-thumb/' . ltrim($attPhotoPath, '/') : null;
                        @endphp
                        <div class="att-row"
                             data-matric="{{ $att->matric_no }}"
                             data-timetable="{{ $att->timetable_id }}"
                             data-session="{{ $att->session_id }}"
                             data-status="{{ $attStatus }}">
                            <div class="att-identity">
                                <div class="att-avatar">
                                    {{ $attInitials }}
                                    @if($attPhotoUrl)
                                        <img src="{{ $attPhotoUrl }}" alt="" loading="lazy" onerror="this.style.display='none'">
                                    @endif
                                </div>
                                <div class="att-info">
                                    <div class="att-name">{{ $att->full_name ?? 'Unknown Student' }}</div>
                                    <div class="att-matric">Matric: {{ $att->matric_no }}</div>
                                    @if(!empty($att->dept_name))
                                        <div class="att-dept">{{ $att->dept_name }}{{ !empty($att->level) ? ' · Level ' . $att->level : '' }}</div>
                                    @endif
                                    <div class="att-time">
                                        In: {{ $checkedInAt ? \Carbon\Carbon::parse($checkedInAt)->format('H:i') : '--:--' }}
                                        @if($att->submitted_at)
                                            &middot; Submitted: {{ \Carbon\Carbon::parse($att->submitted_at)->format('H:i') }}
                                        @endif
                                        @if($isLate)
                                            &middot; <span style="color:var(--amber);font-weight:700">Late</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="att-actions">
                                @if($attStatus === 'submitted')
                                    <span class="ex-badge APPROVED">Submitted</span>
                                @elseif($attStatus === 'flagged')
                                    <span class="att-flagged">Flagged</span>
                                @elseif($enableSubmissionScan ?? true)
                                    <button class="att-submit-btn js-submit-btn"
                                            type="button"
                                            data-matric="{{ $att->matric_no }}"
                                            data-timetable="{{ $att->timetable_id }}"
                                            data-session="{{ $att->session_id }}">
                                        Mark Submitted
                                    </button>
                                @else
                                    <span class="ex-badge active">{{ $examElapsed ? 'Was Present' : 'Present' }}</span>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="te-empty-state">
                    <strong>{{ $examElapsed ? 'No students checked in for this paper' : 'No students checked in yet' }}</strong>
                    @if($examElapsed)
                        This assessment period has ended. Historical attendance and submission logs remain preserved above.
                    @elseif($isActive)
                        Session is active. Students will appear here as they scan their QR pass at the entrance.
                    @else
                        Start the session above to enable scanning. Students will appear here in real time.
                    @endif
                </div>
            @endif

        </div>{{-- .te-card --}}
        @endforeach
    @endforeach
    @if($bucket['collapsible'])
        </div>
    </details>
    @endif
@endforeach
@endif
@endsection

@push('scripts')
<script>
    (function() {
        var _toast = document.createElement('div');
        _toast.id = 'ex-toast';
        Object.assign(_toast.style, {
            position:'fixed', bottom:'24px', left:'50%', transform:'translateX(-50%)',
            background:'var(--ink)', color:'#fff', padding:'10px 20px', borderRadius:'8px',
            fontSize:'13px', fontWeight:'700', zIndex:'9999', opacity:'0',
            transition:'opacity .2s', pointerEvents:'none', maxWidth:'90vw', textAlign:'center'
        });
        document.body.appendChild(_toast);
        window._showToast = function(msg, isError) {
            _toast.textContent = msg;
            _toast.style.background = isError ? 'var(--red)' : 'var(--ink)';
            _toast.style.opacity = '1';
            clearTimeout(window._toastTimer);
            window._toastTimer = setTimeout(function() { _toast.style.opacity = '0'; }, 3500);
        };
    })();

    const CSRF = '{{ csrf_token() }}';
    const SUBMIT_URL = '{{ route('examiner.submit-attendance') }}';

    document.querySelectorAll('.js-submit-btn').forEach(function(btn) {
        btn.addEventListener('click', async function() {
            const matric    = btn.dataset.matric;
            const timetable = btn.dataset.timetable;
            const session   = btn.dataset.session;

            btn.disabled = true;
            btn.textContent = 'Saving...';

            try {
                const resp = await fetch(SUBMIT_URL, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': CSRF,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        matric_no:    matric,
                        timetable_id: parseInt(timetable, 10),
                        session_id:   parseInt(session, 10),
                    }),
                });

                const json = await resp.json();

                if (json.success) {
                    btn.textContent = 'Submitted';
                    btn.classList.add('done');

                    const row = btn.closest('.att-row');
                    if (row) {
                        const timeDiv = row.querySelector('.att-time');
                        if (timeDiv) {
                            const now = new Date();
                            const hh = String(now.getHours()).padStart(2, '0');
                            const mm = String(now.getMinutes()).padStart(2, '0');
                            timeDiv.textContent = timeDiv.textContent + ' · Submitted ' + hh + ':' + mm;
                        }
                        row.querySelector('.att-actions').innerHTML = '<span class="ex-badge APPROVED">Submitted</span>';
                    }
                } else {
                    btn.disabled = false;
                    btn.textContent = 'Mark Submitted';
                    _showToast(json.message || 'Could not mark as submitted. Please try again.', true);
                }
            } catch (_) {
                btn.disabled = false;
                btn.textContent = 'Mark Submitted';
                _showToast('Request failed. Check your connection and try again.', true);
            }
        });
    });

    const START_URL = '{{ route('examiner.scan-session.start') }}';
    const STOP_URL  = '{{ route('examiner.scan-session.stop') }}';

    document.querySelectorAll('.js-start-sess').forEach(function(btn) {
        btn.addEventListener('click', async function() {
            const ttId = parseInt(btn.dataset.ttid, 10);
            const courseCode = btn.dataset.course || 'this exam';
            btn.disabled = true;
            btn.textContent = 'Starting...';
            try {
                const resp = await fetch(START_URL, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                    body: JSON.stringify({ timetable_id: ttId }),
                });
                const json = await resp.json();
                if (json.success) {
                    window.location.href = json.redirect || '{{ route('examiner.dashboard', ['autostart' => 1]) }}';
                } else {
                    btn.disabled = false;
                    btn.textContent = 'Start Session';
                    _showToast(json.message || 'Could not start session.', true);
                }
            } catch (_) {
                btn.disabled = false;
                btn.textContent = 'Start Session';
                _showToast('Request failed. Check your connection.', true);
            }
        });
    });

    document.querySelectorAll('.js-stop-sess').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (btn.dataset.confirming) return;
            btn.dataset.confirming = '1';
            var orig = btn.textContent;
            btn.textContent = 'End session?';
            btn.style.opacity = '.7';

            var yesBtn = document.createElement('button');
            yesBtn.type = 'button';
            yesBtn.textContent = 'Yes, End';
            yesBtn.className = 'ex-action';
            yesBtn.style.cssText = 'background:var(--red);border-color:var(--red);color:#fff;margin-left:6px';

            var cancelBtn = document.createElement('button');
            cancelBtn.type = 'button';
            cancelBtn.textContent = 'Cancel';
            cancelBtn.className = 'ex-action secondary';
            cancelBtn.style.marginLeft = '4px';

            btn.after(cancelBtn);
            btn.after(yesBtn);

            cancelBtn.addEventListener('click', function() {
                btn.textContent = orig;
                btn.style.opacity = '';
                delete btn.dataset.confirming;
                yesBtn.remove();
                cancelBtn.remove();
            });

            yesBtn.addEventListener('click', async function() {
                yesBtn.disabled = true;
                cancelBtn.remove();
                btn.textContent = 'Ending...';
                btn.style.opacity = '';
                yesBtn.textContent = '...';
                try {
                    await fetch(STOP_URL, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                    });
                } catch (_) {}
                location.reload();
            });
        });
    });
</script>
@endpush
