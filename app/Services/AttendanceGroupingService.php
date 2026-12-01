<?php

namespace App\Services;

use App\Support\MatricNumber;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AttendanceGroupingService
{
    public function __construct(
        protected MatriculationNumberService $matricService
    ) {}

    /**
     * Build the Department -> Level -> Students attendance hierarchy.
     *
     * @param int $sessionId
     * @param int|null $timetableId
     * @param array{
     *     department?: string|null,
     *     level?: string|null,
     *     status?: string|null,
     *     type?: string|null,
     *     q?: string|null
     * } $filters
     * @return array<string, mixed>
     */
    public function getGroupedAttendance(int $sessionId, ?int $timetableId = null, array $filters = []): array
    {
        $timetable = null;
        if ($timetableId && Schema::hasTable('timetables')) {
            $timetable = DB::table('timetables')
                ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
                ->where('timetables.id', $timetableId)
                ->select('timetables.*', 'departments.dept_name')
                ->first();
        }

        // 1. Gather all candidates and attendance records
        $studentMap = []; // keyed by normalized matric
        $rosterMatricSet = [];

        $timeService = app(AssessmentTimeService::class);
        $lagosNow = $timeService->getNow();
        $selectedTtStatus = $timetable ? $timeService->getStatus($timetable, $lagosNow) : null;

        // If specific timetable is selected, load confirmed roster candidates
        if ($timetableId && Schema::hasTable('timetable_students')) {
            $rosterRows = DB::table('timetable_students')
                ->where('timetable_id', $timetableId)
                ->get();

            $defaultAbsentLabel = ($selectedTtStatus && $selectedTtStatus->hasElapsed())
                ? 'Not Checked In'
                : 'Yet to Appear';

            foreach ($rosterRows as $rRow) {
                $norm = $this->matricService->normalize((string) $rRow->matric_no);
                if ($norm === '') continue;

                $rosterMatricSet[$norm] = [
                    'candidate_type' => $rRow->candidate_type ?? 'regular',
                    'enrolled_by'    => $rRow->enrolled_by ?? null,
                    'enrolled_at'    => $rRow->created_at ?? null,
                ];

                $studentMap[$norm] = [
                    'matric_no'           => $norm,
                    'is_on_roster'        => true,
                    'candidate_type'      => $rRow->candidate_type ?? 'regular',
                    'attendance_id'       => null,
                    'status'              => 'not_checked_in', // default for roster candidate
                    'status_label'        => $defaultAbsentLabel,
                    'checked_in_at'       => null,
                    'submitted_at'        => null,
                    'checkin_method'      => null,
                    'assisted_reason'     => null,
                    'assisted_notes'      => null,
                    'entry_examiner_name' => null,
                    'exit_examiner_name'  => null,
                    'course_code'         => $timetable->course_code ?? null,
                    'course_title'        => $timetable->course_title ?? null,
                    'exam_date'           => $timetable->exam_date ?? null,
                    'start_time'          => $timetable->start_time ?? null,
                    'venue'               => $timetable->venue ?? null,
                    'time_status'         => $selectedTtStatus,
                    'scans'               => [],
                    'attendances'         => [],
                ];
            }
        }

        // Load attendance records
        $attQuery = DB::table('attendance_records')
            ->leftJoin('examiners as entry_ex', 'attendance_records.entry_examiner_id', '=', 'entry_ex.examiner_id')
            ->leftJoin('examiners as exit_ex', 'attendance_records.exit_examiner_id', '=', 'exit_ex.examiner_id')
            ->leftJoin('timetables', 'attendance_records.timetable_id', '=', 'timetables.id')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id');

        if ($timetableId) {
            $attQuery->where('attendance_records.timetable_id', $timetableId);
            if ($sessionId) {
                $attQuery->where('attendance_records.session_id', $sessionId);
            }
        } elseif ($sessionId) {
            $attQuery->where('attendance_records.session_id', $sessionId);
        }

        if (!empty($filters['type'])) {
            $attQuery->where('timetables.assessment_type', $filters['type']);
        }

        $attRows = $attQuery->select(
            'attendance_records.*',
            'entry_ex.full_name as entry_examiner_name',
            'exit_ex.full_name as exit_examiner_name',
            'timetables.course_code',
            'timetables.course_title',
            'timetables.exam_date',
            'timetables.start_time',
            'timetables.end_time',
            'timetables.status as timetable_status',
            'timetables.venue',
            'timetables.assessment_type',
            'departments.dept_name'
        )->orderBy('attendance_records.checked_in_at')->get();

        foreach ($attRows as $row) {
            $norm = $this->matricService->normalize((string) $row->matric_no);
            if ($norm === '') continue;

            $rowTs = $selectedTtStatus ?? (! empty($row->exam_date) ? $timeService->getStatus((object) [
                'exam_date'  => $row->exam_date,
                'start_time' => $row->start_time,
                'end_time'   => $row->end_time,
                'status'     => $row->timetable_status ?? 'scheduled',
            ], $lagosNow) : null);

            $statusKey = match($row->status) {
                'submitted'  => 'submitted',
                'flagged'    => 'flagged',
                'checked_in' => 'checked_in',
                default      => 'checked_in',
            };

            $statusLabel = ($rowTs && $rowTs->hasElapsed())
                ? $rowTs->attendanceStatusLabel($statusKey, ($row->checkin_method ?? '') === 'assisted')
                : match($statusKey) {
                    'submitted'  => 'Submitted',
                    'flagged'    => 'Flagged',
                    'checked_in' => 'Checked In',
                    default      => 'Checked In',
                };

            $attItem = [
                'id'                  => $row->id,
                'timetable_id'        => $row->timetable_id,
                'course_code'         => $row->course_code,
                'course_title'        => $row->course_title,
                'exam_date'           => $row->exam_date,
                'start_time'          => $row->start_time,
                'venue'               => $row->venue,
                'assessment_type'     => $row->assessment_type,
                'status'              => $statusKey,
                'status_label'        => $statusLabel,
                'checked_in_at'       => $row->checked_in_at,
                'submitted_at'        => $row->submitted_at,
                'checkin_method'      => $row->checkin_method,
                'assisted_reason'     => $row->assisted_reason,
                'assisted_notes'      => $row->assisted_notes,
                'entry_examiner_name' => $row->entry_examiner_name,
                'exit_examiner_name'  => $row->exit_examiner_name,
            ];

            if (!isset($studentMap[$norm])) {
                $isOnRoster = isset($rosterMatricSet[$norm]);
                $candidateType = $isOnRoster ? ($rosterMatricSet[$norm]['candidate_type'] ?? 'regular') : ($timetableId ? 'walk_in' : 'regular');

                $studentMap[$norm] = [
                    'matric_no'           => $norm,
                    'is_on_roster'        => $isOnRoster,
                    'candidate_type'      => $candidateType,
                    'attendance_id'       => $row->id,
                    'status'              => $statusKey,
                    'status_label'        => $statusLabel,
                    'checked_in_at'       => $row->checked_in_at,
                    'submitted_at'        => $row->submitted_at,
                    'checkin_method'      => $row->checkin_method,
                    'assisted_reason'     => $row->assisted_reason,
                    'assisted_notes'      => $row->assisted_notes,
                    'entry_examiner_name' => $row->entry_examiner_name,
                    'exit_examiner_name'  => $row->exit_examiner_name,
                    'course_code'         => $row->course_code ?? ($timetable->course_code ?? null),
                    'course_title'        => $row->course_title ?? ($timetable->course_title ?? null),
                    'exam_date'           => $row->exam_date ?? ($timetable->exam_date ?? null),
                    'start_time'          => $row->start_time ?? ($timetable->start_time ?? null),
                    'venue'               => $row->venue ?? ($timetable->venue ?? null),
                    'scans'               => [],
                    'attendances'         => [$attItem],
                ];
            } else {
                // Update student with attendance record
                $studentMap[$norm]['attendance_id']       = $row->id;
                $studentMap[$norm]['status']              = $statusKey;
                $studentMap[$norm]['status_label']        = $statusLabel;
                $studentMap[$norm]['checked_in_at']       = $row->checked_in_at;
                $studentMap[$norm]['submitted_at']        = $row->submitted_at;
                $studentMap[$norm]['checkin_method']      = $row->checkin_method;
                $studentMap[$norm]['assisted_reason']     = $row->assisted_reason;
                $studentMap[$norm]['assisted_notes']      = $row->assisted_notes;
                $studentMap[$norm]['entry_examiner_name'] = $row->entry_examiner_name;
                $studentMap[$norm]['exit_examiner_name']  = $row->exit_examiner_name;
                $studentMap[$norm]['attendances'][]       = $attItem;
            }
        }

        // 2. Load verification scans for these candidates
        $allMatrics = array_keys($studentMap);
        if (!empty($allMatrics) && Schema::hasTable('verification_logs')) {
            $scanQuery = DB::table('verification_logs')
                ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
                ->leftJoin('timetables as vl_tt', 'verification_logs.timetable_id', '=', 'vl_tt.id')
                ->leftJoin('timetables as qt_tt', 'qr_tokens.timetable_id', '=', 'qt_tt.id')
                ->whereIn('qr_tokens.student_id', $allMatrics);

            if ($timetableId) {
                $scanQuery->where(function ($q) use ($timetableId) {
                    $q->where('verification_logs.timetable_id', $timetableId)
                      ->orWhere('qr_tokens.timetable_id', $timetableId);
                });
            }

            $scans = $scanQuery->select(
                'verification_logs.*',
                'qr_tokens.student_id as matric_no',
                'examiners.full_name as examiner_name',
                'examiners.username as examiner_username',
                DB::raw('COALESCE(verification_logs.timetable_id, qr_tokens.timetable_id) as resolved_timetable_id'),
                DB::raw('COALESCE(vl_tt.course_code, qt_tt.course_code) as course_code'),
                DB::raw('COALESCE(vl_tt.course_title, qt_tt.course_title) as course_title'),
                DB::raw('COALESCE(vl_tt.venue, qt_tt.venue) as venue')
            )->orderBy('verification_logs.timestamp')->get();

            foreach ($scans as $scan) {
                $norm = $this->matricService->normalize((string) $scan->matric_no);
                if (isset($studentMap[$norm])) {
                    $studentMap[$norm]['scans'][] = [
                        'log_id'              => $scan->log_id,
                        'decision'            => $scan->decision,
                        'timestamp'           => $scan->timestamp,
                        'scan_classification' => $scan->scan_classification ?? 'regular',
                        'rejection_reason'    => $scan->rejection_reason,
                        'examiner_name'       => $scan->examiner_name ?? $scan->examiner_username ?? 'Examiner',
                        'device_fp'           => $scan->device_fp ?? null,
                        'ip_address'          => $scan->ip_address ?? null,
                        'timetable_id'        => $scan->resolved_timetable_id,
                        'course_code'         => $scan->course_code,
                        'course_title'        => $scan->course_title,
                        'venue'               => $scan->venue,
                    ];
                }
            }
        }

        // 3. Resolve student identities against Official Student Registry and Portal accounts
        $registryMap = [];
        if (!empty($allMatrics) && Schema::hasTable('official_students')) {
            $officialRows = DB::table('official_students')
                ->whereIn('matric_number', $allMatrics)
                ->orWhereIn('normalized_matric_number', $allMatrics)
                ->get();

            foreach ($officialRows as $off) {
                $n1 = $this->matricService->normalize((string) $off->matric_number);
                $n2 = $off->normalized_matric_number ? $this->matricService->normalize((string) $off->normalized_matric_number) : null;
                if ($n1) $registryMap[$n1] = $off;
                if ($n2) $registryMap[$n2] = $off;
            }
        }

        $portalMap = [];
        if (!empty($allMatrics) && Schema::hasTable('students')) {
            $portalRows = DB::table('students')
                ->whereIn('matric_no', $allMatrics)
                ->get();

            foreach ($portalRows as $port) {
                $n = $this->matricService->normalize((string) $port->matric_no);
                if ($n) $portalMap[$n] = $port;
            }
        }

        // 4. Enrich students with authoritative institutional info
        $enrichedStudents = [];
        foreach ($studentMap as $norm => $student) {
            $official = $registryMap[$norm] ?? null;
            $portal   = $portalMap[$norm] ?? null;

            if ($official) {
                $deptName = trim((string) ($official->department ?? '')) ?: 'Unassigned Department';
                $rawLevel = trim((string) ($official->level ?? ''));
                $cleanLevelNum = preg_replace('/[^0-9]/', '', $rawLevel);
                $levelKey = $cleanLevelNum !== '' ? ($cleanLevelNum . 'L') : 'UNASSIGNED';
                $levelLabel = $cleanLevelNum !== '' ? ($cleanLevelNum . ' Level') : 'Unassigned Level';

                $student['full_name']            = $official->full_name ?? ($portal->full_name ?? 'Official Student');
                $student['department']           = $deptName;
                $student['department_code']      = $official->department_code ?? null;
                $student['faculty']              = $official->faculty ?? null;
                $student['level']                = $rawLevel ?: null;
                $student['level_key']            = $levelKey;
                $student['level_label']          = $levelLabel;
                $student['is_registry_verified'] = true;
                $student['registry_status']      = $official->status ?? 'active';
            } else {
                $student['full_name']            = $portal->full_name ?? "Unregistered Student ({$norm})";
                $student['department']           = 'Unmapped / External Registry';
                $student['department_code']      = null;
                $student['faculty']              = null;
                $student['level']                = null;
                $student['level_key']            = 'UNASSIGNED';
                $student['level_label']          = 'Unassigned Level';
                $student['is_registry_verified'] = false;
                $student['registry_status']      = 'unmapped';
            }

            // Cosmetic profile photo only — never expose verification selfie fallback as avatar
            $student['profile_photo_path'] = $portal->profile_photo_path ?? null;

            $enrichedStudents[] = $student;
        }

        // Compute department directory & level index before drilling into a single department/level
        $preDrillFiltered = collect($enrichedStudents)->filter(function ($st) use ($filters) {
            if (!empty($filters['q'])) {
                $q = strtolower(trim((string) $filters['q']));
                if (!str_contains(strtolower($st['full_name'] ?? ''), $q) && !str_contains(strtolower($st['matric_no'] ?? ''), $q)) {
                    return false;
                }
            }
            if (!empty($filters['status'])) {
                $targetStatus = strtolower(trim((string) $filters['status']));
                if (in_array($targetStatus, ['yet_to_appear', 'not_checked_in', 'absent'], true)) {
                    if ($st['status'] !== 'not_checked_in') return false;
                } elseif ($st['status'] !== $targetStatus) {
                    return false;
                }
            }
            return true;
        });

        $departmentDirectory = [];
        foreach ($preDrillFiltered as $st) {
            $dName = $st['department'];
            $lKey = $st['level_key'];
            $lLabel = $st['level_label'];
            if (!isset($departmentDirectory[$dName])) {
                $departmentDirectory[$dName] = [
                    'department_name'  => $dName,
                    'department_code'  => $st['department_code'] ?? null,
                    'faculty'          => $st['faculty'] ?? null,
                    'total_candidates' => 0,
                    'total_present'    => 0,
                    'checked_in'       => 0,
                    'submitted'        => 0,
                    'flagged'          => 0,
                    'yet_to_appear'    => 0,
                    'submit_rate'      => 0,
                    'present_rate'     => 0,
                    'needs_attention'  => false,
                    'assessment_codes' => [],
                    'assessments_count'=> 0,
                    'levels'           => [],
                ];
            }
            foreach ($st['attendances'] ?? [] as $attItem) {
                $cc = trim((string) ($attItem['course_code'] ?? ''));
                if ($cc !== '' && !in_array($cc, $departmentDirectory[$dName]['assessment_codes'], true)) {
                    $departmentDirectory[$dName]['assessment_codes'][] = $cc;
                }
            }
            if (!empty($st['course_code']) && !in_array($st['course_code'], $departmentDirectory[$dName]['assessment_codes'], true)) {
                $departmentDirectory[$dName]['assessment_codes'][] = $st['course_code'];
            }
            if (!isset($departmentDirectory[$dName]['levels'][$lKey])) {
                $departmentDirectory[$dName]['levels'][$lKey] = [
                    'level_key'   => $lKey,
                    'level_label' => $lLabel,
                    'raw_level'   => $st['level'] ?: 'unassigned',
                    'total'       => 0,
                    'present'     => 0,
                    'submitted'   => 0,
                    'flagged'     => 0,
                ];
            }
            $isNotCheckedIn = ($st['status'] === 'not_checked_in');
            $departmentDirectory[$dName]['total_candidates']++;
            if (!$isNotCheckedIn) $departmentDirectory[$dName]['total_present']++;
            if ($st['status'] === 'checked_in') $departmentDirectory[$dName]['checked_in']++;
            if ($st['status'] === 'submitted')  $departmentDirectory[$dName]['submitted']++;
            if ($st['status'] === 'flagged')    $departmentDirectory[$dName]['flagged']++;
            if ($isNotCheckedIn)                $departmentDirectory[$dName]['yet_to_appear']++;

            $departmentDirectory[$dName]['levels'][$lKey]['total']++;
            if (!$isNotCheckedIn) $departmentDirectory[$dName]['levels'][$lKey]['present']++;
            if ($st['status'] === 'submitted') $departmentDirectory[$dName]['levels'][$lKey]['submitted']++;
            if ($st['status'] === 'flagged')   $departmentDirectory[$dName]['levels'][$lKey]['flagged']++;
        }

        foreach ($departmentDirectory as &$dirRow) {
            $dirRow['assessments_count'] = count($dirRow['assessment_codes']);
            if ($dirRow['total_present'] > 0) {
                $dirRow['submit_rate'] = (int) round(($dirRow['submitted'] / $dirRow['total_present']) * 100);
            }
            if ($dirRow['total_candidates'] > 0) {
                $dirRow['present_rate'] = (int) round(($dirRow['total_present'] / $dirRow['total_candidates']) * 100);
            }
            $dirRow['needs_attention'] = ($dirRow['flagged'] > 0) || ($dirRow['checked_in'] > 0 && $dirRow['submitted'] < $dirRow['total_present']);
            uksort($dirRow['levels'], function ($a, $b) {
                if ($a === 'UNASSIGNED') return 1;
                if ($b === 'UNASSIGNED') return -1;
                return ((int) preg_replace('/[^0-9]/', '', $a)) <=> ((int) preg_replace('/[^0-9]/', '', $b));
            });
        }
        unset($dirRow);
        uksort($departmentDirectory, function ($a, $b) {
            if ($a === 'Unmapped / External Registry') return 1;
            if ($b === 'Unmapped / External Registry') return -1;
            return strcasecmp($a, $b);
        });

        $departmentLevels = [];
        if (!empty($filters['department'])) {
            foreach ($departmentDirectory as $dirName => $dirData) {
                if (strcasecmp(trim($dirName), trim((string) $filters['department'])) === 0) {
                    $departmentLevels = array_values($dirData['levels']);
                    break;
                }
            }
        }

        // 5. Apply filters
        $filtered = collect($enrichedStudents)->filter(function ($st) use ($filters) {
            // Search filter: matric or full name
            if (!empty($filters['q'])) {
                $q = strtolower(trim((string) $filters['q']));
                $nameMatch = str_contains(strtolower($st['full_name'] ?? ''), $q);
                $matricMatch = str_contains(strtolower($st['matric_no'] ?? ''), $q);
                if (!$nameMatch && !$matricMatch) {
                    return false;
                }
            }

            // Department filter
            if (!empty($filters['department'])) {
                $targetDept = strtolower(trim((string) $filters['department']));
                if (strtolower(trim($st['department'] ?? '')) !== $targetDept) {
                    return false;
                }
            }

            // Level filter (e.g. '100', '200', '300', '400', '500', 'unassigned')
            if (!empty($filters['level'])) {
                $targetLevel = strtolower(trim((string) $filters['level']));
                $targetLevelDigits = preg_replace('/[^0-9]/', '', $targetLevel);
                if ($targetLevel === 'unassigned' || $targetLevel === 'unassigned level') {
                    if ($st['level_key'] !== 'UNASSIGNED') {
                        return false;
                    }
                } else {
                    $stLevelDigits = preg_replace('/[^0-9]/', '', (string) ($st['level'] ?? ''));
                    if ($stLevelDigits !== $targetLevelDigits) {
                        return false;
                    }
                }
            }

            // Status filter: 'checked_in', 'submitted', 'flagged', 'yet_to_appear' / 'not_checked_in'
            if (!empty($filters['status'])) {
                $targetStatus = strtolower(trim((string) $filters['status']));
                if ($targetStatus === 'yet_to_appear' || $targetStatus === 'not_checked_in' || $targetStatus === 'absent') {
                    if ($st['status'] !== 'not_checked_in') {
                        return false;
                    }
                } else {
                    if ($st['status'] !== $targetStatus) {
                        return false;
                    }
                }
            }

            return true;
        })->values();

        // 6. Assemble into institutional hierarchy: Department -> Level -> Students
        $hierarchy = [];
        $overallSummary = [
            'total_candidates' => 0,
            'total_present'    => 0,
            'checked_in'       => 0,
            'submitted'        => 0,
            'flagged'          => 0,
            'yet_to_appear'    => 0,
            'submit_rate'      => 0,
        ];

        foreach ($filtered as $st) {
            $deptName = $st['department'];
            $levelKey = $st['level_key'];
            $levelLabel = $st['level_label'];

            if (!isset($hierarchy[$deptName])) {
                $hierarchy[$deptName] = [
                    'department_name' => $deptName,
                    'department_code' => $st['department_code'] ?? null,
                    'faculty'         => $st['faculty'] ?? null,
                    'summary'         => [
                        'total_candidates' => 0,
                        'total_present'    => 0,
                        'checked_in'       => 0,
                        'submitted'        => 0,
                        'flagged'          => 0,
                        'yet_to_appear'    => 0,
                    ],
                    'levels' => [],
                ];
            }

            if (!isset($hierarchy[$deptName]['levels'][$levelKey])) {
                $hierarchy[$deptName]['levels'][$levelKey] = [
                    'level_key'   => $levelKey,
                    'level_label' => $levelLabel,
                    'raw_level'   => $st['level'],
                    'summary'     => [
                        'total_candidates' => 0,
                        'total_present'    => 0,
                        'checked_in'       => 0,
                        'submitted'        => 0,
                        'flagged'          => 0,
                        'yet_to_appear'    => 0,
                    ],
                    'students'    => [],
                ];
            }

            $hierarchy[$deptName]['levels'][$levelKey]['students'][] = $st;

            // Increment stats
            $isNotCheckedIn = ($st['status'] === 'not_checked_in');
            $isCheckedIn    = ($st['status'] === 'checked_in');
            $isSubmitted    = ($st['status'] === 'submitted');
            $isFlagged      = ($st['status'] === 'flagged');
            $isPresent      = !$isNotCheckedIn;

            // Level summary
            $hierarchy[$deptName]['levels'][$levelKey]['summary']['total_candidates']++;
            if ($isPresent)      $hierarchy[$deptName]['levels'][$levelKey]['summary']['total_present']++;
            if ($isCheckedIn)    $hierarchy[$deptName]['levels'][$levelKey]['summary']['checked_in']++;
            if ($isSubmitted)    $hierarchy[$deptName]['levels'][$levelKey]['summary']['submitted']++;
            if ($isFlagged)      $hierarchy[$deptName]['levels'][$levelKey]['summary']['flagged']++;
            if ($isNotCheckedIn) $hierarchy[$deptName]['levels'][$levelKey]['summary']['yet_to_appear']++;

            // Department summary
            $hierarchy[$deptName]['summary']['total_candidates']++;
            if ($isPresent)      $hierarchy[$deptName]['summary']['total_present']++;
            if ($isCheckedIn)    $hierarchy[$deptName]['summary']['checked_in']++;
            if ($isSubmitted)    $hierarchy[$deptName]['summary']['submitted']++;
            if ($isFlagged)      $hierarchy[$deptName]['summary']['flagged']++;
            if ($isNotCheckedIn) $hierarchy[$deptName]['summary']['yet_to_appear']++;

            // Overall summary
            $overallSummary['total_candidates']++;
            if ($isPresent)      $overallSummary['total_present']++;
            if ($isCheckedIn)    $overallSummary['checked_in']++;
            if ($isSubmitted)    $overallSummary['submitted']++;
            if ($isFlagged)      $overallSummary['flagged']++;
            if ($isNotCheckedIn) $overallSummary['yet_to_appear']++;
        }

        // Sort departments: standard departments first, 'Unmapped' last
        uksort($hierarchy, function ($a, $b) {
            if ($a === 'Unmapped / External Registry') return 1;
            if ($b === 'Unmapped / External Registry') return -1;
            return strcasecmp($a, $b);
        });

        // Sort levels within each department numerically (100L, 200L, ..., UNASSIGNED last)
        foreach ($hierarchy as &$deptGroup) {
            uksort($deptGroup['levels'], function ($a, $b) {
                if ($a === 'UNASSIGNED') return 1;
                if ($b === 'UNASSIGNED') return -1;
                $na = (int) preg_replace('/[^0-9]/', '', $a);
                $nb = (int) preg_replace('/[^0-9]/', '', $b);
                return $na <=> $nb;
            });

            // Sort students by full_name within level
            foreach ($deptGroup['levels'] as &$lvlGroup) {
                usort($lvlGroup['students'], function ($sa, $sb) {
                    return strcasecmp($sa['full_name'] ?? '', $sb['full_name'] ?? '');
                });
            }
            unset($lvlGroup);
        }
        unset($deptGroup);

        if ($overallSummary['total_present'] > 0) {
            $overallSummary['submit_rate'] = round(($overallSummary['submitted'] / $overallSummary['total_present']) * 100);
        }

        return [
            'hierarchy'               => $hierarchy,
            'department_directory'    => array_values($departmentDirectory),
            'department_levels'       => $departmentLevels,
            'overall_summary'         => $overallSummary,
            'total_students_count'    => $filtered->count(),
            'total_departments_count' => count($hierarchy),
            'timetable'               => $timetable,
            'filters_applied'         => $filters,
        ];
    }

    public function getAssessmentOverview(int $sessionId, array $filters = []): array
    {
        if (!Schema::hasTable('timetables')) {
            return ['assessments' => [], 'totals' => ['assessments' => 0, 'eligible' => 0, 'present' => 0, 'submitted' => 0, 'entry_scans' => 0, 'exit_scans' => 0, 'duplicate_scans' => 0, 'rejected_scans' => 0]];
        }

        $hasExaminations = Schema::hasTable('examinations') && Schema::hasColumn('timetables', 'examination_id');

        $query = DB::table('timetables')
            ->leftJoin('departments', 'timetables.department_id', '=', 'departments.dept_id')
            ->when($hasExaminations, fn ($q) => $q->leftJoin('examinations', 'timetables.examination_id', '=', 'examinations.id'))
            ->where('timetables.status', '!=', 'cancelled')
            ->when($sessionId, fn ($q) => $q->where('timetables.exam_session_id', $sessionId))
            ->when($hasExaminations && !empty($filters['examination_id']), fn ($q) => $q->where('timetables.examination_id', (int) $filters['examination_id']))
            ->when(!empty($filters['department']), function ($q) use ($filters) {
                $dept = strtolower(trim((string) $filters['department']));
                $q->whereRaw('LOWER(COALESCE(departments.dept_name, \'\')) = ?', [$dept]);
            })
            ->when(!empty($filters['level']), function ($q) use ($filters) {
                $digits = preg_replace('/[^0-9]/', '', (string) $filters['level']);
                if ($digits !== '') {
                    $q->where('timetables.level', 'like', "%{$digits}%");
                }
            })
            ->when(!empty($filters['type']), fn ($q) => $q->where('timetables.assessment_type', $filters['type']))
            ->when(!empty($filters['q']), function ($q) use ($filters) {
                $term = '%' . strtolower(trim((string) $filters['q'])) . '%';
                $q->where(fn ($sub) => $sub
                    ->whereRaw('LOWER(timetables.course_code) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(timetables.course_title, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(timetables.venue, \'\')) LIKE ?', [$term]));
            })
            ->select(
                'timetables.*',
                'departments.dept_name',
                ...($hasExaminations ? ['examinations.title as examination_title', 'examinations.reference_code as examination_reference'] : [])
            )
            ->orderBy('timetables.exam_date')
            ->orderBy('timetables.start_time')
            ->get();

        $ids = $query->pluck('id')->all();
        $rosterCounts = !empty($ids) && Schema::hasTable('timetable_students')
            ? DB::table('timetable_students')->whereIn('timetable_id', $ids)->select('timetable_id', DB::raw('COUNT(*) as cnt'))->groupBy('timetable_id')->pluck('cnt', 'timetable_id')
            : collect();

        $attByTt = [];
        if (!empty($ids) && Schema::hasTable('attendance_records')) {
            $attRows = DB::table('attendance_records')->whereIn('timetable_id', $ids)->select('timetable_id', 'status', DB::raw('COUNT(*) as cnt'))->groupBy('timetable_id', 'status')->get();
            foreach ($attRows as $r) {
                $tid = (int) $r->timetable_id;
                $attByTt[$tid][$r->status] = (int) $r->cnt;
            }
        }

        $scansByTt = [];
        if (!empty($ids) && Schema::hasTable('verification_logs')) {
            $scanRows = DB::table('verification_logs')
                ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
                ->select(
                    DB::raw('COALESCE(verification_logs.timetable_id, qr_tokens.timetable_id) as tid'),
                    'verification_logs.decision',
                    'verification_logs.scan_classification',
                    'verification_logs.timestamp'
                )
                ->where(function ($q) use ($ids) {
                    $q->whereIn('verification_logs.timetable_id', $ids)->orWhereIn('qr_tokens.timetable_id', $ids);
                })
                ->get();

            foreach ($scanRows as $sr) {
                $tid = (int) ($sr->tid ?? 0);
                if (!$tid) continue;
                if (!isset($scansByTt[$tid])) {
                    $scansByTt[$tid] = ['entry' => 0, 'exit' => 0, 'duplicate' => 0, 'rejected' => 0, 'last_scan' => null];
                }
                $cls = strtolower((string) ($sr->scan_classification ?? ''));
                if ($sr->decision === 'APPROVED') {
                    if (in_array($cls, ['departure', 'exit', 'late_exit', 'submission'], true)) {
                        $scansByTt[$tid]['exit']++;
                    } else {
                        $scansByTt[$tid]['entry']++;
                    }
                } elseif ($sr->decision === 'DUPLICATE') {
                    $scansByTt[$tid]['duplicate']++;
                } elseif ($sr->decision === 'REJECTED') {
                    $scansByTt[$tid]['rejected']++;
                }
                if (!$scansByTt[$tid]['last_scan'] || $sr->timestamp > $scansByTt[$tid]['last_scan']) {
                    $scansByTt[$tid]['last_scan'] = $sr->timestamp;
                }
            }
        }

        $rows = [];
        $totals = ['assessments' => 0, 'eligible' => 0, 'present' => 0, 'submitted' => 0, 'entry_scans' => 0, 'exit_scans' => 0, 'duplicate_scans' => 0, 'rejected_scans' => 0];
        $hasRegCol = Schema::hasColumn('timetables', 'register_status');
        $timeService = app(AssessmentTimeService::class);
        $lagosNow = $timeService->getNow();

        foreach ($query as $tt) {
            $tid = (int) $tt->id;
            $eligible = (int) ($rosterCounts[$tid] ?? 0);
            $cIn = (int) ($attByTt[$tid]['checked_in'] ?? 0);
            $sub = (int) ($attByTt[$tid]['submitted'] ?? 0);
            $flg = (int) ($attByTt[$tid]['flagged'] ?? 0);
            $present = $cIn + $sub + $flg;
            $abs = max(0, $eligible - $present);
            $sc = $scansByTt[$tid] ?? ['entry' => 0, 'exit' => 0, 'duplicate' => 0, 'rejected' => 0, 'last_scan' => null];
            $ttStatus = $timeService->getStatus($tt, $lagosNow);

            $rows[] = [
                'id'                    => $tid,
                'examination_id'        => $tt->examination_id ?? null,
                'examination_title'     => $tt->examination_title ?? null,
                'examination_reference' => $tt->examination_reference ?? null,
                'course_code'           => $tt->course_code,
                'course_title'     => $tt->course_title,
                'assessment_type'  => AssessmentTimeService::normalizeType($tt->assessment_type ?? null),
                'department'       => $tt->dept_name ?: 'General',
                'level'            => $tt->level ?: '—',
                'exam_date'        => $tt->exam_date,
                'start_time'       => $tt->start_time,
                'end_time'         => $tt->end_time,
                'venue'            => $tt->venue ?: 'TBA',
                'register_status'  => $hasRegCol ? ($tt->register_status ?? 'incomplete') : ($eligible > 0 ? 'confirmed' : 'incomplete'),
                'eligible'         => $eligible,
                'present'          => $present,
                'checked_in'       => $cIn,
                'submitted'        => $sub,
                'flagged'          => $flg,
                'yet_to_appear'    => $abs,
                'entry_scans'      => $sc['entry'],
                'exit_scans'       => $sc['exit'],
                'duplicate_scans'  => $sc['duplicate'],
                'rejected_scans'   => $sc['rejected'],
                'last_scan_at'     => $sc['last_scan'],
                'time_status'      => $ttStatus,
                'temporal_tier'    => $ttStatus->temporal_tier,
                'tier_label'       => $ttStatus->tier_label,
                'has_elapsed'      => $ttStatus->hasElapsed(),
            ];

            $totals['assessments']++;
            $totals['eligible'] += $eligible;
            $totals['present'] += $present;
            $totals['submitted'] += $sub;
            $totals['entry_scans'] += $sc['entry'];
            $totals['exit_scans'] += $sc['exit'];
            $totals['duplicate_scans'] += $sc['duplicate'];
            $totals['rejected_scans'] += $sc['rejected'];
        }

        return ['assessments' => $rows, 'totals' => $totals];
    }

    /**
     * Summarize parent examinations with explicitly separated unique_students vs total_course_registrations.
     */
    public function getExaminationOverview(int $sessionId, array $filters = []): array
    {
        if (!Schema::hasTable('examinations') || !Schema::hasColumn('timetables', 'examination_id')) {
            return [];
        }

        $examinations = DB::table('examinations')
            ->when($sessionId, fn ($q) => $q->where('exam_session_id', $sessionId))
            ->when(!empty($filters['type']), fn ($q) => $q->where('assessment_type', $filters['type']))
            ->orderByDesc('id')
            ->get();

        if ($examinations->isEmpty()) {
            return [];
        }

        $assessmentData = $this->getAssessmentOverview($sessionId, array_diff_key($filters, ['examination_id' => true]));
        $byExamId = collect($assessmentData['assessments'] ?? [])
            ->filter(fn ($a) => !empty($a['examination_id']))
            ->groupBy('examination_id');

        $out = [];
        foreach ($examinations as $ex) {
            $courses = $byExamId->get($ex->id, collect());
            $cIds = $courses->pluck('id')->all();

            $uniqueStudents = !empty($cIds) && Schema::hasTable('timetable_students')
                ? DB::table('timetable_students')->whereIn('timetable_id', $cIds)->distinct()->count('matric_no')
                : 0;

            $uniquePresent = !empty($cIds) && Schema::hasTable('attendance_records')
                ? DB::table('attendance_records')
                    ->whereIn('timetable_id', $cIds)
                    ->whereIn('status', ['checked_in', 'submitted', 'flagged'])
                    ->distinct()
                    ->count('matric_no')
                : 0;

            $out[] = [
                'id'                         => (int) $ex->id,
                'reference_code'             => $ex->reference_code,
                'title'                      => $ex->title,
                'assessment_type'            => $ex->assessment_type,
                'courses_count'              => $courses->count(),
                'confirmed_courses'          => $courses->where('register_status', 'confirmed')->count(),
                'unique_students'            => $uniqueStudents,
                'total_course_registrations' => $courses->sum('eligible'),
                'unique_present'             => $uniquePresent,
                'total_course_attendances'   => $courses->sum('present'),
                'submitted'                  => $courses->sum('submitted'),
                'entry_scans'                => $courses->sum('entry_scans'),
                'exit_scans'                 => $courses->sum('exit_scans'),
                'duplicate_scans'            => $courses->sum('duplicate_scans'),
                'rejected_scans'             => $courses->sum('rejected_scans'),
            ];
        }

        return $out;
    }

    /**
     * Build the Department -> Level -> (Assessment &) Students verification logs hierarchy.
     * Multiple scans belonging to the same student are grouped under that student.
     *
     * @param array{
     *     q?: string|null,
     *     decision?: string|null,
     *     outcome_type?: string|null,
     *     timetable_id?: int|string|null,
     *     session_id?: int|string|null,
     *     examiner_id?: int|string|null,
     *     date_from?: string|null,
     *     date_to?: string|null,
     *     department?: string|null,
     *     level?: string|null
     * } $filters
     * @return array<string, mixed>
     */
    public function getGroupedVerificationLogs(array $filters = []): array
    {
        if (!Schema::hasTable('verification_logs')) {
            return [
                'hierarchy'       => [],
                'overall_summary' => [
                    'total_scans'     => 0,
                    'approved_scans'  => 0,
                    'entry_scans'     => 0,
                    'exit_scans'      => 0,
                    'rejected_scans'  => 0,
                    'repeated_scans'  => 0,
                    'total_students'  => 0,
                ],
                'total_students_count'    => 0,
                'total_departments_count' => 0,
            ];
        }

        $query = DB::table('verification_logs')
            ->leftJoin('qr_tokens', 'verification_logs.token_id', '=', 'qr_tokens.token_id')
            ->leftJoin('examiners', 'verification_logs.examiner_id', '=', 'examiners.examiner_id')
            ->leftJoin('timetables as vl_tt', 'verification_logs.timetable_id', '=', 'vl_tt.id')
            ->leftJoin('timetables as qt_tt', 'qr_tokens.timetable_id', '=', 'qt_tt.id')
            ->leftJoin('departments as tt_dept', function ($j) {
                $j->on('tt_dept.dept_id', '=', DB::raw('COALESCE(vl_tt.department_id, qt_tt.department_id)'));
            })
            ->select(
                'verification_logs.*',
                'qr_tokens.student_id as matric_no',
                'examiners.full_name as examiner_name',
                'examiners.username as examiner_username',
                DB::raw('COALESCE(verification_logs.timetable_id, qr_tokens.timetable_id) as resolved_timetable_id'),
                DB::raw('COALESCE(vl_tt.course_code, qt_tt.course_code) as course_code'),
                DB::raw('COALESCE(vl_tt.course_title, qt_tt.course_title) as course_title'),
                DB::raw('COALESCE(vl_tt.venue, qt_tt.venue) as venue'),
                DB::raw('COALESCE(vl_tt.assessment_type, qt_tt.assessment_type) as assessment_type'),
                DB::raw('COALESCE(vl_tt.exam_date, qt_tt.exam_date) as exam_date'),
                DB::raw('COALESCE(vl_tt.level, qt_tt.level) as timetable_level'),
                DB::raw('COALESCE(vl_tt.exam_session_id, qt_tt.exam_session_id) as resolved_session_id'),
                'tt_dept.dept_name as timetable_dept_name'
            )
            ->orderByDesc('verification_logs.timestamp');

        if (!empty($filters['session_id'])) {
            $sid = (int) $filters['session_id'];
            $query->where(fn ($q) => $q->where('vl_tt.exam_session_id', $sid)->orWhere('qt_tt.exam_session_id', $sid));
        }

        if (!empty($filters['timetable_id'])) {
            $tid = (int) $filters['timetable_id'];
            $query->where(fn ($q) => $q->where('verification_logs.timetable_id', $tid)->orWhere('qr_tokens.timetable_id', $tid));
        }

        if (!empty($filters['decision'])) {
            $dec = strtoupper(trim((string) $filters['decision']));
            if (in_array($dec, ['APPROVED', 'REJECTED', 'DUPLICATE'], true)) {
                $query->where('verification_logs.decision', $dec);
            }
        }

        if (!empty($filters['outcome_type'])) {
            $ot = strtolower(trim((string) $filters['outcome_type']));
            if ($ot === 'entry') {
                $query->where('verification_logs.decision', 'APPROVED')
                    ->whereNotIn(DB::raw("LOWER(COALESCE(verification_logs.scan_classification, ''))"), ['departure', 'exit', 'late_exit', 'submission']);
            } elseif ($ot === 'exit') {
                $query->where('verification_logs.decision', 'APPROVED')
                    ->whereIn(DB::raw("LOWER(COALESCE(verification_logs.scan_classification, ''))"), ['departure', 'exit', 'late_exit', 'submission']);
            } elseif ($ot === 'duplicate') {
                $query->where('verification_logs.decision', 'DUPLICATE');
            } elseif ($ot === 'rejected') {
                $query->where('verification_logs.decision', 'REJECTED');
            }
        }

        if (!empty($filters['examiner_id'])) {
            $query->where('verification_logs.examiner_id', (int) $filters['examiner_id']);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('verification_logs.timestamp', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('verification_logs.timestamp', '<=', $filters['date_to']);
        }

        $logRows = $query->get();

        // 1. Group logs by student matriculation number
        $studentsMap = [];
        foreach ($logRows as $log) {
            $norm = $this->matricService->normalize((string) ($log->matric_no ?? ''));
            if ($norm === '') {
                // If token had no student_id, fallback to 'UNMAPPED_LOG_' . $log->log_id
                $norm = 'UNKNOWN_' . $log->log_id;
            }

            if (!isset($studentsMap[$norm])) {
                $studentsMap[$norm] = [
                    'matric_no'       => str_starts_with($norm, 'UNKNOWN_') ? 'Unknown / Malformed QR' : $norm,
                    'raw_norm'        => $norm,
                    'scans'           => [],
                    'total_scans'     => 0,
                    'approved_count'  => 0,
                    'entry_count'     => 0,
                    'exit_count'      => 0,
                    'rejected_count'  => 0,
                    'repeated_count'  => 0,
                    'latest_scan'     => null,
                    'fallback_dept'   => $log->timetable_dept_name ?? null,
                    'fallback_level'  => $log->timetable_level ?? null,
                ];
            }

            $cls = strtolower((string) ($log->scan_classification ?? 'regular'));
            $isExit = ($log->decision === 'APPROVED') && in_array($cls, ['departure', 'exit', 'late_exit', 'submission'], true);
            $scanItem = [
                'log_id'              => $log->log_id,
                'decision'            => $log->decision,
                'timestamp'           => $log->timestamp,
                'device_fp'           => $log->device_fp,
                'ip_address'          => $log->ip_address,
                'rejection_reason'    => $log->rejection_reason,
                'scan_classification' => $log->scan_classification ?? 'regular',
                'scan_direction'      => $isExit ? 'Exit / Departure' : ($log->decision === 'APPROVED' ? 'Entry Verification' : ucfirst(strtolower((string) $log->decision))),
                'examiner_name'       => $log->examiner_name ?? $log->examiner_username ?? 'Unknown',
                'course_code'         => $log->course_code,
                'course_title'        => $log->course_title,
                'venue'               => $log->venue ?? null,
                'assessment_type'     => $log->assessment_type ?? null,
                'timetable_id'        => $log->resolved_timetable_id ?? $log->timetable_id,
            ];

            $studentsMap[$norm]['scans'][] = $scanItem;
            $studentsMap[$norm]['total_scans']++;

            if ($log->decision === 'APPROVED') {
                $studentsMap[$norm]['approved_count']++;
                if ($isExit) {
                    $studentsMap[$norm]['exit_count']++;
                } else {
                    $studentsMap[$norm]['entry_count']++;
                }
            } elseif ($log->decision === 'REJECTED') {
                $studentsMap[$norm]['rejected_count']++;
            } elseif ($log->decision === 'DUPLICATE') {
                $studentsMap[$norm]['repeated_count']++;
            }

            if ($studentsMap[$norm]['latest_scan'] === null) {
                $studentsMap[$norm]['latest_scan'] = $scanItem;
            }
        }

        // 2. Resolve students against Official Student Registry & Portal accounts
        $validMatrics = array_filter(array_keys($studentsMap), fn ($m) => !str_starts_with($m, 'UNKNOWN_'));

        $registryMap = [];
        if (!empty($validMatrics) && Schema::hasTable('official_students')) {
            $officialRows = DB::table('official_students')
                ->whereIn('matric_number', $validMatrics)
                ->orWhereIn('normalized_matric_number', $validMatrics)
                ->get();

            foreach ($officialRows as $off) {
                $n1 = $this->matricService->normalize((string) $off->matric_number);
                $n2 = $off->normalized_matric_number ? $this->matricService->normalize((string) $off->normalized_matric_number) : null;
                if ($n1) $registryMap[$n1] = $off;
                if ($n2) $registryMap[$n2] = $off;
            }
        }

        $portalMap = [];
        if (!empty($validMatrics) && Schema::hasTable('students')) {
            $portalRows = DB::table('students')
                ->whereIn('matric_no', $validMatrics)
                ->get();

            foreach ($portalRows as $port) {
                $n = $this->matricService->normalize((string) $port->matric_no);
                if ($n) $portalMap[$n] = $port;
            }
        }

        // 3. Enrich student objects
        $enriched = [];
        foreach ($studentsMap as $norm => $item) {
            $official = $registryMap[$norm] ?? null;
            $portal   = $portalMap[$norm] ?? null;

            if ($official) {
                $deptName = trim((string) ($official->department ?? '')) ?: 'Unassigned Department';
                $rawLevel = trim((string) ($official->level ?? ''));
                $cleanLevelNum = preg_replace('/[^0-9]/', '', $rawLevel);
                $levelKey = $cleanLevelNum !== '' ? ($cleanLevelNum . 'L') : 'UNASSIGNED';
                $levelLabel = $cleanLevelNum !== '' ? ($cleanLevelNum . ' Level') : 'Unassigned Level';

                $item['full_name']            = $official->full_name ?? ($portal->full_name ?? 'Official Student');
                $item['department']           = $deptName;
                $item['department_code']      = $official->department_code ?? null;
                $item['faculty']              = $official->faculty ?? null;
                $item['level']                = $rawLevel ?: null;
                $item['level_key']            = $levelKey;
                $item['level_label']          = $levelLabel;
                $item['is_registry_verified'] = true;
            } else {
                $fbDept = trim((string) ($item['fallback_dept'] ?? ''));
                $fbLvl  = preg_replace('/[^0-9]/', '', (string) ($item['fallback_level'] ?? ''));
                $item['full_name']            = $portal->full_name ?? (str_starts_with($norm, 'UNKNOWN_') ? 'Unresolved Pass Scan' : "Unregistered Student ({$norm})");
                $item['department']           = $fbDept !== '' ? $fbDept : 'Unmapped / External Registry';
                $item['department_code']      = null;
                $item['faculty']              = null;
                $item['level']                = $fbLvl !== '' ? $fbLvl : null;
                $item['level_key']            = $fbLvl !== '' ? ($fbLvl . 'L') : 'UNASSIGNED';
                $item['level_label']          = $fbLvl !== '' ? ($fbLvl . ' Level') : 'Unassigned Level';
                $item['is_registry_verified'] = false;
            }

            $item['profile_photo_path'] = $portal->profile_photo_path ?? null;

            $enriched[] = $item;
        }

        // 4. Apply text search, department, and level filters
        $filtered = collect($enriched)->filter(function ($st) use ($filters) {
            if (!empty($filters['q'])) {
                $q = strtolower(trim((string) $filters['q']));
                $nameMatch = str_contains(strtolower($st['full_name'] ?? ''), $q);
                $matricMatch = str_contains(strtolower($st['matric_no'] ?? ''), $q);
                $scanMatch = collect($st['scans'] ?? [])->contains(fn ($s) => str_contains(strtolower(($s['course_code'] ?? '') . ' ' . ($s['examiner_name'] ?? '')), $q));
                if (!$nameMatch && !$matricMatch && !$scanMatch) {
                    return false;
                }
            }

            if (!empty($filters['department'])) {
                $targetDept = strtolower(trim((string) $filters['department']));
                if (strtolower(trim($st['department'] ?? '')) !== $targetDept) {
                    return false;
                }
            }

            if (!empty($filters['level'])) {
                $targetLevel = strtolower(trim((string) $filters['level']));
                $targetLevelDigits = preg_replace('/[^0-9]/', '', $targetLevel);
                if ($targetLevel === 'unassigned' || $targetLevel === 'unassigned level') {
                    if ($st['level_key'] !== 'UNASSIGNED') {
                        return false;
                    }
                } else {
                    $stLevelDigits = preg_replace('/[^0-9]/', '', (string) ($st['level'] ?? ''));
                    if ($stLevelDigits !== $targetLevelDigits) {
                        return false;
                    }
                }
            }

            return true;
        })->values();

        // 5. Assemble hierarchy: Department -> Level -> Assessment & Students
        $hierarchy = [];
        $overallSummary = [
            'total_scans'    => 0,
            'approved_scans' => 0,
            'entry_scans'    => 0,
            'exit_scans'     => 0,
            'rejected_scans' => 0,
            'repeated_scans' => 0,
            'total_students' => $filtered->count(),
        ];

        foreach ($filtered as $st) {
            $deptName   = $st['department'];
            $levelKey   = $st['level_key'];
            $levelLabel = $st['level_label'];

            if (!isset($hierarchy[$deptName])) {
                $hierarchy[$deptName] = [
                    'department_name' => $deptName,
                    'department_code' => $st['department_code'] ?? null,
                    'faculty'         => $st['faculty'] ?? null,
                    'summary'         => [
                        'total_students' => 0,
                        'total_scans'    => 0,
                        'approved_scans' => 0,
                        'entry_scans'    => 0,
                        'exit_scans'     => 0,
                        'rejected_scans' => 0,
                        'repeated_scans' => 0,
                    ],
                    'levels' => [],
                ];
            }

            if (!isset($hierarchy[$deptName]['levels'][$levelKey])) {
                $hierarchy[$deptName]['levels'][$levelKey] = [
                    'level_key'   => $levelKey,
                    'level_label' => $levelLabel,
                    'raw_level'   => $st['level'],
                    'summary'     => [
                        'total_students' => 0,
                        'total_scans'    => 0,
                        'approved_scans' => 0,
                        'entry_scans'    => 0,
                        'exit_scans'     => 0,
                        'rejected_scans' => 0,
                        'repeated_scans' => 0,
                    ],
                    'assessments' => [],
                    'students'    => [],
                ];
            }

            $hierarchy[$deptName]['levels'][$levelKey]['students'][] = $st;

            // Group this student's scans by Assessment inside Level -> Assessment -> Student -> Scans
            $byAssess = [];
            foreach ($st['scans'] as $sc) {
                $aKey = !empty($sc['timetable_id'])
                    ? 'TT_' . $sc['timetable_id']
                    : (!empty($sc['course_code']) ? 'CC_' . $sc['course_code'] : 'GENERAL');
                if (!isset($byAssess[$aKey])) {
                    $byAssess[$aKey] = [
                        'timetable_id'    => $sc['timetable_id'] ?? null,
                        'course_code'     => $sc['course_code'] ?: 'UNASSIGNED',
                        'course_title'    => $sc['course_title'] ?: 'General / Unassigned Pass Scan',
                        'venue'           => $sc['venue'] ?? null,
                        'assessment_type' => $sc['assessment_type'] ?? null,
                        'scans'           => [],
                        'approved'        => 0,
                        'entry'           => 0,
                        'exit'            => 0,
                        'repeated'        => 0,
                        'rejected'        => 0,
                    ];
                }
                $byAssess[$aKey]['scans'][] = $sc;
                if ($sc['decision'] === 'APPROVED') {
                    $byAssess[$aKey]['approved']++;
                    if (str_contains((string) ($sc['scan_direction'] ?? ''), 'Exit')) {
                        $byAssess[$aKey]['exit']++;
                    } else {
                        $byAssess[$aKey]['entry']++;
                    }
                } elseif ($sc['decision'] === 'DUPLICATE') {
                    $byAssess[$aKey]['repeated']++;
                } elseif ($sc['decision'] === 'REJECTED') {
                    $byAssess[$aKey]['rejected']++;
                }
            }

            foreach ($byAssess as $aKey => $aBucket) {
                if (!isset($hierarchy[$deptName]['levels'][$levelKey]['assessments'][$aKey])) {
                    $hierarchy[$deptName]['levels'][$levelKey]['assessments'][$aKey] = [
                        'assessment_key'  => $aKey,
                        'timetable_id'    => $aBucket['timetable_id'],
                        'course_code'     => $aBucket['course_code'],
                        'course_title'    => $aBucket['course_title'],
                        'venue'           => $aBucket['venue'],
                        'assessment_type' => $aBucket['assessment_type'],
                        'summary'         => ['students' => 0, 'scans' => 0, 'entry' => 0, 'exit' => 0, 'repeated' => 0, 'rejected' => 0],
                        'students'        => [],
                    ];
                }
                $stForAssess = $st;
                $stForAssess['scans'] = $aBucket['scans'];
                $stForAssess['total_scans'] = count($aBucket['scans']);
                $hierarchy[$deptName]['levels'][$levelKey]['assessments'][$aKey]['students'][] = $stForAssess;
                $hierarchy[$deptName]['levels'][$levelKey]['assessments'][$aKey]['summary']['students']++;
                $hierarchy[$deptName]['levels'][$levelKey]['assessments'][$aKey]['summary']['scans'] += count($aBucket['scans']);
                $hierarchy[$deptName]['levels'][$levelKey]['assessments'][$aKey]['summary']['entry'] += $aBucket['entry'];
                $hierarchy[$deptName]['levels'][$levelKey]['assessments'][$aKey]['summary']['exit'] += $aBucket['exit'];
                $hierarchy[$deptName]['levels'][$levelKey]['assessments'][$aKey]['summary']['repeated'] += $aBucket['repeated'];
                $hierarchy[$deptName]['levels'][$levelKey]['assessments'][$aKey]['summary']['rejected'] += $aBucket['rejected'];
            }

            // Stats
            $scansCount = $st['total_scans'];
            $appCount   = $st['approved_count'];
            $entCount   = $st['entry_count'] ?? 0;
            $extCount   = $st['exit_count'] ?? 0;
            $rejCount   = $st['rejected_count'];
            $repCount   = $st['repeated_count'];

            $hierarchy[$deptName]['levels'][$levelKey]['summary']['total_students']++;
            $hierarchy[$deptName]['levels'][$levelKey]['summary']['total_scans']    += $scansCount;
            $hierarchy[$deptName]['levels'][$levelKey]['summary']['approved_scans'] += $appCount;
            $hierarchy[$deptName]['levels'][$levelKey]['summary']['entry_scans']    += $entCount;
            $hierarchy[$deptName]['levels'][$levelKey]['summary']['exit_scans']     += $extCount;
            $hierarchy[$deptName]['levels'][$levelKey]['summary']['rejected_scans'] += $rejCount;
            $hierarchy[$deptName]['levels'][$levelKey]['summary']['repeated_scans'] += $repCount;

            $hierarchy[$deptName]['summary']['total_students']++;
            $hierarchy[$deptName]['summary']['total_scans']    += $scansCount;
            $hierarchy[$deptName]['summary']['approved_scans'] += $appCount;
            $hierarchy[$deptName]['summary']['entry_scans']    += $entCount;
            $hierarchy[$deptName]['summary']['exit_scans']     += $extCount;
            $hierarchy[$deptName]['summary']['rejected_scans'] += $rejCount;
            $hierarchy[$deptName]['summary']['repeated_scans'] += $repCount;

            $overallSummary['total_scans']    += $scansCount;
            $overallSummary['approved_scans'] += $appCount;
            $overallSummary['entry_scans']    += $entCount;
            $overallSummary['exit_scans']     += $extCount;
            $overallSummary['rejected_scans'] += $rejCount;
            $overallSummary['repeated_scans'] += $repCount;
        }

        // Sort departments
        uksort($hierarchy, function ($a, $b) {
            if ($a === 'Unmapped / External Registry') return 1;
            if ($b === 'Unmapped / External Registry') return -1;
            return strcasecmp($a, $b);
        });

        // Sort levels within department
        foreach ($hierarchy as &$deptGroup) {
            uksort($deptGroup['levels'], function ($a, $b) {
                if ($a === 'UNASSIGNED') return 1;
                if ($b === 'UNASSIGNED') return -1;
                $na = (int) preg_replace('/[^0-9]/', '', $a);
                $nb = (int) preg_replace('/[^0-9]/', '', $b);
                return $na <=> $nb;
            });

            foreach ($deptGroup['levels'] as &$lvlGroup) {
                usort($lvlGroup['students'], function ($sa, $sb) {
                    return strcasecmp($sa['full_name'] ?? '', $sb['full_name'] ?? '');
                });
            }
            unset($lvlGroup);
        }
        unset($deptGroup);

        return [
            'hierarchy'               => $hierarchy,
            'overall_summary'         => $overallSummary,
            'total_students_count'    => $filtered->count(),
            'total_departments_count' => count($hierarchy),
        ];
    }
}
