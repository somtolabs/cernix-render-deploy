@extends('layouts.admin-control')

@section('admin-title', 'Student Information')

@section('admin-content')
@php
    $paymentPayload = $payment ? (json_decode((string) $payment->remita_response, true) ?: []) : [];
    $paymentSource = $payment
        ? ($paymentPayload['payment_source'] ?? $paymentPayload['source'] ?? (str_starts_with(strtoupper((string) $payment->rrr_number), 'TEST-') ? 'Demo' : 'Remita'))
        : null;
    $maskedReference = $payment
        ? str_repeat('*', max(4, strlen((string) $payment->rrr_number) - 4)) . substr((string) $payment->rrr_number, -4)
        : 'Not recorded';
    $totalScans   = (int) collect($scanCounts)->sum();
    $readyCourses = $courseAccess->where('qr_status', 'Generated / Unused')->count();
    $usedCourses  = $courseAccess->where('qr_status', 'Used')->count();
    $photoStatus  = $student->photo_status ?? 'pending';
    $photoDot     = $photoStatus === 'approved' ? '' : ($photoStatus === 'rejected' ? 'red' : 'amber');
    $paymentDot   = $payment ? '' : 'amber';
    $hasWarning   = $studentWarning['has_warning'] ?? false;
    $acctStatus   = $student->account_status ?? 'active';
@endphp

<style>
    /* Uses the same visual grammar as admin/dashboard.blade.php + examiner detail */
    .sd-head { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; margin-bottom:18px; flex-wrap:wrap; }
    .sd-head-left { display:flex; align-items:center; gap:14px; min-width:0; flex:1; }
    .sd-head-copy { min-width:0; }
    .sd-head-copy h1 { margin:0; font-size:clamp(20px,3vw,26px); line-height:1.1; letter-spacing:-.03em; overflow-wrap:anywhere; }
    .sd-head-sub { margin-top:4px; font-size:12px; color:var(--ink-3); display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
    .sd-head-sub .mono { font-family:'JetBrains Mono', monospace; color:var(--ink-2); font-weight:700; }
    .sd-head-actions { display:flex; gap:8px; flex-wrap:wrap; }

    .sd-group { background:#fff; border:1px solid var(--line); border-radius:14px; overflow:hidden; margin-bottom:16px; }
    .sd-group-head { display:flex; align-items:center; justify-content:space-between; padding:12px 18px; border-bottom:1px solid var(--line); background:var(--bg); flex-wrap:wrap; gap:8px; }
    .sd-group-head h2 { margin:0; font-size:13px; font-weight:900; color:var(--ink); }
    .sd-group-head span { font-size:11px; font-weight:600; color:var(--ink-3); }
    .sd-group-head a { font-size:11px; font-weight:900; color:var(--navy); text-decoration:none; opacity:.85; }
    .sd-group-head a:hover { opacity:1; }

    .sd-kv { display:flex; justify-content:space-between; align-items:baseline; gap:8px 14px; padding:11px 18px; border-bottom:1px solid var(--line); font-size:13px; flex-wrap:wrap; }
    .sd-kv:last-child { border-bottom:0; }
    .sd-kv-label { color:var(--ink-3); font-weight:600; }
    .sd-kv-value { color:var(--ink); font-weight:600; text-align:right; overflow-wrap:anywhere; }
    .sd-kv-value.mono { font-family:'JetBrains Mono', monospace; color:var(--navy); }

    .sd-row { display:grid; grid-template-columns:8px minmax(0,1fr) auto; gap:12px; align-items:center; padding:12px 18px; border-bottom:1px solid var(--line); }
    .sd-row:last-child { border-bottom:0; }
    @media (max-width:560px) {
        .sd-row { grid-template-columns:8px minmax(0,1fr); }
        .sd-row-meta { grid-column:2; text-align:left !important; align-items:flex-start !important; margin-top:4px; }
        .sd-kv-value { text-align:left; }
    }
    .sd-row-dot { width:8px; height:8px; border-radius:50%; background:var(--emerald); }
    .sd-row-dot.amber { background:var(--amber); }
    .sd-row-dot.red { background:var(--red); }
    .sd-row-dot.navy { background:var(--navy); }
    .sd-row-body { min-width:0; }
    .sd-row-body b { display:block; font-size:13px; font-weight:700; color:var(--ink); line-height:1.35; overflow-wrap:anywhere; }
    .sd-row-body span { display:block; font-size:11px; color:var(--ink-3); margin-top:2px; line-height:1.45; }
    .sd-row-body .mono { font-family:'JetBrains Mono', monospace; color:var(--navy); font-weight:600; }
    .sd-row-meta { text-align:right; font-size:11px; color:var(--ink-4); font-family:'JetBrains Mono', monospace; flex-shrink:0; display:flex; flex-direction:column; gap:2px; align-items:flex-end; }

    .sd-stat-quad { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); }
    .sd-stat-cell { padding:14px 16px; border-right:1px solid var(--line); }
    .sd-stat-cell:last-child { border-right:0; }
    .sd-stat-cell span { display:block; font-size:10px; font-weight:900; letter-spacing:.1em; text-transform:uppercase; color:var(--ink-4); }
    .sd-stat-cell b { display:block; margin-top:6px; font-family:'JetBrains Mono', monospace; font-size:20px; font-weight:900; color:var(--ink); letter-spacing:-.02em; line-height:1; }
    .sd-stat-cell b.ok { color:var(--emerald); }
    .sd-stat-cell b.warn { color:var(--amber); }
    .sd-stat-cell b.bad { color:var(--red); }
    @media (max-width:560px) {
        .sd-stat-quad { grid-template-columns:repeat(2,1fr); }
        .sd-stat-cell:nth-child(2) { border-right:0; }
        .sd-stat-cell:nth-child(1), .sd-stat-cell:nth-child(2) { border-bottom:1px solid var(--line); }
    }

    .sd-empty { padding:16px 18px; text-align:center; color:var(--ink-3); font-size:12px; }
    .sd-cols { display:grid; gap:16px; margin-bottom:16px; }
    @media (min-width:820px) { .sd-cols { grid-template-columns:1fr 1fr; } }

    .sd-media-grid { padding:16px 18px; display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:16px; }
    .sd-media-cell { min-width:0; }
    .sd-media-label { display:block; font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.1em; color:var(--ink-4); margin-bottom:8px; }
    .sd-media-cell img { width:100%; max-width:280px; border-radius:10px; border:1px solid var(--line); object-fit:cover; display:block; }
    .sd-media-fallback { width:100%; max-width:280px; padding:24px 12px; border-radius:10px; border:1px solid var(--line); background:var(--bg-2); color:var(--ink-4); font-size:12px; text-align:center; }

    .sd-warn-notice { padding:12px 18px; background:rgba(138,91,91,.05); border-bottom:1px solid var(--line); font-size:13px; color:var(--ink-2); line-height:1.5; }
</style>

@if(session('status'))
    <div class="admin-notice success" style="margin-bottom:16px">{{ session('status') }}</div>
@endif
@if($errors->has('account_status'))
    <div class="admin-notice error" style="margin-bottom:16px">{{ $errors->first('account_status') }}</div>
@endif

<div class="admin-page-head">
    <div>
        <div class="cx-eyebrow">
            @if(!empty($backContext) && $backContext['source'] === 'attendance')
                Attendance
                @if(!empty($backContext['department'])) &middot; {{ $backContext['department'] }} @endif
                @if(!empty($backContext['level'])) &middot; {{ $backContext['level'] }} Level @endif
            @elseif(!empty($backContext) && $backContext['source'] === 'scan-logs')
                Verification Logs &middot; Student Record
            @else
                Student Information
            @endif
        </div>
        <h1>Student Record &amp; Activity</h1>
    </div>
    <div class="sd-head-actions">
        @if(!empty($backContext))
            <a class="admin-action" href="{{ $backContext['url'] }}">&larr; {{ $backContext['label'] }}</a>
        @endif
        <a class="admin-action ghost" href="{{ route('admin.attendance', ['q' => $student->matric_no]) }}">Attendance Hierarchy</a>
        <a class="admin-action ghost" href="{{ route('admin.student-trace', ['q' => $student->matric_no]) }}">Quick Trace</a>
        <a class="admin-action ghost" href="{{ route('admin.students') }}">All Students</a>
    </div>
</div>

{{-- ── Identity head ── --}}
<div class="sd-head">
    <div class="sd-head-left">
        <x-student-photo :student="$student" size="admin-detail" />
        <div class="sd-head-copy">
            <h1>{{ $student->full_name }}</h1>
            <div class="sd-head-sub">
                <span class="mono">{{ $student->matric_no }}</span>
                <span>·</span>
                <span>{{ $student->dept_name ?? 'Department N/A' }}</span>
                @if($student->level)<span>·</span><span>{{ $student->level }} Level</span>@endif
                <span class="admin-status {{ $payment ? 'green' : 'amber' }}">Payment {{ $payment ? 'Verified' : 'Pending' }}</span>
                <span class="admin-status {{ $photoStatus === 'approved' ? 'green' : ($photoStatus === 'rejected' ? 'red' : 'amber') }}">Photo {{ Str::headline($photoStatus) }}</span>
                <span class="admin-status {{ $acctStatus === 'active' ? 'green' : ($acctStatus === 'suspended' ? 'red' : 'amber') }}">Account {{ Str::headline($acctStatus) }}</span>
                @if($hasWarning)<span class="admin-status amber">Review flagged</span>@endif
            </div>
        </div>
    </div>
</div>

{{-- ── Overall Attendance & Readiness Summary ── --}}
@php
    $attSum = $attendanceSummary ?? ['assigned' => $courseAccess->count(), 'attended' => 0, 'submitted' => 0, 'writing' => 0, 'flagged' => 0];
@endphp
<div class="sd-group">
    <div class="sd-group-head">
        <h2>Attendance &amp; Verification Summary</h2>
        <span>
            Photo: {{ Str::headline($photoStatus) }} &middot;
            Payment: {{ $payment ? 'Verified' : 'Pending' }} &middot;
            Scans: {{ number_format($totalScans) }} ({{ number_format($scanCounts['APPROVED'] ?? 0) }} approved{{ ($scanCounts['DUPLICATE'] ?? 0) > 0 ? ', ' . number_format($scanCounts['DUPLICATE']) . ' repeated' : '' }}{{ ($scanCounts['REJECTED'] ?? 0) > 0 ? ', ' . number_format($scanCounts['REJECTED']) . ' rejected' : '' }})
        </span>
    </div>
    <div class="sd-stat-quad">
        <div class="sd-stat-cell"><span>Assigned Courses</span><b>{{ number_format($attSum['assigned']) }}</b></div>
        <div class="sd-stat-cell"><span>Attended</span><b class="{{ $attSum['attended'] > 0 ? 'ok' : '' }}">{{ number_format($attSum['attended']) }}</b></div>
        <div class="sd-stat-cell"><span>Scripts Submitted</span><b class="{{ $attSum['submitted'] > 0 ? 'ok' : '' }}">{{ number_format($attSum['submitted']) }}</b></div>
        <div class="sd-stat-cell">
            <span>{{ $attSum['flagged'] > 0 ? 'Flagged' : 'QR Ready / Used' }}</span>
            @if($attSum['flagged'] > 0)
                <b class="bad">{{ number_format($attSum['flagged']) }}</b>
            @else
                <b>{{ number_format($readyCourses) }} / {{ number_format($usedCourses) }}</b>
            @endif
        </div>
    </div>
</div>

{{-- ── Warning (only if flagged) ── --}}
@if($hasWarning)
    <div class="sd-group">
        <div class="sd-group-head"><h2>Admin Actions and Review</h2>
            <span class="admin-status amber">{{ $studentWarning['label'] ?? 'Flagged' }}</span>
        </div>
        <div class="sd-warn-notice">{{ $studentWarning['message'] ?? 'Warning activity detected.' }}</div>
        @if(! empty($studentWarning['reasons']))
            @foreach($studentWarning['reasons'] as $reason)
                <div class="sd-kv"><span class="sd-kv-label">Reason</span><span class="sd-kv-value">{{ $reason }}</span></div>
            @endforeach
        @endif
        @if(! empty($studentWarning['recommendation']))
            <div class="sd-kv"><span class="sd-kv-label">Recommended action</span><span class="sd-kv-value">{{ $studentWarning['recommendation'] }}</span></div>
        @endif
    </div>
@endif

{{-- ── Identity + Payment side by side ── --}}
<div class="sd-cols">
    <div class="sd-group" style="margin:0">
        <div class="sd-group-head"><h2>Identity and Session</h2></div>
        <div class="sd-kv"><span class="sd-kv-label">Full name</span><span class="sd-kv-value">{{ $student->full_name }}</span></div>
        <div class="sd-kv"><span class="sd-kv-label">Matric</span><span class="sd-kv-value mono">{{ $student->matric_no }}</span></div>
        @if(!empty($student->email))
            <div class="sd-kv"><span class="sd-kv-label">Email</span><span class="sd-kv-value mono" style="font-size:12px">{{ $student->email }}</span></div>
        @endif
        @if(!empty($student->phone))
            <div class="sd-kv"><span class="sd-kv-label">Phone</span><span class="sd-kv-value mono">{{ $student->phone }}</span></div>
        @endif
        <div class="sd-kv"><span class="sd-kv-label">Faculty</span><span class="sd-kv-value">{{ $student->faculty ?? 'Not available' }}</span></div>
        <div class="sd-kv"><span class="sd-kv-label">Department</span><span class="sd-kv-value">{{ $student->dept_name ?? 'Not available' }}</span></div>
        <div class="sd-kv"><span class="sd-kv-label">Level</span><span class="sd-kv-value">{{ $student->level ? $student->level . ' Level' : 'Not available' }}</span></div>
        <div class="sd-kv"><span class="sd-kv-label">Session</span><span class="sd-kv-value">{{ trim(($student->semester ?? '') . ' ' . ($student->academic_year ?? '')) ?: 'Not available' }}</span></div>
        <div class="sd-kv"><span class="sd-kv-label">Registered</span><span class="sd-kv-value">{{ $student->created_at ?? 'Not available' }}</span></div>
    </div>

    <div class="sd-group" style="margin:0">
        <div class="sd-group-head"><h2>Session Payment</h2>
            <span class="admin-status {{ $payment ? 'green' : 'amber' }}">{{ $payment ? 'Verified' : 'Pending' }}</span>
        </div>
        <div class="sd-kv"><span class="sd-kv-label">Scope</span><span class="sd-kv-value">{{ $payment ? 'Verified for this session' : 'Awaiting verification' }}</span></div>
        <div class="sd-kv"><span class="sd-kv-label">Reference</span><span class="sd-kv-value mono">{{ $maskedReference }}</span></div>
        <div class="sd-kv"><span class="sd-kv-label">Amount</span><span class="sd-kv-value">{{ $payment ? '₦' . number_format((float) $payment->amount_confirmed, 2) : 'Not recorded' }}</span></div>
        <div class="sd-kv"><span class="sd-kv-label">Verified on</span><span class="sd-kv-value">{{ $payment->verified_at ?? 'Not recorded' }}</span></div>
        <div class="sd-kv"><span class="sd-kv-label">Source</span><span class="sd-kv-value">{{ $paymentSource ? Str::headline((string) $paymentSource) : 'Not recorded' }}</span></div>
    </div>
</div>

{{-- ── Verification Media ── --}}
@if(! empty($student->photo_path) || ! empty($student->id_card_path))
<div class="sd-group">
    <div class="sd-group-head"><h2>Verification Media</h2>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <span class="admin-status {{ $photoStatus === 'approved' ? 'green' : ($photoStatus === 'rejected' ? 'red' : 'amber') }}">{{ Str::headline($photoStatus) }}</span>
            @if($student->has_portal_account ?? true)
                <a class="admin-action ghost" href="{{ route('admin.photo-approvals', ['status' => $photoStatus, 'q' => $student->matric_no]) }}" style="min-height:28px;padding:0 10px;font-size:11px">Open in Photo Review &rarr;</a>
            @endif
        </div>
    </div>
    <div class="sd-media-grid">
        @if(! empty($student->photo_path))
            <div class="sd-media-cell">
                <span class="sd-media-label">Verification Selfie</span>
                <img src="{{ route('admin.verification-selfie', $student->matric_no) }}" alt="Verification selfie" style="aspect-ratio:1"
                     onerror="this.style.display='none';this.nextElementSibling.style.display='block'">
                <div class="sd-media-fallback" style="display:none">File not accessible</div>
            </div>
        @endif
        @if(! empty($student->id_card_path))
            <div class="sd-media-cell">
                <span class="sd-media-label">School ID Card</span>
                <img src="{{ route('admin.id-card', $student->matric_no) }}" alt="School ID card" style="aspect-ratio:16/9;max-width:320px"
                     onerror="this.style.display='none';this.nextElementSibling.style.display='block'">
                <div class="sd-media-fallback" style="display:none;max-width:320px">File not accessible</div>
            </div>
        @endif
    </div>
</div>
@endif

{{-- ── Assigned Courses, Attendance & QR Access ── --}}
<div class="sd-group">
    <div class="sd-group-head">
        <h2>Assigned Courses and QR Access</h2>
        <span>{{ $courseAccess->count() }} assessment{{ $courseAccess->count() !== 1 ? 's' : '' }} &middot; Attendance &amp; Participation</span>
    </div>
    @forelse($courseAccess as $exam)
        @php
            $attSt = $exam->attendance_status ?? 'not_checked_in';
            $dot = match($attSt) {
                'submitted'  => '',
                'checked_in' => 'amber',
                'flagged'    => 'red',
                default      => 'navy',
            };
            $attBadgeCls = match($attSt) {
                'submitted'  => 'green',
                'checked_in' => 'amber',
                'flagged'    => 'red',
                default      => 'neutral',
            };
            $exTypeLbl = match($exam->assessment_type ?? 'exam') {
                'test'   => 'Test',
                'makeup' => 'Make-up',
                default  => 'Exam',
            };
        @endphp
        <div class="sd-row">
            <span class="sd-row-dot {{ $dot }}"></span>
            <div class="sd-row-body">
                <b>
                    {{ $exam->course_code }} &middot; {{ $exam->course_title ?: 'Course title not assigned' }}
                    <span class="admin-status neutral" style="margin-left:6px;font-size:10px">{{ $exTypeLbl }}</span>
                </b>
                <span>
                    {{ \Illuminate\Support\Carbon::parse($exam->exam_date)->format('D, d M Y') }} &middot;
                    {{ substr($exam->start_time, 0, 5) }}{{ $exam->end_time ? '–' . substr($exam->end_time, 0, 5) : '' }} &middot;
                    {{ $exam->venue ?: 'Hall not assigned' }}
                    @if(!empty($exam->candidate_type) && $exam->candidate_type !== 'cohort_draft')
                        &middot; Roster: {{ ucfirst(str_replace('_', ' ', $exam->candidate_type)) }}
                    @endif
                </span>
                @if(!empty($exam->checked_in_at) || !empty($exam->submitted_at))
                    <span style="color:var(--ink-2)">
                        @if(!empty($exam->checked_in_at))
                            Checked in {{ \Illuminate\Support\Carbon::parse($exam->checked_in_at)->format('H:i') }}
                            @if(!empty($exam->entry_examiner_name)) ({{ $exam->entry_examiner_name }}) @endif
                        @endif
                        @if(!empty($exam->submitted_at))
                            &middot; Submitted {{ \Illuminate\Support\Carbon::parse($exam->submitted_at)->format('H:i') }}
                            @if(!empty($exam->exit_examiner_name)) ({{ $exam->exit_examiner_name }}) @endif
                        @endif
                        @if(($exam->checkin_method ?? '') === 'assisted')
                            &middot; Assisted: {{ $exam->assisted_reason ?: 'Manual clearance' }}
                        @endif
                    </span>
                @endif
                @if(!empty($exam->course_scans) && $exam->course_scans->isNotEmpty())
                    <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px">
                        @foreach($exam->course_scans as $cs)
                            @php
                                $csDec = strtoupper((string) ($cs->decision ?? ''));
                                $csCls = strtolower((string) ($cs->scan_classification ?? ''));
                                $csType = ($csDec === 'APPROVED' && in_array($csCls, ['departure', 'exit', 'late_exit', 'submission'], true)) ? 'Exit' : ($csDec === 'APPROVED' ? 'Entry' : ($csDec === 'DUPLICATE' ? 'Repeated' : 'Rejected'));
                                $csColor = $csDec === 'APPROVED' ? 'var(--emerald)' : ($csDec === 'DUPLICATE' ? 'var(--amber)' : 'var(--red)');
                            @endphp
                            <a href="{{ route('admin.scan-logs.show', $cs->log_id) }}"
                               style="display:inline-flex;align-items:center;gap:5px;padding:2px 8px;border:1px solid var(--line);border-radius:6px;font-size:11px;text-decoration:none;background:var(--bg);color:var(--ink-2)">
                                <span style="font-weight:800;color:{{ $csColor }}">{{ $csType }}</span>
                                <span class="mono">{{ \Illuminate\Support\Carbon::parse($cs->timestamp)->format('H:i') }}</span>
                                @if(!empty($cs->examiner_name))<span>&middot; {{ $cs->examiner_name }}</span>@endif
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="sd-row-meta">
                <span class="admin-status {{ $attBadgeCls }}">{{ $exam->attendance_label ?? 'Not Attended' }}</span>
                <span class="admin-status {{ match($exam->qr_status) { 'Generated / Unused' => 'green', 'Used' => 'blue', 'Unavailable' => 'red', default => 'neutral' } }}" style="font-size:10px">QR: {{ $exam->qr_status }}</span>
            </div>
        </div>
    @empty
        <div class="sd-empty">No assessments assigned or recorded for this student yet.</div>
    @endforelse
</div>

{{-- ── Chronological Student Activity ── --}}
<div class="sd-group">
    <div class="sd-group-head">
        <h2>Chronological Activity</h2>
        <span>
            {{ $timeline->count() }} event{{ $timeline->count() !== 1 ? 's' : '' }}
            &middot; <a href="{{ route('admin.scan-logs', ['q' => $student->matric_no]) }}">Full Scan History ({{ $totalScans }}) &rarr;</a>
        </span>
    </div>
    @forelse($timeline as $event)
        @php
            $evKind = $event['kind'] ?? '';
            $evDot = in_array($evKind, ['flag', 'scan_bad'], true)
                ? 'red'
                : (in_array($evKind, ['assisted', 'scan_warn'], true)
                    ? 'amber'
                    : (in_array($evKind, ['submitted', 'checkin', 'scan_ok', 'payment'], true) ? '' : 'navy'));
        @endphp
        <div class="sd-row">
            <span class="sd-row-dot {{ $evDot }}"></span>
            <div class="sd-row-body">
                <b>{{ $event['label'] }}</b>
                <span>{{ $event['meta'] }}</span>
            </div>
            <div class="sd-row-meta">
                <span>{{ $event['time'] ? \Illuminate\Support\Carbon::parse($event['time'])->format('d M Y, H:i') : '—' }}</span>
                @if(!empty($event['url']))
                    <a href="{{ $event['url'] }}" style="color:var(--navy);text-decoration:none;font-weight:700">Inspect &rarr;</a>
                @endif
            </div>
        </div>
    @empty
        <div class="sd-empty">No chronological attendance, payment, or verification events recorded yet.</div>
    @endforelse
</div>

{{-- ── Account Access controls ── --}}
@if(($student->has_portal_account ?? true) && (isset($student->account_status) || \Illuminate\Support\Facades\Schema::hasColumn('students', 'account_status')))
<div class="sd-group">
    <div class="sd-group-head"><h2>Account Access</h2>
        <span class="admin-status {{ $acctStatus === 'active' ? 'green' : ($acctStatus === 'suspended' ? 'red' : 'amber') }}">{{ Str::headline($acctStatus) }}</span>
    </div>
    <div class="sd-kv">
        <span class="sd-kv-label">Current status</span>
        <span class="sd-kv-value">{{ Str::headline($acctStatus) }}</span>
    </div>
    <div style="padding:12px 18px;display:flex;gap:8px;flex-wrap:wrap;border-top:1px solid var(--line)">
        @if($acctStatus !== 'active')
            <form method="POST" action="{{ route('admin.students.account-status', $student->matric_no) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="account_status" value="active">
                <button class="admin-action" type="submit" data-confirm-action="Activate Account">Activate Account</button>
            </form>
        @endif
        @if($acctStatus !== 'suspended')
            <form method="POST" action="{{ route('admin.students.account-status', $student->matric_no) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="account_status" value="suspended">
                <button class="admin-action ghost" type="submit" data-confirm-action="Suspend Account">Suspend Account</button>
            </form>
        @endif
    </div>
</div>
@endif

@include('admin.partials.notes', ['entityType' => 'student', 'entityId' => $student->matric_no, 'notes' => $notes ?? collect()])
@endsection
