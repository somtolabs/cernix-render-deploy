@php
    $defaultSessionId = old('exam_session_id', $activeSession->session_id ?? ($sessions->first()->session_id ?? ''));
    $multiType = old('assessment_type', $typeFilter ?: 'exam');
@endphp

<section class="tt-panel collapsed" id="createExaminationPanel">
    <div class="tt-panel-head" id="examCreatePanelToggle">
        <div class="tt-panel-head-left">
            <div class="tt-panel-icon" aria-hidden="true">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h10"/><circle cx="19" cy="18" r="3"/>
                </svg>
            </div>
            <div>
                <h2>Create Examination Arrangement &amp; Papers</h2>
                <p>Configure shared overall examination settings once (reference code, optional Remita RRR or fee configuration, and defaults), then add independent examination papers.</p>
            </div>
        </div>
        <div class="tt-panel-toggle-btn">
            <span class="toggle-text">Create Examination</span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="6 9 12 15 18 9"/>
            </svg>
        </div>
    </div>

    <div class="tt-panel-body">
        <div class="tt-context-strip" style="margin-bottom:16px">
            <span class="admin-status blue">Identifier Separation</span>
            <span><b>Examination Reference</b> groups an overall sitting (e.g. <code class="mono">2026-1ST-EXAM</code>), while each row below has its own distinct <b>Course Code</b> (e.g. <code class="mono">CSC401</code>) and candidate roster.</span>
        </div>

        <form method="POST" action="{{ route('admin.examinations.store') }}" id="multiExamForm">
            @csrf

            <div class="tt-form-group" style="margin-bottom:16px">
                <div class="tt-form-group-head">
                    <span class="tt-form-group-title">1. Examination Arrangement Details</span>
                    <span class="tt-form-group-desc">Parent grouping metadata</span>
                </div>
                <div class="tt-grid">
                    @php
                        $boundCreateSess = $activeSession ?? $sessions->firstWhere('session_id', (int) $defaultSessionId) ?? $sessions->first();
                    @endphp
                    <div class="tt-field tt-col-4">
                        <label>Academic Session</label>
                        <input type="hidden" name="exam_session_id" value="{{ $boundCreateSess->session_id ?? $defaultSessionId }}">
                        <div style="min-height:42px;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:0 12px;border:1px solid var(--line);border-radius:9px;background:var(--bg);font-size:13px;font-weight:700;color:var(--ink)">
                            <span>{{ $boundCreateSess ? ($boundCreateSess->semester . ' — ' . $boundCreateSess->academic_year) : 'Not Established' }}</span>
                            <span class="admin-status green" style="font-size:10px">Protected</span>
                        </div>
                    </div>
                    <div class="tt-field tt-col-4">
                        <label>Assessment Category <span class="req">*</span></label>
                        <select name="assessment_type">
                            @foreach(['exam' => 'Regular Examination', 'test' => 'In-Semester Test', 'makeup' => 'Make-up Examination'] as $val => $lbl)
                                <option value="{{ $val }}" @selected($multiType === $val)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="tt-field tt-col-4">
                        <label>Examination Reference <span class="req">*</span></label>
                        <input name="reference_code" class="mono" placeholder="e.g. EXM-2026-S1" value="{{ old('reference_code') }}" required style="text-transform:uppercase">
                    </div>
                    <div class="tt-field tt-col-6">
                        <label>Examination Title <span class="req">*</span></label>
                        <input name="title" placeholder="e.g. 2026 First Semester Examination" value="{{ old('title') }}" required>
                    </div>
                    <div class="tt-field tt-col-6">
                        <label>Description <span style="font-weight:600;text-transform:none;letter-spacing:0;color:var(--ink-4)">Optional</span></label>
                        <input name="description" placeholder="Coordinated examination diet notes..." value="{{ old('description') }}">
                    </div>
                </div>
            </div>

            <div class="tt-form-group" style="margin-bottom:16px">
                <div class="tt-form-group-head">
                    <span class="tt-form-group-title">2. Shared Payment &amp; Remita Configuration (Overall Examination)</span>
                    <span class="tt-form-group-desc">Entered once here and inherited by papers unless overridden</span>
                </div>
                <div class="tt-grid">
                    <div class="tt-field tt-col-3">
                        <label>Fee Clearance Policy</label>
                        <select name="payment_required">
                            <option value="inherit" @selected(old('payment_required', 'inherit') === 'inherit')>Follow Category Policy</option>
                            <option value="1" @selected(old('payment_required') === '1')>Payment Required Across Papers</option>
                            <option value="0" @selected(old('payment_required') === '0')>Payment Not Required</option>
                        </select>
                    </div>
                    <div class="tt-field tt-col-4">
                        <label>Shared Remita RRR / Fee Reference <span style="font-weight:600;text-transform:none;letter-spacing:0;color:var(--ink-4)">Optional</span></label>
                        <input name="shared_rrr_reference" class="mono" value="{{ old('shared_rrr_reference') }}" placeholder="e.g. TEST-DEMO or shared RRR" style="text-transform:uppercase">
                    </div>
                    <div class="tt-field tt-col-3">
                        <label>Remita Service Type ID <span style="font-weight:600;text-transform:none;letter-spacing:0;color:var(--ink-4)">Optional</span></label>
                        <input name="remita_service_type_id" class="mono" value="{{ old('remita_service_type_id') }}" placeholder="Bursary service ID">
                    </div>
                    <div class="tt-field tt-col-2">
                        <label>Expected Fee (₦)</label>
                        <input type="number" step="0.01" min="0" name="expected_fee_amount" value="{{ old('expected_fee_amount') }}" placeholder="Dept default">
                    </div>
                </div>
            </div>

            <div class="tt-form-group" style="margin-bottom:16px">
                <div class="tt-form-group-head">
                    <span class="tt-form-group-title">3. Parent Schedule Defaults (Optional — Inherited Unless Overridden Per Paper)</span>
                    <span class="tt-form-group-desc">Leave blank if each paper varies</span>
                </div>
                <div class="tt-grid">
                    <div class="tt-field tt-col-4">
                        <label>Default Department</label>
                        <select name="default_department_id" id="exDefDept">
                            <option value="">Specify per course</option>
                            @foreach($departments as $dept)
                                <option value="{{ $dept->dept_id }}" @selected((string)old('default_department_id') === (string)$dept->dept_id)>{{ $dept->dept_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="tt-field tt-col-2">
                        <label>Default Level</label>
                        <select name="default_level" id="exDefLevel">
                            <option value="">Per course</option>
                            @foreach(['100','200','300','400','500'] as $lvl)
                                <option value="{{ $lvl }}" @selected((string)old('default_level') === (string)$lvl)>{{ $lvl }} Level</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="tt-field tt-col-3">
                        <label>Default Venue</label>
                        <input name="default_venue" id="exDefVenue" value="{{ old('default_venue') }}" placeholder="e.g. CBT Hall A">
                    </div>
                    <div class="tt-field tt-col-3">
                        <label>Default Date</label>
                        <input type="date" name="default_exam_date" id="exDefDate" value="{{ old('default_exam_date') }}">
                    </div>
                    <div class="tt-field tt-col-3">
                        <label>Default Start Time</label>
                        <input type="time" name="default_start_time" id="exDefStart" value="{{ old('default_start_time') }}">
                    </div>
                    <div class="tt-field tt-col-3">
                        <label>Default End Time</label>
                        <input type="time" name="default_end_time" id="exDefEnd" value="{{ old('default_end_time') }}">
                    </div>
                    @if($hasExaminerId ?? false)
                    <div class="tt-field tt-col-6">
                        <label>Default Invigilator</label>
                        <select name="default_examiner_id" id="exDefExaminer">
                            <option value="">Specify per course</option>
                            @foreach($examiners as $ex)
                                <option value="{{ $ex->examiner_id }}" @selected((string)old('default_examiner_id') === (string)$ex->examiner_id)>{{ $ex->full_name }} ({{ $ex->username }})</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                </div>
            </div>

            <div class="tt-form-group" style="margin-bottom:16px">
                <div class="tt-form-group-head">
                    <span class="tt-form-group-title">4. Examination Papers (Course Assessments)</span>
                    <button type="button" class="admin-action ghost" id="addExamCourseRowBtn" style="min-height:30px;padding:0 10px;font-size:11.5px">+ Add Another Paper</button>
                </div>
                <div id="multiExamCoursesList" style="display:grid;gap:12px">
                    <div class="multi-course-item" data-idx="0" style="padding:12px;border:1px solid var(--line);border-radius:10px;background:var(--bg)">
                        <div class="tt-grid">
                            <div class="tt-field tt-col-3">
                                <label>Course Code</label>
                                <input name="courses[0][course_code]" class="mono" placeholder="e.g. CSC401" style="text-transform:uppercase">
                            </div>
                            <div class="tt-field tt-col-5">
                                <label>Course Title</label>
                                <input name="courses[0][course_title]" placeholder="Paper title">
                            </div>
                            <div class="tt-field tt-col-4">
                                <label>Department (or Inherit)</label>
                                <select name="courses[0][department_id]">
                                    <option value="">Use parent default</option>
                                    @foreach($departments as $dept)
                                        <option value="{{ $dept->dept_id }}">{{ $dept->dept_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="tt-field tt-col-2">
                                <label>Level</label>
                                <select name="courses[0][level]">
                                    <option value="">Default</option>
                                    @foreach(['100','200','300','400','500'] as $lvl)
                                        <option value="{{ $lvl }}">{{ $lvl }}L</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="tt-field tt-col-3">
                                <label>Date (or Inherit)</label>
                                <input type="date" name="courses[0][exam_date]">
                            </div>
                            <div class="tt-field tt-col-2">
                                <label>Start</label>
                                <input type="time" name="courses[0][start_time]">
                            </div>
                            <div class="tt-field tt-col-2">
                                <label>End</label>
                                <input type="time" name="courses[0][end_time]">
                            </div>
                            <div class="tt-field tt-col-3">
                                <label>Venue (or Inherit)</label>
                                <input name="courses[0][venue]" placeholder="Parent default">
                            </div>
                            @if($hasExaminerId ?? false)
                            <div class="tt-field tt-col-4">
                                <label>Examiner (or Inherit)</label>
                                <select name="courses[0][examiner_id]">
                                    <option value="">Use parent default</option>
                                    @foreach($examiners as $ex)
                                        <option value="{{ $ex->examiner_id }}">{{ $ex->full_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @endif
                            <div class="tt-field tt-col-4">
                                <label>Initial Roster</label>
                                <select name="courses[0][enrollment_mode]">
                                    <option value="all">Load Dept/Level Cohort</option>
                                    <option value="manual" selected>Enrol Later / Custom Roster</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div style="display:flex;gap:10px;flex-wrap:wrap">
                <button type="submit" class="admin-action">Save Examination &amp; Courses</button>
                <button type="button" class="admin-action ghost" id="cancelExamCreateBtn">Cancel</button>
            </div>
        </form>
    </div>
</section>
