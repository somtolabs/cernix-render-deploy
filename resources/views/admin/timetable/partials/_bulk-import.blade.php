<section class="tt-panel collapsed" id="bulkImportPanel">
    <div class="tt-panel-head" id="importPanelToggle">
        <div class="tt-panel-head-left">
            <div class="tt-panel-icon" style="color:var(--navy);background:rgba(51,71,95,.07)">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                    <polyline points="14 2 14 8 20 8"/>
                    <line x1="16" y1="13" x2="8" y2="13"/>
                    <line x1="16" y1="17" x2="8" y2="17"/>
                </svg>
            </div>
            <div>
                <h2>Bulk Timetable Import (CSV)</h2>
                <p>Upload multiple scheduled courses from a CSV file with instant row validation preview.</p>
            </div>
        </div>
        <div class="tt-panel-toggle-btn">
            <span class="toggle-text">Expand Importer</span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="6 9 12 15 18 9"/>
            </svg>
        </div>
    </div>

    <div class="tt-panel-body">
        <div style="background:var(--bg);border:1px solid var(--line);border-radius:10px;padding:13px 16px;margin-bottom:16px">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;flex-wrap:wrap;gap:8px">
                <span style="font-size:10.5px;font-weight:900;text-transform:uppercase;letter-spacing:.08em;color:var(--ink-3)">Required &amp; Optional CSV Columns</span>
                <span style="font-size:11px;color:var(--ink-4)">UTF-8 CSV &middot; Date format YYYY-MM-DD &middot; 24h HH:MM times</span>
            </div>
            <div style="display:flex;flex-wrap:wrap;gap:6px">
                @foreach(['dept_name', 'level', 'course_code', 'course_title', 'assessment_type', 'exam_date', 'start_time', 'end_time', 'venue'] as $col)
                    <code style="background:#fff;border:1px solid var(--line);border-radius:6px;padding:3px 8px;font-size:11px;font-family:'JetBrains Mono',monospace;color:var(--navy);font-weight:700">{{ $col }}</code>
                @endforeach
            </div>
        </div>

        <form method="POST" action="{{ route('admin.timetable.import') }}" enctype="multipart/form-data" id="csvImportForm">
            @csrf
            <div class="tt-grid" style="margin-bottom:16px">
                <div class="tt-field tt-col-6">
                    <label>Target Exam Session <span class="req">*</span></label>
                    <select name="exam_session_id" required>
                        @foreach($sessions as $session)
                            <option value="{{ $session->session_id }}" @selected(($activeSession->session_id ?? null) == $session->session_id)>
                                {{ $session->semester }} &mdash; {{ $session->academic_year }}@if($session->is_active) (Active)@endif
                            </option>
                        @endforeach
                    </select>
                </div>

                @if($hasExaminerId ?? false)
                <div class="tt-field tt-col-6">
                    <label>Default Invigilator <span class="req">*</span></label>
                    <select name="override_examiner_id" required>
                        <option value="">&mdash; Select examiner for imported rows &mdash;</option>
                        @foreach($examiners as $ex)
                            <option value="{{ $ex->examiner_id }}">{{ $ex->full_name }} ({{ $ex->username }})</option>
                        @endforeach
                    </select>
                </div>
                @endif

                <div class="tt-field tt-col-6">
                    <label>Category Override (Optional)</label>
                    <select name="override_assessment_type">
                        <option value="" @selected(!$typeFilter)>Use type column from CSV</option>
                        <option value="exam" @selected($typeFilter === 'exam')>Regular Examination</option>
                        <option value="test" @selected($typeFilter === 'test')>In-Semester Test</option>
                        <option value="makeup" @selected($typeFilter === 'makeup')>Make-up Examination</option>
                    </select>
                </div>

                <div class="tt-field tt-col-6">
                    <label>Level Override (Optional)</label>
                    <select name="override_level">
                        <option value="">Use level column from CSV</option>
                        @foreach(['100','200','300','400','500'] as $lvl)
                            <option value="{{ $lvl }}">Force all rows to {{ $lvl }} Level</option>
                        @endforeach
                    </select>
                </div>

                <div class="tt-field tt-col-12">
                    <label>Timetable CSV File <span class="req">*</span></label>
                    <x-file-uploader
                        name="csv_file"
                        id="csvFileInput"
                        accept=".csv,text/csv"
                        maxSizeMb="5"
                        label="Drop Timetable CSV"
                        help="Select a CSV spreadsheet exported with the columns above"
                        subHelp="Up to 5 MB"
                        :required="true"
                    />
                </div>
            </div>

            <div id="csvPreviewWrap" style="display:none;margin-top:14px">
                <div class="tt-csv-preview-card">
                    <div class="tt-csv-preview-head">
                        <span>File Preview</span>
                        <span id="csvImportInfo" class="mono" style="color:var(--navy);font-weight:700"></span>
                    </div>
                    <div class="tt-csv-preview-scroll">
                        <table class="tt-csv-table">
                            <thead id="csvPreviewHead"></thead>
                            <tbody id="csvPreviewBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px;padding-top:16px;border-top:1px solid var(--line);margin-top:16px;flex-wrap:wrap">
                <button type="button" class="admin-action ghost" id="cancelImportPanelBtn">Cancel</button>
                <button class="admin-action" type="submit" id="csvImportBtn" disabled>Import Timetable Rows</button>
                <x-loading-state preset="import" inline="true" />
            </div>
        </form>
    </div>
</section>
