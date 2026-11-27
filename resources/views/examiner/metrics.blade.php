@extends('layouts.examiner-portal', ['title' => 'Examiner Metrics'])

@section('examiner-content')
<style>
    .metrics-prog-wrap { margin-top:6px; height:5px; background:var(--line); border-radius:999px; overflow:hidden; }
    .metrics-prog-fill { height:100%; border-radius:999px; background:var(--emerald); }
    .metrics-recent-item { display:flex; align-items:center; gap:10px; padding:9px 0; border-bottom:1px solid var(--line); }
    .metrics-recent-item:last-child { border-bottom:none; }
    .metrics-recent-avatar { width:32px; height:32px; border-radius:7px; background:var(--navy); color:#fff; font-size:11px; font-weight:900; display:grid; place-items:center; flex-shrink:0; }
    .metrics-recent-info { flex:1; min-width:0; }
    .metrics-recent-name { font-size:12px; font-weight:700; color:var(--ink); }
    .metrics-recent-sub { font-size:10.5px; color:var(--ink-3); font-family:'JetBrains Mono',monospace; margin-top:1px; }
    .exm-filter-row { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin-bottom:16px; }
    .exm-select { min-height:36px; padding:6px 11px; border:1px solid var(--line-2); border-radius:8px; background:#fff; color:var(--ink); font-size:12.5px; font-weight:600; max-width:100%; }
    .exm-hour-bars { display:flex; align-items:flex-end; gap:8px; height:56px; margin-top:10px; padding-top:6px; border-top:1px solid var(--line); overflow-x:auto; }
    .exm-hour-col { display:flex; flex-direction:column; align-items:center; gap:3px; min-width:34px; }
    .exm-hour-bar { width:18px; border-radius:4px 4px 0 0; background:var(--navy); min-height:4px; }
    .exm-hour-lbl { font-size:9.5px; font-family:'JetBrains Mono',monospace; color:var(--ink-4); }
    .exm-exam-grid { display:grid; gap:10px; grid-template-columns:repeat(auto-fit, minmax(250px, 1fr)); }
    .exm-exam-card { border:1px solid var(--line); border-radius:10px; padding:12px 14px; background:var(--bg); }
</style>

<div class="ex-page-head" style="align-items:flex-end;gap:12px;flex-wrap:wrap">
    <div>
        <div class="cx-eyebrow">Operational Performance</div>
        <h1 class="ex-title">Metrics &amp; Attendance Summary</h1>
        <p class="ex-subtitle">Course-level hall progress, verification scan activity, and examination-level totals.</p>
    </div>
    @if(($courseOptions ?? collect())->isNotEmpty())
        <form method="GET" action="{{ route('examiner.metrics') }}" style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <label for="metricCourseSelect" style="font-size:11px;font-weight:800;color:var(--ink-3);text-transform:uppercase;letter-spacing:.06em">Course</label>
            <select id="metricCourseSelect" name="timetable_id" class="exm-select" onchange="this.form.submit()">
                @foreach($courseOptions as $co)
                    <option value="{{ $co->id }}" @selected((int)$selectedCourseId === (int)$co->id)>
                        {{ $co->course_code }} &mdash; {{ \Illuminate\Support\Str::limit($co->course_title ?: 'Course', 26) }}@if(!empty($co->examination_reference)) ({{ $co->examination_reference }})@endif
                    </option>
                @endforeach
            </select>
        </form>
    @endif
</div>

@if(!empty($courseMetrics))
<section class="ex-panel ex-section-pad" style="margin-bottom:18px">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:12px">
        <div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <h2 style="margin:0;font-size:17px;font-weight:800;letter-spacing:-.02em">{{ $courseMetrics['course_code'] }} &mdash; {{ $courseMetrics['course_title'] ?: 'Assessment Metrics' }}</h2>
                @if($courseMetrics['is_active_session'])
                    <span class="ex-badge APPROVED" style="font-size:10px">&#9679; Active Session</span>
                @endif
            </div>
            <p style="margin:3px 0 0;font-size:12px;color:var(--ink-3)">
                @if(!empty($courseMetrics['examination_title']))
                    Examination: <strong style="color:var(--navy)">{{ $courseMetrics['examination_title'] }}@if(!empty($courseMetrics['examination_reference'])) ({{ $courseMetrics['examination_reference'] }})@endif</strong> &middot;
                @endif
                {{ $courseMetrics['dept_name'] ?? 'Department' }} &middot; {{ $courseMetrics['venue'] ?? 'TBA' }}
            </p>
        </div>
        <a href="{{ route('examiner.assessments.show', $courseMetrics['timetable_id']) }}" class="ex-action secondary" style="min-height:32px;padding:0 12px;font-size:12px">Open Roster &amp; Workspace &rarr;</a>
    </div>

    <div class="stat-row" style="margin-bottom:14px">
        <div class="stat-cell">
            <div class="stat-cell-label">Expected Candidates</div>
            <div class="stat-cell-value">{{ $courseMetrics['expected'] }}</div>
            <div class="stat-cell-sub">confirmed course roster</div>
        </div>
        <div class="stat-cell">
            <div class="stat-cell-label">Verified / Present</div>
            <div class="stat-cell-value" style="color:var(--navy)">{{ $courseMetrics['verified_present'] }}</div>
            @if($courseMetrics['expected'] > 0)
                <div class="stat-cell-sub">{{ $courseMetrics['checkin_rate'] ?? 0 }}% of expected</div>
                <div class="metrics-prog-wrap">
                    <div class="metrics-prog-fill" style="width:{{ min(100, $courseMetrics['checkin_rate'] ?? 0) }}%"></div>
                </div>
            @endif
        </div>
        <div class="stat-cell">
            <div class="stat-cell-label">Yet to Verify</div>
            <div class="stat-cell-value" style="color:var(--ink-3)">{{ $courseMetrics['yet_to_verify'] }}</div>
            <div class="stat-cell-sub">pending gate arrival</div>
        </div>
        <div class="stat-cell">
            <div class="stat-cell-label">Still Writing</div>
            <div class="stat-cell-value" style="color:var(--amber)">{{ $courseMetrics['checked_in'] }}</div>
        </div>
        <div class="stat-cell">
            <div class="stat-cell-label">Submitted</div>
            <div class="stat-cell-value" style="color:var(--emerald)">{{ $courseMetrics['submitted'] }}</div>
            <div class="stat-cell-sub">{{ $courseMetrics['submit_rate'] }}% submission rate</div>
        </div>
        <div class="stat-cell">
            <div class="stat-cell-label">Dup. / Rejected</div>
            <div class="stat-cell-value" style="color:{{ ($courseMetrics['duplicate_scans'] + $courseMetrics['rejected_scans']) > 0 ? 'var(--red)' : 'var(--ink-3)' }}">
                {{ $courseMetrics['duplicate_scans'] + $courseMetrics['rejected_scans'] }}
            </div>
            <div class="stat-cell-sub">{{ $courseMetrics['duplicate_scans'] }} dup &middot; {{ $courseMetrics['rejected_scans'] }} rej</div>
        </div>
    </div>

    @if(!empty($courseMetrics['hourly_buckets']))
        @php $maxBucket = max(1, max($courseMetrics['hourly_buckets'])); @endphp
        <div style="margin-bottom:14px">
            <div style="font-size:10px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-4)">Verification Activity Over Time ({{ $courseMetrics['course_code'] }})</div>
            <div class="exm-hour-bars">
                @foreach($courseMetrics['hourly_buckets'] as $hr => $cnt)
                    <div class="exm-hour-col" title="{{ $hr }}: {{ $cnt }} scan(s)">
                        <span style="font-size:10px;font-weight:700;color:var(--ink-2)">{{ $cnt }}</span>
                        <div class="exm-hour-bar" style="height:{{ max(4, round(($cnt / $maxBucket) * 34)) }}px"></div>
                        <span class="exm-hour-lbl">{{ $hr }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if(!empty($courseMetrics['recent_scans']))
    <div>
        <div style="font-size:10px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-4);margin-bottom:8px">Recent Check-ins ({{ $courseMetrics['course_code'] }})</div>
        @foreach($courseMetrics['recent_scans'] as $scan)
        @php
            $scanInitials = implode('', array_map(fn($p) => strtoupper(substr($p,0,1)), array_filter(explode(' ', $scan->full_name ?? ''))));
            $scanInitials = substr($scanInitials ?: 'ST', 0, 2);
        @endphp
        <div class="metrics-recent-item">
            <div class="metrics-recent-avatar">{{ $scanInitials }}</div>
            <div class="metrics-recent-info">
                <div class="metrics-recent-name">{{ $scan->full_name ?? 'Unknown' }}</div>
                <div class="metrics-recent-sub">Matric: {{ $scan->matric_no }} &middot; {{ ucfirst(str_replace('_', ' ', (string) $scan->status)) }} {{ $scan->checked_in_at ? \Carbon\Carbon::parse($scan->checked_in_at)->format('H:i') : '' }}</div>
            </div>
            <span class="ex-badge {{ $scan->status === 'submitted' ? 'APPROVED' : 'active' }}" style="font-size:10px">{{ ucfirst(str_replace('_', ' ', (string) $scan->status)) }}</span>
        </div>
        @endforeach
    </div>
    @endif
</section>
@endif

@if(!empty($examinationSummaries))
<section class="ex-panel ex-section-pad" style="margin-bottom:18px">
    <h2 style="margin:0 0 4px;font-size:17px;font-weight:800;letter-spacing:-.02em">Examination-Level Summary (Assigned Courses)</h2>
    <p style="margin:0 0 12px;font-size:12px;color:var(--ink-3)">Distinguishes unique matriculated students from total per-course registrations across an examination.</p>
    <div class="exm-exam-grid">
        @foreach($examinationSummaries as $exSum)
            <div class="exm-exam-card">
                <div style="display:flex;align-items:center;gap:7px;flex-wrap:wrap">
                    @if(!empty($exSum['reference_code']))
                        <span class="mono" style="font-size:10.5px;font-weight:800;color:var(--navy);background:rgba(51,71,95,.09);padding:2px 7px;border-radius:5px">{{ $exSum['reference_code'] }}</span>
                    @endif
                    <strong style="font-size:13.5px;color:var(--ink)">{{ $exSum['title'] }}</strong>
                </div>
                <div style="font-size:11.5px;color:var(--ink-3);margin-top:4px">
                    {{ $exSum['courses_count'] }} course{{ $exSum['courses_count'] === 1 ? '' : 's' }} ({{ implode(', ', $exSum['course_codes']) }})
                </div>
                <div style="display:flex;gap:14px;flex-wrap:wrap;margin-top:9px;font-size:12px">
                    <span><strong class="mono">{{ $exSum['unique_students'] }}</strong> unique students</span>
                    <span><strong class="mono">{{ $exSum['total_course_registrations'] }}</strong> course seats</span>
                    <span><strong class="mono" style="color:var(--emerald)">{{ $exSum['unique_present'] }}</strong> verified &middot; <strong class="mono">{{ $exSum['submitted_count'] }}</strong> submitted</span>
                </div>
            </div>
        @endforeach
    </div>
</section>
@endif

<div class="stat-row" style="margin-bottom:18px">
    <div class="stat-cell">
        <div class="stat-cell-label">Your Scans Today</div>
        <div class="stat-cell-value" data-metric="today">{{ $metrics['today'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Cumulative Scans</div>
        <div class="stat-cell-value" data-metric="total">{{ $metrics['total'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Approved</div>
        <div class="stat-cell-value" data-metric="approved" style="color:var(--emerald)">{{ $metrics['approved'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Rejected</div>
        <div class="stat-cell-value" data-metric="rejected" style="color:var(--red)">{{ $metrics['rejected'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Repeated</div>
        <div class="stat-cell-value" data-metric="duplicate" style="color:var(--amber)">{{ $metrics['duplicate'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Approval Rate</div>
        <div class="stat-cell-value" data-metric="approval_rate">{{ $metrics['approval_rate'] }}%</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Last Scan</div>
        <div class="stat-cell-value" style="font-size:15px;line-height:1.3">{{ $metrics['last_scan_time'] ? \Illuminate\Support\Carbon::parse($metrics['last_scan_time'])->format('H:i') : 'None' }}</div>
    </div>
</div>

<div style="display:grid;gap:18px">
    <section class="ex-panel ex-section-pad">
        <h2 style="margin:0 0 14px;font-size:17px;font-weight:800;letter-spacing:-.02em">Cumulative Outcome Breakdown</h2>
        @if(array_sum($chart['values']) > 0)
            <div style="width:min(300px,100%);margin:auto"><canvas id="scanDonut"></canvas></div>
        @else
            <div class="ex-empty"><strong>No scans recorded yet</strong>Start the scanner to verify students.</div>
        @endif
    </section>
    <section class="ex-panel ex-section-pad">
        <h2 style="margin:0 0 14px;font-size:17px;font-weight:800;letter-spacing:-.02em">System Context</h2>
        <div class="stat-row">
            <div class="stat-cell">
                <div class="stat-cell-label">Scans Today (system)</div>
                <div class="stat-cell-value">{{ $system['total_scans_today'] }}</div>
            </div>
            <div class="stat-cell">
                <div class="stat-cell-label">Session</div>
                <div class="stat-cell-value" style="font-size:18px;line-height:1.2">
                    {{ $system['active_session'] ? trim(($system['active_session']->semester ?? '') . ' ' . ($system['active_session']->academic_year ?? '')) : 'Not set' }}
                </div>
            </div>
            <div class="stat-cell">
                <div class="stat-cell-label">Exams Today</div>
                <div class="stat-cell-value">{{ $system['exams_today'] }}</div>
            </div>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    const chartValues = @json($chart['values']);
    if (chartValues.reduce((sum, value) => sum + Number(value), 0) > 0) {
        new Chart(document.getElementById('scanDonut'), {
            type: 'doughnut',
            data: {
                labels: @json($chart['labels']),
                datasets: [{ data: chartValues, backgroundColor: ['#557565', '#8a5b5b', '#a6763b'], borderWidth: 0 }]
            },
            options: { cutout: '68%', plugins: { legend: { position: 'bottom' } }, animation: { animateScale: true } }
        });
    }
</script>
@endpush
