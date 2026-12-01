@extends('layouts.examiner-portal', ['title' => 'Examinations & Assessments'])

@section('examiner-content')
<style>
    .as-toolbar { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:18px; border-bottom:1px solid var(--line); padding-bottom:12px; }
    .as-tabs { display:flex; gap:6px; flex-wrap:wrap; }
    .as-tab {
        display:inline-flex; align-items:center; min-height:34px; padding:0 12px; border-radius:8px;
        font-size:12.5px; font-weight:700; color:var(--ink-3); text-decoration:none; border:1px solid transparent;
        transition:background .14s ease, color .14s ease;
    }
    .as-tab:hover { background:var(--bg-2); color:var(--ink); border-color:var(--line); }
    .as-tab.active { background:var(--navy); color:#fff; border-color:var(--navy); }
    .as-search { display:flex; gap:6px; align-items:center; flex:1 1 260px; max-width:420px; }
    .as-search input { flex:1; min-width:0; height:36px; padding:0 12px; border:1px solid var(--line-2); border-radius:8px; background:#fff; font-size:12.5px; color:var(--ink); outline:none; }
    .as-search input:focus { border-color:var(--navy); }

    .ex-group { background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden; margin-bottom:18px; }
    .ex-group-head {
        display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
        padding:13px 18px; background:var(--bg); border-bottom:1px solid var(--line);
    }
    .ex-group-title { display:flex; align-items:center; gap:9px; flex-wrap:wrap; min-width:0; }
    .ex-group-ref { font-family:'JetBrains Mono',monospace; font-size:11px; font-weight:800; color:var(--navy); padding:2px 8px; border-radius:5px; background:rgba(51,71,95,.09); border:1px solid rgba(51,71,95,.18); }
    .ex-group-name { font-size:14.5px; font-weight:800; color:var(--ink); letter-spacing:-.015em; }
    .ex-group-summary { font-size:11.5px; color:var(--ink-3); font-family:'JetBrains Mono',monospace; }

    .paper-row {
        display:grid; grid-template-columns:minmax(0, 1.5fr) minmax(170px, 1fr) auto;
        align-items:center; gap:14px 20px; padding:15px 18px; border-bottom:1px solid var(--line);
        transition:background .12s ease;
    }
    .paper-row:last-child { border-bottom:0; }
    .paper-row:hover { background:rgba(245,245,242,.45); }
    .paper-row.is-active { background:rgba(85,117,101,.05); box-shadow:inset 3px 0 0 var(--emerald); }

    .paper-top { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
    .paper-code { font-family:'JetBrains Mono',monospace; font-size:15px; font-weight:900; color:var(--navy); letter-spacing:-.01em; }
    .paper-kind { font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.07em; color:var(--ink-4); }
    .paper-title { font-size:13.5px; font-weight:700; color:var(--ink); margin-top:3px; line-height:1.35; overflow-wrap:anywhere; }
    .paper-meta { display:flex; flex-wrap:wrap; gap:4px 12px; margin-top:5px; font-size:12px; color:var(--ink-3); }
    .paper-meta span strong { color:var(--ink-2); font-weight:700; }

    .paper-prog { min-width:0; }
    .paper-prog-nums { display:flex; justify-content:space-between; gap:8px; font-size:11.5px; margin-bottom:5px; }
    .paper-prog-bar { height:5px; border-radius:999px; background:var(--line); overflow:hidden; }
    .paper-prog-fill { height:100%; border-radius:999px; background:var(--emerald); }
    .paper-prog-sub { font-size:11px; color:var(--ink-3); margin-top:5px; font-family:'JetBrains Mono',monospace; }

    .paper-actions { display:flex; align-items:center; gap:7px; flex-wrap:wrap; justify-content:flex-end; }
    .paper-actions .ex-action { min-height:34px; padding:0 12px; font-size:12px; }

    @media (max-width: 820px) {
        .paper-row { grid-template-columns: 1fr; gap:12px; padding:14px 15px; }
        .paper-actions { justify-content:flex-start; }
    }
    @media (max-width: 480px) {
        .as-search { max-width:100%; width:100%; }
        .paper-actions > * { flex:1 1 auto; }
    }
</style>

<div class="ex-page-head">
    <div>
        <div class="cx-eyebrow">Invigilation Operations</div>
        <h1 class="ex-title">Examinations &amp; Assigned Papers</h1>
        <p class="ex-subtitle">Course papers you are authorised to invigilate, organised under their examination arrangement. Each paper keeps its own candidate register, schedule, venue, and hall verification desk.</p>
    </div>
</div>

<div class="as-toolbar">
    <div class="as-tabs">
        <a class="as-tab {{ $tab === 'all' ? 'active' : '' }}" href="{{ route('examiner.assessments', ['tab' => 'all'] + ($search ? ['search' => $search] : [])) }}">All Papers</a>
        <a class="as-tab {{ $tab === 'today' ? 'active' : '' }}" href="{{ route('examiner.assessments', ['tab' => 'today'] + ($search ? ['search' => $search] : [])) }}">Today</a>
        <a class="as-tab {{ $tab === 'upcoming' ? 'active' : '' }}" href="{{ route('examiner.assessments', ['tab' => 'upcoming'] + ($search ? ['search' => $search] : [])) }}">Upcoming</a>
        <a class="as-tab {{ $tab === 'completed' ? 'active' : '' }}" href="{{ route('examiner.assessments', ['tab' => 'completed'] + ($search ? ['search' => $search] : [])) }}">Completed</a>
    </div>
    <form method="GET" action="{{ route('examiner.assessments') }}" class="as-search">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="text" name="search" value="{{ $search }}" placeholder="Search course code, title, or hall...">
        <button type="submit" class="ex-action secondary" style="min-height:36px;padding:0 13px">Filter</button>
        @if($search)
            <a href="{{ route('examiner.assessments', ['tab' => $tab]) }}" class="ex-action secondary" style="min-height:36px;padding:0 11px">Reset</a>
        @endif
    </form>
</div>

@if($assessments->isEmpty())
    <div class="ex-empty">
        <strong>No assigned assessments match this view</strong>
        Course papers assigned to your invigilator account will appear here once scheduled by the examination office.
        <div style="margin-top:12px"><a href="{{ route('examiner.assessments') }}" class="ex-action secondary">Show All Assigned Papers</a></div>
    </div>
@else
    @php
        $tierSections = $tab === 'all'
            ? [
                ['label' => 'Current & Upcoming Examinations', 'items' => $assessments->filter(fn ($a) => $a->time_status?->isActiveOrUpcoming() ?? true)->values(), 'collapsible' => false],
                ['label' => 'Recently Completed', 'items' => $assessments->filter(fn ($a) => $a->time_status?->isRecentlyCompleted() ?? false)->values(), 'collapsible' => false],
                ['label' => 'Previous / Historical Examinations', 'items' => $assessments->filter(fn ($a) => $a->time_status?->isOldHistorical() ?? false)->values(), 'collapsible' => true],
            ]
            : [
                ['label' => null, 'items' => $assessments, 'collapsible' => false],
            ];
    @endphp
    @foreach($tierSections as $tSec)
        @if($tSec['items']->isEmpty()) @continue @endif
        @if($tSec['collapsible'])
            <details style="margin-top:18px;border:1px solid var(--line);border-radius:12px;padding:12px 14px;background:var(--bg)">
                <summary style="font-size:12.5px;font-weight:800;color:var(--ink-2);cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center">
                    <span>{{ $tSec['label'] }} ({{ $tSec['items']->count() }})</span>
                    <span style="font-size:11px;color:var(--ink-3);font-weight:600">Expand Archive</span>
                </summary>
                <div style="margin-top:12px">
        @elseif($tSec['label'])
            <h2 style="font-size:11.5px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-3);margin:14px 0 10px">{{ $tSec['label'] }} ({{ $tSec['items']->count() }})</h2>
        @endif
        @php
            $examGroups = $tSec['items']->groupBy(fn ($a) => !empty($a->examination_id) ? ('exam_' . $a->examination_id) : 'standalone');
        @endphp
        @foreach($examGroups as $groupKey => $groupItems)
        @php
            $first = $groupItems->first();
            $isStandalone = $groupKey === 'standalone';
            $groupEnrolled = $groupItems->sum(fn ($c) => (int) ($enrolledCounts[$c->id] ?? 0));
            $groupPresent  = $groupItems->sum(fn ($c) => (int) ($attendanceStats[$c->id]['checked_in'] ?? 0));
            $groupSubmitted= $groupItems->sum(fn ($c) => (int) ($attendanceStats[$c->id]['submitted'] ?? 0));
        @endphp
        <section class="ex-group" aria-label="{{ $isStandalone ? 'Standalone Assessments' : ($first->examination_title ?? 'Examination') }}">
            <div class="ex-group-head">
                <div class="ex-group-title">
                    @if(!$isStandalone)
                        @if(!empty($first->examination_reference))
                            <span class="ex-group-ref">{{ $first->examination_reference }}</span>
                        @endif
                        <span class="ex-group-name">{{ $first->examination_title ?? 'Examination Arrangement' }}</span>
                    @else
                        <span class="ex-group-name">Standalone Course Assessments</span>
                    @endif
                </div>
                <span class="ex-group-summary">
                    {{ $groupItems->count() }} paper{{ $groupItems->count() === 1 ? '' : 's' }} &middot;
                    {{ $groupPresent }}/{{ $groupEnrolled }} verified &middot;
                    {{ $groupSubmitted }} submitted
                </span>
            </div>

            <div>
                @foreach($groupItems as $a)
                    @php
                        $isActive = (int) $activeTimetableId === (int) $a->id;
                        $enrolled = (int) ($enrolledCounts[$a->id] ?? 0);
                        $att = $attendanceStats[$a->id] ?? ['checked_in' => 0, 'submitted' => 0, 'flagged' => 0];
                        $verified = (int) $att['checked_in'];
                        $submitted = (int) $att['submitted'];
                        $pct = $enrolled > 0 ? min(100, round(($verified / $enrolled) * 100)) : 0;
                        $totalScans = (int) ($scanCounts[$a->id] ?? 0);
                        $durationStr = $durations[$a->id] ?? 'Not specified';
                        $kindLabel = match(\App\Services\AssessmentTimeService::normalizeType($a->assessment_type ?? null)) { 'test' => 'Test', 'makeup' => 'Make-up', default => 'Exam Paper' };
                    @endphp
                    <article class="paper-row {{ $isActive ? 'is-active' : '' }}">
                        <div style="min-width:0">
                            <div class="paper-top">
                                <span class="paper-code">{{ $a->course_code }}</span>
                                <span class="paper-kind">{{ $kindLabel }}</span>
                                @if($isActive)
                                    <span class="ex-badge APPROVED" style="font-size:10px;padding:2px 8px">Active Desk</span>
                                @elseif(isset($a->time_status))
                                    <span style="font-size:11px;font-weight:700;color:{{ $a->time_status->isOperational() ? 'var(--emerald)' : ($a->time_status->isHistorical() ? 'var(--ink-4)' : 'var(--ink-3)') }}">&middot; {{ $a->time_status->relative_label ?: $a->time_status->badge_label }}</span>
                                @endif
                            </div>
                            <div class="paper-title">{{ $a->course_title ?: 'Untitled Paper' }}</div>
                            <div class="paper-meta">
                                <span><strong>{{ \Carbon\Carbon::parse($a->exam_date)->format('D, d M Y') }}</strong> &middot; {{ substr((string)$a->start_time, 0, 5) }}&ndash;{{ $a->end_time ? substr((string)$a->end_time, 0, 5) : 'TBA' }}</span>
                                <span>Hall: <strong>{{ $a->venue }}</strong></span>
                                <span>{{ $a->dept_name ?? 'N/A' }} ({{ $a->level }}L)</span>
                                <span>Duration: {{ $durationStr }}</span>
                            </div>
                        </div>

                        <div class="paper-prog">
                            <div class="paper-prog-nums">
                                <span style="color:var(--ink-2);font-weight:700">{{ $verified }} of {{ $enrolled }} verified</span>
                                <span class="mono" style="color:var(--ink-3)">{{ $pct }}%</span>
                            </div>
                            <div class="paper-prog-bar"><div class="paper-prog-fill" style="width:{{ $pct }}%"></div></div>
                            <div class="paper-prog-sub">
                                {{ max(0, $enrolled - $verified) }} {{ ($a->time_status?->hasElapsed() ?? false) ? 'not checked in' : 'remaining' }} &middot; {{ $submitted }} submitted &middot; {{ $totalScans }} scan{{ $totalScans === 1 ? '' : 's' }}
                            </div>
                        </div>

                        <div class="paper-actions">
                            @if($totalScans > 0)
                                <a href="{{ route('examiner.assessments.export', $a->id) }}" class="ex-action secondary">Export CSV</a>
                            @endif
                            <a href="{{ route('examiner.assessments.show', $a->id) }}" class="ex-action">Open Workspace &rarr;</a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
        @endforeach
        @if($tSec['collapsible'])
                </div>
            </details>
        @endif
    @endforeach
@endif
@endsection
