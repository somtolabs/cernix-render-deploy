@php
    $isEditing = isset($editEntry) && $editEntry;
    $effectiveType = old(
        'assessment_type',
        $editEntry->assessment_type ?? ($typeFilter ?: 'exam')
    );
    $effectiveTypeLabel = match ($effectiveType) {
        'test' => 'In-Semester Test',
        'makeup' => 'Make-up Examination',
        default => 'Regular Examination',
    };
    $defaultSessionId = old('exam_session_id', $editEntry->exam_session_id ?? ($activeSession->session_id ?? ($sessions->first()->session_id ?? '')));
    $defaultEnrollmentMode = old('enrollment_mode', $effectiveType === 'makeup' ? 'csv' : 'all');
    $selectedPaymentRule = old(
        'payment_required',
        $isEditing
            ? (($editEntry->payment_required ?? null) === null ? 'inherit' : ((int) $editEntry->payment_required === 1 ? '1' : '0'))
            : 'inherit'
    );
@endphp

<section class="tt-panel {{ (!$isEditing && !$hasFormErrors) ? 'collapsed' : '' }}" id="createSchedulePanel">
    <div class="tt-panel-head" id="createPanelToggle">
        <div class="tt-panel-head-left">
            <div class="tt-panel-icon" aria-hidden="true">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
            </div>
            <div>
                <h2>{{ $isEditing ? 'Assessment Configuration' : 'Schedule ' . $effectiveTypeLabel }}</h2>
                <p>
                    @if($isEditing)
                        Update academic scope, timing, hall venue, or assigned invigilator.
                    @elseif($effectiveType === 'makeup')
                        Configure a targeted make-up assessment. Make-ups are always fee-exempt and normally enrol specific students.
                    @elseif($effectiveType === 'test')
                        Configure an in-semester continuous assessment test. Tests are always fee-exempt.
                    @else
                        Set up a semester examination in three guided steps: scope, schedule &amp; venue, and candidate register.
                    @endif
                </p>
            </div>
        </div>
        <div class="tt-panel-toggle-btn">
            <span class="toggle-text">{{ (!$isEditing && !$hasFormErrors) ? 'Open Setup' : 'Collapse' }}</span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="6 9 12 15 18 9"/>
            </svg>
        </div>
    </div>

    <div class="tt-panel-body">
        {{-- Step progress indicator --}}
        <nav class="tt-stepper" aria-label="Assessment setup steps">
            <button type="button" class="tt-step-btn active" data-tt-step-target="1">
                <span class="tt-step-num">1</span>
                <span class="tt-step-copy">
                    <b>Course &amp; Scope</b>
                    <span>Session, department, course</span>
                </span>
            </button>
            <button type="button" class="tt-step-btn" data-tt-step-target="2">
                <span class="tt-step-num">2</span>
                <span class="tt-step-copy">
                    <b>Time, Venue &amp; Invigilator</b>
                    <span>Date, duration, hall assignment</span>
                </span>
            </button>
            <button type="button" class="tt-step-btn" data-tt-step-target="3">
                <span class="tt-step-num">3</span>
                <span class="tt-step-copy">
                    <b>{{ $isEditing ? 'Policies & Review' : 'Roster & Review' }}</b>
                    <span>{{ $isEditing ? 'Status & verify changes' : 'Candidates & final check' }}</span>
                </span>
            </button>
        </nav>

        <form method="POST"
              action="{{ $isEditing ? route('admin.timetable.update', $editEntry->{$timetableKey}) : route('admin.timetable.store') }}"
              enctype="multipart/form-data"
              id="timetableEntryForm">
            @csrf
            @if($isEditing) @method('PUT') @endif

            {{-- Step 1: Course & Academic Scope --}}
            <div class="tt-step-pane active" data-tt-step-pane="1">
                <div class="tt-form-group">
                    <div class="tt-form-group-head">
                        <span class="tt-form-group-title">Course &amp; Academic Scope</span>
                        <span class="tt-form-group-desc">Fields marked <span style="color:var(--red)">*</span> are required</span>
                    </div>

                    <div class="tt-grid">
                        @if($isExamView && !$isEditing)
                            <input type="hidden" name="assessment_type" value="exam" id="fieldAssessmentType">
                            <div class="tt-field tt-col-12">
                                <div class="tt-context-strip">
                                    <span class="admin-status blue">Regular Examination</span>
                                    <span>Primary semester examination subject to confirmed register enforcement and configured session fee policy.</span>
                                </div>
                            </div>
                        @elseif($isTestView && !$isEditing)
                            <div class="tt-field tt-col-6">
                                <label>Assessment Category <span class="req">*</span></label>
                                <select name="assessment_type" id="fieldAssessmentType">
                                    <option value="test" @selected($effectiveType === 'test')>In-Semester Test (Continuous Assessment)</option>
                                    <option value="makeup" @selected($effectiveType === 'makeup')>Make-up Examination (Targeted Re-sit)</option>
                                </select>
                                <p class="helper" id="typeHelperText">
                                    {{ $effectiveType === 'makeup'
                                        ? 'Fee-exempt targeted assessment. Ideal for carry-over or missed-test rosters.'
                                        : 'Fee-exempt continuous assessment test managed with its own schedule and register.' }}
                                </p>
                            </div>
                        @else
                            <div class="tt-field tt-col-6">
                                <label>Assessment Category <span class="req">*</span></label>
                                <select name="assessment_type" id="fieldAssessmentType">
                                    @foreach(['exam' => 'Regular Examination', 'test' => 'In-Semester Test', 'makeup' => 'Make-up Examination'] as $val => $label)
                                        <option value="{{ $val }}" @selected($effectiveType === $val)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        @php
                            $boundSessionObj = $sessions->firstWhere('session_id', (int) $defaultSessionId) ?? $activeSession ?? $sessions->first();
                        @endphp
                        <div class="tt-field tt-col-6">
                            <label>Academic Session</label>
                            <input type="hidden" name="exam_session_id" id="fieldSessionId" value="{{ $boundSessionObj->session_id ?? $defaultSessionId }}">
                            <div style="min-height:42px;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:0 12px;border:1px solid var(--line);border-radius:9px;background:var(--bg);font-size:13px;font-weight:700;color:var(--ink)">
                                <span>{{ $boundSessionObj ? ($boundSessionObj->semester . ' — ' . $boundSessionObj->academic_year) : 'Not Established' }}</span>
                                <span class="admin-status {{ ($boundSessionObj->is_active ?? false) ? 'green' : 'neutral' }}" style="font-size:10px">{{ ($boundSessionObj->is_active ?? false) ? 'Protected' : 'Historical' }}</span>
                            </div>
                            <p class="helper">Automatically bound and locked to the {{ $isEditing ? 'assessment\'s' : 'established' }} academic session.</p>
                        </div>

                        @if(($hasExaminations ?? false))
                        <div class="tt-field tt-col-6">
                            <label>Examination Arrangement <span style="font-weight:600;text-transform:none;letter-spacing:0;color:var(--ink-4)">Optional</span></label>
                            <select name="examination_id" id="fieldExaminationId">
                                <option value="">Standalone Course Paper</option>
                                @foreach(($allExaminations ?? collect()) as $exGrp)
                                    <option value="{{ $exGrp->id }}" @selected((string)old('examination_id', $editEntry->examination_id ?? '') === (string)$exGrp->id)>
                                        {{ $exGrp->reference_code }} &mdash; {{ $exGrp->title }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="helper">Associate this course paper with an overall examination arrangement (shares payment/RRR settings while keeping schedule and roster independent).</p>
                        </div>
                        @endif

                        <div class="tt-field tt-col-6">
                            <label>Department <span class="req">*</span></label>
                            <select name="department_id" id="fieldDepartmentId" required>
                                @foreach($departments as $department)
                                    <option value="{{ $department->dept_id }}" @selected((string)old('department_id', $editEntry->department_id ?? '') === (string)$department->dept_id)>
                                        {{ $department->dept_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="tt-field tt-col-3">
                            <label>Student Level <span class="req">*</span></label>
                            <select name="level" id="fieldLevel" required>
                                @foreach(['100','200','300','400','500'] as $level)
                                    <option value="{{ $level }}" @selected((string)old('level', $editEntry->level ?? '100') === (string)$level)>{{ $level }} Level</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="tt-field tt-col-3">
                            <label>Course Code <span class="req">*</span></label>
                            <input name="course_code" id="fieldCourseCode" value="{{ old('course_code', $editEntry->course_code ?? '') }}" placeholder="e.g. CSC401" required class="mono" style="text-transform:uppercase">
                            <p class="helper">Course-specific paper code, distinct from examination reference.</p>
                        </div>

                        <div class="tt-field tt-col-6">
                            <label>Paper / Course Title <span style="font-weight:600;text-transform:none;letter-spacing:0;color:var(--ink-4)">Optional</span></label>
                            <input name="course_title" id="fieldCourseTitle" value="{{ old('course_title', $editEntry->course_title ?? '') }}" placeholder="e.g. Artificial Intelligence &amp; Expert Systems">
                        </div>
                    </div>
                </div>

                <div class="tt-step-nav">
                    @if($isEditing)
                        <a class="admin-action ghost" href="{{ route('admin.timetable', $typeFilter ? ['type' => $typeFilter] : []) }}">Cancel</a>
                    @else
                        <button type="button" class="admin-action ghost" id="cancelCreatePanelBtn">Cancel</button>
                    @endif
                    <button type="button" class="admin-action" data-tt-next="2">Continue to Time &amp; Venue &rarr;</button>
                </div>
            </div>

            {{-- Step 2: Date, Time, Venue & Invigilator --}}
            <div class="tt-step-pane" data-tt-step-pane="2">
                <div class="tt-form-group">
                    <div class="tt-form-group-head">
                        <span class="tt-form-group-title">Schedule, Hall &amp; Invigilator</span>
                        <span class="tt-duration-pill" id="liveDurationBadge">Duration: —</span>
                    </div>

                    <div class="tt-grid">
                        <div class="tt-field tt-col-4">
                            <label>{{ $isTestView ? 'Test Date' : 'Assessment Date' }} <span class="req">*</span></label>
                            <input name="exam_date" id="fieldExamDate" value="{{ old('exam_date', $editEntry->exam_date ?? '') }}" type="date" required>
                        </div>

                        <div class="tt-field tt-col-4">
                            <label>Start Time <span class="req">*</span></label>
                            <input name="start_time" id="fieldStartTime" value="{{ old('start_time', isset($editEntry->start_time) ? substr($editEntry->start_time, 0, 5) : '') }}" type="time" required>
                        </div>

                        <div class="tt-field tt-col-4">
                            <label>End Time <span class="req">*</span></label>
                            <input name="end_time" id="fieldEndTime" value="{{ old('end_time', isset($editEntry->end_time) ? substr($editEntry->end_time, 0, 5) : '') }}" type="time" required>
                            <p class="helper" id="timeValidationHint">Scanning opens 30 mins before start and closes 15 mins after end time.</p>
                        </div>

                        <div class="tt-field tt-col-6">
                            <label>Venue / Examination Hall <span class="req">*</span></label>
                            <input name="venue" id="fieldVenue" value="{{ old('venue', $editEntry->venue ?? '') }}" placeholder="e.g. CBT Hall A, Block 3" required>
                        </div>

                        @if($hasExaminerId ?? false)
                        <div class="tt-field tt-col-6">
                            <label>Assigned Examiner <span class="req">*</span></label>
                            <select name="examiner_id" id="fieldExaminerId" required>
                                <option value="">&mdash; Select examiner &mdash;</option>
                                @foreach($examiners as $ex)
                                    <option value="{{ $ex->examiner_id }}" @selected((int)old('examiner_id', $editEntry->examiner_id ?? 0) === (int)$ex->examiner_id)>
                                        {{ $ex->full_name }} ({{ $ex->username }})
                                    </option>
                                @endforeach
                            </select>
                            <p class="helper">Only this assigned examiner can start scanning and verify candidates for this hall.</p>
                        </div>
                        @endif
                    </div>

                    {{-- Progressive disclosure for operational overrides --}}
                    <details class="tt-advanced-details" @if($isEditing || old('status', 'scheduled') !== 'scheduled' || $selectedPaymentRule !== 'inherit') open @endif>
                        <summary>Additional Verification &amp; Fee Settings</summary>
                        <div class="tt-grid" style="margin-top:12px">
                            <div class="tt-field tt-col-6">
                                <label>Operational Status</label>
                                <select name="status" id="fieldStatus">
                                    @foreach(['scheduled' => 'Scheduled (Default)', 'active' => 'Active (Scanning Live)', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $status => $slabel)
                                        <option value="{{ $status }}" @selected(old('status', $editEntry->status ?? 'scheduled') === $status)>{{ $slabel }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="tt-field tt-col-6" id="paymentRuleWrap">
                                <label>Payment Clearance Rule</label>
                                <select name="payment_required" id="fieldPaymentRule">
                                    <option value="inherit" @selected($selectedPaymentRule === 'inherit')>Inherit session default ({{ $defaultExamPaymentRequired ? 'required' : 'not required' }})</option>
                                    <option value="1" @selected($selectedPaymentRule === '1')>Strict &mdash; Fee receipt required</option>
                                    <option value="0" @selected($selectedPaymentRule === '0')>Exempt &mdash; No payment required</option>
                                </select>
                                <p class="helper" id="paymentExemptHint" style="{{ in_array($effectiveType, ['test', 'makeup'], true) ? '' : 'display:none' }}">
                                    Tests and make-up assessments are automatically exempt from payment checks regardless of override.
                                </p>
                            </div>
                        </div>
                    </details>
                </div>

                <div class="tt-step-nav">
                    <button type="button" class="admin-action ghost" data-tt-prev="1">&larr; Back</button>
                    <button type="button" class="admin-action" data-tt-next="3">Continue to {{ $isEditing ? 'Review' : 'Roster & Review' }} &rarr;</button>
                </div>
            </div>

            {{-- Step 3: Roster Mode & Final Configuration Review --}}
            <div class="tt-step-pane" data-tt-step-pane="3">
                @if(!$isEditing)
                <div class="tt-form-group" style="margin-bottom:16px">
                    <div class="tt-form-group-head">
                        <span class="tt-form-group-title">Candidate Roster Setup</span>
                        <span class="tt-form-group-desc">Choose how eligible candidates will be populated</span>
                    </div>

                    <div class="tt-mode-grid">
                        <label class="tt-mode-card {{ $defaultEnrollmentMode === 'all' ? 'selected' : '' }}" id="modeAllCard">
                            <div class="tt-mode-header">
                                <input type="radio" name="enrollment_mode" value="all" id="modeAllRadio" @checked($defaultEnrollmentMode === 'all')>
                                <span class="tt-mode-title">All Cohort Students</span>
                            </div>
                            <p class="tt-mode-desc">Pre-load registered students matching this department and level, ready for review.</p>
                        </label>

                        <label class="tt-mode-card {{ $defaultEnrollmentMode === 'csv' ? 'selected' : '' }}" id="modeCsvCard">
                            <div class="tt-mode-header">
                                <input type="radio" name="enrollment_mode" value="csv" id="modeCsvRadio" @checked($defaultEnrollmentMode === 'csv')>
                                <span class="tt-mode-title">Upload CSV Roster</span>
                            </div>
                            <p class="tt-mode-desc">Best for carry-over, elective, or targeted make-up candidates. Previews registry matches.</p>
                        </label>

                        <label class="tt-mode-card {{ $defaultEnrollmentMode === 'manual' ? 'selected' : '' }}" id="modeManualCard">
                            <div class="tt-mode-header">
                                <input type="radio" name="enrollment_mode" value="manual" id="modeManualRadio" @checked($defaultEnrollmentMode === 'manual')>
                                <span class="tt-mode-title">Configure Later</span>
                            </div>
                            <p class="tt-mode-desc">Save schedule first, then enrol individual matric numbers on the assessment screen.</p>
                        </label>
                    </div>

                    <div id="confirmRegisterNowWrap" style="display:{{ $defaultEnrollmentMode === 'all' ? 'block' : 'none' }};margin-top:12px;padding:11px 14px;border:1px solid var(--line);border-radius:10px;background:#fff">
                        <label style="display:flex;align-items:flex-start;gap:9px;cursor:pointer;font-size:12.5px;color:var(--ink);font-weight:600;margin:0">
                            <input type="checkbox" name="confirm_register" value="1" id="confirmRegisterNow" style="margin-top:2px;accent-color:var(--emerald)" @checked(old('confirm_register', $defaultEnrollmentMode === 'all' ? '1' : ''))>
                            <span>
                                Confirm assessment register immediately after creating
                                <span style="display:block;font-size:11.5px;font-weight:400;color:var(--ink-3);margin-top:2px">When enabled, loaded cohort students can generate QR passes immediately. You can still reopen or edit the register anytime.</span>
                            </span>
                        </label>
                    </div>

                    <div id="createRosterCsvWrap" style="display:{{ $defaultEnrollmentMode === 'csv' ? 'block' : 'none' }};margin-top:14px">
                        <x-file-uploader
                            name="roster_csv"
                            id="createRosterCsvInput"
                            accept=".csv,text/csv"
                            maxSizeMb="5"
                            label="Upload Candidate Roster CSV"
                            help="Upload CSV with student matriculation numbers"
                            subHelp="Format: One matric number per line. Optional header: <code>matric_no</code> or <code>matric_number</code>"
                            compact="true"
                        />
                    </div>
                </div>
                @endif

                {{-- Pre-submit Configuration Summary --}}
                <div class="tt-review-box">
                    <div class="tt-review-head">
                        <b>Configuration Review</b>
                        <span>Confirm details before {{ $isEditing ? 'saving changes' : 'creating this assessment' }}</span>
                    </div>
                    <div class="tt-review-grid">
                        <div><span>Assessment</span><b id="revCourse">&mdash;</b></div>
                        <div><span>Category</span><b id="revType">&mdash;</b></div>
                        <div><span>Cohort</span><b id="revCohort">&mdash;</b></div>
                        <div><span>Date &amp; Time</span><b id="revTiming">&mdash;</b></div>
                        <div><span>Hall / Venue</span><b id="revVenue">&mdash;</b></div>
                        <div><span>Invigilator</span><b id="revExaminer">&mdash;</b></div>
                    </div>
                </div>

                <div class="tt-step-nav">
                    <button type="button" class="admin-action ghost" data-tt-prev="2">&larr; Back</button>
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                        @if($isEditing)
                            <a class="admin-action ghost" href="{{ route('admin.timetable', $typeFilter ? ['type' => $typeFilter] : []) }}">Cancel</a>
                        @endif
                        <button class="admin-action" type="submit">
                            {{ $isEditing ? 'Save Assessment Changes' : 'Create Timetable Entry' }}
                        </button>
                        <x-loading-state preset="general" inline="true" />
                    </div>
                </div>
            </div>
        </form>
    </div>
</section>
