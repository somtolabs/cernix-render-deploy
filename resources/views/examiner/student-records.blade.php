@extends('layouts.examiner-portal', ['title' => 'Student Records'])

@section('examiner-content')
<style>
    .sr-filter-form { display:grid; grid-template-columns:repeat(auto-fit, minmax(160px, 1fr)); gap:8px; margin-bottom:14px; padding:12px; background:var(--bg); border:1px solid var(--line); border-radius:10px; }
    .sr-filter-form input, .sr-filter-form select { min-height:36px; padding:6px 10px; border:1px solid var(--line-2); border-radius:8px; background:#fff; color:var(--ink); font-size:12.5px; width:100%; box-sizing:border-box; }
    .sr-list { display: grid; gap: 0; }
    .sr-row { display:flex; align-items:center; gap:14px; padding:14px 0; border-bottom:1px solid var(--line); flex-wrap:wrap; }
    .sr-row:last-child { border-bottom: none; }
    .sr-identity { flex: 1 1 200px; min-width: 0; display:flex; align-items:center; gap:12px; }
    .sr-avatar { position:relative; width:40px; height:40px; border-radius:9px; background:var(--bg-2); border:1px solid var(--line); overflow:hidden; display:grid; place-items:center; font-size:12px; font-weight:800; color:var(--ink-2); flex-shrink:0; }
    .sr-avatar img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .sr-name { font-size:14px; font-weight:900; color:var(--ink); overflow-wrap:break-word; line-height:1.3; }
    .sr-matric { font-family:'JetBrains Mono',monospace; font-size:11px; color:var(--ink-3); margin-top:2px; letter-spacing:.03em; }
    .sr-dept { font-size:12px; color:var(--ink-3); margin-top:2px; line-height:1.35; }
    .sr-courses { display:flex; gap:5px; flex-wrap:wrap; margin-top:5px; }
    .sr-course-chip { font-family:'JetBrains Mono',monospace; font-size:10.5px; font-weight:700; padding:2px 7px; border-radius:5px; background:rgba(51,71,95,.08); color:var(--navy); text-decoration:none; }
    .sr-course-chip:hover { background:rgba(51,71,95,.16); }
    .sr-scan-summary { display:flex; flex-direction:column; gap:5px; flex-shrink:0; }
    .sr-scan-total { font-size:12.5px; font-weight:900; color:var(--ink-2); }
    .sr-chips { display:flex; gap:5px; flex-wrap:wrap; }
    .sr-right { display:flex; flex-direction:column; align-items:flex-end; gap:6px; flex-shrink:0; min-width:0; }
    .sr-last-scan { font-family:'JetBrains Mono',monospace; font-size:11px; color:var(--ink-4); white-space:nowrap; text-align:right; }
    @media (max-width: 640px) {
        .sr-row { flex-direction:column; align-items:flex-start; gap:10px; }
        .sr-right { align-items:center; flex-direction:row; justify-content:space-between; width:100%; padding-top:8px; border-top:1px solid var(--line); }
        .sr-last-scan { text-align:left; }
    }
</style>

<div class="ex-page-head">
    <div>
        <div class="cx-eyebrow">Verified Candidates</div>
        <h1 class="ex-title">Student Records</h1>
        <p class="ex-subtitle">Quickly locate scanned candidates, inspect their active course assessments, and review isolated per-course verification history.</p>
    </div>
</div>

<section class="ex-panel ex-section-pad">
    <form method="GET" action="{{ route('examiner.student-records') }}" class="sr-filter-form">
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
                <option value="">All Courses</option>
                @foreach($courseOptions as $co)
                    <option value="{{ $co->id }}" @selected((int)($filters['timetable_id'] ?? 0) === (int)$co->id)>
                        {{ $co->course_code }} &mdash; {{ \Illuminate\Support\Str::limit($co->course_title ?: 'Course', 22) }}
                    </option>
                @endforeach
            </select>
        @endif
        <div style="display:flex;gap:6px">
            <button type="submit" class="ex-action" style="min-height:36px;padding:0 14px;flex:1">Filter</button>
            <a href="{{ route('examiner.student-records') }}" class="ex-action secondary" style="min-height:36px;padding:0 10px">Reset</a>
        </div>
    </form>

    @if(empty($students))
        <p class="ex-empty">No scanned student records match the current filter.</p>
    @else
        <div class="sr-list">
            @foreach($students as $row)
                @php
                    $photoPath = $row['profile_photo_path'] ?? null;
                    $photoUrl = $photoPath ? '/photo-thumb/' . ltrim($photoPath, '/') : null;
                    $initials = strtoupper(substr($row['student'] ?? 'ST', 0, 2));
                @endphp
                <div class="sr-row">
                    <div class="sr-identity">
                        <div class="sr-avatar">
                            <span>{{ $initials }}</span>
                            @if($photoUrl)
                                <img src="{{ $photoUrl }}" alt="{{ $row['student'] }}" onerror="this.style.display='none'">
                            @endif
                        </div>
                        <div style="min-width:0;flex:1">
                            <div class="sr-name">{{ $row['student'] }}</div>
                            <div class="sr-matric">{{ $row['matric_no'] }}</div>
                            <div class="sr-dept">{{ $row['department'] }} &middot; Level {{ $row['level'] }}</div>
                            @if(!empty($row['courses']))
                                <div class="sr-courses">
                                    @foreach($row['courses'] as $cBadge)
                                        <a class="sr-course-chip" href="{{ route('examiner.students.show', ['matric' => $row['matric_no'], 'timetable_id' => $cBadge->timetable_id]) }}">
                                            {{ $cBadge->course_code }}@if(!empty($cBadge->examination_reference)) · {{ $cBadge->examination_reference }}@endif
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="sr-scan-summary">
                        <span class="sr-scan-total">{{ $row['total_scans'] }} scan{{ $row['total_scans'] !== 1 ? 's' : '' }}</span>
                        <div class="sr-chips">
                            @if($row['approved'] > 0)
                                <span class="ex-badge APPROVED" style="font-size:10px;padding:3px 8px">&#10003; {{ $row['approved'] }} verified</span>
                            @endif
                            @if($row['duplicate'] > 0)
                                <span class="ex-badge DUPLICATE" style="font-size:10px;padding:3px 8px">&#9888; {{ $row['duplicate'] }} repeat</span>
                            @endif
                            @if($row['rejected'] > 0)
                                <span class="ex-badge REJECTED" style="font-size:10px;padding:3px 8px">&#10005; {{ $row['rejected'] }} rejected</span>
                            @endif
                        </div>
                    </div>

                    <div class="sr-right">
                        <span class="sr-last-scan">Last: {{ $row['last_scan_time'] ?? 'None' }}</span>
                        @if($row['detail_url'])
                            <a class="ex-action secondary" href="{{ $row['detail_url'] }}" style="min-height:32px;padding:0 12px;font-size:12px">Open Record &rarr;</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</section>
@endsection
