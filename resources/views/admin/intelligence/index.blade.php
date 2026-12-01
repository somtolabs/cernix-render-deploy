@extends('layouts.admin-control')

@section('admin-title', 'Risk Intelligence')

@section('admin-content')
@php
    $summary         = $intelligence['summary'] ?? [];
    $overview        = $intelligence['risk_overview'] ?? [];
    $students        = collect($intelligence['high_risk_students'] ?? []);
    $examiners       = collect($intelligence['suspicious_examiners'] ?? []);
    $devices         = collect($intelligence['suspicious_devices'] ?? [])->merge($intelligence['suspicious_ips'] ?? [])->values();
    $observations    = collect($intelligence['key_observations'] ?? []);
    $recommendations = collect($intelligence['recommendations'] ?? []);
    $operational     = $intelligence['operational'] ?? [];
    $categories      = $intelligence['risk_categories'] ?? [];

    $dupCount        = (int) ($summary['duplicate_count'] ?? 0);
    $rejCount        = (int) ($summary['rejected_count'] ?? 0);
    $uniqueDupStud   = (int) ($overview['unique_duplicate_students'] ?? $summary['unique_duplicate_students'] ?? 0);
    $uniqueRejStud   = (int) ($overview['unique_rejected_students'] ?? $summary['unique_rejected_students'] ?? 0);

    $critStudents    = (int) ($overview['critical_risk_students_count'] ?? 0);
    $highStudents    = (int) ($overview['high_risk_students_count'] ?? 0);
    $medStudents     = (int) ($overview['medium_risk_students_count'] ?? 0);
    $totalRisk       = $critStudents + $highStudents + $medStudents;

    $allCategoryItems = collect($categories)->flatMap(fn ($c) => $c['items'] ?? []);
    $criticalCount    = $allCategoryItems->where('severity', 'critical')->count();
    $warningCount     = $allCategoryItems->where('severity', 'warning')->count();
    $infoCount        = $allCategoryItems->where('severity', 'info')->count();

    $overallStatus = $criticalCount > 0 || $critStudents > 0 ? 'critical'
                   : ($warningCount > 0 || $dupCount > 0 || $rejCount > 0 ? 'warn' : 'healthy');
    $statusLabel   = match($overallStatus) {
        'critical' => 'Critical Issues Requiring Review',
        'warn'     => 'Attention Recommended',
        default    => 'System Healthy',
    };
@endphp

<style>
    .ri-metrics {
        display:grid; grid-template-columns:repeat(6, minmax(0, 1fr));
        background:#fff; border:1px solid var(--line); border-radius:14px; overflow:hidden; margin-bottom:18px;
    }
    @media (max-width:1024px) { .ri-metrics { grid-template-columns:repeat(3, 1fr); } }
    @media (max-width:560px)  { .ri-metrics { grid-template-columns:repeat(2, 1fr); } }
    .ri-metric { padding:14px 16px; border-right:1px solid var(--line); border-bottom:1px solid var(--line); min-width:0; }
    .ri-metric-label { display:block; font-size:10px; font-weight:900; letter-spacing:.09em; text-transform:uppercase; color:var(--ink-4); }
    .ri-metric-val { display:block; margin-top:6px; font-family:'JetBrains Mono',monospace; font-size:21px; font-weight:900; line-height:1; color:var(--ink); }
    .ri-metric.ok .ri-metric-val { color:var(--emerald); }
    .ri-metric.warn .ri-metric-val { color:var(--amber); }
    .ri-metric.bad .ri-metric-val { color:var(--red); }
    .ri-metric-note { display:block; font-size:10.5px; color:var(--ink-3); margin-top:4px; }

    .ri-cat-card { background:#fff; border:1px solid var(--line); border-radius:14px; overflow:hidden; margin-bottom:16px; }
    .ri-cat-head { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; padding:13px 18px; border-bottom:1px solid var(--line); background:var(--bg); }
    .ri-cat-head h2 { margin:0; font-size:13.5px; font-weight:900; color:var(--ink); }
    .ri-cat-head p { margin:2px 0 0; font-size:11.5px; color:var(--ink-3); }

    .ri-event-row {
        display:grid; grid-template-columns:auto minmax(0,1fr) auto; gap:14px; align-items:start;
        padding:14px 18px; border-bottom:1px solid var(--line);
    }
    .ri-event-row:last-child { border-bottom:0; }
    @media (max-width:680px) {
        .ri-event-row { grid-template-columns:1fr; gap:10px; padding:12px 14px; }
    }
    .ri-sev { display:inline-flex; align-items:center; gap:5px; padding:3px 9px; border-radius:999px; font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.06em; white-space:nowrap; }
    .ri-sev.critical { background:rgba(138,91,91,.12); color:var(--red); }
    .ri-sev.warning  { background:rgba(138,117,85,.12); color:var(--amber); }
    .ri-sev.info     { background:rgba(51,71,95,.09); color:var(--navy); }
    .ri-event-title { font-size:13.5px; font-weight:800; color:var(--ink); line-height:1.35; }
    .ri-event-why { font-size:12px; color:var(--ink-2); margin-top:3px; line-height:1.45; }
    .ri-event-meta { display:flex; flex-wrap:wrap; gap:6px 14px; margin-top:6px; font-size:11px; color:var(--ink-3); }
    .ri-event-actions { display:flex; gap:6px; flex-wrap:wrap; align-items:center; }

    .risk-level { display:inline-flex; width:fit-content; padding:4px 8px; border-radius:999px; font-size:10px; font-weight:900; letter-spacing:.08em; text-transform:uppercase; background:rgba(15,32,80,.08); color:var(--navy); }
    .risk-level.critical { background:rgba(127,29,29,.14); color:#7f1d1d; }
    .risk-level.high { background:rgba(220,38,38,.12); color:var(--red); }
    .risk-level.medium { background:rgba(180,83,9,.12); color:var(--amber); }
    .risk-level.low { background:rgba(5,150,105,.12); color:var(--emerald); }

    .mi-review-cards { display:grid; gap:10px; }
    .mi-review-card { border:1px solid var(--line); border-left:3px solid rgba(51,71,95,.35); background:#fff; border-radius:10px; padding:13px 15px; display:grid; gap:8px; }
    .mi-review-top { display:flex; justify-content:space-between; gap:10px; align-items:flex-start; flex-wrap:wrap; }
    .mi-review-name { display:block; color:var(--ink); font-weight:900; line-height:1.2; }
    .mi-review-meta { display:block; margin-top:3px; color:var(--ink-3); font-size:12px; }
    .mi-review-stats { display:flex; flex-wrap:wrap; gap:6px 14px; font-size:12px; color:var(--ink-3); }
    .mi-more { border:1px solid var(--line); border-radius:12px; background:#fff; margin-bottom:20px; overflow:hidden; }
    .mi-more summary { cursor:pointer; padding:12px 16px; font-weight:800; display:flex; justify-content:space-between; gap:10px; font-size:13px; background:var(--bg); }
    .mi-more-body { padding:14px 16px; color:var(--ink-2); line-height:1.55; }
    .mi-list { margin:0; padding-left:18px; color:var(--ink-2); line-height:1.65; }
</style>

<div class="admin-page-head">
    <div>
        <div class="cx-eyebrow">{{ $brandingSystemName ?? 'SAVES' }} Monitoring Center</div>
        <h1>Risk Intelligence</h1>
        <p>Categorised anomaly triage, candidate verification risks, attendance inconsistencies, and direct record investigation.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <span class="admin-status {{ $overallStatus === 'critical' ? 'red' : ($overallStatus === 'warn' ? 'amber' : 'green') }}">{{ $statusLabel }}</span>
        <a class="admin-action ghost" href="{{ route('admin.intelligence') }}">Refresh</a>
        <a class="admin-action ghost" href="{{ route('admin.dashboard') }}">Dashboard</a>
    </div>
</div>

@if($intelligence['generated_at'] ?? null)
    <div style="margin:-8px 0 14px;font-size:11px;color:var(--ink-4);font-family:'JetBrains Mono',monospace">
        Updated {{ \Carbon\Carbon::parse($intelligence['generated_at'])->diffForHumans() }}
        &middot; Source: {{ $intelligence['source_label'] ?? 'Live System Summary' }}
        &middot; {{ $criticalCount }} critical &middot; {{ $warningCount }} warning &middot; {{ $infoCount }} informational
    </div>
@endif

@if($intelligence['notice'] ?? null)
    <div style="border-left:3px solid var(--amber);background:rgba(138,117,85,.07);padding:11px 14px;margin-bottom:16px;color:var(--ink-2);font-size:13px;line-height:1.5">
        {{ $intelligence['notice'] }}
        @if($intelligence['error'] ?? null)
            <br><strong>{{ $intelligence['error'] }}</strong>
        @endif
    </div>
@endif

{{-- ── Separated Event Counts vs Unique Affected Students ── --}}
<div class="ri-metrics">
    <div class="ri-metric">
        <span class="ri-metric-label">Total Scans</span>
        <span class="ri-metric-val">{{ number_format($summary['total_scans'] ?? 0) }}</span>
        <span class="ri-metric-note">Logged verification events</span>
    </div>
    <div class="ri-metric ok">
        <span class="ri-metric-label">Approved</span>
        <span class="ri-metric-val">{{ number_format($summary['approved_count'] ?? 0) }}</span>
        <span class="ri-metric-note">{{ $summary['approval_rate'] ?? 0 }}% approval rate</span>
    </div>
    <div class="ri-metric {{ $dupCount > 0 ? 'warn' : '' }}">
        <span class="ri-metric-label">Repeated</span>
        <span class="ri-metric-val">{{ number_format($dupCount) }}</span>
        <span class="ri-metric-note">{{ number_format($uniqueDupStud) }} unique student{{ $uniqueDupStud === 1 ? '' : 's' }}</span>
    </div>
    <div class="ri-metric {{ $rejCount > 0 ? 'bad' : '' }}">
        <span class="ri-metric-label">Rejected</span>
        <span class="ri-metric-val">{{ number_format($rejCount) }}</span>
        <span class="ri-metric-note">{{ number_format($uniqueRejStud) }} unique student{{ $uniqueRejStud === 1 ? '' : 's' }}</span>
    </div>
    <div class="ri-metric {{ $totalRisk > 0 ? 'warn' : '' }}">
        <span class="ri-metric-label">Students at Risk</span>
        <span class="ri-metric-val">{{ number_format($totalRisk) }}</span>
        <span class="ri-metric-note">Distinct candidates flagged</span>
    </div>
    <div class="ri-metric">
        <span class="ri-metric-label">QR Passes Issued</span>
        <span class="ri-metric-val">{{ number_format($summary['qr_issued'] ?? $summary['active_tokens'] ?? 0) }}</span>
        <span class="ri-metric-note">Course-bound passes</span>
    </div>
</div>

{{-- ── Structured Investigative Categories ── --}}
@foreach($categories as $catKey => $cat)
    @php $catItems = collect($cat['items'] ?? []); @endphp
    @if($catItems->isNotEmpty())
        <section class="ri-cat-card" aria-label="{{ $cat['title'] }}">
            <div class="ri-cat-head">
                <div>
                    <h2>{{ $cat['title'] }}</h2>
                    <p>{{ $cat['subtitle'] }}</p>
                </div>
                <span class="admin-status neutral" style="font-size:10.5px">{{ $catItems->count() }} item{{ $catItems->count() === 1 ? '' : 's' }}</span>
            </div>
            @foreach($catItems as $item)
                <div class="ri-event-row">
                    <div>
                        <span class="ri-sev {{ $item['severity'] ?? 'info' }}">
                            {{ ($item['severity'] ?? 'info') === 'critical' ? 'Critical' : (($item['severity'] ?? '') === 'warning' ? 'Warning' : 'Info') }}
                        </span>
                    </div>
                    <div style="min-width:0">
                        <div class="ri-event-title">{{ $item['what'] }}</div>
                        <div class="ri-event-why">{{ $item['why'] }}</div>
                        <div class="ri-event-meta">
                            <span>Context: <strong>{{ $item['context'] }}</strong></span>
                            <span>When: {{ $item['when'] }}</span>
                            <span>Status: <strong>{{ $item['status'] }}</strong></span>
                            @if(!empty($item['attention']))
                                <span style="color:var(--red);font-weight:700">Attention required</span>
                            @endif
                        </div>
                    </div>
                    <div class="ri-event-actions">
                        @foreach(($item['links'] ?? []) as $lnk)
                            <a class="admin-action ghost" href="{{ $lnk['url'] }}" style="font-size:11.5px;min-height:30px;padding:0 10px">{{ $lnk['label'] }}</a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>
    @endif
@endforeach

{{-- ── Rejection Breakdown ── --}}
@if($rejCount > 0)
    @php $rejBreakdown = collect($operational['rejection_breakdown'] ?? []); @endphp
    <section class="admin-section" style="margin-bottom:18px;border-left:3px solid var(--red)">
        <div class="admin-section-head">
            <div>
                <h2 style="color:var(--red)">Rejection Breakdown</h2>
                <span style="font-size:12px;color:var(--ink-3);font-weight:400">{{ number_format($rejCount) }} rejected scan{{ $rejCount === 1 ? '' : 's' }} across verification attempts</span>
            </div>
            <a class="admin-action ghost" href="{{ route('admin.scan-logs', ['decision' => 'REJECTED']) }}" style="font-size:11px;min-height:28px;padding:0 9px">Inspect Rejections</a>
        </div>
        <div class="admin-section-body">
            @if($rejBreakdown->isNotEmpty())
                @foreach($rejBreakdown as $rb)
                    @php
                        $reasonLabel = match($rb['reason'] ?? '') {
                            'invalid_format'        => 'Invalid QR format',
                            'token_not_found'       => 'Pass not found in system',
                            'token_record_mismatch' => 'Tampered or mismatched QR pass',
                            'tampered_token'        => 'Authentication signature failure',
                            'invalid_session'       => 'Wrong academic session',
                            'identity_mismatch'     => 'Identity mismatch',
                            'course_mismatch', 'wrong_session' => 'Wrong course or hall session',
                            'payment_not_verified'  => 'Payment clearance missing',
                            'course_not_assigned'   => 'Candidate not assigned to course',
                            'older_qr_format'       => 'Outdated QR format',
                            'token_revoked'         => 'Pass revoked',
                            'outside_time_window'   => 'Scanned outside scheduled assessment window',
                            'late_entry_not_permitted' => 'Late entry rejected during departure grace',
                            default                 => ucwords(str_replace('_', ' ', (string) ($rb['reason'] ?? 'Rejected'))),
                        };
                    @endphp
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:9px 0;border-bottom:1px solid var(--line)">
                        <span style="font-size:13px;color:var(--ink-2)">{{ $reasonLabel }}</span>
                        <span class="mono" style="font-size:14px;font-weight:900;color:var(--red)">{{ number_format($rb['count']) }}</span>
                    </div>
                @endforeach
            @endif
        </div>
    </section>
@endif

{{-- ── Student Risk Review ── --}}
<section class="admin-section">
    <div class="admin-section-head">
        <h2>Student Risk Review</h2>
        <span>{{ $students->count() }} unique candidate{{ $students->count() === 1 ? '' : 's' }} flagged</span>
    </div>
    <div class="admin-section-body">
        @if($students->isEmpty())
            <div class="admin-empty">No repeated or high-risk student activity detected.</div>
        @else
            <div class="mi-review-cards">
                @foreach($students as $s)
                    <article class="mi-review-card">
                        <div class="mi-review-top">
                            <div>
                                <span class="mi-review-name">{{ $s['student_name'] ?? '-' }}</span>
                                <span class="mi-review-meta">
                                    <span class="mono">{{ $s['matric_no'] ?? '-' }}</span>
                                    &middot; {{ $s['department'] ?? '-' }} &middot; {{ $s['level'] ?? '-' }}
                                    @if(!empty($s['course_code'])) &middot; Course: <strong>{{ $s['course_code'] }}</strong>@endif
                                </span>
                            </div>
                            <span class="risk-level {{ strtolower((string)($s['risk_level'] ?? 'low')) }}">{{ $s['risk_level'] ?? 'low' }}</span>
                        </div>
                        <div class="mi-review-stats">
                            <span>{{ $s['duplicate_count'] ?? 0 }} repeated</span>
                            <span>{{ $s['rejected_count'] ?? 0 }} rejected</span>
                            <span>{{ $s['total_scans'] ?? 0 }} total scans</span>
                            @if($s['last_activity'] ?? null)<span>Last: {{ \Carbon\Carbon::parse($s['last_activity'])->format('d M, H:i') }}</span>@endif
                        </div>
                        <p style="margin:0;font-size:13px;color:var(--ink-2)">
                            {{ collect($s['reasons'] ?? [])->first() ?: 'Needs review.' }}
                            @if(count((array)($s['reasons'] ?? [])) > 1)
                                <details style="margin-top:4px"><summary style="cursor:pointer;color:var(--navy);font-size:12px;font-weight:900">Additional findings</summary>{{ implode('; ', array_slice((array)($s['reasons'] ?? []), 1)) }}</details>
                            @endif
                        </p>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            @if(!empty($s['matric_no']) && $s['matric_no'] !== '-')
                                <a class="admin-action ghost" href="{{ route('admin.students.show', $s['matric_no']) }}" style="font-size:12px;min-height:32px;padding:0 11px">View Student</a>
                            @endif
                            @if(!empty($s['latest_log_id']))
                                <a class="admin-action ghost" href="{{ route('admin.scan-logs.show', $s['latest_log_id']) }}" style="font-size:12px;min-height:32px;padding:0 11px">Inspect Scan Log</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            <div style="padding:12px 0 0;margin-top:8px;border-top:1px solid var(--line)">
                <a href="{{ route('admin.students') }}" style="font-size:12px;color:var(--navy);font-weight:700">View more in student list</a>
            </div>
        @endif
    </div>
</section>

{{-- ── Examiner Watch List ── --}}
<section class="admin-section">
    <div class="admin-section-head">
        <h2>Examiner Watch List</h2>
        <span>{{ $examiners->count() }} flagged</span>
    </div>
    <div class="admin-section-body">
        @if($examiners->isEmpty())
            <div class="admin-empty">No anomalous examiner scanning activity detected.</div>
        @else
            <div class="mi-review-cards">
                @foreach($examiners as $ex)
                    <article class="mi-review-card">
                        <div class="mi-review-top">
                            <div>
                                <span class="mi-review-name">{{ $ex['examiner_name'] ?? ('Examiner #' . ($ex['examiner_id'] ?? '-')) }}</span>
                                <span class="mi-review-meta">Invigilator scanner account</span>
                            </div>
                            <span class="risk-level {{ strtolower((string)($ex['risk_level'] ?? 'medium')) }}">{{ $ex['risk_level'] ?? 'review' }}</span>
                        </div>
                        <div class="mi-review-stats">
                            <span>{{ $ex['total_scans'] ?? 0 }} total scans</span>
                            <span>{{ $ex['duplicate_count'] ?? 0 }} repeated</span>
                            <span>{{ $ex['rejected_count'] ?? 0 }} rejected</span>
                            <span>{{ $ex['suspicious_students_count'] ?? 0 }} unique students affected</span>
                            @if($ex['last_activity'] ?? null)<span>Last: {{ \Carbon\Carbon::parse($ex['last_activity'])->format('d M, H:i') }}</span>@endif
                        </div>
                        <p style="margin:0;font-size:13px;color:var(--ink-2)">{{ collect($ex['reasons'] ?? [])->first() ?: 'Needs review.' }}</p>
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            @if(!empty($ex['examiner_id']) && $ex['examiner_id'] !== '-')
                                <a class="admin-action ghost" href="{{ route('admin.examiners.show', $ex['examiner_id']) }}" style="font-size:12px;min-height:32px;padding:0 11px">Inspect Examiner</a>
                            @endif
                            <a class="admin-action ghost" href="{{ route('admin.examiners') }}" style="font-size:12px;min-height:32px;padding:0 11px">All Examiners</a>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>

@if($observations->isNotEmpty() || $recommendations->isNotEmpty())
<details class="mi-more">
    <summary>Observations &amp; Recommended Actions <span style="color:var(--ink-4);font-size:11px">{{ $observations->count() + $recommendations->count() }} items</span></summary>
    <div class="mi-more-body">
        @if($observations->isNotEmpty())
            <p style="margin:0 0 8px;font-size:12px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-4)">Observations</p>
            <ul class="mi-list">
                @foreach($observations->take(8) as $obs)
                    <li>{{ $obs }}</li>
                @endforeach
            </ul>
        @endif
        @if($recommendations->isNotEmpty())
            <p style="margin:14px 0 8px;font-size:12px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-4)">Recommended Actions</p>
            <ul class="mi-list">
                @foreach($recommendations->take(8) as $rec)
                    <li>{{ $rec }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</details>
@endif
@endsection
