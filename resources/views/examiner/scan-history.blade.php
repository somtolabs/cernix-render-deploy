@extends('layouts.examiner-portal', ['title' => 'Scan History'])

@section('examiner-content')
<style>
    .sh-filter {
        display:grid; grid-template-columns:repeat(auto-fit, minmax(145px, 1fr)); gap:8px;
        padding:12px; background:#fff; border:1px solid var(--line); border-radius:12px; margin-bottom:16px;
    }
    .sh-filter input, .sh-filter select {
        min-height:36px; padding:6px 10px; border:1px solid var(--line-2); border-radius:8px;
        background:#fff; color:var(--ink); font-size:12.5px; width:100%; box-sizing:border-box;
    }
    .sh-day-card { background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden; margin-bottom:16px; }
    .sh-day-head {
        padding:10px 16px; background:var(--bg); border-bottom:1px solid var(--line);
        font-size:10.5px; font-weight:800; text-transform:uppercase; letter-spacing:.09em; color:var(--ink-4);
        display:flex; justify-content:space-between; align-items:center;
    }
    .sh-row {
        display:grid; grid-template-columns:4px minmax(0, 1.4fr) auto auto; align-items:center;
        gap:12px 16px; padding:13px 16px; border-bottom:1px solid var(--line);
    }
    .sh-row:last-child { border-bottom:0; }
    .sh-row.is-highlighted { background:rgba(51,71,95,.06); }
    .sh-bar { width:4px; align-self:stretch; border-radius:3px; min-height:40px; }
    .sh-bar.APPROVED  { background:var(--emerald); }
    .sh-bar.REJECTED  { background:var(--red); }
    .sh-bar.DUPLICATE { background:var(--amber); }

    .sh-person { display:flex; align-items:center; gap:11px; min-width:0; }
    .sh-avatar {
        position:relative; width:36px; height:36px; border-radius:8px; background:var(--navy); color:#fff;
        border:1px solid var(--line); overflow:hidden; display:grid; place-items:center; font-size:11px; font-weight:800; flex-shrink:0;
    }
    .sh-avatar img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .sh-name { font-size:13.5px; font-weight:800; color:var(--ink); line-height:1.25; }
    .sh-crumbs { display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-top:3px; font-size:11.5px; }
    .sh-course-pill { font-family:'JetBrains Mono',monospace; font-size:10.5px; font-weight:700; padding:1px 7px; border-radius:5px; background:rgba(51,71,95,.08); color:var(--navy); text-decoration:none; }
    .sh-course-pill:hover { background:var(--navy); color:#fff; }
    .sh-meta { font-size:11.5px; color:var(--ink-3); margin-top:3px; line-height:1.4; }
    .sh-reason { display:inline-block; margin-top:3px; padding:2px 8px; border-radius:5px; background:rgba(138,91,91,.09); color:var(--red); font-size:11px; font-weight:700; }

    .sh-outcome { display:flex; flex-direction:column; align-items:flex-end; gap:4px; }
    .sh-time { font-family:'JetBrains Mono',monospace; font-size:11.5px; color:var(--ink-4); }
    .sh-actions { display:flex; align-items:center; gap:6px; }
    .sh-actions .ex-action { min-height:30px; padding:0 10px; font-size:11.5px; }

    @media (max-width: 740px) {
        .sh-row { grid-template-columns:4px minmax(0, 1fr); gap:10px 12px; padding:13px 14px; }
        .sh-outcome { grid-column:2; flex-direction:row; justify-content:space-between; align-items:center; padding-top:6px; border-top:1px dashed var(--line); }
        .sh-actions { grid-column:2; flex-wrap:wrap; }
        .sh-actions .ex-action { flex:1 1 auto; }
    }
</style>

<div class="ex-page-head">
    <div>
        <div class="cx-eyebrow">Audit &amp; Telemetry Ledger</div>
        <h1 class="ex-title">Scan History</h1>
        <p class="ex-subtitle">Trace verification activity across examinations and courses. Entrance check-ins and script submission scans remain separate audit events.</p>
    </div>
</div>

@if(!empty($scanSummary))
<div class="stat-row" style="margin-bottom:16px">
    <div class="stat-cell">
        <div class="stat-cell-label">Matched Events</div>
        <div class="stat-cell-value">{{ $scanSummary['total'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Entry Verified</div>
        <div class="stat-cell-value" style="color:var(--emerald)">{{ $scanSummary['entry'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Exit / Submission</div>
        <div class="stat-cell-value" style="color:var(--navy)">{{ $scanSummary['exit'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Duplicates &amp; Rejected</div>
        <div class="stat-cell-value" style="color:{{ ($scanSummary['duplicate'] + $scanSummary['rejected']) > 0 ? 'var(--red)' : 'var(--ink-3)' }}">
            {{ $scanSummary['duplicate'] + $scanSummary['rejected'] }}
        </div>
        <div class="stat-cell-sub">{{ $scanSummary['duplicate'] }} dup &middot; {{ $scanSummary['rejected'] }} rej</div>
    </div>
</div>
@endif

<form method="GET" action="{{ route('examiner.scan-history') }}" class="sh-filter">
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search student, matric, or course...">
    @if(($examinationOptions ?? collect())->isNotEmpty())
        <select name="examination_id">
            <option value="">All Examinations</option>
            @foreach($examinationOptions as $exOpt)
                <option value="{{ $exOpt->examination_id }}" @selected((int)($filters['examination_id'] ?? 0) === (int)$exOpt->examination_id)>
                    {{ $exOpt->examination_reference ? $exOpt->examination_reference . ' · ' : '' }}{{ $exOpt->examination_title }}
                </option>
            @endforeach
        </select>
    @endif
    @if(($courseOptions ?? collect())->isNotEmpty())
        <select name="timetable_id">
            <option value="">All Courses</option>
            @foreach($courseOptions as $co)
                <option value="{{ $co->id }}" @selected((int)($filters['timetable_id'] ?? 0) === (int)$co->id)>
                    {{ $co->course_code }} &mdash; {{ \Illuminate\Support\Str::limit($co->course_title ?: 'Course', 22) }}
                </option>
            @endforeach
        </select>
    @endif
    <select name="decision">
        <option value="">All Decisions</option>
        <option value="APPROVED" @selected(($filters['decision'] ?? '') === 'APPROVED')>Verified</option>
        <option value="DUPLICATE" @selected(($filters['decision'] ?? '') === 'DUPLICATE')>Duplicate</option>
        <option value="REJECTED" @selected(($filters['decision'] ?? '') === 'REJECTED')>Rejected</option>
    </select>
    <select name="direction">
        <option value="">Entry &amp; Exit</option>
        <option value="entry" @selected(($filters['direction'] ?? '') === 'entry')>Entry / Check-in</option>
        <option value="exit" @selected(($filters['direction'] ?? '') === 'exit')>Exit / Submission</option>
    </select>
    <div style="display:flex;gap:6px">
        <button type="submit" class="ex-action" style="min-height:36px;padding:0 14px;flex:1">Filter</button>
        <a href="{{ route('examiner.scan-history') }}" class="ex-action secondary" style="min-height:36px;padding:0 11px">Reset</a>
    </div>
</form>

@if(empty($historyRows))
    <div class="ex-empty">
        <strong>No verification events match these filters</strong>
        Scan events appear automatically as QR Access IDs are checked at examination venues.
    </div>
@else
    @php
        $grouped = collect($historyRows)->groupBy(function ($row) {
            try { return \Carbon\Carbon::parse($row['time'])->format('D, d M Y'); }
            catch (\Throwable $e) { return 'Unknown Date'; }
        });
    @endphp

    @foreach($grouped as $dateLabel => $rows)
        <section class="sh-day-card">
            <div class="sh-day-head">
                <span>{{ $dateLabel }}</span>
                <span>{{ $rows->count() }} event{{ $rows->count() === 1 ? '' : 's' }}</span>
            </div>
            @foreach($rows as $row)
                @php
                    $dec = strtoupper((string) ($row['decision'] ?? 'REJECTED'));
                    $photoPath = $row['profile_photo_path'] ?? null;
                    $photoUrl = $photoPath ? '/photo-thumb/' . ltrim($photoPath, '/') : null;
                    $initials = strtoupper(substr($row['student'] ?? 'ST', 0, 2));
                @endphp
                <article class="sh-row{{ (string) $highlight === (string) $row['log_id'] ? ' is-highlighted' : '' }}" id="scan-{{ $row['log_id'] }}">
                    <div class="sh-bar {{ $dec }}"></div>

                    <div class="sh-person">
                        <div class="sh-avatar">
                            <span>{{ $initials }}</span>
                            @if($photoUrl)
                                <img src="{{ $photoUrl }}" alt="{{ $row['student'] }}" onerror="this.style.display='none'">
                            @endif
                        </div>
                        <div style="min-width:0;flex:1">
                            <div class="sh-name">{{ $row['student'] }}</div>
                            <div class="sh-crumbs">
                                <span class="mono" style="color:var(--ink-2);font-weight:700">{{ $row['matric_no'] }}</span>
                                @if(!empty($row['course_code']))
                                    <a class="sh-course-pill" href="{{ $row['assessment_url'] ?? route('examiner.scan-history', ['timetable_id' => $row['timetable_id']]) }}">
                                        {{ $row['course_code'] }}
                                    </a>
                                @endif
                                @if(!empty($row['examination_title']))
                                    <span style="color:var(--ink-3)">&middot; {{ $row['examination_reference'] ?? $row['examination_title'] }}</span>
                                @endif
                            </div>
                            <div class="sh-meta">
                                Operator: {{ $row['examiner_name'] ?? 'Examiner' }}
                                @if(!empty($row['venue'])) &middot; {{ $row['venue'] }}@endif
                            </div>
                            @if(!empty($row['rejection_reason']))
                                <div class="sh-reason">{{ str_replace('_', ' ', ucfirst((string) $row['rejection_reason'])) }}</div>
                            @endif
                        </div>
                    </div>

                    <div class="sh-outcome">
                        <span class="ex-badge {{ $dec }}" style="font-size:10px">{{ $row['direction_label'] ?? $dec }}</span>
                        <span class="sh-time">{{ \Carbon\Carbon::parse($row['time'])->format('H:i:s') }}</span>
                    </div>

                    <div class="sh-actions">
                        @if(!empty($row['student_url']))
                            <a class="ex-action secondary" href="{{ $row['student_url'] }}">Candidate</a>
                        @endif
                        <a class="ex-action secondary" href="{{ $row['detail_url'] }}">Inspect</a>
                    </div>
                </article>
            @endforeach
        </section>
    @endforeach
@endif
@endsection
