@php
    $assignedExam   = $passExam ?? $nextExam;
    $regIncomplete  = !empty($assignedExam?->register_incomplete);
    $rawStatus      = strtoupper((string) ($token->status ?? 'UNAVAILABLE'));
    $tsCard         = $assignedExam?->time_status ?? null;
    $entryExpired   = $rawStatus === 'UNUSED' && ($tsCard?->hasElapsed() ?? false);
    $status         = $regIncomplete ? 'AWAITING_REGISTER' : ($entryExpired ? 'EXPIRED_WINDOW' : $rawStatus);

    $statusLabel = match ($status) {
        'AWAITING_REGISTER' => 'Awaiting Register Confirmation',
        'EXPIRED_WINDOW'    => 'Entry Window Ended',
        'UNUSED'            => 'Valid for Entry',
        'USED'              => 'Used · Scanned',
        'REVOKED'           => 'Revoked',
        default             => 'Unavailable',
    };
    $statusChip = match ($status) {
        'AWAITING_REGISTER', 'EXPIRED_WINDOW' => 'amber',
        'UNUSED'                              => 'emerald',
        'USED'                                => 'amber',
        'REVOKED'                             => 'red',
        default                               => 'neutral',
    };
    $statusHint = match ($status) {
        'AWAITING_REGISTER' => 'Department register is awaiting administrative confirmation. Credential activates once confirmed.',
        'EXPIRED_WINDOW'    => 'This paper’s scheduled examination window has ended. Unused passes cannot be used after hall entry closes.',
        'UNUSED'            => 'Present this single-use credential with full screen brightness at the examination hall entrance.',
        'USED'              => 'Credential already verified at entrance' . (!empty($token?->used_at) ? ' (' . \Illuminate\Support\Carbon::parse($token->used_at)->timezone(\App\Services\AssessmentTimeService::TIMEZONE)->format('d M Y, H:i') . ')' : '') . '. Retain open for script submission check if applicable.',
        'REVOKED'           => 'Revoked by administrator — invalid for hall entry. Contact the examination office.',
        default             => 'Credential currently unavailable for verification.',
    };

    $sessionValue  = trim(($session->semester ?? '') . ' ' . ($session->academic_year ?? ''));
    $issuedAt      = $token?->issued_at
        ? \Illuminate\Support\Carbon::parse($token->issued_at)->timezone(config('app.timezone'))->format('d M Y, H:i')
        : '—';
    $examDate = $assignedExam?->exam_date
        ? \Illuminate\Support\Carbon::parse($assignedExam->exam_date)->format('D, d M Y')
        : 'Date not assigned';
    $examTime = $assignedExam?->start_time
        ? substr($assignedExam->start_time, 0, 5)
            . ($assignedExam?->end_time ? ' – ' . substr($assignedExam->end_time, 0, 5) : '')
        : 'Time not assigned';

    $durationLabel = '';
    if (!empty($assignedExam?->start_time) && !empty($assignedExam?->end_time)) {
        try {
            $sT = \Illuminate\Support\Carbon::parse('2000-01-01 ' . $assignedExam->start_time);
            $eT = \Illuminate\Support\Carbon::parse('2000-01-01 ' . $assignedExam->end_time);
            if ($eT->greaterThan($sT)) {
                $mins = $sT->diffInMinutes($eT);
                $hrs  = intdiv($mins, 60);
                $rem  = $mins % 60;
                $durationLabel = ($hrs > 0 ? $hrs . 'h' : '') . ($rem > 0 ? ($hrs > 0 ? ' ' : '') . $rem . 'm' : '');
            }
        } catch (\Throwable $e) {
            $durationLabel = '';
        }
    }

    $assessmentType  = \App\Services\AssessmentTimeService::normalizeType($assignedExam?->assessment_type ?? null);
    $assessmentLabel = match($assessmentType) { 'test' => 'In-Semester Test', 'makeup' => 'Make-up Examination', default => 'Regular Examination' };
    $isPhotoVerified = ($student->photo_status ?? '') === 'approved';
    $refCode         = strtoupper(substr(($token->public_id ?? $token->token_id ?? $student->matric_no ?? 'PASS'), -10));
@endphp

<style>
    /* Minimal A4-proportioned Examination Credential Document (210 : 297 ratio) */
    .qp-doc {
        width: 100%;
        max-width: 560px;
        margin: 0 auto;
        background: #ffffff;
        border: 1px solid var(--line-2, #d7d4c8);
        border-top: 3px solid var(--navy, #33475f);
        border-radius: 6px;
        color: var(--ink, #222a33);
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        overflow: hidden;
    }

    @media (min-width: 620px) {
        .qp-doc {
            display: flex;
            flex-direction: column;
            min-height: 740px;
        }
        .qp-doc-body {
            flex: 1;
            display: flex;
            flex-direction: column;
        }
    }

    /* Clean institutional letterhead */
    .qp-mast {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        padding: 16px 22px;
        border-bottom: 1px solid var(--line, #e6e4dc);
    }
    .qp-mast-brand { display: flex; align-items: center; gap: 10px; min-width: 0; }
    .qp-mast-text { min-width: 0; }
    .qp-mast-inst {
        display: block;
        font-size: 13px;
        font-weight: 800;
        color: var(--ink, #222a33);
        letter-spacing: -0.01em;
        line-height: 1.2;
        overflow-wrap: anywhere;
    }
    .qp-mast-sub {
        display: block;
        margin-top: 2px;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: var(--ink-3, #6f7882);
    }
    .qp-mast-right {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .qp-serial {
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        font-size: 10.5px;
        font-weight: 700;
        color: var(--ink-3, #6f7882);
        letter-spacing: 0.04em;
    }

    /* Candidate strip */
    .qp-candidate {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        gap: 14px;
        align-items: center;
        padding: 16px 22px;
        border-bottom: 1px solid var(--line, #e6e4dc);
    }
    .qp-candidate .cernix-passport-photo {
        width: 68px !important;
        height: 68px !important;
        border-radius: 8px !important;
        font-size: 20px !important;
    }
    .qp-id-name {
        margin: 0;
        font-size: 16px;
        font-weight: 700;
        color: var(--ink, #222a33);
        line-height: 1.25;
        overflow-wrap: anywhere;
    }
    .qp-id-line {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        margin-top: 3px;
    }
    .qp-id-matric {
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        font-size: 12.5px;
        font-weight: 700;
        color: var(--navy, #33475f);
    }
    .qp-id-verified {
        font-size: 10.5px;
        font-weight: 700;
        color: var(--emerald, #557565);
    }
    .qp-id-meta {
        display: block;
        margin-top: 3px;
        font-size: 11.5px;
        color: var(--ink-3, #6f7882);
        line-height: 1.4;
    }

    /* Centered High-Contrast QR Verification Zone */
    .qp-qr-stage {
        padding: 20px 22px;
        border-bottom: 1px solid var(--line, #e6e4dc);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        background: #ffffff;
    }
    @media (min-width: 620px) {
        .qp-qr-stage { flex: 1; padding: 22px; }
    }
    .qp-qr-box {
        width: min(210px, 100%);
        max-width: 100%;
        aspect-ratio: 1 / 1;
        padding: 12px;
        border: 1px solid var(--line-2, #d7d4c8);
        border-radius: 4px;
        background: #ffffff !important;
        display: grid;
        place-items: center;
        box-sizing: border-box;
    }
    .qp-qr-box svg {
        width: 100%;
        height: 100%;
        max-width: 100%;
        max-height: 100%;
        display: block;
    }
    .qp-qr-box.is-disabled svg { opacity: 0.22; }
    .qp-qr-missing { font-size: 12px; color: var(--ink-3); font-weight: 600; }
    .qp-scan-hint {
        margin: 10px 0 0;
        font-size: 11px;
        font-weight: 500;
        color: var(--ink-3, #6f7882);
        line-height: 1.4;
        max-width: 320px;
    }

    /* Assessment & Schedule Table */
    .qp-assess {
        padding: 16px 22px;
        border-bottom: 1px solid var(--line, #e6e4dc);
    }
    .qp-course-head {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 12px;
    }
    .qp-course-title-line {
        font-size: 14.5px;
        font-weight: 700;
        color: var(--ink, #222a33);
        line-height: 1.3;
        overflow-wrap: anywhere;
    }
    .qp-course-code {
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        font-size: 13.5px;
        font-weight: 700;
        color: var(--navy, #33475f);
        margin-right: 6px;
    }
    .qp-course-type {
        font-size: 10.5px;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
        color: var(--ink-3, #6f7882);
        white-space: nowrap;
    }
    .qp-exam-section {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        border-top: 1px solid var(--line, #e6e4dc);
    }
    .qp-spec {
        padding: 9px 10px 9px 0;
        border-bottom: 1px solid var(--line, #e6e4dc);
        min-width: 0;
    }
    .qp-spec:nth-child(2n) { padding-left: 12px; padding-right: 0; border-left: 1px solid var(--line, #e6e4dc); }
    .qp-spec:nth-last-child(-n+2) { border-bottom: 0; padding-bottom: 2px; }
    .qp-detail-label {
        display: block;
        font-size: 9.5px;
        font-weight: 800;
        color: var(--ink-4, #969da4);
        letter-spacing: 0.09em;
        text-transform: uppercase;
    }
    .qp-detail-value {
        display: block;
        margin-top: 2px;
        font-size: 12px;
        font-weight: 700;
        color: var(--ink, #222a33);
        line-height: 1.35;
        overflow-wrap: anywhere;
    }

    /* Footer & verification guidance */
    .qp-foot {
        padding: 12px 22px;
        background: var(--bg, #f5f5f2);
        font-size: 11px;
        color: var(--ink-3, #6f7882);
        line-height: 1.45;
    }
    .qp-foot.is-revoked {
        background: rgba(138, 91, 91, .07);
        color: var(--red, #8a5b5b);
    }
    .qp-foot-meta {
        display: flex;
        justify-content: space-between;
        gap: 8px;
        flex-wrap: wrap;
        margin-top: 6px;
        padding-top: 6px;
        border-top: 1px solid var(--line, #e6e4dc);
        font-size: 10.5px;
        color: var(--ink-4, #969da4);
    }

    @media (max-width: 440px) {
        .qp-mast, .qp-candidate, .qp-qr-stage, .qp-assess, .qp-foot { padding-left: 15px; padding-right: 15px; }
        .qp-candidate .cernix-passport-photo { width: 56px !important; height: 56px !important; font-size: 17px !important; }
        .qp-id-name { font-size: 15px; }
        .qp-qr-box { width: min(192px, 100%); padding: 10px; }
    }

    @media print {
        @page { size: A4 portrait; margin: 12mm; }
        .qp-doc {
            max-width: 186mm;
            min-height: 0;
            border: 1px solid #94a3b8;
            border-top: 3px solid #33475f !important;
            border-radius: 2px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
            break-inside: avoid;
        }
        .qp-qr-stage { padding: 18px; }
        .qp-qr-box { width: 196px; height: 196px; }
    }
</style>

<article id="exam-access-id-card" class="qp-doc" data-qr-pass-version="student-identity-card-v4">

    <header class="qp-mast qr-pass-masthead">
        <div class="qp-mast-brand">
            <x-brand-mark :size="30" tone="light" :alt="$brandingInstitutionName" />
            <div class="qp-mast-text">
                <strong class="qp-mast-inst">{{ $brandingInstitutionName }}</strong>
                <span class="qp-mast-sub">{{ $brandingSystemName }} &middot; Examination Admission Pass</span>
            </div>
        </div>
        <div class="qp-mast-right">
            <span class="qp-serial">REF {{ $refCode }}</span>
            <span class="chip {{ $statusChip }}" style="font-size:10px">{{ $statusLabel }}</span>
        </div>
    </header>

    <div class="qp-doc-body qr-pass-body">
        {{-- Candidate Identity --}}
        <section class="qp-candidate qr-pass-student qr-pass-identity-card" aria-label="Candidate identity">
            <x-student-photo :student="$student" size="profile" />
            <div style="min-width:0">
                <h3 class="qp-id-name">{{ $student->full_name }}</h3>
                <div class="qp-id-line">
                    <span class="qp-id-matric">{{ $student->matric_no }}</span>
                    @if($isPhotoVerified)
                        <span class="qp-id-verified">&middot; SAVES Verified</span>
                    @else
                        <span style="font-size:10.5px;font-weight:700;color:var(--amber)">&middot; Identity Pending</span>
                    @endif
                </div>
                <span class="qp-id-meta">
                    {{ $student->dept_name ?? 'Department N/A' }}@if(!empty($student->faculty)) &middot; {{ $student->faculty }}@endif @if($student->level) &middot; {{ $student->level }} Level @endif
                </span>
            </div>
        </section>

        {{-- Center QR Verification Stage --}}
        <section class="qp-qr-stage" aria-label="Verification QR code">
            <div class="qp-qr-section qr-pass-code" style="display:grid;place-items:center;width:100%">
                <div class="qp-qr-box {{ in_array($status, ['REVOKED', 'AWAITING_REGISTER', 'EXPIRED_WINDOW'], true) ? 'is-disabled' : '' }}">
                    @if($qrSvg && $status !== 'AWAITING_REGISTER')
                        {!! $qrSvg !!}
                    @elseif($status === 'AWAITING_REGISTER')
                        <div class="qp-qr-missing">Awaiting register confirmation</div>
                    @else
                        <div class="qp-qr-missing">QR unavailable</div>
                    @endif
                </div>
                <p class="qp-scan-hint">
                    @if($status === 'UNUSED')
                        Present unobstructed at the hall gate for invigilator scan.
                    @elseif($status === 'EXPIRED_WINDOW')
                        Scheduled entry window has concluded for this course paper.
                    @elseif($status === 'USED')
                        Already verified at gate &middot; keep available for script submission.
                    @elseif($status === 'REVOKED')
                        Pass revoked &middot; not valid for entry.
                    @elseif($status === 'AWAITING_REGISTER')
                        Pass paused until department confirms roster.
                    @else
                        Pass unavailable.
                    @endif
                </p>
            </div>
        </section>

        {{-- Assessment & Schedule --}}
        <section class="qp-assess" aria-label="Assessment details">
            <div class="qp-course-head">
                <div class="qp-course-title-line">
                    <span class="qp-course-code">{{ $assignedExam->course_code ?? 'N/A' }}</span>
                    <span>{{ $assignedExam?->course_title ?: 'Course title not assigned' }}</span>
                </div>
                <span class="qp-course-type">{{ $assessmentLabel }}</span>
            </div>

            <div class="qp-exam-section qr-pass-exam">
                <div class="qp-spec">
                    <span class="qp-detail-label">Date</span>
                    <span class="qp-detail-value">{{ $examDate }}</span>
                </div>
                <div class="qp-spec">
                    <span class="qp-detail-label">Time{{ $durationLabel ? ' & Duration' : '' }}</span>
                    <span class="qp-detail-value">{{ $examTime }}@if($durationLabel) ({{ $durationLabel }})@endif</span>
                </div>
                <div class="qp-spec">
                    <span class="qp-detail-label">Venue / Hall</span>
                    <span class="qp-detail-value">{{ $assignedExam?->venue ?: 'TBA' }}</span>
                </div>
                <div class="qp-spec">
                    <span class="qp-detail-label">Academic Session</span>
                    <span class="qp-detail-value">{{ $sessionValue ?: '—' }}</span>
                </div>
                @if(!empty($assignedExam?->examiner_name))
                <div class="qp-spec" style="grid-column:span {{ !empty($assignedExam?->examination_title) ? '1' : '2' }};border-left:0;padding-left:0">
                    <span class="qp-detail-label">Assigned Examiner</span>
                    <span class="qp-detail-value">{{ $assignedExam->examiner_name }}</span>
                </div>
                @endif
                @if(!empty($assignedExam?->examination_title))
                <div class="qp-spec" style="{{ !empty($assignedExam?->examiner_name) ? '' : 'grid-column:span 2;border-left:0;padding-left:0;' }}border-bottom:0">
                    <span class="qp-detail-label">Examination Arrangement</span>
                    <span class="qp-detail-value">{{ $assignedExam->examination_title }}@if(!empty($assignedExam->examination_reference)) ({{ $assignedExam->examination_reference }})@endif</span>
                </div>
                @endif
            </div>
        </section>
    </div>

    <footer class="qp-foot {{ $status === 'REVOKED' ? 'is-revoked' : '' }}">
        <div>{{ $statusHint }}</div>
        <div class="qp-foot-meta">
            <span>Issued {{ $issuedAt }}</span>
            <span>Valid only for {{ $assignedExam->course_code ?? 'this paper' }} &middot; Single-use encrypted credential</span>
        </div>
    </footer>

</article>
