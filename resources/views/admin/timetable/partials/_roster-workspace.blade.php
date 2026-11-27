<section class="tt-panel" id="rosterSection">
    <div class="tt-panel-head" style="cursor:default">
        <div class="tt-panel-head-left">
            <div class="tt-panel-icon" style="color:var(--emerald);background:rgba(85,117,101,.08)">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                    <circle cx="9" cy="7" r="4"/>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                </svg>
            </div>
            <div>
                <h2>Candidate Register</h2>
                <p>{{ $rosterCount ?? 0 }} candidate(s) enrolled &mdash; scanning requires a confirmed register.</p>
            </div>
        </div>
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            @if(isset($examAttendanceStats))
                <a class="admin-action ghost" href="{{ route('admin.attendance', ['timetable_id' => $editEntry->{$timetableKey}]) }}">
                    Attendance Log &rarr;
                </a>
            @endif
            @if(($editEntry->register_status ?? 'incomplete') === 'confirmed')
                <span class="admin-status green">Register Confirmed ({{ $rosterCount ?? 0 }})</span>
                <form method="POST" action="{{ route('admin.timetable.roster.unconfirm', $editEntry->{$timetableKey}) }}" style="display:inline">
                    @csrf
                    <button class="admin-action ghost" type="submit" style="color:var(--amber)">Reopen for Review</button>
                </form>
            @else
                <span class="admin-status amber">Register Incomplete</span>
                @if(($rosterCount ?? 0) > 0)
                    <form method="POST" action="{{ route('admin.timetable.roster.confirm', $editEntry->{$timetableKey}) }}" style="display:inline">
                        @csrf
                        <button class="admin-action" type="submit" style="background:var(--emerald)">Confirm Register</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.timetable.roster.populate-cohort', $editEntry->{$timetableKey}) }}" style="display:inline">
                    @csrf
                    <button class="admin-action ghost" type="submit">Load Cohort Candidates</button>
                </form>
            @endif
        </div>
    </div>

    <div class="tt-panel-body">
        @if(($editEntry->register_status ?? 'incomplete') !== 'confirmed')
            <div style="background:rgba(166,118,59,.08);border:1px solid rgba(166,118,59,.28);border-radius:10px;padding:12px 16px;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <div style="min-width:0;flex:1 1 260px">
                    <strong style="display:block;font-size:12.5px;color:var(--amber)">Action Required &mdash; Register Incomplete</strong>
                    <span style="display:block;font-size:12px;color:var(--ink-2);margin-top:2px">
                        @if(($rosterCount ?? 0) === 0)
                            No candidates are enrolled yet. Load the department cohort or add candidates below, then confirm the register so students can generate QR passes.
                        @else
                            {{ $rosterCount }} candidate(s) are loaded, but students cannot generate QR passes or be scanned until you click <strong>Confirm Register</strong>.
                        @endif
                    </span>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;flex-shrink:0">
                    @if(($rosterCount ?? 0) === 0)
                        <form method="POST" action="{{ route('admin.timetable.roster.populate-cohort', $editEntry->{$timetableKey}) }}" style="margin:0">
                            @csrf
                            <button class="admin-action" type="submit">Load Cohort Candidates</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.timetable.roster.confirm', $editEntry->{$timetableKey}) }}" style="margin:0">
                            @csrf
                            <button class="admin-action" type="submit" style="background:var(--emerald)">Confirm Register Now</button>
                        </form>
                    @endif
                </div>
            </div>
        @endif

        {{-- Live Hall Attendance Summary --}}
        @if(isset($examAttendanceStats) && ($examAttendanceStats['checked_in'] > 0 || $examAttendanceStats['submitted'] > 0 || $examAttendanceStats['flagged'] > 0))
            <div style="background:var(--bg);border:1px solid var(--line);border-radius:10px;padding:12px 16px;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                    <span style="font-weight:800;font-size:12px;color:var(--navy)">Live Hall Activity:</span>
                    <span class="admin-status green">{{ $examAttendanceStats['checked_in'] }} Checked In ({{ $examAttendanceStats['checkin_rate'] }}%)</span>
                    <span class="admin-status blue">{{ $examAttendanceStats['submitted'] }} Submitted</span>
                    @if($examAttendanceStats['flagged'] > 0)
                        <span class="admin-status red">{{ $examAttendanceStats['flagged'] }} Flagged</span>
                    @endif
                </div>
                <a class="admin-action ghost" href="{{ route('admin.attendance', ['timetable_id' => $editEntry->{$timetableKey}]) }}">
                    View Full Attendance &rarr;
                </a>
            </div>
        @endif

        {{-- Recent Live Check-Ins --}}
        @if(isset($recentExamScans) && $recentExamScans->count() > 0)
            <div style="margin-bottom:16px;border:1px solid var(--line);border-radius:10px;overflow:hidden">
                <div style="background:var(--bg);padding:9px 14px;border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center">
                    <span style="font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.06em;color:var(--ink-3)">Recent Check-Ins</span>
                    <a href="{{ route('admin.attendance', ['timetable_id' => $editEntry->{$timetableKey}]) }}" style="font-size:12px;color:var(--navy);text-decoration:none;font-weight:700">Attendance Log &rarr;</a>
                </div>
                <div style="max-height:170px;overflow:auto">
                    <table class="cx-table" style="margin:0;font-size:12px;min-width:460px">
                        <thead>
                            <tr style="background:#fff">
                                <th>Matric No</th>
                                <th>Student Name</th>
                                <th>Status</th>
                                <th>Checked In</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($recentExamScans as $scan)
                            <tr>
                                <td class="mono" style="font-weight:700;color:var(--navy)">{{ $scan->matric_no }}</td>
                                <td style="font-weight:600">{{ $scan->full_name ?? 'Official Student' }}</td>
                                <td>
                                    <span class="admin-status {{ $scan->status === 'checked_in' ? 'green' : ($scan->status === 'submitted' ? 'blue' : 'red') }}">
                                        {{ ucfirst(str_replace('_', ' ', $scan->status)) }}
                                    </span>
                                </td>
                                <td style="color:var(--ink-3)">{{ $scan->checked_in_at ? \Carbon\Carbon::parse($scan->checked_in_at)->format('H:i:s') : '—' }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- Candidate Resolution Preview (Session Flash) --}}
        @if(session('roster_preview'))
            @php $preview = session('roster_preview'); @endphp
            <div class="tt-roster-preview-box">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:12px">
                    <div>
                        <h3 style="margin:0;font-size:14px;font-weight:800;color:var(--navy)">Roster CSV Preview</h3>
                        <p style="margin:4px 0 0;font-size:12px;color:var(--ink-3)">Matched against the Official Student Registry. Review before enrolling.</p>
                    </div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap">
                        <span class="admin-status green">{{ count($preview['matched'] ?? []) }} Matched</span>
                        @if(count($preview['unmatched'] ?? []) > 0)
                            <span class="admin-status amber">{{ count($preview['unmatched']) }} Not Found</span>
                        @endif
                        @if(count($preview['duplicates'] ?? []) > 0)
                            <span class="admin-status neutral">{{ count($preview['duplicates']) }} Duplicate</span>
                        @endif
                        @if(count($preview['invalid'] ?? []) > 0)
                            <span class="admin-status red">{{ count($preview['invalid']) }} Invalid Format</span>
                        @endif
                    </div>
                </div>

                @if(count($preview['matched'] ?? []) > 0)
                    <div style="border:1px solid var(--line);border-radius:10px;overflow:hidden;margin-bottom:12px">
                        <div style="max-height:220px;overflow:auto">
                            <table class="cx-table" style="margin:0;font-size:12px;min-width:520px">
                                <thead>
                                    <tr style="background:var(--bg)">
                                        <th>Matriculation Number</th>
                                        <th>Official Name</th>
                                        <th>Department</th>
                                        <th>Level</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($preview['matched'] as $m)
                                    <tr>
                                        <td class="mono" style="font-weight:700;color:var(--navy)">{{ $m['matric'] }}</td>
                                        <td style="font-weight:600">{{ $m['full_name'] }}</td>
                                        <td style="color:var(--ink-3)">{{ $m['department'] }}</td>
                                        <td style="color:var(--ink-3)">{{ $m['level'] }} Level</td>
                                        <td><span class="admin-status green">Registry Verified</span></td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('admin.timetable.roster.import', $editEntry->{$timetableKey}) }}" style="display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap">
                        @csrf
                        @foreach($preview['eligible_matrics'] ?? [] as $em)
                            <input type="hidden" name="confirmed_candidates[]" value="{{ $em }}">
                        @endforeach
                        <a class="admin-action ghost" href="{{ route('admin.timetable', ['type' => $typeFilter ?: 'exam', 'edit' => $editEntry->{$timetableKey}]) }}">Discard Preview</a>
                        <button class="admin-action" type="submit" style="background:var(--emerald);color:#fff">Enrol {{ count($preview['eligible_matrics'] ?? []) }} Candidate(s)</button>
                    </form>
                @else
                    <p style="font-size:12.5px;color:var(--red);margin:0">No matching students were found in the Official Student Registry.</p>
                @endif
            </div>
        @endif

        {{-- Import Resolution Summary --}}
        @if(session('roster_import_resolution'))
            @php $res = session('roster_import_resolution'); @endphp
            <div style="background:rgba(85,117,101,.06);border:1px solid rgba(85,117,101,.22);border-radius:10px;padding:12px 16px;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <div style="display:flex;align-items:center;gap:8px">
                    <span style="font-weight:800;font-size:13px;color:var(--emerald)">Roster Updated:</span>
                    <span style="font-size:12.5px;color:var(--ink)">{{ count($res['matched'] ?? []) }} candidate(s) enrolled</span>
                </div>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    @if(count($res['unmatched'] ?? []) > 0)
                        <span class="admin-status amber">{{ count($res['unmatched']) }} Not Found</span>
                    @endif
                    @if(count($res['duplicates'] ?? []) > 0)
                        <span class="admin-status neutral">{{ count($res['duplicates']) }} Duplicates</span>
                    @endif
                    @if(count($res['invalid'] ?? []) > 0)
                        <span class="admin-status red">{{ count($res['invalid']) }} Invalid Format</span>
                    @endif
                </div>
            </div>
        @endif

        <div class="tt-roster-split">
            <div class="tt-roster-box">
                <h4>Add Candidate by Matriculation Number</h4>
                <p>Student must exist in the Official Student Registry.</p>
                <form method="POST" action="{{ route('admin.timetable.roster.add', $editEntry->{$timetableKey}) }}">
                    @csrf
                    <div class="tt-roster-quick-add">
                        <input name="matric_no" placeholder="e.g. 220404001" required class="mono" style="flex:1 1 180px;min-width:0;height:40px;padding:0 12px;border:1px solid var(--line);border-radius:10px;text-transform:uppercase;font-size:12.5px;box-sizing:border-box">
                        <button class="admin-action" type="submit" style="white-space:nowrap;min-height:40px">Add Candidate</button>
                    </div>
                </form>
            </div>

            <div class="tt-roster-box">
                <h4>Upload Candidate List (CSV)</h4>
                <p>Include a <code>matric_no</code> or <code>matric_number</code> column. Preview before enrolling.</p>
                <form method="POST" action="{{ route('admin.timetable.roster.import', $editEntry->{$timetableKey}) }}" enctype="multipart/form-data">
                    @csrf
                    <x-file-uploader
                        name="roster_csv"
                        id="editRosterCsvUpload"
                        accept=".csv,text/csv"
                        maxSizeMb="5"
                        label="Drop Candidate CSV"
                        help="Select a CSV file of matric numbers"
                        subHelp="Supported column: <code>matric_no</code> or <code>matric_number</code>"
                        compact="true"
                        :required="true"
                    />
                    <div style="display:flex;align-items:center;justify-content:flex-end;gap:8px;margin-top:10px;flex-wrap:wrap">
                        <button class="admin-action ghost" type="submit" formaction="{{ route('admin.timetable.roster.preview', $editEntry->{$timetableKey}) }}">
                            Preview Matches
                        </button>
                        <button class="admin-action" type="submit">
                            Import &amp; Enrol
                        </button>
                        <x-loading-state preset="import" inline="true" />
                    </div>
                </form>
            </div>
        </div>

        {{-- Enrolled Students Table --}}
        @if(isset($roster) && $roster->count())
            <div style="border:1px solid var(--line);border-radius:12px;overflow:hidden">
                <div style="overflow-x:auto;max-height:380px" class="tt-roster-table-wrap">
                    <table class="cx-table" style="margin:0">
                        <thead>
                            <tr style="background:var(--bg)">
                                <th>Matric Number</th>
                                <th>Student Name</th>
                                <th>Department</th>
                                <th>Level</th>
                                <th>Eligibility</th>
                                <th style="text-align:right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($roster as $row)
                            <tr>
                                <td class="mono" style="color:var(--navy);font-weight:700;font-size:12px">{{ $row->matric_no }}</td>
                                <td style="font-weight:600">
                                    {{ $row->full_name ?? '—' }}
                                    @if($row->is_registry_verified ?? false)
                                        <span class="admin-status green" style="margin-left:4px">Verified</span>
                                    @endif
                                </td>
                                <td style="color:var(--ink-3)">{{ $row->dept_name ?? '—' }}</td>
                                <td style="color:var(--ink-3)">{{ $row->level ? $row->level.' Level' : '—' }}</td>
                                <td>
                                    <span class="admin-status {{ ($row->candidate_type ?? 'regular') === 'carryover' ? 'amber' : 'neutral' }}">
                                        {{ ucfirst($row->candidate_type ?? 'regular') }}
                                    </span>
                                </td>
                                <td style="text-align:right">
                                    <form method="POST" action="{{ route('admin.timetable.roster.remove', [$editEntry->{$timetableKey}, urlencode($row->matric_no)]) }}" style="display:inline">
                                        @csrf @method('DELETE')
                                        <button class="admin-action ghost" type="button" data-confirm-action="Remove" style="color:var(--red);border-color:rgba(138,91,91,.22)">Remove</button>
                                    </form>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile Roster List (< 768px) --}}
                <div class="tt-roster-cards" style="display:none;flex-direction:column;gap:8px;padding:10px">
                    @foreach($roster as $row)
                    <div style="background:#fff;border:1px solid var(--line);border-radius:10px;padding:12px;display:flex;flex-direction:column;gap:6px">
                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px">
                            <div style="min-width:0">
                                <div style="font-weight:700;font-size:13px;color:var(--ink);overflow-wrap:anywhere">
                                    {{ $row->full_name ?? '—' }}
                                    @if($row->is_registry_verified ?? false)
                                        <span class="admin-status green" style="margin-left:4px">Verified</span>
                                    @endif
                                </div>
                                <span class="mono" style="color:var(--navy);font-weight:700;font-size:12px">{{ $row->matric_no }}</span>
                            </div>
                            <form method="POST" action="{{ route('admin.timetable.roster.remove', [$editEntry->{$timetableKey}, urlencode($row->matric_no)]) }}" style="display:inline;flex-shrink:0">
                                @csrf @method('DELETE')
                                <button class="admin-action ghost" type="button" data-confirm-action="Remove" style="color:var(--red);border-color:rgba(138,91,91,.22)">Remove</button>
                            </form>
                        </div>
                        <div style="display:flex;justify-content:space-between;align-items:center;font-size:11.5px;color:var(--ink-3);flex-wrap:wrap;gap:4px">
                            <span>{{ $row->dept_name ?? '—' }} &bull; {{ $row->level ? $row->level.' Level' : '—' }}</span>
                            <span class="admin-status {{ ($row->candidate_type ?? 'regular') === 'carryover' ? 'amber' : 'neutral' }}">
                                {{ ucfirst($row->candidate_type ?? 'regular') }}
                            </span>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
        @else
            <div class="admin-empty" style="text-align:center;padding:24px 16px">
                <strong>No candidates enrolled yet</strong>
                Use "Load Cohort Candidates", add a matriculation number, or upload a CSV roster above.
            </div>
        @endif
    </div>
</section>
