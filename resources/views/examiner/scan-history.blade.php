@extends('layouts.examiner-portal', ['title' => 'Scan History'])

@section('examiner-content')
<style>
    .sh-filter-form { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:8px; margin-bottom:14px; padding:12px; background:var(--bg); border:1px solid var(--line); border-radius:10px; }
    .sh-filter-form input, .sh-filter-form select { min-height:36px; padding:6px 10px; border:1px solid var(--line-2); border-radius:8px; background:#fff; color:var(--ink); font-size:12.5px; width:100%; box-sizing:border-box; }
    .sh-date-group { margin-bottom:22px; }
    .sh-date-label {
        font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.1em;
        color:var(--ink-4); padding:0 0 8px; border-bottom:1px solid var(--line); margin-bottom:0;
    }
    .sh-row { display:flex; align-items:center; gap:14px; padding:13px 0; border-bottom:1px solid var(--line); flex-wrap:wrap; }
    .sh-row:last-child { border-bottom:none; }
    .sh-row.is-highlighted { background:var(--bg-2); border-radius:8px; padding:13px 10px; margin:0 -10px; }
    .sh-stripe { width:4px; align-self:stretch; border-radius:4px; flex-shrink:0; min-height:44px; }
    .sh-stripe.APPROVED  { background:var(--emerald); }
    .sh-stripe.REJECTED  { background:var(--red); }
    .sh-stripe.DUPLICATE { background:var(--amber); }
    .sh-info { flex:1 1 200px; min-width:0; }
    .sh-name { font-size:14px; font-weight:900; color:var(--ink); overflow-wrap:break-word; line-height:1.3; }
    .sh-matric { font-family:'JetBrains Mono',monospace; font-size:11px; color:var(--ink-3); margin-top:3px; letter-spacing:.03em; display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
    .sh-sub { font-size:11.5px; color:var(--ink-3); margin-top:3px; line-height:1.35; }
    .sh-right { display:flex; align-items:center; gap:8px; flex-shrink:0; flex-wrap:wrap; }
    .sh-time { font-family:'JetBrains Mono',monospace; font-size:12px; color:var(--ink-4); white-space:nowrap; }
    @media (max-width:640px) {
        .sh-row { flex-direction:column; align-items:stretch; gap:10px; padding:12px 0; }
        .sh-info { width:100%; }
        .sh-right { width:100%; justify-content:space-between; align-items:center; padding-top:8px; border-top:1px solid var(--line); }
        .sh-stripe { width:100%; height:3px; min-height:3px; }
        .sh-row.is-highlighted { padding:12px 10px; margin:0 -6px; }
    }
    @media (max-width:360px) {
        .sh-right { flex-direction:column; align-items:stretch; gap:8px; }
        .sh-right .ex-action { width:100%; text-align:center; justify-content:center; }
    }
</style>

<div class="ex-page-head">
    <div>
        <div class="cx-eyebrow">Verification Activity</div>
        <h1 class="ex-title">Scan History</h1>
        <p class="ex-subtitle">Trace scan events by examination, course assessment, entry or exit classification, and candidate identity. Entry and exit scans remain separate audit records.</p>
    </div>
</div>

@if(!empty($scanSummary))
<div class="stat-row" style="margin-bottom:14px">
    <div class="stat-cell">
        <div class="stat-cell-label">Matched Scans</div>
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
        <div class="stat-cell-label">Dup. / Rejected</div>
        <div class="stat-cell-value" style="color:{{ ($scanSummary['duplicate'] + $scanSummary['rejected']) > 0 ? 'var(--red)' : 'var(--ink-3)' }}">
            {{ $scanSummary['duplicate'] + $scanSummary['rejected'] }}
        </div>
        <div class="stat-cell-sub">{{ $scanSummary['duplicate'] }} dup &middot; {{ $scanSummary['rejected'] }} rej</div>
    </div>
</div>
@endif

<section class="ex-panel ex-section-pad">
    <form method="GET" action="{{ route('examiner.scan-history') }}" class="sh-filter-form">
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
            <a href="{{ route('examiner.scan-history') }}" class="ex-action secondary" style="min-height:36px;padding:0 10px">Reset</a>
        </div>
    </form>

    @if(empty($historyRows))
        <p class="ex-empty">No scans match the selected filters. Scans appear here as passes are verified.</p>
    @else
        @php
            $grouped = collect($historyRows)->groupBy(function($row) {
                try {
                    return \Carbon\Carbon::parse($row['time'])->format('D, d M Y');
                } catch (\Throwable $e) {
                    return 'Unknown Date';
                }
            });
        @endphp

        @foreach($grouped as $dateLabel => $rows)
            <div class="sh-date-group">
                <div class="sh-date-label">{{ $dateLabel }}</div>
                @foreach($rows as $row)
                    @php
                        $dec = strtoupper((string) ($row['decision'] ?? 'REJECTED'));
                        $prefix = $dec === 'APPROVED' ? '&#10003; ' : ($dec === 'DUPLICATE' ? '&#9888; ' : '&#10005; ');
                        $photoPath = $row['profile_photo_path'] ?? null;
                        $photoUrl = $photoPath ? '/photo-thumb/' . ltrim($photoPath, '/') : null;
                        $initials = strtoupper(substr($row['student'] ?? 'ST', 0, 2));
                    @endphp
                    <div class="sh-row{{ (string) $highlight === (string) $row['log_id'] ? ' is-highlighted' : '' }}" id="scan-{{ $row['log_id'] }}">
                        <div class="sh-stripe {{ $dec }}"></div>
                        <div class="sh-info" style="display:flex;align-items:center;gap:12px">
                            <div style="position:relative;width:36px;height:36px;border-radius:8px;background:var(--bg-2);border:1px solid var(--line);overflow:hidden;display:grid;place-items:center;font-size:11px;font-weight:800;color:var(--ink-2);flex-shrink:0">
                                <span>{{ $initials }}</span>
                                @if($photoUrl)
                                    <img src="{{ $photoUrl }}" alt="{{ $row['student'] }}" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover" onerror="this.style.display='none'">
                                @endif
                            </div>
                            <div style="min-width:0;flex:1">
                                <div class="sh-name">{{ $row['student'] }}</div>
                                <div class="sh-matric">
                                    <span>{{ $row['matric_no'] }}</span>
                                    @if(! empty($row['course_code']))
                                        <span style="padding:1px 6px;border-radius:4px;background:rgba(51,71,95,.08);font-size:11px;font-weight:700;color:var(--navy)">
                                            @if(! empty($row['assessment_url']))
                                                <a href="{{ $row['assessment_url'] }}" style="color:inherit;text-decoration:none">{{ $row['course_code'] }}</a>
                                            @else
                                                {{ $row['course_code'] }}
                                            @endif
                                        </span>
                                    @endif
                                    @if(! empty($row['examination_title']))
                                        <span style="color:var(--ink-3);font-family:inherit">&middot; {{ $row['examination_reference'] ?? $row['examination_title'] }}</span>
                                    @endif
                                </div>
                                <div class="sh-sub">
                                    Operator: {{ $row['examiner_name'] ?? 'Examiner' }}
                                    @if(! empty($row['rejection_reason']))
                                        &middot; <span style="color:var(--red);font-weight:700">{{ str_replace('_', ' ', ucfirst((string) $row['rejection_reason'])) }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="sh-right">
                            <span class="sh-time">{{ \Carbon\Carbon::parse($row['time'])->format('H:i') }}</span>
                            <span class="ex-badge {{ $dec }}">{!! $prefix !!}{{ $row['direction_label'] ?? $dec }}</span>
                            @if(!empty($row['student_url']))
                                <a class="ex-action secondary" href="{{ $row['student_url'] }}" style="min-height:30px;padding:0 10px;font-size:11.5px">Candidate</a>
                            @endif
                            <a class="ex-action secondary" href="{{ $row['detail_url'] }}" style="min-height:30px;padding:0 10px;font-size:11.5px">Inspect</a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endforeach
    @endif
</section>
@endsection
