@extends('layouts.examiner-portal', ['title' => 'Candidate Records'])

@section('examiner-content')
<style>
    .cd-filter {
        display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:8px;
        padding:12px; background:#fff; border:1px solid var(--line); border-radius:12px; margin-bottom:16px;
    }
    .cd-filter input, .cd-filter select {
        min-height:36px; padding:6px 10px; border:1px solid var(--line-2); border-radius:8px;
        background:#fff; color:var(--ink); font-size:12.5px; width:100%; box-sizing:border-box;
    }
    .cd-filter input:focus, .cd-filter select:focus { outline:none; border-color:var(--navy); }

    .cd-ledger { background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden; }
    .cd-table-wrap { overflow-x:auto; }
    .cd-table { width:100%; border-collapse:collapse; min-width:740px; }
    .cd-table th {
        padding:11px 16px; text-align:left; font-size:10px; font-weight:800; text-transform:uppercase;
        letter-spacing:.08em; color:var(--ink-4); background:var(--bg); border-bottom:1px solid var(--line); white-space:nowrap;
    }
    .cd-table td { padding:13px 16px; border-bottom:1px solid var(--line); vertical-align:middle; color:var(--ink); font-size:13px; }
    .cd-table tr:last-child td { border-bottom:0; }
    .cd-table tr:hover td { background:rgba(245,245,242,.4); }

    .cd-person { display:flex; align-items:center; gap:11px; min-width:0; }
    .cd-avatar {
        position:relative; width:38px; height:38px; border-radius:9px; background:var(--navy); color:#fff;
        border:1px solid var(--line); overflow:hidden; display:grid; place-items:center; font-size:12px; font-weight:800; flex-shrink:0;
    }
    .cd-avatar img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .cd-name { font-size:13.5px; font-weight:800; color:var(--ink); line-height:1.25; }
    .cd-matric { font-family:'JetBrains Mono',monospace; font-size:11.5px; font-weight:700; color:var(--navy); margin-top:2px; }

    .cd-courses { display:flex; flex-wrap:wrap; gap:5px; }
    .cd-course-link {
        font-family:'JetBrains Mono',monospace; font-size:10.5px; font-weight:700;
        padding:2px 7px; border-radius:5px; background:rgba(51,71,95,.08); color:var(--navy);
        text-decoration:none; border:1px solid rgba(51,71,95,.14);
    }
    .cd-course-link:hover { background:var(--navy); color:#fff; border-color:var(--navy); }

    .cd-mobile-list { display:none; }
    .cd-mobile-item { padding:14px 15px; border-bottom:1px solid var(--line); display:grid; gap:10px; }
    .cd-mobile-item:last-child { border-bottom:0; }

    @media (max-width: 780px) {
        .cd-table-wrap { display:none; }
        .cd-mobile-list { display:block; }
    }
</style>

@php
    $candCol = collect($students ?? []);
    $totalCandidates = $candCol->count();
    $verifiedAnyCount = $candCol->filter(fn ($r) => ($r['approved'] ?? 0) > 0)->count();
    $exceptionCount = $candCol->filter(fn ($r) => ($r['duplicate'] ?? 0) > 0 || ($r['rejected'] ?? 0) > 0)->count();
    $totalScanEvents = $candCol->sum('total_scans');
@endphp

<div class="ex-page-head">
    <div>
        <div class="cx-eyebrow">Verified Candidate Directory</div>
        <h1 class="ex-title">Student Records</h1>
        <p class="ex-subtitle">Find scanned candidates within your assigned courses, confirm their course verification status, and open isolated per-course candidate records.</p>
    </div>
</div>

<div class="stat-row" style="margin-bottom:16px">
    <div class="stat-cell">
        <div class="stat-cell-label">Matched Candidates</div>
        <div class="stat-cell-value">{{ $totalCandidates }}</div>
        <div class="stat-cell-sub">distinct students in view</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Verified Entries</div>
        <div class="stat-cell-value" style="color:var(--emerald)">{{ $verifiedAnyCount }}</div>
        <div class="stat-cell-sub">approved hall checks</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Flagged / Exceptions</div>
        <div class="stat-cell-value" style="color:{{ $exceptionCount > 0 ? 'var(--amber)' : 'var(--ink-3)' }}">{{ $exceptionCount }}</div>
        <div class="stat-cell-sub">repeat or rejected attempts</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Total Scan Events</div>
        <div class="stat-cell-value">{{ $totalScanEvents }}</div>
        <div class="stat-cell-sub">audit records linked</div>
    </div>
</div>

<form method="GET" action="{{ route('examiner.student-records') }}" class="cd-filter">
    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search student name, matric, or course...">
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
            <option value="">All Assigned Courses</option>
            @foreach($courseOptions as $co)
                <option value="{{ $co->id }}" @selected((int)($filters['timetable_id'] ?? 0) === (int)$co->id)>
                    {{ $co->course_code }} &mdash; {{ \Illuminate\Support\Str::limit($co->course_title ?: 'Course', 22) }}
                </option>
            @endforeach
        </select>
    @endif
    <div style="display:flex;gap:6px">
        <button type="submit" class="ex-action" style="min-height:36px;padding:0 14px;flex:1">Apply</button>
        <a href="{{ route('examiner.student-records') }}" class="ex-action secondary" style="min-height:36px;padding:0 11px">Reset</a>
    </div>
</form>

@if(empty($students))
    <div class="ex-empty">
        <strong>No candidate records match the current filter</strong>
        Verified candidates appear here as passes are scanned within your assigned examination courses.
    </div>
@else
    <section class="cd-ledger" aria-label="Candidate verification records">
        <div class="cd-table-wrap">
            <table class="cd-table">
                <thead>
                    <tr>
                        <th>Candidate Identity</th>
                        <th>Academic Unit</th>
                        <th>Examination Courses</th>
                        <th>Verification State</th>
                        <th>Last Scan</th>
                        <th style="text-align:right">Record</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($students as $row)
                        @php
                            $photoPath = $row['profile_photo_path'] ?? null;
                            $photoUrl = $photoPath ? '/photo-thumb/' . ltrim($photoPath, '/') : null;
                            $initials = strtoupper(substr($row['student'] ?? 'ST', 0, 2));
                        @endphp
                        <tr>
                            <td>
                                <div class="cd-person">
                                    <div class="cd-avatar">
                                        <span>{{ $initials }}</span>
                                        @if($photoUrl)
                                            <img src="{{ $photoUrl }}" alt="{{ $row['student'] }}" onerror="this.style.display='none'">
                                        @endif
                                    </div>
                                    <div style="min-width:0">
                                        <div class="cd-name">{{ $row['student'] }}</div>
                                        <div class="cd-matric">{{ $row['matric_no'] }}</div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div style="font-weight:600;color:var(--ink)">{{ $row['department'] }}</div>
                                <div style="font-size:11.5px;color:var(--ink-3)">{{ $row['level'] }} Level</div>
                            </td>
                            <td>
                                @if(!empty($row['courses']))
                                    <div class="cd-courses">
                                        @foreach($row['courses'] as $cBadge)
                                            <a class="cd-course-link" href="{{ route('examiner.students.show', array_filter(['matric' => $row['matric_no'], 'timetable_id' => $cBadge->timetable_id, 'examination_id' => $filters['examination_id'] ?? null])) }}">
                                                {{ $cBadge->course_code }}@if(!empty($cBadge->examination_reference)) · {{ $cBadge->examination_reference }}@endif
                                            </a>
                                        @endforeach
                                    </div>
                                @else
                                    <span style="color:var(--ink-4);font-size:12px">—</span>
                                @endif
                            </td>
                            <td>
                                <div style="font-size:12px;font-weight:700;color:var(--ink)">
                                    <span class="mono">{{ $row['total_scans'] }}</span> scan{{ $row['total_scans'] === 1 ? '' : 's' }}
                                </div>
                                <div style="font-size:11.5px;margin-top:2px;color:var(--ink-3)">
                                    @if($row['approved'] > 0)<span style="color:var(--emerald);font-weight:700">{{ $row['approved'] }} verified</span>@endif
                                    @if($row['duplicate'] > 0) &middot; <span style="color:var(--amber);font-weight:700">{{ $row['duplicate'] }} repeat</span>@endif
                                    @if($row['rejected'] > 0) &middot; <span style="color:var(--red);font-weight:700">{{ $row['rejected'] }} rejected</span>@endif
                                </div>
                            </td>
                            <td class="mono" style="font-size:11.5px;color:var(--ink-3);white-space:nowrap">{{ $row['last_scan_time'] ?? 'None' }}</td>
                            <td style="text-align:right;white-space:nowrap">
                                @if($row['detail_url'])
                                    <a class="ex-action secondary" href="{{ $row['detail_url'] }}" style="min-height:32px;padding:0 12px;font-size:12px">Open Record &rarr;</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="cd-mobile-list">
            @foreach($students as $row)
                @php
                    $photoPath = $row['profile_photo_path'] ?? null;
                    $photoUrl = $photoPath ? '/photo-thumb/' . ltrim($photoPath, '/') : null;
                    $initials = strtoupper(substr($row['student'] ?? 'ST', 0, 2));
                @endphp
                <article class="cd-mobile-item">
                    <div class="cd-person">
                        <div class="cd-avatar">
                            <span>{{ $initials }}</span>
                            @if($photoUrl)
                                <img src="{{ $photoUrl }}" alt="{{ $row['student'] }}" onerror="this.style.display='none'">
                            @endif
                        </div>
                        <div style="min-width:0;flex:1">
                            <div class="cd-name">{{ $row['student'] }}</div>
                            <div class="cd-matric">{{ $row['matric_no'] }}</div>
                            <div style="font-size:11.5px;color:var(--ink-3)">{{ $row['department'] }} &middot; Level {{ $row['level'] }}</div>
                        </div>
                    </div>

                    @if(!empty($row['courses']))
                        <div class="cd-courses">
                            @foreach($row['courses'] as $cBadge)
                                <a class="cd-course-link" href="{{ route('examiner.students.show', array_filter(['matric' => $row['matric_no'], 'timetable_id' => $cBadge->timetable_id, 'examination_id' => $filters['examination_id'] ?? null])) }}">
                                    {{ $cBadge->course_code }}@if(!empty($cBadge->examination_reference)) · {{ $cBadge->examination_reference }}@endif
                                </a>
                            @endforeach
                        </div>
                    @endif

                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding-top:8px;border-top:1px solid var(--line)">
                        <div style="font-size:11.5px;color:var(--ink-3)">
                            <strong>{{ $row['total_scans'] }} scan{{ $row['total_scans'] !== 1 ? 's' : '' }}</strong>
                            @if($row['approved'] > 0) &middot; <span style="color:var(--emerald);font-weight:700">{{ $row['approved'] }} verified</span>@endif
                            @if($row['duplicate'] > 0) &middot; <span style="color:var(--amber);font-weight:700">{{ $row['duplicate'] }} repeat</span>@endif
                            @if($row['rejected'] > 0) &middot; <span style="color:var(--red);font-weight:700">{{ $row['rejected'] }} rejected</span>@endif
                            <div class="mono" style="font-size:10.5px;color:var(--ink-4);margin-top:2px">Last: {{ $row['last_scan_time'] ?? 'None' }}</div>
                        </div>
                        @if($row['detail_url'])
                            <a class="ex-action secondary" href="{{ $row['detail_url'] }}" style="min-height:34px;padding:0 12px;font-size:12px">Open Record &rarr;</a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@endif
@endsection
