@extends('layouts.student-portal')

@section('title', $exam->course_code . ' — Assessment Details')

@section('student-content')
@php
    $canonicalType = \App\Services\AssessmentTimeService::normalizeType($exam->assessment_type ?? null);
    $typeLabel     = match($canonicalType) { 'test' => 'In-Semester Test', 'makeup' => 'Make-up Examination', default => 'Regular Examination' };
    $listHeading   = match($canonicalType) { 'test' => 'Tests', 'makeup' => 'Make-up Exams', default => 'Examinations' };
    $examTimeStatus = $exam->time_status ?? app(\App\Services\AssessmentTimeService::class)->getStatus($exam);

    $photoApproved = ($student->photo_status ?? '') === 'approved';
    $hasPayment    = (bool) ($payment ?? null);
    $needsPayment  = ! ($exam->payment_cleared ?? (! ($exam->payment_required_effective ?? true) || $hasPayment || ! empty($exam->has_shared_exam_rrr)));
    $regIncomplete = !empty($exam->register_incomplete);
    $timeAllowed   = (bool) ($exam->pass_time_allowed ?? ($examTimeStatus->isUpcoming() || $examTimeStatus->isEarlyScanning() || $examTimeStatus->isInProgress()));

    $qrStatus      = $exam->qr_status ?? 'Not Generated';
    $hasQr         = $exam->qr_token && in_array($qrStatus, ['Generated / Unused', 'Used'], true);
    $att           = $exam->attendance_record ?? null;
    $attStatus     = $att->status ?? 'not_checked_in';
    $attLabel      = $examTimeStatus->attendanceStatusLabel($attStatus);
    $attChip       = match($attStatus) {
        'submitted'  => 'emerald',
        'checked_in' => 'amber',
        'flagged'    => 'red',
        default      => 'neutral',
    };

    $blocker = null;
    if ($regIncomplete) {
        $blocker = 'Candidate register has not been confirmed by the examination office yet. Pass generation opens once confirmed.';
    } elseif (! $photoApproved) {
        $blocker = match($student->photo_status ?? 'pending_photo_upload') {
            'rejected'               => 'Identity verification rejected. Resubmit clear photos in Profile.',
            'flagged'                => 'Profile under manual review. QR passes unlock once approved.',
            'pending_admin_approval' => 'Identity photos awaiting admin approval.',
            default                  => 'Upload passport photo and school ID card in Profile to unlock QR passes.',
        };
    } elseif (! $hasQr && ! $timeAllowed) {
        $blocker = $exam->pass_time_block_reason ?? 'QR pass generation is closed for this assessment window.';
    } elseif (! $hasQr && $needsPayment) {
        $blocker = 'Session payment verification is required before generating a QR pass for this regular examination.';
    }

    $examDate = \Illuminate\Support\Carbon::parse($exam->exam_date)->format('D, d M Y');
    $examTime = substr($exam->start_time, 0, 5) . ($exam->end_time ? ' – ' . substr($exam->end_time, 0, 5) : '');
@endphp

<style>
    /* Compact Institutional Assessment Dossier */
    .sa-crumb {
        display: flex; align-items: center; gap: 6px; flex-wrap: wrap;
        font-size: 12px; color: var(--ink-3); margin-bottom: 12px;
    }
    .sa-crumb a { color: var(--navy); font-weight: 700; text-decoration: none; }
    .sa-crumb a:hover { text-decoration: underline; }

    .sa-sheet {
        background: var(--bg-2);
        border: 1px solid var(--line);
        border-radius: 12px;
        overflow: hidden;
    }
    .sa-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px 18px;
        flex-wrap: wrap;
        padding: 18px 20px;
    }
    .sa-meta-line {
        display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
        font-size: 11.5px; color: var(--ink-3); font-weight: 700;
    }
    .sa-code {
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        font-size: 12.5px; font-weight: 700; color: var(--navy);
    }
    .sa-title {
        margin: 4px 0 0;
        font-size: clamp(18px, 3vw, 22px);
        font-weight: 700;
        color: var(--ink);
        letter-spacing: -0.02em;
        line-height: 1.25;
        overflow-wrap: anywhere;
    }
    .sa-actions {
        display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
    }
    .sa-actions .btn {
        min-height: 36px; padding: 0 14px; font-size: 12.5px; border-radius: 8px;
    }

    /* Compact Key-Value Spec Table */
    .sa-specs {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        border-top: 1px solid var(--line);
        background: rgba(245, 245, 242, .45);
    }
    .sa-spec {
        padding: 11px 14px;
        border-right: 1px solid var(--line);
        min-width: 0;
    }
    .sa-spec:last-child { border-right: 0; }
    .sa-spec span {
        display: block; font-size: 9.5px; font-weight: 800;
        text-transform: uppercase; letter-spacing: .08em; color: var(--ink-4);
    }
    .sa-spec b {
        display: block; margin-top: 3px; font-size: 12.5px;
        font-weight: 700; color: var(--ink); overflow-wrap: anywhere;
    }

    .sa-notice {
        padding: 11px 20px;
        border-top: 1px solid var(--line);
        background: var(--stu-amber-wash);
        font-size: 12.5px;
        color: var(--ink-2);
        line-height: 1.5;
    }

    /* Unified Attendance & Verification Sections */
    .sa-section {
        border-top: 1px solid var(--line);
        padding: 14px 20px;
    }
    .sa-section-head {
        display: flex; align-items: center; justify-content: space-between;
        gap: 8px; flex-wrap: wrap; margin-bottom: 8px;
    }
    .sa-section-head h2 {
        margin: 0; font-size: 12px; font-weight: 800;
        text-transform: uppercase; letter-spacing: .06em; color: var(--ink-3);
    }
    .sa-att-row {
        display: flex; align-items: center; justify-content: space-between;
        gap: 10px; flex-wrap: wrap; font-size: 13px; color: var(--ink);
    }
    .sa-scan-row {
        display: flex; align-items: center; justify-content: space-between;
        gap: 10px; padding: 8px 0; border-top: 1px solid var(--line);
        font-size: 12.5px;
    }
    .sa-scan-row:first-of-type { border-top: 0; padding-top: 2px; }
    .sa-scan-row:last-of-type { padding-bottom: 2px; }

    .sa-foot {
        border-top: 1px solid var(--line);
        background: var(--bg);
        padding: 10px 20px;
        display: flex; justify-content: space-between; align-items: center;
        gap: 10px; flex-wrap: wrap;
        font-size: 12px; color: var(--ink-3);
    }

    @media (max-width: 820px) {
        .sa-specs { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .sa-spec { border-bottom: 1px solid var(--line); }
        .sa-spec:nth-child(2n) { border-right: 0; }
        .sa-spec:last-child { border-bottom: 0; grid-column: span 2; }
    }
    @media (max-width: 560px) {
        .sa-head { padding: 14px 15px; }
        .sa-section, .sa-notice, .sa-foot { padding: 12px 15px; }
        .sa-actions { width: 100%; }
        .sa-actions .btn, .sa-actions form, .sa-actions form .btn { width: 100%; justify-content: center; }
    }
</style>

<nav class="sa-crumb" aria-label="Breadcrumb">
    <a href="{{ route('student.dashboard') }}">Dashboard</a>
    <span aria-hidden="true">/</span>
    <a href="{{ route('student.timetable', ['type' => $canonicalType]) }}">{{ $listHeading }}</a>
    <span aria-hidden="true">/</span>
    <span style="color:var(--ink);font-weight:700">{{ $exam->course_code }}</span>
</nav>

<div class="sa-sheet">
    {{-- Course Heading & Primary Action --}}
    <div class="sa-head">
        <div style="min-width:0;flex:1">
            <div class="sa-meta-line">
                <span class="sa-code">{{ $exam->course_code }}</span>
                <span>&middot;</span>
                <span>{{ $typeLabel }}</span>
                <span>&middot;</span>
                <span style="color:{{ $regIncomplete ? 'var(--amber)' : ($exam->display_status === 'Cancelled' ? 'var(--red)' : 'var(--ink-2)') }}">
                    {{ $regIncomplete ? 'Awaiting Register Confirmation' : ($exam->display_status ?? 'Scheduled') }}
                </span>
            </div>
            <h1 class="sa-title">{{ $exam->course_title ?: 'Course title not assigned yet' }}</h1>
        </div>

        <div class="sa-actions">
            <a class="btn btn-ghost" href="{{ route('student.timetable', ['type' => $canonicalType]) }}">&larr; {{ $listHeading }}</a>
            @if($hasQr)
                <a class="btn btn-primary" href="{{ route('student.exam-access-id.course', ['timetable' => $exam->id]) }}">Open QR Access ID</a>
                <a class="btn btn-ghost" href="{{ route('student.exam-pass.course', ['timetable' => $exam->id]) }}">Print Pass</a>
            @elseif($regIncomplete)
                <span class="chip amber" style="font-size:10.5px">Awaiting Register Confirmation</span>
            @elseif(! $timeAllowed)
                <span class="chip neutral" style="font-size:10.5px">Entry Closed</span>
            @elseif($photoApproved && ! $needsPayment)
                <form method="POST" action="{{ route('student.pass.quick-generate', ['timetable' => $exam->id]) }}" style="margin:0">
                    @csrf
                    <button type="submit" class="btn btn-primary">Generate QR Pass</button>
                </form>
            @elseif($photoApproved && $needsPayment)
                <a class="btn btn-primary" href="{{ route('student.generate-exam-pass') }}">Verify Payment &amp; Generate QR</a>
            @else
                <a class="btn btn-primary" href="{{ route('student.profile') }}">Complete Profile Setup</a>
            @endif
        </div>
    </div>

    {{-- Horizontal Compact Spec Strip --}}
    <div class="sa-specs">
        <div class="sa-spec">
            <span>Date</span>
            <b>{{ $examDate }}</b>
        </div>
        <div class="sa-spec">
            <span>Time{{ $exam->duration_label ? ' & Duration' : '' }}</span>
            <b>{{ $examTime }}@if($exam->duration_label) ({{ $exam->duration_label }})@endif</b>
        </div>
        <div class="sa-spec">
            <span>Venue / Hall</span>
            <b>{{ $exam->venue ?: 'TBA' }}</b>
        </div>
        @if(!empty($exam->examination_title))
        <div class="sa-spec">
            <span>Examination</span>
            <b>{{ $exam->examination_title }}@if(!empty($exam->examination_reference)) ({{ $exam->examination_reference }})@endif</b>
        </div>
        @endif
        <div class="sa-spec">
            <span>Fee Rule</span>
            <b>{{ $exam->payment_label ?? 'Payment required' }}</b>
        </div>
        <div class="sa-spec">
            <span>QR Access ID</span>
            <b>{{ $qrStatus }}</b>
        </div>
    </div>

    @if($blocker)
        <div class="sa-notice">
            <strong>Pass Status:</strong> {{ $blocker }}
            @if(! $photoApproved && ! $regIncomplete)
                <a href="{{ route('student.profile') }}" style="margin-left:6px;font-weight:700;color:var(--navy)">Open Profile &rarr;</a>
            @endif
        </div>
    @endif

    {{-- Attendance & Participation --}}
    <div class="sa-section">
        <div class="sa-section-head">
            <h2>Attendance &amp; Hall Participation</h2>
            <span class="chip {{ $attChip }}" style="font-size:10px">{{ $attLabel }}</span>
        </div>
        <div class="sa-att-row">
            <div>
                @if(!empty($att?->checked_in_at))
                    <b>Checked in {{ \Illuminate\Support\Carbon::parse($att->checked_in_at)->timezone(\App\Services\AssessmentTimeService::TIMEZONE)->format('D, d M Y · H:i') }}</b>
                    <span style="color:var(--ink-3)"> &middot; {{ ($att->checkin_method ?? 'qr_scan') === 'assisted' ? 'Assisted check-in' : 'QR verification' }}</span>
                @else
                    <span style="color:var(--ink-3)">No entrance check-in recorded for this assessment yet.</span>
                @endif
            </div>
            @if(!empty($att?->submitted_at))
                <span style="font-size:12px;font-weight:700;color:var(--emerald)">
                    Submitted {{ \Illuminate\Support\Carbon::parse($att->submitted_at)->timezone(\App\Services\AssessmentTimeService::TIMEZONE)->format('d M Y · H:i') }}
                </span>
            @endif
        </div>
    </div>

    {{-- Verification Scans --}}
    <div class="sa-section">
        <div class="sa-section-head">
            <h2>Verification Scans for {{ $exam->course_code }}</h2>
            <span style="font-size:11px;font-weight:700;color:var(--ink-4)">{{ $examScans->count() }} recorded</span>
        </div>
        @forelse($examScans as $sc)
            @php
                $dec = strtoupper((string) ($sc->decision ?? ''));
                $sChip = $dec === 'APPROVED' ? 'emerald' : ($dec === 'DUPLICATE' ? 'amber' : 'red');
            @endphp
            <div class="sa-scan-row">
                <div style="min-width:0">
                    <b>{{ $dec === 'DUPLICATE' ? 'Repeated scan recorded' : ($sc->examiner_name ?? $sc->examiner_username ?? 'Exam Verifier') }}</b>
                    <span class="mono" style="margin-left:8px;font-size:11.5px;color:var(--ink-3)">{{ \Illuminate\Support\Carbon::parse($sc->timestamp)->timezone(config('app.timezone'))->format('d M Y, H:i:s') }}</span>
                </div>
                <div style="display:flex;align-items:center;gap:8px;flex-shrink:0">
                    <span class="chip {{ $sChip }}" style="font-size:10px">{{ $dec === 'DUPLICATE' ? 'Repeated' : $dec }}</span>
                    <a class="btn btn-ghost" style="min-height:28px;padding:0 10px;font-size:11.5px;border-radius:7px" href="{{ route('student.scans.show', $sc->log_id) }}">Details</a>
                </div>
            </div>
        @empty
            <p style="margin:0;font-size:12.5px;color:var(--ink-3)">No entrance or departure scan records for {{ $exam->course_code }} yet.</p>
        @endforelse
    </div>

    <div class="sa-foot">
        <span>Doors open 30 minutes prior. Single-use QR pass bound strictly to {{ $exam->course_code }}.</span>
        <a href="{{ route('student.instructions') }}" style="color:var(--navy);font-weight:700;text-decoration:none;white-space:nowrap">Hall Rules &rarr;</a>
    </div>
</div>
@endsection
