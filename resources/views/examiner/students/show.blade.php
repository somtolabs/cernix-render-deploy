@extends('layouts.examiner-portal', ['title' => 'Candidate Profile · ' . $student->matric_no])

@section('examiner-content')
<style>
    .cp-crumb { display:flex; align-items:center; gap:6px; font-size:11px; font-weight:800; color:var(--ink-4); text-transform:uppercase; letter-spacing:.08em; margin-bottom:10px; flex-wrap:wrap; }
    .cp-crumb a { color:var(--navy); text-decoration:none; }
    .cp-crumb a:hover { text-decoration:underline; }

    .cp-dossier { background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden; margin-bottom:18px; }
    .cp-head {
        display:flex; justify-content:space-between; align-items:center; gap:16px; flex-wrap:wrap;
        padding:20px 22px; border-bottom:1px solid var(--line);
    }
    .cp-ident { display:flex; align-items:center; gap:16px; min-width:0; }
    .cp-photo {
        position:relative; width:64px; height:64px; border-radius:12px; background:var(--navy); color:#fff;
        border:1px solid var(--line); overflow:hidden; display:grid; place-items:center; font-size:18px; font-weight:900; flex-shrink:0;
    }
    .cp-photo img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .cp-name { font-size:22px; font-weight:900; color:var(--ink); letter-spacing:-.02em; line-height:1.15; margin:0; }
    .cp-matric { font-family:'JetBrains Mono',monospace; font-size:13.5px; font-weight:700; color:var(--navy); margin-top:4px; }
    .cp-meta-grid { display:grid; grid-template-columns:repeat(4, minmax(0, 1fr)); background:var(--bg); }
    .cp-meta-cell { padding:12px 18px; border-right:1px solid var(--line); min-width:0; }
    .cp-meta-cell:last-child { border-right:0; }
    .cp-meta-cell span { display:block; font-size:9.5px; font-weight:800; text-transform:uppercase; letter-spacing:.09em; color:var(--ink-4); }
    .cp-meta-cell strong { display:block; margin-top:4px; font-size:13px; color:var(--ink); overflow-wrap:anywhere; }

    .cp-exam-heading {
        display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;
        margin:22px 0 10px; padding-bottom:6px; border-bottom:1px solid var(--line-2);
    }
    .cp-exam-heading h2 { margin:0; font-size:13px; font-weight:800; text-transform:uppercase; letter-spacing:.06em; color:var(--navy); }

    .cp-course-card { background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden; margin-bottom:14px; }
    .cp-course-card.is-focused { border-color:var(--navy); box-shadow:0 0 0 1px rgba(51,71,95,.18); }
    .cp-course-head {
        display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;
        padding:14px 18px; background:var(--bg); border-bottom:1px solid var(--line);
    }
    .cp-course-body { padding:16px 18px; display:grid; gap:14px; }
    .cp-telemetry {
        display:grid; grid-template-columns:repeat(4, minmax(0, 1fr));
        border:1px solid var(--line); border-radius:9px; background:#fff; overflow:hidden;
    }
    .cp-tel-cell { padding:10px 13px; border-right:1px solid var(--line); min-width:0; }
    .cp-tel-cell:last-child { border-right:0; }
    .cp-tel-cell span { display:block; font-size:9.5px; font-weight:800; text-transform:uppercase; letter-spacing:.07em; color:var(--ink-4); }
    .cp-tel-cell strong { display:block; margin-top:3px; font-size:12.5px; color:var(--ink); overflow-wrap:anywhere; }

    .cp-scan-table { width:100%; border-collapse:collapse; font-size:12px; min-width:540px; }
    .cp-scan-table th { background:var(--bg); padding:8px 12px; text-align:left; font-size:10px; font-weight:800; text-transform:uppercase; letter-spacing:.07em; color:var(--ink-4); border-bottom:1px solid var(--line); }
    .cp-scan-table td { padding:9px 12px; border-bottom:1px solid var(--line); color:var(--ink); vertical-align:middle; }
    .cp-scan-table tr:last-child td { border-bottom:0; }

    @media (max-width: 720px) {
        .cp-meta-grid, .cp-telemetry { grid-template-columns:repeat(2, minmax(0, 1fr)); }
        .cp-meta-cell:nth-child(2n), .cp-tel-cell:nth-child(2n) { border-right:0; }
        .cp-meta-cell:nth-child(-n+2), .cp-tel-cell:nth-child(-n+2) { border-bottom:1px solid var(--line); }
    }
    @media (max-width: 440px) {
        .cp-meta-grid, .cp-telemetry { grid-template-columns:1fr; }
        .cp-meta-cell, .cp-tel-cell { border-right:0; border-bottom:1px solid var(--line); }
        .cp-meta-cell:last-child, .cp-tel-cell:last-child { border-bottom:0; }
        .cp-head { padding:16px; }
        .cp-name { font-size:19px; }
    }
</style>

@php
    $photoPath = $student->profile_photo_path ?? null;
    $photoUrl = $photoPath ? '/photo-thumb/' . ltrim($photoPath, '/') : null;
    $initials = strtoupper(substr($student->full_name ?? 'ST', 0, 2));
    $pStatus = $student->photo_status ?? 'pending';
    $pBadgeCls = $pStatus === 'approved' ? 'APPROVED' : ($pStatus === 'rejected' ? 'REJECTED' : 'DUPLICATE');
    $dispLevel = $student->resolved_level ?? $student->level ?? null;
    $dispSession = trim(($student->semester ?? '') . ' ' . ($student->academic_year ?? ''));
    $backParams = array_filter([
        'timetable_id'   => $selectedTimetableId ?? null,
        'examination_id' => $selectedExaminationId ?? null,
    ]);
@endphp

<div class="cp-crumb">
    <a href="{{ route('examiner.dashboard') }}">Scanner Desk</a>
    <span>/</span>
    <a href="{{ route('examiner.student-records', $backParams) }}">Candidate Records</a>
    <span>/</span>
    <span>{{ $student->matric_no }}</span>
</div>

<div class="ex-page-head">
    <div>
        <div class="cx-eyebrow">Candidate Verification Profile</div>
        <h1 class="ex-title">Student Profile &amp; History</h1>
        <p class="ex-subtitle">Authorised examination records for {{ $student->full_name }}, strictly isolated per course paper.</p>
    </div>
    <div>
        <a href="{{ route('examiner.student-records', $backParams) }}" class="ex-action secondary">&larr; Back to Candidate Directory</a>
    </div>
</div>

<section class="cp-dossier" aria-label="Candidate identity overview">
    <div class="cp-head">
        <div class="cp-ident">
            <div class="cp-photo">
                <span>{{ $initials }}</span>
                @if($photoUrl)
                    <img src="{{ $photoUrl }}" alt="{{ $student->full_name }}" onerror="this.style.display='none'">
                @endif
            </div>
            <div style="min-width:0">
                <h2 class="cp-name">{{ $student->full_name }}</h2>
                <div class="cp-matric">{{ $student->matric_no }}</div>
            </div>
        </div>
        <span class="ex-badge {{ $pBadgeCls }}" style="font-size:11px">
            Identity Photo: {{ ucwords(str_replace('_', ' ', $pStatus)) }}
        </span>
    </div>
    <div class="cp-meta-grid">
        <div class="cp-meta-cell">
            <span>Department</span>
            <strong>{{ $student->dept_name ?? 'N/A' }}</strong>
        </div>
        <div class="cp-meta-cell">
            <span>Faculty</span>
            <strong>{{ $student->faculty ?? 'N/A' }}</strong>
        </div>
        <div class="cp-meta-cell">
            <span>Academic Level</span>
            <strong>{{ $dispLevel ? ($dispLevel . ' Level') : 'Not Specified' }}</strong>
        </div>
        <div class="cp-meta-cell">
            <span>Exam Session</span>
            <strong>{{ $dispSession ?: ($student->session_id ?? 'N/A') }}</strong>
        </div>
    </div>
</section>

<div class="stat-row" style="margin-bottom:20px">
    <div class="stat-cell">
        <div class="stat-cell-label">Authorised Papers</div>
        <div class="stat-cell-value">{{ $stats['total_assessments'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Verified Check-ins</div>
        <div class="stat-cell-value" style="color:var(--navy)">{{ $stats['total_attended'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Scripts Submitted</div>
        <div class="stat-cell-value" style="color:var(--emerald)">{{ $stats['total_submitted'] }}</div>
    </div>
    <div class="stat-cell">
        <div class="stat-cell-label">Recorded Scans</div>
        <div class="stat-cell-value">{{ $stats['total_scans'] }}</div>
    </div>
</div>

@php
    $groupedHistory = collect($assessmentHistories)->groupBy(fn ($h) => !empty($h['timetable']->examination_id) ? ('exam_' . $h['timetable']->examination_id) : 'standalone');
@endphp

@forelse($groupedHistory as $gKey => $items)
    @php $sampleTt = $items->first()['timetable']; @endphp
    <div class="cp-exam-heading">
        <h2>
            @if($gKey !== 'standalone')
                Examination: {{ !empty($sampleTt->examination_reference) ? $sampleTt->examination_reference . ' · ' : '' }}{{ $sampleTt->examination_title ?? 'Examination Arrangement' }}
            @else
                Course Assessments &amp; Verification Activity
            @endif
        </h2>
        <span style="font-size:11.5px;color:var(--ink-3)">{{ $items->count() }} course paper{{ $items->count() === 1 ? '' : 's' }}</span>
    </div>

    @foreach($items as $h)
        @php
            $tt = $h['timetable'];
            $att = $h['attendance'];
            $token = $h['token'];
            $scans = $h['scans'];
            $isFocused = !empty($h['is_current_focus']);
            $qrLabel = match (strtoupper((string) ($token->status ?? ''))) {
                'UNUSED'  => 'Valid / Ready for Entry',
                'USED'    => 'Used · Verified',
                'REVOKED' => 'Revoked',
                default   => 'Not Generated',
            };
            $attBadgeCls = match($h['status']) {
                'submitted' => 'APPROVED',
                'flagged'   => 'DUPLICATE',
                'writing'   => 'active',
                default     => 'read',
            };
            $attBadgeLabel = match($h['status']) {
                'submitted' => 'Submitted',
                'writing'   => 'Still Writing',
                'flagged'   => 'Flagged',
                default     => 'Not Checked In',
            };
        @endphp
        <article class="cp-course-card {{ $isFocused ? 'is-focused' : '' }}">
            <div class="cp-course-head">
                <div style="min-width:0">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                        @if($isFocused)
                            <span style="font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.07em;padding:2px 7px;border-radius:5px;background:var(--navy);color:#fff">Current Course</span>
                        @endif
                        <strong class="mono" style="font-size:16px;color:var(--navy)">{{ $tt->course_code }}</strong>
                        <span style="font-size:11px;font-weight:700;color:var(--ink-3)">{{ strtoupper($tt->assessment_type ?? 'exam') }}</span>
                        <span class="ex-badge {{ !empty($h['is_enrolled']) ? 'APPROVED' : 'REJECTED' }}" style="font-size:10px;padding:2px 8px">
                            {{ !empty($h['is_enrolled']) ? ('Enrolled' . (!empty($h['candidate_type']) ? ' · ' . ucfirst($h['candidate_type']) : '')) : 'Not on Register' }}
                        </span>
                        <span class="ex-badge {{ $attBadgeCls }}" style="font-size:10px;padding:2px 8px">{{ $attBadgeLabel }}</span>
                    </div>
                    <div style="font-size:13.5px;font-weight:700;color:var(--ink);margin-top:4px">{{ $tt->course_title }}</div>
                    @if(!empty($tt->examination_title))
                        <div style="font-size:11.5px;color:var(--navy);margin-top:2px">
                            Examination: {{ $tt->examination_title }}@if(!empty($tt->examination_reference)) ({{ $tt->examination_reference }})@endif
                        </div>
                    @endif
                </div>
                <a href="{{ $h['workspace_url'] }}" class="ex-action secondary" style="min-height:32px;padding:0 12px;font-size:11.5px">Open Course Workspace &rarr;</a>
            </div>

            <div class="cp-course-body">
                <div class="cp-telemetry">
                    <div class="cp-tel-cell">
                        <span>Schedule &amp; Hall</span>
                        <strong>{{ \Carbon\Carbon::parse($tt->exam_date)->format('d M Y') }} &middot; {{ substr((string)$tt->start_time, 0, 5) }}&ndash;{{ substr((string)$tt->end_time, 0, 5) }} &middot; {{ $tt->venue }}</strong>
                    </div>
                    <div class="cp-tel-cell">
                        <span>Course QR Access</span>
                        <strong>{{ $qrLabel }}</strong>
                    </div>
                    <div class="cp-tel-cell">
                        <span>Hall Check-in</span>
                        <strong class="mono">{{ $att?->checked_in_at ? \Carbon\Carbon::parse($att->checked_in_at)->format('H:i:s') : 'Not Checked In' }}</strong>
                    </div>
                    <div class="cp-tel-cell">
                        <span>Script Submission</span>
                        <strong class="mono">{{ $att?->submitted_at ? \Carbon\Carbon::parse($att->submitted_at)->format('H:i:s') : 'Not Submitted' }}</strong>
                    </div>
                </div>

                <div>
                    <div style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.07em;color:var(--ink-4);margin-bottom:6px">
                        Scan Audit Trail for {{ $tt->course_code }} ({{ $scans->count() }})
                    </div>
                    @if($scans->isEmpty())
                        <div style="padding:11px 14px;background:var(--bg);border:1px solid var(--line);border-radius:8px;font-size:12px;color:var(--ink-3)">
                            No scan events recorded for this candidate under {{ $tt->course_code }}.
                        </div>
                    @else
                        <div style="border:1px solid var(--line);border-radius:8px;overflow-x:auto">
                            <table class="cp-scan-table">
                                <thead>
                                    <tr>
                                        <th>Timestamp</th>
                                        <th>Window / Type</th>
                                        <th>Decision</th>
                                        <th>Operator</th>
                                        <th>Reason / Note</th>
                                        <th>Device / IP</th>
                                        <th style="text-align:right">Inspect</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($scans as $sc)
                                        <tr>
                                            <td class="mono">{{ $sc['time'] }}</td>
                                            <td>{{ $sc['scan_classification'] ? ucwords(str_replace('_', ' ', $sc['scan_classification'])) : 'Standard' }}</td>
                                            <td><span class="ex-badge {{ $sc['decision'] }}" style="font-size:10px;padding:2px 8px">{{ $sc['decision'] === 'APPROVED' ? 'Verified' : $sc['decision'] }}</span></td>
                                            <td>{{ $sc['examiner_name'] }}</td>
                                            <td>{{ $sc['rejection_reason'] ? ucwords(str_replace('_', ' ', $sc['rejection_reason'])) : '—' }}</td>
                                            <td class="mono" style="font-size:11px;color:var(--ink-3)">{{ $sc['device_fp'] }} &middot; {{ $sc['ip_address'] }}</td>
                                            <td style="text-align:right">
                                                <a href="{{ $sc['detail_url'] }}" class="ex-action secondary" style="min-height:26px;padding:0 9px;font-size:11px">Inspect</a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </article>
    @endforeach
@empty
    <div class="ex-empty">
        <strong>No authorised course assessments found</strong>
        This candidate has no assessments assigned under your invigilation permissions.
    </div>
@endforelse
@endsection
