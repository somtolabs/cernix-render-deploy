@extends('layouts.student-portal')

@section('title', 'Generate QR Pass')

@section('student-content')
<style>
    .gp-flow { display: grid; gap: 18px; }

    /* Institutional Summary Strip */
    .gp-strip {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(128px, 1fr));
        border: 1px solid var(--line);
        border-radius: var(--stu-r-md);
        overflow: hidden;
        background: var(--bg-2);
        box-shadow: var(--stu-shadow-1);
    }
    .gp-strip-cell {
        padding: 13px 14px;
        border-right: 1px solid var(--line);
        border-bottom: 1px solid var(--line);
        min-width: 0;
    }
    .gp-strip-cell:last-child { border-right: 0; }
    .gp-strip-label {
        display: block;
        color: var(--ink-4);
        font-size: 9.5px;
        font-weight: 800;
        letter-spacing: .1em;
        text-transform: uppercase;
    }
    .gp-strip-value {
        display: block;
        margin-top: 5px;
        font-size: 13.5px;
        font-weight: 700;
        color: var(--ink);
        overflow-wrap: break-word;
    }

    /* Notice Banners */
    .gp-notice {
        padding: 13px 16px;
        border: 1px solid var(--stu-navy-line);
        border-left: 3px solid var(--navy);
        background: var(--stu-navy-wash);
        border-radius: var(--stu-r-sm);
        line-height: 1.5;
    }
    .gp-notice strong { display: block; font-size: 13px; font-weight: 800; margin-bottom: 2px; color: var(--ink); }
    .gp-notice p { margin: 0; font-size: 12.5px; color: var(--ink-3); }
    .gp-notice.success { border-color: var(--stu-emerald-line); border-left-color: var(--emerald); background: var(--stu-emerald-wash); }
    .gp-notice.success strong { color: var(--emerald); }
    .gp-notice.error { border-color: var(--stu-red-line); border-left-color: var(--red); background: var(--stu-red-wash); }
    .gp-notice.error strong { color: var(--red); }

    /* Filter Toolbar */
    .gp-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
    }
    .gp-filter-pills {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }
    .gp-filter-btn {
        appearance: none;
        border: 1px solid var(--line-2);
        background: var(--bg-2);
        color: var(--ink-2);
        font-size: 12px;
        font-weight: 700;
        padding: 6px 12px;
        border-radius: 999px;
        cursor: pointer;
        transition: all .14s ease;
    }
    .gp-filter-btn:hover { border-color: var(--navy); color: var(--navy); }
    .gp-filter-btn.is-active {
        background: var(--navy);
        border-color: var(--navy);
        color: #ffffff;
    }

    /* Grouped Examination Arrangement Container */
    .gp-exam-group {
        background: var(--bg-2);
        border: 1px solid var(--line);
        border-top: 3px solid var(--navy);
        border-radius: var(--stu-r);
        box-shadow: var(--stu-shadow-2);
        overflow: hidden;
    }
    .gp-exam-group.is-standalone {
        border-top-color: var(--line-2);
    }
    .gp-exam-head {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 12px 18px;
        align-items: start;
        padding: 16px 20px;
        background: var(--bg);
        border-bottom: 1px solid var(--line);
    }
    .gp-exam-eyebrow {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: .09em;
        text-transform: uppercase;
        color: var(--ink-3);
    }
    .gp-exam-ref {
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        font-size: 10.5px;
        font-weight: 700;
        color: var(--navy);
        background: var(--stu-navy-wash);
        border: 1px solid var(--stu-navy-line);
        padding: 1px 7px;
        border-radius: 5px;
        letter-spacing: .02em;
    }
    .gp-exam-title {
        margin: 4px 0 0;
        font-size: 17px;
        font-weight: 800;
        color: var(--ink);
        letter-spacing: -.02em;
        line-height: 1.25;
        overflow-wrap: anywhere;
    }
    .gp-exam-sub {
        margin-top: 4px;
        font-size: 12px;
        color: var(--ink-3);
        display: flex;
        flex-wrap: wrap;
        gap: 4px 10px;
    }
    .gp-exam-payzone {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 5px;
        text-align: right;
    }
    .gp-exam-clearance {
        padding: 11px 20px;
        border-bottom: 1px solid var(--line);
        font-size: 12.5px;
        line-height: 1.48;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
    }
    .gp-exam-clearance.is-cleared {
        background: rgba(85, 117, 101, .08);
        color: var(--ink-2);
    }
    .gp-exam-clearance.is-pending {
        background: rgba(138, 117, 85, .08);
        color: var(--ink-2);
    }
    .gp-exam-clearance.is-free {
        background: rgba(51, 71, 95, .04);
        color: var(--ink-3);
    }

    /* Course Paper Rows */
    .gp-paper-list { display: grid; }
    .gp-paper-row {
        position: relative;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 12px 18px;
        align-items: center;
        padding: 16px 20px;
        border-bottom: 1px solid var(--line);
        background: var(--bg-2);
        transition: background .14s ease;
    }
    .gp-paper-row:last-child { border-bottom: 0; }
    .gp-paper-row:hover { background: rgba(245, 245, 242, .55); }
    .gp-paper-row::before {
        content: '';
        position: absolute;
        left: 0;
        top: 12px;
        bottom: 12px;
        width: 3px;
        border-radius: 0 3px 3px 0;
        background: var(--line-2);
    }
    .gp-paper-row.state-ready::before { background: var(--emerald); }
    .gp-paper-row.state-eligible::before { background: var(--navy); }
    .gp-paper-row.state-payment::before { background: var(--amber); }
    .gp-paper-row.state-closed::before { background: var(--ink-4); }
    .gp-paper-row.state-revoked::before { background: var(--red); }

    .gp-paper-main { min-width: 0; }
    .gp-paper-top {
        display: flex;
        align-items: center;
        gap: 7px;
        flex-wrap: wrap;
    }
    .gp-paper-code {
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        font-size: 13px;
        font-weight: 800;
        color: var(--navy);
        letter-spacing: -.01em;
    }
    .gp-paper-title {
        margin: 4px 0 0;
        font-size: 14.5px;
        font-weight: 700;
        color: var(--ink);
        line-height: 1.35;
        overflow-wrap: anywhere;
    }
    .gp-paper-title a { color: inherit; text-decoration: none; }
    .gp-paper-title a:hover { color: var(--navy); text-decoration: underline; text-underline-offset: 2px; }

    .gp-paper-facts {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 5px 14px;
        margin-top: 8px;
        font-size: 12px;
        color: var(--ink-3);
        line-height: 1.45;
    }
    .gp-fact-label {
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .05em;
        color: var(--ink-4);
        margin-right: 4px;
    }
    .gp-paper-note {
        margin-top: 8px;
        padding: 7px 11px;
        border-radius: var(--stu-r-sm);
        border-left: 2.5px solid var(--amber);
        background: var(--stu-amber-wash);
        font-size: 12px;
        color: var(--ink-2);
        line-height: 1.45;
    }
    .gp-paper-note.is-danger {
        border-left-color: var(--red);
        background: var(--stu-red-wash);
        color: var(--red);
    }
    .gp-paper-note.is-muted {
        border-left-color: var(--ink-4);
        background: var(--bg);
        color: var(--ink-3);
    }

    .gp-paper-side {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 8px;
        min-width: 170px;
    }
    .gp-paper-actions {
        display: flex;
        align-items: center;
        gap: 7px;
        flex-wrap: wrap;
        justify-content: flex-end;
    }
    .gp-paper-actions .btn {
        min-height: 36px;
        padding: 0 14px;
        font-size: 12.5px;
        border-radius: 9px;
        white-space: nowrap;
    }

    /* Examination-level RRR Verification Form */
    .gp-rrr-panel {
        padding: 18px 20px;
        border-top: 1px solid var(--line);
        background: rgba(245, 245, 242, .45);
    }
    .gp-panel-head { padding: 0 0 12px; border-bottom: 1px solid var(--line); }
    .gp-panel-head h3 { margin: 0; font-size: 15.5px; font-weight: 800; color: var(--ink); letter-spacing: -.015em; }
    .gp-panel-head p { margin: 4px 0 0; font-size: 12.5px; color: var(--ink-3); line-height: 1.48; }
    .gp-form { display: grid; gap: 16px; padding-top: 14px; }
    .gp-choice-list {
        display: grid;
        gap: 8px;
    }
    .gp-choice {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        gap: 12px;
        align-items: start;
        padding: 12px 14px;
        border: 1px solid var(--line);
        border-radius: 10px;
        background: var(--bg-2);
        cursor: pointer;
        transition: border-color .14s, background .14s;
    }
    .gp-choice:hover { border-color: var(--navy); }
    .gp-choice:has(input:checked) {
        background: var(--stu-emerald-wash);
        border-color: var(--emerald);
    }
    .gp-choice input { margin-top: 4px; cursor: pointer; }
    .gp-choice-code { font-family: 'JetBrains Mono', ui-monospace, monospace; font-size: 13.5px; font-weight: 800; color: var(--navy); }
    .gp-choice-title { display: block; margin-top: 2px; font-size: 13px; font-weight: 600; color: var(--ink); overflow-wrap: anywhere; }
    .gp-choice-detail { display: block; margin-top: 4px; font-size: 11.5px; color: var(--ink-3); line-height: 1.45; }
    .gp-choice-badge {
        display: inline-flex;
        width: fit-content;
        max-width: 100%;
        margin-top: 6px;
        padding: 2px 8px;
        border-radius: 999px;
        background: rgba(138, 117, 85, .12);
        color: var(--amber);
        font-size: 10.5px;
        font-weight: 800;
    }
    .gp-field-label { display: block; font-size: 12px; font-weight: 800; color: var(--ink-2); margin-bottom: 6px; }
    .gp-input {
        width: 100%;
        min-height: 46px;
        border: 1.5px solid var(--line-2);
        border-radius: 10px;
        padding: 10px 13px;
        background: var(--bg-2);
        color: var(--ink);
        font-size: 15px;
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        transition: border-color .15s, box-shadow .15s;
        outline: none;
    }
    .gp-input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(96,117,142,.12); background: #fff; }
    .gp-hint { margin-top: 6px; font-size: 12px; color: var(--ink-3); line-height: 1.45; }
    .gp-field-error { margin-top: 6px; font-size: 12px; font-weight: 600; color: var(--red); }
    .gp-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .gp-submit-btn[data-loading] { opacity: .72; pointer-events: none; }

    @media (min-width: 720px) {
        .gp-strip { grid-template-columns: repeat(5, minmax(0, 1fr)); }
        .gp-strip-cell { border-bottom: 0; }
    }
    @media (max-width: 720px) {
        .gp-exam-head { grid-template-columns: 1fr; padding: 14px 16px; }
        .gp-exam-payzone { align-items: flex-start; text-align: left; }
        .gp-exam-clearance { padding: 10px 16px; }
        .gp-paper-row { grid-template-columns: 1fr; padding: 14px 16px; }
        .gp-paper-side {
            flex-direction: row;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            min-width: 0;
            padding-top: 10px;
            border-top: 1px dashed var(--line);
            flex-wrap: wrap;
        }
        .gp-paper-actions { justify-content: flex-start; }
        .gp-rrr-panel { padding: 14px 16px; }
    }
    @media (max-width: 500px) {
        .gp-actions .btn, .gp-actions form, .gp-paper-actions, .gp-paper-actions form, .gp-paper-actions .btn { width: 100%; }
        .gp-paper-actions { flex-direction: column; align-items: stretch; }
        .gp-paper-actions .btn { justify-content: center; }
    }
</style>

@php
    $unusedCount = $coursePasses->where('qr_status', 'Generated / Unused')->count();
    $usedCount   = $coursePasses->where('qr_status', 'Used')->count();
    $readyTotal  = $unusedCount + $usedCount;
    $eligibleCount = $coursePasses->filter(fn ($e) => in_array($e->pass_eligibility ?? '', ['eligible', 'payment_required'], true))->count();
    $closedCount   = $coursePasses->filter(fn ($e) => ($e->pass_eligibility ?? '') === 'time_blocked')->count();
    $anyPaymentRequired = $coursePasses->contains(fn ($exam) => (bool) ($exam->payment_required_effective ?? true));
    $anySharedRrr = $coursePasses->contains(fn ($exam) => ! empty($exam->has_shared_exam_rrr));
    $needsManualRrr = (bool) ($anyManualRrrPending ?? false);

    $photoStatus = $student->photo_status ?? 'pending_photo_upload';
    $profileApproved = $photoStatus === 'approved';
    $profileLabel = match($photoStatus) {
        'pending_admin_approval' => 'Pending Approval',
        'approved'               => 'Approved',
        'rejected'               => 'Rejected',
        'flagged'                => 'Flagged',
        default                  => 'Pending Photo Upload',
    };
    $profileMessage = match($photoStatus) {
        'approved' => null,
        'rejected' => $student->photo_rejection_reason
            ? 'Your profile photo was rejected. Reason: ' . $student->photo_rejection_reason
            : 'Your profile photo was rejected. Upload a new passport photo from your profile page.',
        'flagged'  => 'Your profile is flagged for manual review before you can generate an exam pass.',
        default    => 'Your profile is awaiting admin approval before you can generate an exam pass.',
    };

    $paymentSummaryLabel = match (true) {
        ! $anyPaymentRequired => 'Not required',
        ! $needsManualRrr && ($payment || $anySharedRrr) => $payment ? 'Verified' : 'Shared RRR',
        default => 'Pending',
    };

    $primaryManualGroupRendered = false;
@endphp

<div class="stu-head">
    <p class="stu-head-eyebrow">Exam Access &middot; {{ trim(($session->semester ?? '') . ' ' . ($session->academic_year ?? '')) ?: 'Current Session' }}</p>
    <h1>Generate QR Pass</h1>
    <p>{{ $needsManualRrr
        ? 'Enter your Remita RRR for payment-required exams. Once verified for an examination, remaining papers in that arrangement unlock automatically. Payment-free exams can generate a QR pass without an RRR.'
        : ($payment
            ? 'Payment verified. Select any eligible course below to generate or view its QR pass — no additional reference needed.'
            : ($anySharedRrr
                ? 'Examination-level shared Remita RRR is configured for your coordinated papers. Generate each individual course QR Access ID directly below.'
                : 'Payment is not required for your assigned assessments. Generate an individual QR pass for any eligible paper below.')) }}</p>
</div>

<div class="gp-flow">

    {{-- Status Strip --}}
    <div class="gp-strip" role="status" aria-label="Access summary">
        <div class="gp-strip-cell">
            <span class="gp-strip-label">Registration</span>
            <span class="gp-strip-value">Complete</span>
        </div>
        <div class="gp-strip-cell">
            <span class="gp-strip-label">Profile</span>
            <span class="gp-strip-value">{{ $profileLabel }}</span>
        </div>
        <div class="gp-strip-cell">
            <span class="gp-strip-label">Payment</span>
            <span class="gp-strip-value">{{ $paymentSummaryLabel }}</span>
        </div>
        <div class="gp-strip-cell">
            <span class="gp-strip-label">Courses</span>
            <span class="gp-strip-value">{{ $coursePasses->count() }} assigned</span>
        </div>
        <div class="gp-strip-cell">
            <span class="gp-strip-label">Passes Ready</span>
            <span class="gp-strip-value">{{ $readyTotal }} of {{ $coursePasses->count() }}</span>
        </div>
    </div>

    {{-- Feedback Notices --}}
    @if(session('exam_pass_error'))
        <div class="gp-notice error" role="alert">
            <strong>Pass not generated</strong>
            <p>{{ session('exam_pass_error') }}</p>
        </div>
    @elseif(! $profileApproved)
        <div class="gp-notice error" role="alert">
            <strong>Profile approval required</strong>
            <p>{{ $profileMessage }} <a href="{{ route('student.profile') }}" style="color:var(--red);font-weight:700">Go to your profile</a> to review or resubmit your documents.</p>
        </div>
    @elseif(session('status'))
        <div class="gp-notice success" role="status">
            <strong>{{ session('status') }}</strong>
            <p>Your examination paper statuses are updated below.</p>
        </div>
    @endif

    @if($profileApproved && $payment && ! $needsManualRrr && $coursePasses->isNotEmpty())
        <div class="gp-notice success" role="status">
            <strong>Payment verified for this session</strong>
            @if($readyTotal === 0)
                <p>You do not need to enter your RRR again. Generate a QR pass for any assigned course below.</p>
            @else
                <p>{{ $readyTotal }} of {{ $coursePasses->count() }} course {{ $readyTotal === 1 ? 'pass' : 'passes' }} ready. No additional RRR is required.</p>
            @endif
        </div>
    @endif

    @if($coursePasses->isEmpty())
        <div class="stu-empty">
            <span class="stu-empty-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="14" height="13" rx="2"/><path d="M3 8h14M7 2v3M13 2v3"/></svg>
            </span>
            <b>No exam timetable assigned yet</b>
            <span>Your department and level do not have an available paper for this exam session.</span>
        </div>

    @elseif(! $profileApproved)
        <div class="stu-empty">
            <span class="stu-empty-icon" aria-hidden="true">
                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="9" width="12" height="8" rx="2"/><path d="M7 9V6.5a3 3 0 016 0V9"/></svg>
            </span>
            <b>QR generation locked</b>
            <span>Your profile must be approved before you can generate a pass. <a href="{{ route('student.profile') }}" style="color:var(--navy);font-weight:700">Open your profile</a> to check status or resubmit photos.</span>
        </div>

    @else
        {{-- Interactive Overview Filter --}}
        <div class="gp-toolbar">
            <div class="gp-filter-pills" role="tablist" aria-label="Filter examination papers">
                <button type="button" class="gp-filter-btn is-active" data-gp-filter="all">All Papers ({{ $coursePasses->count() }})</button>
                <button type="button" class="gp-filter-btn" data-gp-filter="needs-pass">Needs Pass ({{ $eligibleCount }})</button>
                <button type="button" class="gp-filter-btn" data-gp-filter="ready">Passes Ready ({{ $readyTotal }})</button>
                @if($closedCount > 0)
                    <button type="button" class="gp-filter-btn" data-gp-filter="closed">Window Closed ({{ $closedCount }})</button>
                @endif
            </div>
            <a class="btn btn-ghost" style="min-height:34px;padding:0 12px;font-size:12px;border-radius:8px" href="{{ route('student.dashboard') }}">&larr; Dashboard</a>
        </div>

        {{-- Grouped Examination Arrangements & Standalone Assessments --}}
        @foreach($examinationGroups as $group)
            @php
                $payChip = match($group->payment_state) {
                    'verified_exam', 'verified_session', 'shared_configured', 'not_required' => 'emerald',
                    default => 'amber',
                };
                $payChipLabel = match($group->payment_state) {
                    'verified_exam'     => 'Payment Verified for Examination',
                    'verified_session'  => 'Payment Verified for Session',
                    'shared_configured' => 'Shared RRR Configured',
                    'not_required'      => 'Payment Not Required',
                    default             => 'Payment Required',
                };

                // Separate papers that belong in the verification RRR selector vs inline-action rows
                $manualSelectorPapers = $group->requires_manual_rrr
                    ? $group->papers->filter(fn ($p) => in_array($p->pass_eligibility ?? '', ['payment_required', 'register_incomplete'], true) && empty($p->qr_token))->values()
                    : collect();
                $ledgerPapers = $group->requires_manual_rrr
                    ? $group->papers->reject(fn ($p) => in_array($p->pass_eligibility ?? '', ['payment_required', 'register_incomplete'], true) && empty($p->qr_token))->values()
                    : $group->papers;
            @endphp

            <section class="gp-exam-group {{ $group->is_examination ? '' : 'is-standalone' }}" data-gp-group>
                <header class="gp-exam-head">
                    <div style="min-width:0">
                        <div class="gp-exam-eyebrow">
                            <span>{{ $group->is_examination ? 'Examination Arrangement' : 'Standalone Assessments' }}</span>
                            @if($group->reference_code)
                                <span class="gp-exam-ref">{{ $group->reference_code }}</span>
                            @endif
                        </div>
                        <h2 class="gp-exam-title">{{ $group->title }}</h2>
                        <div class="gp-exam-sub">
                            @if($group->session_label)
                                <span>{{ $group->session_label }}</span>
                                <span aria-hidden="true">&middot;</span>
                            @endif
                            <span>{{ $group->papers_count }} {{ $group->papers_count === 1 ? 'paper' : 'papers' }}</span>
                            <span aria-hidden="true">&middot;</span>
                            <span>{{ $group->ready_count }} {{ $group->ready_count === 1 ? 'pass ready' : 'passes ready' }}</span>
                        </div>
                    </div>
                    <div class="gp-exam-payzone">
                        <span class="chip {{ $payChip }}" style="font-size:10.5px">{{ $payChipLabel }}</span>
                    </div>
                </header>

                @if($group->payment_state === 'shared_configured')
                    <div class="gp-exam-clearance is-cleared">
                        <div>
                            <strong style="color:var(--emerald)">Shared examination payment configured</strong> &mdash;
                            One institutional Remita RRR covers all papers in this examination. No manual RRR entry is required; each paper generates its own individual QR Access ID.
                        </div>
                    </div>
                @elseif(in_array($group->payment_state, ['verified_exam', 'verified_session'], true) && $group->is_examination)
                    <div class="gp-exam-clearance is-cleared">
                        <div>
                            <strong style="color:var(--emerald)">Payment verified for this examination</strong> &mdash;
                            Every eligible course paper under this arrangement is cleared to generate its QR Access ID without entering your RRR again.
                        </div>
                    </div>
                @elseif($group->payment_state === 'not_required')
                    <div class="gp-exam-clearance is-free">
                        <div>
                            <strong style="color:var(--ink-2)">Payment not required</strong> &mdash;
                            Papers in this group do not require Remita fee clearance before pass generation.
                        </div>
                    </div>
                @elseif($group->requires_manual_rrr)
                    <div class="gp-exam-clearance is-pending">
                        <div>
                            <strong style="color:var(--amber)">Single payment clearance required</strong> &mdash;
                            Verify your Remita RRR once for any eligible paper below; every remaining paper under this {{ $group->is_examination ? 'examination' : 'session' }} unlocks automatically.
                        </div>
                    </div>
                @endif

                {{-- Direct Course Paper Ledger (Passes Ready, Shared-RRR/Free/Verified Eligible, Revoked, Register Incomplete, Window Closed) --}}
                @if($ledgerPapers->isNotEmpty())
                    <div class="gp-paper-list" role="list">
                        @foreach($ledgerPapers as $exam)
                            @php
                                $elig = $exam->pass_eligibility ?? 'eligible';
                                $hasQr = $elig === 'ready';
                                $cType = \App\Services\AssessmentTimeService::normalizeType($exam->assessment_type ?? null);
                                $cTypeLabel = match($cType) { 'test' => 'Test', 'makeup' => 'Make-up', default => 'Exam' };
                                $cTypeChip  = match($cType) { 'test' => 'amber', 'makeup' => 'red', default => 'navy' };
                                $ts = $exam->time_status ?? null;

                                $rowClass = match ($elig) {
                                    'ready' => 'state-ready',
                                    'eligible' => 'state-eligible',
                                    'payment_required' => 'state-payment',
                                    'revoked' => 'state-revoked',
                                    default => 'state-closed',
                                };
                                $filterBucket = match ($elig) {
                                    'ready' => 'ready',
                                    'eligible', 'payment_required' => 'needs-pass',
                                    'time_blocked' => 'closed',
                                    default => 'needs-pass',
                                };
                                $qrChipClass = match ($exam->qr_status) {
                                    'Generated / Unused' => 'emerald',
                                    'Used'               => 'amber',
                                    'Unavailable'        => 'red',
                                    default              => ($elig === 'register_incomplete' ? 'amber' : 'neutral'),
                                };
                                $qrChipText = match (true) {
                                    $exam->qr_status !== 'Not Generated' => $exam->qr_status,
                                    $elig === 'register_incomplete'      => 'Awaiting Register',
                                    $elig === 'time_blocked'             => 'Window Closed',
                                    default                              => 'QR not generated',
                                };
                            @endphp
                            <article class="gp-paper-row {{ $rowClass }}" role="listitem" data-gp-item="{{ $filterBucket }}">
                                <div class="gp-paper-main">
                                    <div class="gp-paper-top">
                                        <span class="gp-paper-code">{{ $exam->course_code }}</span>
                                        <span class="chip {{ $cTypeChip }}" style="font-size:9.5px;padding:2px 7px">{{ $cTypeLabel }}</span>
                                        @if($ts)
                                            <span class="chip {{ $ts->isInProgress() || $ts->isEarlyScanning() ? 'emerald' : ($ts->isLateScanning() ? 'amber' : ($ts->isCancelled() ? 'red' : 'neutral')) }}" style="font-size:9.5px;padding:2px 7px">
                                                {{ $ts->isLateScanning() ? 'Departure Grace · Entry Closed' : $ts->label }}
                                            </span>
                                        @endif
                                    </div>
                                    <h3 class="gp-paper-title">
                                        <a href="{{ route('student.assessments.show', ['timetable' => $exam->id]) }}">{{ $exam->course_title ?: 'Course title not assigned yet' }}</a>
                                    </h3>
                                    <div class="gp-paper-facts">
                                        <span><span class="gp-fact-label">Date</span>{{ \Illuminate\Support\Carbon::parse($exam->exam_date, \App\Services\AssessmentTimeService::TIMEZONE)->format('D, d M Y') }}</span>
                                        <span><span class="gp-fact-label">Time</span>{{ substr($exam->start_time, 0, 5) }}{{ $exam->end_time ? ' – ' . substr($exam->end_time, 0, 5) : '' }}@if(!empty($exam->duration_label)) ({{ $exam->duration_label }})@endif WAT</span>
                                        <span><span class="gp-fact-label">Venue</span>{{ $exam->venue ?: 'Hall not assigned yet' }}</span>
                                        @if(!empty($exam->examiner_name))
                                            <span><span class="gp-fact-label">Examiner</span>{{ $exam->examiner_name }}</span>
                                        @endif
                                        <span><span class="gp-fact-label">Payment</span>{{ $exam->payment_label }}</span>
                                    </div>
                                    @if(!empty($exam->pass_block_reason) && ! $hasQr)
                                        <div class="gp-paper-note {{ $elig === 'revoked' ? 'is-danger' : ($elig === 'time_blocked' ? 'is-muted' : '') }}">
                                            {{ $exam->pass_block_reason }}
                                        </div>
                                    @endif
                                </div>

                                <div class="gp-paper-side">
                                    <span class="chip {{ $qrChipClass }}" style="font-size:10px;padding:3px 9px">{{ $qrChipText }}</span>
                                    <div class="gp-paper-actions">
                                        @if($hasQr)
                                            <a class="btn btn-primary" href="{{ route('student.exam-access-id.course', ['timetable' => $exam->id]) }}">View Course QR</a>
                                            <a class="btn btn-ghost" href="{{ route('student.exam-pass.course', ['timetable' => $exam->id]) }}">Print</a>
                                        @elseif($elig === 'eligible')
                                            <form method="POST" action="{{ route('student.generate-exam-pass.store') }}" class="gp-inline-form" style="margin:0">
                                                @csrf
                                                <input type="hidden" name="timetable_id" value="{{ $exam->id }}">
                                                <button class="btn btn-primary" type="submit">Generate Pass</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif

                {{-- Examination-level RRR Verification Form (only shown when this group still requires manual RRR) --}}
                @if($manualSelectorPapers->isNotEmpty())
                    @php
                        $isPrimaryForm = ! $primaryManualGroupRendered;
                        $primaryManualGroupRendered = true;
                        $firstEligiblePaper = $manualSelectorPapers->first(fn ($p) => ($p->pass_eligibility ?? '') === 'payment_required');
                    @endphp
                    <div class="gp-rrr-panel" data-gp-item="needs-pass">
                        <div class="gp-panel-head">
                            <h3>Select a course and confirm payment</h3>
                            <p>Choose a course paper below and enter your Remita RRR once for this {{ $group->is_examination ? 'examination' : 'session' }}. Confirmed passes unlock sibling papers automatically.</p>
                        </div>

                        <form method="POST" action="{{ route('student.generate-exam-pass.store') }}" class="gp-form" @if($isPrimaryForm) id="gpForm" @endif>
                            @csrf
                            <div>
                                <span class="gp-field-label">Assigned Course</span>
                                <div class="gp-choice-list">
                                    @foreach($manualSelectorPapers as $exam)
                                        @php
                                            $cType = \App\Services\AssessmentTimeService::normalizeType($exam->assessment_type ?? null);
                                            $cTypeLabel = match($cType) { 'test' => 'Test', 'makeup' => 'Make-up', default => 'Exam' };
                                            $cTypeChip  = match($cType) { 'test' => 'amber', 'makeup' => 'red', default => 'navy' };
                                            $isIncomplete = !empty($exam->register_incomplete);
                                            $shouldCheck = ! $isIncomplete && (
                                                (string) old('timetable_id') === (string) $exam->id
                                                || (old('timetable_id') === null && $firstEligiblePaper && (int) $firstEligiblePaper->id === (int) $exam->id)
                                            );
                                        @endphp
                                        <label class="gp-choice" style="{{ $isIncomplete ? 'opacity:.65;cursor:not-allowed' : '' }}">
                                            <input type="radio" name="timetable_id" value="{{ $exam->id }}"
                                                data-payment-required="{{ ($exam->payment_required_effective ?? true) ? '1' : '0' }}"
                                                data-shared-rrr="{{ !empty($exam->has_shared_exam_rrr) ? '1' : '0' }}"
                                                @disabled($isIncomplete)
                                                @checked($shouldCheck) required>
                                            <div>
                                                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:2px">
                                                    <span class="gp-choice-code">{{ $exam->course_code }}</span>
                                                    <span class="chip {{ $cTypeChip }}" style="font-size:9.5px;padding:1px 6px">{{ $cTypeLabel }}</span>
                                                    @if(!empty($exam->examination_reference))
                                                        <span class="mono" style="font-size:10px;color:var(--ink-4)">{{ $exam->examination_reference }}</span>
                                                    @endif
                                                </div>
                                                <span class="gp-choice-title">{{ $exam->course_title ?: 'Course title not assigned yet' }}</span>
                                                <span class="gp-choice-detail">
                                                    {{ \Illuminate\Support\Carbon::parse($exam->exam_date, \App\Services\AssessmentTimeService::TIMEZONE)->format('D, d M Y') }} &middot;
                                                    {{ substr($exam->start_time, 0, 5) }}{{ $exam->end_time ? ' – ' . substr($exam->end_time, 0, 5) : '' }} WAT &middot;
                                                    {{ $exam->venue ?: 'Hall not assigned yet' }}
                                                    @if(!empty($exam->examiner_name)) &middot; Examiner: {{ $exam->examiner_name }} @endif
                                                </span>
                                                @if($isIncomplete)
                                                    <span class="gp-choice-badge">Awaiting register confirmation by admin</span>
                                                @else
                                                    <span class="gp-choice-badge">{{ $exam->payment_label ?? 'Payment required' }} &middot; QR not generated</span>
                                                @endif
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                                @error('timetable_id')
                                    <p class="gp-field-error">{{ $message }}</p>
                                @enderror
                            </div>

                            <div>
                                <label for="{{ $isPrimaryForm ? 'rrr_number' : 'rrr_number_' . $group->key }}" class="gp-field-label">Remita RRR / Payment Reference</label>
                                <input id="{{ $isPrimaryForm ? 'rrr_number' : 'rrr_number_' . $group->key }}"
                                    name="rrr_number"
                                    type="text"
                                    autocomplete="off"
                                    class="gp-input"
                                    placeholder="{{ \App\Support\DepartmentFees::isDemoMode() ? 'TEST-DEMO' : 'e.g. 280001234567' }}"
                                    value="{{ old('rrr_number') }}">
                                <p class="gp-hint">Verified once for this {{ $group->is_examination ? 'examination arrangement' : 'exam session' }}. Individual QR Access IDs are still issued separately per paper.</p>
                                @if(! session('exam_pass_error'))
                                    @error('rrr_number')<p class="gp-field-error">{{ $message }}</p>@enderror
                                @endif
                            </div>

                            <div class="gp-actions">
                                <button class="btn btn-primary gp-submit-btn" type="submit" @if($isPrimaryForm) id="gpSubmitBtn" @endif>
                                    <span class="gp-btn-label" @if($isPrimaryForm) id="gpBtnLabel" @endif>Generate QR Pass</span>
                                    <span class="dots gp-btn-dots" @if($isPrimaryForm) id="gpBtnLoading" @endif hidden aria-hidden="true"><span></span><span></span><span></span></span>
                                </button>
                                <a class="btn btn-ghost" href="{{ route('student.dashboard') }}">Back to Dashboard</a>
                            </div>
                        </form>
                    </div>
                @endif
            </section>
        @endforeach
    @endif
</div>
@endsection

@push('student-scripts')
<script>
    (function () {
        // Filter pills across groups & rows
        var filterBtns = Array.prototype.slice.call(document.querySelectorAll('[data-gp-filter]'));
        var groups = Array.prototype.slice.call(document.querySelectorAll('[data-gp-group]'));
        filterBtns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var target = btn.getAttribute('data-gp-filter');
                filterBtns.forEach(function (b) { b.classList.toggle('is-active', b === btn); });
                groups.forEach(function (g) {
                    var items = Array.prototype.slice.call(g.querySelectorAll('[data-gp-item]'));
                    if (items.length === 0) return;
                    var visibleInGroup = 0;
                    items.forEach(function (el) {
                        var match = target === 'all' || el.getAttribute('data-gp-item') === target;
                        el.style.display = match ? '' : 'none';
                        if (match) visibleInGroup++;
                    });
                    g.style.display = (target === 'all' || visibleInGroup > 0) ? '' : 'none';
                });
            });
        });

        // Form submission loading states
        document.querySelectorAll('.gp-form').forEach(function (form) {
            var btn = form.querySelector('.gp-submit-btn');
            var lbl = form.querySelector('.gp-btn-label');
            var dots = form.querySelector('.gp-btn-dots');
            if (!btn) return;
            var radios = Array.prototype.slice.call(form.querySelectorAll('input[name="timetable_id"]'));
            var enabled = radios.filter(function (r) { return !r.disabled; });
            if (enabled.length > 0 && !enabled.some(function (r) { return r.checked; })) {
                enabled[0].checked = true;
            }
            if (enabled.length === 0) {
                btn.disabled = true;
                if (lbl) lbl.textContent = 'Awaiting Register Confirmation';
            }
            form.addEventListener('submit', function () {
                btn.setAttribute('data-loading', '1');
                btn.disabled = true;
                if (lbl) lbl.textContent = 'Verifying…';
                if (dots) dots.hidden = false;
            });
        });
    })();
</script>
@endpush
