@extends('layouts.examiner-portal', ['title' => 'Metrics & Progress'])

@section('examiner-content')
<style>
    .mt-panel { background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden; margin-bottom:18px; }
    .mt-panel-head {
        display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;
        padding:15px 18px; background:var(--bg); border-bottom:1px solid var(--line);
    }
    .mt-panel-head h2 { margin:0; font-size:15.5px; font-weight:800; color:var(--ink); letter-spacing:-.015em; }
    .mt-panel-head p { margin:3px 0 0; font-size:12px; color:var(--ink-3); }
    .mt-panel-body { padding:16px 18px; }

    .mt-select-bar { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
    .mt-select {
        min-height:38px; padding:6px 12px; border:1px solid var(--line-2); border-radius:8px;
        background:#fff; color:var(--ink); font-size:12.5px; font-weight:700; max-width:100%;
    }

    .mt-prog-wrap { margin-top:7px; height:5px; background:var(--line); border-radius:999px; overflow:hidden; }
    .mt-prog-fill { height:100%; border-radius:999px; background:var(--emerald); }

    .mt-hour-bars { display:flex; align-items:flex-end; gap:10px; height:70px; margin-top:10px; padding-top:8px; border-top:1px solid var(--line); overflow-x:auto; }
    .mt-hour-col { display:flex; flex-direction:column; align-items:center; gap:4px; min-width:36px; }
    .mt-hour-bar { width:20px; border-radius:4px 4px 0 0; background:var(--navy); min-height:4px; }
    .mt-hour-lbl { font-size:10px; font-family:'JetBrains Mono',monospace; color:var(--ink-4); }

    .mt-recent-item { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px 0; border-bottom:1px solid var(--line); flex-wrap:wrap; }
    .mt-recent-item:last-child { border-bottom:0; }

    .mt-exam-table-wrap { overflow-x:auto; }
    .mt-exam-table { width:100%; border-collapse:collapse; min-width:620px; }
    .mt-exam-table th { padding:10px 16px; text-align:left; font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.08em; color:var(--ink-4); background:var(--bg); border-bottom:1px solid var(--line); }
    .mt-exam-table td { padding:12px 16px; border-bottom:1px solid var(--line); font-size:12.5px; color:var(--ink); vertical-align:middle; }
    .mt-exam-table tr:last-child td { border-bottom:0; }

    .mt-two-col { display:grid; grid-template-columns:1fr; gap:18px; }
    @media (min-width:860px) { .mt-two-col { grid-template-columns:minmax(0, 1fr) minmax(0, 1fr); } }
    @media (max-width:600px) { .mt-panel-body { padding:14px; } }
</style>

<div class="ex-page-head" style="align-items:flex-end;gap:12px;flex-wrap:wrap">
    <div>
        <div class="cx-eyebrow">Invigilation Performance</div>
        <h1 class="ex-title">Metrics &amp; Attendance Progress</h1>
        <p class="ex-subtitle">Distinguished course paper telemetry, examination-level unique candidate roll-ups, and verification cadence.</p>
    </div>
    @if(($courseOptions ?? collect())->isNotEmpty())
        <form method="GET" action="{{ route('examiner.metrics') }}" class="mt-select-bar">
            <label for="metricCourseSelect" style="font-size:10.5px;font-weight:800;color:var(--ink-3);text-transform:uppercase;letter-spacing:.07em">Course Paper</label>
            <select id="metricCourseSelect" name="timetable_id" class="mt-select" onchange="this.form.submit()">
                @php
                    $optGroups = ($courseOptions ?? collect())->groupBy(fn ($c) => !empty($c->examination_id) ? (($c->examination_reference ? $c->examination_reference . ' · ' : '') . $c->examination_title) : 'Standalone Assessments');
                @endphp
                @foreach($optGroups as $grpLbl => $grpCourses)
                    <optgroup label="{{ $grpLbl }}">
                        @foreach($grpCourses as $co)
                            <option value="{{ $co->id }}" @selected((int)$selectedCourseId === (int)$co->id)>
                                {{ $co->course_code }} &mdash; {{ \Illuminate\Support\Str::limit($co->course_title ?: 'Course', 28) }}
                            </option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </form>
    @endif
</div>

@if(!empty($courseMetrics))
<section class="mt-panel" aria-label="Selected course progress">
    <div class="mt-panel-head">
        <div>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <h2 class="mono" style="color:var(--navy)">{{ $courseMetrics['course_code'] }} &mdash; {{ $courseMetrics['course_title'] ?: 'Assessment Metrics' }}</h2>
                @if($courseMetrics['is_active_session'])
                    <span class="ex-badge APPROVED" style="font-size:10px">&#9679; Active Session</span>
                @endif
            </div>
            <p>
                @if(!empty($courseMetrics['examination_title']))
                    Examination: <strong style="color:var(--navy)">{{ $courseMetrics['examination_title'] }}@if(!empty($courseMetrics['examination_reference'])) ({{ $courseMetrics['examination_reference'] }})@endif</strong> &middot;
                @endif
                {{ $courseMetrics['dept_name'] ?? 'Department' }} &middot; {{ $courseMetrics['venue'] ?? 'TBA' }}
                @if(!empty($courseMetrics['exam_date'])) &middot; {{ \Carbon\Carbon::parse($courseMetrics['exam_date'])->format('D, d M Y') }}@endif
            </p>
        </div>
        <a href="{{ route('examiner.assessments.show', $courseMetrics['timetable_id']) }}" class="ex-action secondary" style="min-height:34px;padding:0 12px;font-size:12px">Open Course Workspace &rarr;</a>
    </div>

    <div class="stat-row" style="border:0;border-bottom:1px solid var(--line);border-radius:0">
        <div class="stat-cell">
            <div class="stat-cell-label">Expected Candidates</div>
            <div class="stat-cell-value">{{ $courseMetrics['expected'] }}</div>
            <div class="stat-cell-sub">confirmed candidates</div>
        </div>
        <div class="stat-cell">
            <div class="stat-cell-label">Verified / Present</div>
            <div class="stat-cell-value" style="color:var(--navy)">{{ $courseMetrics['verified_present'] }}</div>
            @if($courseMetrics['expected'] > 0)
                <div class="stat-cell-sub">{{ $courseMetrics['checkin_rate'] ?? 0 }}% verified</div>
                <div class="mt-prog-wrap"><div class="mt-prog-fill" style="width:{{ min(100, $courseMetrics['checkin_rate'] ?? 0) }}%"></div></div>
            @endif
        </div>
        <div class="stat-cell">
            <div class="stat-cell-label">Yet to Verify</div>
            <div class="stat-cell-value" style="color:var(--ink-3)">{{ $courseMetrics['yet_to_verify'] }}</div>
            <div class="stat-cell-sub">awaiting gate entry</div>
        </div>
        <div class="stat-cell">
            <div class="stat-cell-label">Still Writing</div>
            <div class="stat-cell-value" style="color:var(--amber)">{{ $courseMetrics['checked_in'] }}</div>
            <div class="stat-cell-sub">inside venue</div>
        </div>
        <div class="stat-cell">
            <div class="stat-cell-label">Submitted</div>
            <div class="stat-cell-value" style="color:var(--emerald)">{{ $courseMetrics['submitted'] }}</div>
            <div class="stat-cell-sub">{{ $courseMetrics['submit_rate'] }}% submission rate</div>
        </div>
        <div class="stat-cell">
            <div class="stat-cell-label">Exceptions</div>
            <div class="stat-cell-value" style="color:{{ ($courseMetrics['duplicate_scans'] + $courseMetrics['rejected_scans']) > 0 ? 'var(--red)' : 'var(--ink-3)' }}">
                {{ $courseMetrics['duplicate_scans'] + $courseMetrics['rejected_scans'] }}
            </div>
            <div class="stat-cell-sub">{{ $courseMetrics['duplicate_scans'] }} dup &middot; {{ $courseMetrics['rejected_scans'] }} rej</div>
        </div>
    </div>

    <div class="mt-panel-body">
        @if(!empty($courseMetrics['hourly_buckets']))
            @php $maxBucket = max(1, max($courseMetrics['hourly_buckets'])); @endphp
            <div style="margin-bottom:{{ !empty($courseMetrics['recent_scans']) ? '18px' : '0' }}">
                <div style="font-size:10px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-4)">Hourly Scan Cadence ({{ $courseMetrics['course_code'] }})</div>
                <div class="mt-hour-bars">
                    @foreach($courseMetrics['hourly_buckets'] as $hr => $cnt)
                        <div class="mt-hour-col" title="{{ $hr }}: {{ $cnt }} scan(s)">
                            <span style="font-size:10px;font-weight:800;color:var(--ink-2)">{{ $cnt }}</span>
                            <div class="mt-hour-bar" style="height:{{ max(4, round(($cnt / $maxBucket) * 38)) }}px"></div>
                            <span class="mt-hour-lbl">{{ $hr }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if(!empty($courseMetrics['recent_scans']))
            <div>
                <div style="font-size:10px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-4);margin-bottom:8px">Recent Arrivals ({{ $courseMetrics['course_code'] }})</div>
                @foreach($courseMetrics['recent_scans'] as $scan)
                    @php
                        $scanInitials = implode('', array_map(fn($p) => strtoupper(substr($p,0,1)), array_filter(explode(' ', $scan->full_name ?? ''))));
                        $scanInitials = substr($scanInitials ?: 'ST', 0, 2);
                    @endphp
                    <div class="mt-recent-item">
                        <div style="display:flex;align-items:center;gap:10px;min-width:0">
                            <div style="width:32px;height:32px;border-radius:8px;background:var(--navy);color:#fff;font-size:11px;font-weight:900;display:grid;place-items:center;flex-shrink:0">{{ $scanInitials }}</div>
                            <div style="min-width:0">
                                <div style="font-size:12.5px;font-weight:800;color:var(--ink)">{{ $scan->full_name ?? 'Unknown' }}</div>
                                <div class="mono" style="font-size:11px;color:var(--ink-3)">{{ $scan->matric_no }} &middot; {{ $scan->checked_in_at ? \Carbon\Carbon::parse($scan->checked_in_at)->format('H:i') : '—' }}</div>
                            </div>
                        </div>
                        <span class="ex-badge {{ $scan->status === 'submitted' ? 'APPROVED' : 'active' }}" style="font-size:10px">{{ ucfirst(str_replace('_', ' ', (string) $scan->status)) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>
@endif

@if(!empty($examinationSummaries))
<section class="mt-panel" aria-label="Examination-level summaries">
    <div class="mt-panel-head">
        <div>
            <h2>Examination-Level Progress (Authorised Courses)</h2>
            <p>Separates distinct matriculated candidates from cumulative course seat registrations across each overall examination.</p>
        </div>
    </div>
    <div class="mt-exam-table-wrap">
        <table class="mt-exam-table">
            <thead>
                <tr>
                    <th>Examination</th>
                    <th>Authorised Papers</th>
                    <th>Unique Students</th>
                    <th>Course Seats</th>
                    <th>Verified Candidates</th>
                    <th>Submitted Scripts</th>
                </tr>
            </thead>
            <tbody>
                @foreach($examinationSummaries as $exSum)
                    @php $uPct = $exSum['unique_students'] > 0 ? min(100, round(($exSum['unique_present'] / $exSum['unique_students']) * 100)) : 0; @endphp
                    <tr>
                        <td>
                            @if(!empty($exSum['reference_code']))
                                <span class="mono" style="font-size:11px;font-weight:800;color:var(--navy);background:rgba(51,71,95,.09);padding:2px 7px;border-radius:5px;margin-right:6px">{{ $exSum['reference_code'] }}</span>
                            @endif
                            <strong style="color:var(--ink)">{{ $exSum['title'] }}</strong>
                        </td>
                        <td>
                            <span class="mono" style="font-weight:700">{{ $exSum['courses_count'] }}</span>
                            <div style="font-size:11px;color:var(--ink-3)">{{ implode(', ', $exSum['course_codes']) }}</div>
                        </td>
                        <td class="mono" style="font-weight:800">{{ $exSum['unique_students'] }}</td>
                        <td class="mono" style="color:var(--ink-3)">{{ $exSum['total_course_registrations'] }}</td>
                        <td>
                            <span class="mono" style="font-weight:800;color:var(--emerald)">{{ $exSum['unique_present'] }}</span>
                            <span style="font-size:11px;color:var(--ink-3)">({{ $uPct }}%)</span>
                            <div class="mt-prog-wrap" style="max-width:120px"><div class="mt-prog-fill" style="width:{{ $uPct }}%"></div></div>
                        </td>
                        <td class="mono" style="font-weight:700">{{ $exSum['submitted_count'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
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

<div class="mt-two-col">
    <section class="mt-panel" style="margin-bottom:0">
        <div class="mt-panel-head">
            <h2>Cumulative Outcome Distribution</h2>
        </div>
        <div class="mt-panel-body">
            @if(array_sum($chart['values']) > 0)
                <div style="width:min(260px,100%);margin:auto"><canvas id="scanDonut"></canvas></div>
            @else
                <div class="ex-empty"><strong>No scans recorded yet</strong>Start a session scanner to verify candidates.</div>
            @endif
        </div>
    </section>

    <section class="mt-panel" style="margin-bottom:0">
        <div class="mt-panel-head">
            <h2>Institutional Session Context</h2>
        </div>
        <div class="stat-row" style="border:0;border-radius:0;grid-template-columns:1fr">
            <div class="stat-cell" style="border-right:0;border-bottom:1px solid var(--line)">
                <div class="stat-cell-label">Active Academic Session</div>
                <div class="stat-cell-value" style="font-size:18px;line-height:1.25">
                    {{ $system['active_session'] ? trim(($system['active_session']->semester ?? '') . ' ' . ($system['active_session']->academic_year ?? '')) : 'Not set' }}
                </div>
            </div>
            <div class="stat-cell" style="border-right:0;border-bottom:1px solid var(--line)">
                <div class="stat-cell-label">System Scans Today</div>
                <div class="stat-cell-value">{{ $system['total_scans_today'] }}</div>
            </div>
            <div class="stat-cell" style="border-right:0">
                <div class="stat-cell-label">Assessments Scheduled Today</div>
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
