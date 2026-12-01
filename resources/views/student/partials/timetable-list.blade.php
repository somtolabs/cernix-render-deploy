@php
    $visibleTimetable   = isset($limit) ? $timetable->take($limit) : $timetable;
    $passLookup         = collect($coursePasses ?? [])->keyBy('id');
    $photoStatusForList = $student->photo_status ?? 'pending_photo_upload';
    $canAccessQrList    = $photoStatusForList === 'approved';
    $hasPaymentList     = (bool) ($payment ?? null);
@endphp

<style>
    /* Compact Institutional Assessment Ledger — minimalistic, scannable, aligned */
    .tt-ledger {
        background: var(--bg-2);
        border: 1px solid var(--line);
        border-radius: 12px;
        overflow: hidden;
    }
    .tt-row {
        position: relative;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 10px 16px;
        align-items: center;
        padding: 13px 16px;
        border-bottom: 1px solid var(--line);
        transition: background .12s ease;
    }
    .tt-row:last-child { border-bottom: 0; }
    .tt-row:hover { background: var(--bg); }
    .tt-row.is-ready::before {
        content: '';
        position: absolute;
        left: 0;
        top: 10px;
        bottom: 10px;
        width: 3px;
        border-radius: 0 2px 2px 0;
        background: var(--emerald);
    }
    .tt-row.is-blocked { background: rgba(245, 245, 242, .45); }

    .tt-row-main { min-width: 0; }
    .tt-row-titleline {
        display: flex;
        align-items: baseline;
        gap: 8px;
        flex-wrap: wrap;
        line-height: 1.3;
    }
    .tt-code {
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        font-size: 12px;
        font-weight: 700;
        color: var(--navy);
        flex-shrink: 0;
    }
    .tt-title {
        margin: 0;
        font-size: 14.5px;
        font-weight: 700;
        color: var(--ink);
        letter-spacing: -0.015em;
        overflow-wrap: anywhere;
    }
    .tt-title a { color: inherit; text-decoration: none; }
    .tt-title a:hover { color: var(--navy); text-decoration: underline; text-underline-offset: 2px; }
    .tt-type-txt {
        font-size: 10.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--ink-4);
    }

    .tt-meta {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 4px 12px;
        margin-top: 5px;
        font-size: 12px;
        color: var(--ink-3);
        line-height: 1.4;
    }
    .tt-meta-dot::before { content: '·'; margin-right: 12px; color: var(--line-2); }
    .tt-att-inline { font-weight: 700; font-size: 11.5px; }
    .tt-att-inline.emerald { color: var(--emerald); }
    .tt-att-inline.amber { color: var(--amber); }

    .tt-reason {
        margin-top: 7px;
        padding: 6px 10px;
        border-left: 2px solid var(--amber);
        background: var(--stu-amber-wash);
        font-size: 11.5px;
        color: var(--ink-2);
        line-height: 1.45;
        border-radius: 0 6px 6px 0;
    }

    .tt-side {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 8px;
        flex-wrap: wrap;
        flex-shrink: 0;
    }
    .tt-side .btn {
        min-height: 32px;
        padding: 0 12px;
        font-size: 12px;
        border-radius: 8px;
    }
    .tt-side .chip {
        font-size: 10px;
        padding: 3px 8px;
    }

    @media (max-width: 720px) {
        .tt-row {
            grid-template-columns: 1fr;
            gap: 9px;
            padding: 13px 14px;
        }
        .tt-side {
            justify-content: flex-start;
            padding-top: 6px;
            border-top: 1px dashed var(--line);
        }
        .tt-meta-dot::before { display: none; }
    }
    @media (max-width: 380px) {
        .tt-row { padding: 12px; }
        .tt-title { font-size: 14px; }
    }
</style>

@if($visibleTimetable->count())
    @php
        $stuGroups = isset($limit)
            ? [['title' => null, 'items' => $visibleTimetable, 'collapsible' => false]]
            : [
                ['title' => 'Current & Upcoming Assessments', 'items' => $visibleTimetable->filter(fn ($e) => $e->time_status?->isActiveOrUpcoming() ?? true)->values(), 'collapsible' => false],
                ['title' => 'Recently Completed', 'items' => $visibleTimetable->filter(fn ($e) => $e->time_status?->isRecentlyCompleted() ?? false)->values(), 'collapsible' => false],
                ['title' => 'Previous / Historical Assessments', 'items' => $visibleTimetable->filter(fn ($e) => ($e->time_status?->isOldHistorical() ?? false) || ($e->time_status?->isCancelled() ?? false))->values(), 'collapsible' => true],
            ];
    @endphp
    @foreach($stuGroups as $sg)
        @if($sg['items']->isEmpty()) @continue @endif
        @if($sg['collapsible'])
            <details style="margin-top:16px;border:1px solid var(--line);border-radius:12px;background:var(--bg);padding:10px 12px">
                <summary style="font-size:12.5px;font-weight:800;color:var(--ink-2);cursor:pointer;list-style:none;display:flex;justify-content:space-between;align-items:center">
                    <span>{{ $sg['title'] }} ({{ $sg['items']->count() }})</span>
                    <span style="font-size:11px;color:var(--ink-3);font-weight:600">Show / Hide</span>
                </summary>
                <div class="tt-ledger" role="list" style="margin-top:10px">
        @else
            @if($sg['title'])
                <h2 style="font-size:11px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-3);margin:14px 0 8px">{{ $sg['title'] }} ({{ $sg['items']->count() }})</h2>
            @endif
            <div class="tt-ledger" role="list">
        @endif
        @php $currentExamHeading = null; @endphp
        @foreach($sg['items'] as $exam)
            @php
                $examGrpTitle = !empty($exam->examination_title)
                    ? ($exam->examination_title . (!empty($exam->examination_reference) ? ' (' . $exam->examination_reference . ')' : ''))
                    : null;
            @endphp
            @if($examGrpTitle && $examGrpTitle !== $currentExamHeading)
                @php $currentExamHeading = $examGrpTitle; @endphp
                <div style="padding:8px 16px;background:var(--bg);border-bottom:1px solid var(--line);font-size:11px;font-weight:800;color:var(--navy);letter-spacing:.04em;text-transform:uppercase">
                    Examination &middot; {{ $examGrpTitle }}
                </div>
            @elseif(!$examGrpTitle && $currentExamHeading !== null)
                @php $currentExamHeading = null; @endphp
            @endif
            @php
                $canonicalType = \App\Services\AssessmentTimeService::normalizeType($exam->assessment_type ?? null);
                $typeLabel     = match($canonicalType) { 'test' => 'Test', 'makeup' => 'Make-up', default => 'Exam' };
                $statusLabel   = $exam->display_status ?? 'Upcoming';

                $pass       = $passLookup->get($exam->id);
                $qrStatus   = $pass->qr_status ?? 'Not Generated';
                $hasQr      = $pass && $pass->qr_token && in_array($qrStatus, ['Generated / Unused', 'Used'], true);
                $paymentReq = $pass ? ($pass->payment_required_effective ?? true) : true;
                $attRecord  = $pass?->attendance_record ?? null;
                $durationLbl= $pass?->duration_label ?? null;

                $needsPayment = $paymentReq && ! ($pass?->payment_cleared ?? ($hasPaymentList || ! empty($pass?->has_shared_exam_rrr)));
                $timeAllowedList = (bool) ($pass?->pass_time_allowed ?? true);
                $blockedReason = null;
                if (! $canAccessQrList) {
                    $blockedReason = match ($photoStatusForList) {
                        'rejected' => 'Resubmit your photos before accessing this pass.',
                        'flagged'  => 'Profile under review. Access unlocks once cleared.',
                        'pending_admin_approval' => 'Waiting for admin approval of your identity photos.',
                        default    => 'Complete identity verification to unlock this pass.',
                    };
                } elseif (! $hasQr && ! empty($exam->register_incomplete)) {
                    $blockedReason = 'Assessment register has not been confirmed by the examination office yet. Pass generation unlocks once confirmed.';
                } elseif (! $hasQr && ! $timeAllowedList) {
                    $blockedReason = $pass?->pass_time_block_reason ?? 'QR pass generation is closed for this schedule window.';
                } elseif (! $hasQr && $needsPayment) {
                    $blockedReason = 'Session payment confirmation is required before pass generation.';
                }

                $badgeText = match(true) {
                    $hasQr && $qrStatus === 'Used' => 'Pass Used',
                    $hasQr                         => 'Pass Ready',
                    !empty($exam->register_incomplete) => 'Awaiting Register Confirmation',
                    $blockedReason !== null        => 'Action Required',
                    default                        => 'No Pass',
                };
                $badgeClass = match(true) {
                    $hasQr && $qrStatus === 'Used' => 'amber',
                    $hasQr                         => 'emerald',
                    !empty($exam->register_incomplete) || $blockedReason !== null => 'amber',
                    default                        => 'neutral',
                };
            @endphp
            <article class="tt-row {{ $hasQr ? 'is-ready' : '' }} {{ $blockedReason ? 'is-blocked' : '' }}" role="listitem">
                <div class="tt-row-main">
                    <div class="tt-row-titleline">
                        <span class="tt-code">{{ $exam->course_code }}</span>
                        <span class="tt-type-txt">{{ $typeLabel }}</span>
                        <h3 class="tt-title">
                            <a href="{{ route('student.assessments.show', ['timetable' => $exam->id]) }}">{{ $exam->course_title ?: 'Course title not assigned yet' }}</a>
                        </h3>
                    </div>

                    <div class="tt-meta">
                        <span>{{ \Illuminate\Support\Carbon::parse($exam->exam_date, \App\Services\AssessmentTimeService::TIMEZONE)->format('D, d M Y') }}</span>
                        <span class="tt-meta-dot">{{ substr($exam->start_time, 0, 5) }}{{ $exam->end_time ? ' – ' . substr($exam->end_time, 0, 5) : '' }}@if($durationLbl) ({{ $durationLbl }})@endif</span>
                        <span class="tt-meta-dot">{{ $exam->venue ?: 'Venue TBA' }}</span>
                        @php
                            $tsList = $exam->time_status ?? null;
                            $timeMsg = $tsList?->relative_label ?? $statusLabel;
                            $timeColor = match (true) {
                                $tsList?->isInProgress(), $tsList?->isEarlyScanning() => 'var(--emerald)',
                                $tsList?->isLateScanning() => 'var(--amber)',
                                $tsList?->isCancelled() || $tsList?->isInvalidSchedule() => 'var(--red)',
                                $tsList?->isHistorical() => 'var(--ink-4)',
                                default => 'var(--navy)',
                            };
                        @endphp
                        @if($timeMsg)
                            <span class="tt-meta-dot" style="font-weight:700;color:{{ $timeColor }}">{{ $timeMsg }}</span>
                        @endif
                        @if($attRecord && ($attRecord->status ?? '') === 'submitted')
                            <span class="tt-att-inline emerald tt-meta-dot">Submitted</span>
                        @elseif($attRecord && ($attRecord->status ?? '') === 'checked_in')
                            <span class="tt-att-inline amber tt-meta-dot">{{ $tsList?->hasElapsed() ? 'Was Writing (No Exit)' : 'Checked In' }}</span>
                        @endif
                    </div>

                    @if($blockedReason)
                        <div class="tt-reason">
                            {{ $blockedReason }}
                            @if(str_contains(strtolower($blockedReason), 'photo') || str_contains(strtolower($blockedReason), 'identity') || str_contains(strtolower($blockedReason), 'selfie'))
                                <a href="{{ route('student.profile') }}" style="margin-left:6px;font-weight:700;color:var(--navy);text-decoration:underline;white-space:nowrap">Open Profile &rarr;</a>
                            @endif
                        </div>
                    @endif
                </div>

                <div class="tt-side">
                    <span class="chip {{ $badgeClass }}">{{ $badgeText }}</span>
                    <a class="btn btn-ghost" href="{{ route('student.assessments.show', ['timetable' => $exam->id]) }}">Details</a>
                    @if($hasQr)
                        <a class="btn btn-primary" href="{{ route('student.exam-access-id.course', ['timetable' => $exam->id]) }}">View Pass</a>
                    @elseif($canAccessQrList && empty($exam->register_incomplete) && $timeAllowedList && ! $needsPayment)
                        <form method="POST" action="{{ route('student.pass.quick-generate', ['timetable' => $exam->id]) }}" style="margin:0">
                            @csrf
                            <button type="submit" class="btn btn-primary">Generate Pass</button>
                        </form>
                    @elseif($canAccessQrList && empty($exam->register_incomplete) && $timeAllowedList && $needsPayment)
                        <a class="btn btn-primary" href="{{ route('student.generate-exam-pass') }}">Verify Payment</a>
                    @endif
                </div>
            </article>
        @endforeach
        </div>
        @if($sg['collapsible'])
            </details>
        @endif
    @endforeach
@else
    <div class="stu-empty">
        <span class="stu-empty-icon" aria-hidden="true">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="14" height="13" rx="2"/><path d="M3 8h14M7 2v3M13 2v3"/></svg>
        </span>
        <b>No assessments scheduled yet</b>
        <span>Your timetable will appear here once assigned for your department and level.</span>
    </div>
@endif
