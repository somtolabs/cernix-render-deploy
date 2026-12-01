<?php

namespace App\Services;

use Carbon\Carbon;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class AssessmentTimeService
{
    public const TIMEZONE = 'Africa/Lagos';
    public const EARLY_WINDOW_MINUTES = 30;
    public const LATE_GRACE_MINUTES = 15;
    public const RECENT_COMPLETION_DAYS = 3;

    public const TIER_UPCOMING = 'upcoming';
    public const TIER_CURRENT = 'current';
    public const TIER_RECENTLY_COMPLETED = 'recently_completed';
    public const TIER_HISTORICAL = 'historical';

    public const STATE_UPCOMING = 'upcoming';
    public const STATE_EARLY_SCANNING = 'early_scanning';
    public const STATE_IN_PROGRESS = 'in_progress';
    public const STATE_LATE_SCANNING = 'late_scanning';
    public const STATE_ENDED = 'ended';
    public const STATE_COMPLETED = 'completed';
    public const STATE_CANCELLED = 'cancelled';
    public const STATE_INVALID_SCHEDULE = 'invalid_schedule';

    public const SCAN_EARLY = 'early_scan';
    public const SCAN_REGULAR = 'regular_scan';
    public const SCAN_LATE = 'late_scan';

    public const TYPE_EXAM = 'exam';
    public const TYPE_TEST = 'test';
    public const TYPE_MAKEUP = 'makeup';

    /**
     * Normalize an assessment type to one of: 'exam', 'test', 'makeup'.
     * Handles naming variations safely: null, '', 'exam', 'test', 'tests',
     * 'makeup', 'make_up', 'make-up', 'makeup_exam', 'make_up_exam'.
     */
    public static function normalizeType(?string $type): string
    {
        $normalized = strtolower(trim((string) $type));
        $normalized = str_replace(['-', ' '], '_', $normalized);

        return match ($normalized) {
            'test', 'tests' => self::TYPE_TEST,
            'makeup', 'make_up', 'makeup_exam', 'make_up_exam' => self::TYPE_MAKEUP,
            default => self::TYPE_EXAM,
        };
    }

    /**
     * Check if the assessment type is a regular examination.
     */
    public static function isExam(?string $type): bool
    {
        return self::normalizeType($type) === self::TYPE_EXAM;
    }

    /**
     * Check if the assessment type is an in-semester test.
     */
    public static function isTest(?string $type): bool
    {
        return self::normalizeType($type) === self::TYPE_TEST;
    }

    /**
     * Check if the assessment type is a make-up examination.
     */
    public static function isMakeup(?string $type): bool
    {
        return self::normalizeType($type) === self::TYPE_MAKEUP;
    }

    /**
     * Get a human-readable title for the assessment category.
     */
    public static function categoryTitle(string $type, bool $short = false): string
    {
        $canonical = self::normalizeType($type);

        if ($short) {
            return match ($canonical) {
                self::TYPE_TEST => 'Test',
                self::TYPE_MAKEUP => 'Make-up',
                default => 'Exam',
            };
        }

        return match ($canonical) {
            self::TYPE_TEST => 'In-Semester Tests',
            self::TYPE_MAKEUP => 'Make-up Examinations',
            default => 'Regular Examinations',
        };
    }

    /**
     * Get the institutional operational status for an assessment.
     *
     * @param object|array|int $assessment Timetable model/stdClass, array, or timetable ID.
     * @param Carbon|null $now Optional mock/frozen Carbon instance.
     */
    public function getStatus(object|array|int $assessment, ?Carbon $now = null): AssessmentTimeStatus
    {
        $exam = $this->resolveAssessment($assessment);
        if (! $exam) {
            return new AssessmentTimeStatus(
                state: self::STATE_INVALID_SCHEDULE,
                can_scan: false,
                can_start_session: false,
                can_enter: false,
                can_depart: false,
                can_submit: false,
                scan_classification: null,
                early_window_start: null,
                start_time: null,
                end_time: null,
                late_window_end: null,
                explanation: 'Assessment record could not be found.',
                badge_label: 'Not Found',
                badge_class: 'aws-badge-invalid',
                admin_action_required: 'Assessment record missing from database.',
                relative_label: 'Not found'
            );
        }

        $storedStatus = strtolower(trim((string) ($exam->status ?? 'scheduled')));
        $tz = new DateTimeZone(self::TIMEZONE);
        $currentNow = $now ? $now->copy()->setTimezone($tz) : Carbon::now($tz);

        if ($storedStatus === 'cancelled') {
            return new AssessmentTimeStatus(
                state: self::STATE_CANCELLED,
                can_scan: false,
                can_start_session: false,
                can_enter: false,
                can_depart: false,
                can_submit: false,
                scan_classification: null,
                early_window_start: null,
                start_time: null,
                end_time: null,
                late_window_end: null,
                explanation: 'This assessment has been cancelled. Scanning is disabled.',
                badge_label: 'Cancelled',
                badge_class: 'aws-badge-cancelled',
                relative_label: 'Cancelled',
                temporal_tier: self::TIER_HISTORICAL,
                tier_label: 'Cancelled'
            );
        }

        if ($storedStatus === 'completed') {
            $compDateRaw = trim((string) ($exam->exam_date ?? ''));
            $compDate = preg_match('/^\d{4}-\d{2}-\d{2}/', $compDateRaw, $cm) ? $cm[0] : '';
            $isRecentCompleted = true;
            if ($compDate !== '') {
                try {
                    $cDay = Carbon::parse($compDate, self::TIMEZONE)->endOfDay();
                    $isRecentCompleted = ! $cDay->lt($currentNow->copy()->subDays(self::RECENT_COMPLETION_DAYS)->startOfDay());
                } catch (Throwable) {
                    $isRecentCompleted = false;
                }
            }
            if (property_exists($exam, 'exam_session_is_active') && $exam->exam_session_is_active === false) {
                $isRecentCompleted = false;
            }

            return new AssessmentTimeStatus(
                state: self::STATE_COMPLETED,
                can_scan: false,
                can_start_session: false,
                can_enter: false,
                can_depart: false,
                can_submit: false,
                scan_classification: null,
                early_window_start: null,
                start_time: null,
                end_time: null,
                late_window_end: null,
                explanation: 'This assessment has been marked as completed. Scanning is closed.',
                badge_label: 'Completed',
                badge_class: 'aws-badge-completed',
                relative_label: $isRecentCompleted ? 'Recently completed' : ('Completed ' . ($compDate !== '' ? Carbon::parse($compDate, self::TIMEZONE)->format('d M Y') : '')),
                temporal_tier: $isRecentCompleted ? self::TIER_RECENTLY_COMPLETED : self::TIER_HISTORICAL,
                tier_label: $isRecentCompleted ? 'Recently Completed' : 'Historical'
            );
        }

        $examDateRaw = trim((string) ($exam->exam_date ?? ''));
        $examDate = preg_match('/^\d{4}-\d{2}-\d{2}/', $examDateRaw, $m) ? $m[0] : $examDateRaw;
        $endDateRaw = trim((string) ($exam->end_date ?? ''));
        $endDate = preg_match('/^\d{4}-\d{2}-\d{2}/', $endDateRaw, $em) ? $em[0] : $examDate;
        $startTime = trim((string) ($exam->start_time ?? ''));
        $endTime = trim((string) ($exam->end_time ?? ''));

        if ($examDate === '' || $startTime === '' || $endTime === '') {
            $missing = [];
            if ($examDate === '') {
                $missing[] = 'date';
            }
            if ($startTime === '') {
                $missing[] = 'start time';
            }
            if ($endTime === '') {
                $missing[] = 'end time';
            }

            return new AssessmentTimeStatus(
                state: self::STATE_INVALID_SCHEDULE,
                can_scan: false,
                can_start_session: false,
                can_enter: false,
                can_depart: false,
                can_submit: false,
                scan_classification: null,
                early_window_start: null,
                start_time: null,
                end_time: null,
                late_window_end: null,
                explanation: 'Assessment schedule is incomplete (' . implode(', ', $missing) . ' missing). Administrator correction required before scanning can start.',
                badge_label: 'Invalid Schedule',
                badge_class: 'aws-badge-invalid',
                admin_action_required: 'Mandatory schedule fields (' . implode(', ', $missing) . ') are missing.',
                relative_label: 'Schedule incomplete',
                temporal_tier: self::TIER_HISTORICAL,
                tier_label: 'Schedule Incomplete'
            );
        }

        try {
            $parsedStart = Carbon::parse("{$examDate} {$startTime}", self::TIMEZONE);
            $parsedEnd = Carbon::parse("{$endDate} {$endTime}", self::TIMEZONE);
        } catch (Throwable) {
            return new AssessmentTimeStatus(
                state: self::STATE_INVALID_SCHEDULE,
                can_scan: false,
                can_start_session: false,
                can_enter: false,
                can_depart: false,
                can_submit: false,
                scan_classification: null,
                early_window_start: null,
                start_time: null,
                end_time: null,
                late_window_end: null,
                explanation: 'Assessment schedule contains an unparseable date or time.',
                badge_label: 'Invalid Schedule',
                badge_class: 'aws-badge-invalid',
                admin_action_required: 'Invalid date or time format in timetable.',
                temporal_tier: self::TIER_HISTORICAL,
                tier_label: 'Schedule Incomplete'
            );
        }

        if ($parsedEnd->lte($parsedStart)) {
            return new AssessmentTimeStatus(
                state: self::STATE_INVALID_SCHEDULE,
                can_scan: false,
                can_start_session: false,
                can_enter: false,
                can_depart: false,
                can_submit: false,
                scan_classification: null,
                early_window_start: null,
                start_time: $parsedStart,
                end_time: $parsedEnd,
                late_window_end: null,
                explanation: 'Assessment end time must be later than start time.',
                badge_label: 'Invalid Schedule',
                badge_class: 'aws-badge-invalid',
                admin_action_required: 'End time is earlier than or equal to start time.',
                temporal_tier: self::TIER_HISTORICAL,
                tier_label: 'Schedule Incomplete'
            );
        }

        $earlyStart = $parsedStart->copy()->subMinutes(self::EARLY_WINDOW_MINUTES);
        $lateEnd = $parsedEnd->copy()->addMinutes(self::LATE_GRACE_MINUTES);
        $isCrossMidnight = ! $lateEnd->isSameDay($parsedStart);
        $durationMins = (int) $parsedStart->diffInMinutes($parsedEnd);
        $durationLabel = $this->formatMinutesCompact($durationMins);

        // Before 30-minute early window: Unavailable / Upcoming
        if ($currentNow->lt($earlyStart)) {
            $minsToStart = max(1, (int) ceil($currentNow->diffInSeconds($parsedStart) / 60));
            $relativeLabel = match (true) {
                $minsToStart <= 90 => 'Starts in ' . $this->formatMinutesCompact($minsToStart),
                $parsedStart->isSameDay($currentNow) => 'Today · starts at ' . $parsedStart->format('g:i A'),
                $parsedStart->isSameDay($currentNow->copy()->addDay()) => 'Tomorrow · ' . $parsedStart->format('g:i A'),
                default => 'Scheduled ' . $parsedStart->format('D, d M · g:i A'),
            };

            return new AssessmentTimeStatus(
                state: self::STATE_UPCOMING,
                can_scan: false,
                can_start_session: false,
                can_enter: false,
                can_depart: false,
                can_submit: false,
                scan_classification: null,
                early_window_start: $earlyStart,
                start_time: $parsedStart,
                end_time: $parsedEnd,
                late_window_end: $lateEnd,
                explanation: 'Scanning opens at ' . $earlyStart->format('g:i A') . ' (30 minutes before scheduled start time).',
                badge_label: 'Upcoming (Opens ' . $earlyStart->format('g:i A') . ')',
                badge_class: 'aws-badge-upcoming',
                relative_label: $relativeLabel,
                duration_label: $durationLabel,
                temporal_tier: self::TIER_UPCOMING,
                tier_label: 'Upcoming',
                is_cross_midnight: $isCrossMidnight
            );
        }

        // Early scanning: exactly 30 minutes before start_time up to before start_time
        if ($currentNow->gte($earlyStart) && $currentNow->lt($parsedStart)) {
            $minsToStart = max(1, (int) ceil($currentNow->diffInSeconds($parsedStart) / 60));

            return new AssessmentTimeStatus(
                state: self::STATE_EARLY_SCANNING,
                can_scan: true,
                can_start_session: true,
                can_enter: true,
                can_depart: false,
                can_submit: false,
                scan_classification: self::SCAN_EARLY,
                early_window_start: $earlyStart,
                start_time: $parsedStart,
                end_time: $parsedEnd,
                late_window_end: $lateEnd,
                explanation: 'Early scanning is open for student entry and check-in until ' . $parsedStart->format('g:i A') . '.',
                badge_label: 'Early Scanning Open',
                badge_class: 'aws-badge-early',
                relative_label: 'Early check-in · starts in ' . $this->formatMinutesCompact($minsToStart),
                duration_label: $durationLabel,
                temporal_tier: self::TIER_CURRENT,
                tier_label: 'Current Window',
                is_cross_midnight: $isCrossMidnight
            );
        }

        // Regular scanning: exactly at start_time up to before end_time
        if ($currentNow->gte($parsedStart) && $currentNow->lt($parsedEnd)) {
            $minsToEnd = max(1, (int) ceil($currentNow->diffInSeconds($parsedEnd) / 60));

            return new AssessmentTimeStatus(
                state: self::STATE_IN_PROGRESS,
                can_scan: true,
                can_start_session: true,
                can_enter: true,
                can_depart: true,
                can_submit: true,
                scan_classification: self::SCAN_REGULAR,
                early_window_start: $earlyStart,
                start_time: $parsedStart,
                end_time: $parsedEnd,
                late_window_end: $lateEnd,
                explanation: 'Regular scanning is active for student entry and departure until ' . $parsedEnd->format('g:i A') . '.',
                badge_label: 'In Progress (Active)',
                badge_class: 'aws-badge-progress',
                relative_label: 'Currently in progress · ends in ' . $this->formatMinutesCompact($minsToEnd),
                duration_label: $durationLabel,
                temporal_tier: self::TIER_CURRENT,
                tier_label: 'Current Window',
                is_cross_midnight: $isCrossMidnight
            );
        }

        // Late scanning: exactly at end_time up to exactly end_time + 15 minutes (inclusive)
        if ($currentNow->gte($parsedEnd) && $currentNow->lte($lateEnd)) {
            $minsToGrace = max(0, (int) ceil($currentNow->diffInSeconds($lateEnd) / 60));

            return new AssessmentTimeStatus(
                state: self::STATE_LATE_SCANNING,
                can_scan: true,
                can_start_session: true,
                can_enter: false,
                can_depart: true,
                can_submit: true,
                scan_classification: self::SCAN_LATE,
                early_window_start: $earlyStart,
                start_time: $parsedStart,
                end_time: $parsedEnd,
                late_window_end: $lateEnd,
                explanation: 'Late scanning is open for student departure and script submission only until ' . $lateEnd->format('g:i A') . '. New student entry is disabled.',
                badge_label: 'Late Scanning (Departure Only)',
                badge_class: 'aws-badge-late',
                relative_label: $minsToGrace > 0
                    ? 'Departure grace active · closes in ' . $this->formatMinutesCompact($minsToGrace)
                    : 'Departure grace closing at ' . $lateEnd->format('g:i A'),
                duration_label: $durationLabel,
                temporal_tier: self::TIER_CURRENT,
                tier_label: 'Departure Grace',
                is_cross_midnight: $isCrossMidnight
            );
        }

        // After closing boundary: Closed / Ended — differentiate Recently Completed vs Historical
        $isRecentClosed = ! $lateEnd->lt($currentNow->copy()->subDays(self::RECENT_COMPLETION_DAYS)->startOfDay());
        if (property_exists($exam, 'exam_session_is_active') && $exam->exam_session_is_active === false) {
            $isRecentClosed = false;
        }
        $endedLabel = $parsedEnd->isSameDay($currentNow)
            ? 'Examination ended · closed at ' . $parsedEnd->format('g:i A')
            : 'Ended ' . $parsedEnd->format('D, d M Y');

        return new AssessmentTimeStatus(
            state: self::STATE_ENDED,
            can_scan: false,
            can_start_session: false,
            can_enter: false,
            can_depart: false,
            can_submit: false,
            scan_classification: null,
            early_window_start: $earlyStart,
            start_time: $parsedStart,
            end_time: $parsedEnd,
            late_window_end: $lateEnd,
            explanation: 'The scanning window closed at ' . $lateEnd->format('g:i A') . '. Scanning is no longer permitted.',
            badge_label: 'Scanning Closed',
            badge_class: 'aws-badge-ended',
            relative_label: $endedLabel,
            duration_label: $durationLabel,
            temporal_tier: $isRecentClosed ? self::TIER_RECENTLY_COMPLETED : self::TIER_HISTORICAL,
            tier_label: $isRecentClosed ? 'Recently Completed' : 'Historical',
            is_cross_midnight: $isCrossMidnight
        );
    }

    /**
     * Format minutes cleanly in institutional human-readable style (e.g. "25 mins", "1h 40m").
     */
    public function formatMinutesCompact(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes . ' min' . ($minutes === 1 ? '' : 's');
        }
        $hours = intdiv($minutes, 60);
        $mins = $minutes % 60;

        return $hours . 'h' . ($mins > 0 ? ' ' . $mins . 'm' : '');
    }

    /**
     * Evaluate time_status onto each assessment object in one consistent Africa/Lagos pass.
     *
     * @template T of object
     * @param iterable<int, T> $rows
     * @return \Illuminate\Support\Collection<int, T>
     */
    public function evaluateCollection(iterable $rows, ?Carbon $now = null): \Illuminate\Support\Collection
    {
        $evalNow = ($now ? $now->copy() : $this->getNow())->setTimezone(new DateTimeZone(self::TIMEZONE));

        return collect($rows)->map(function (object $row) use ($evalNow) {
            $row->time_status = $this->getStatus($row, $evalNow);
            if (! empty($row->time_status->duration_label)) {
                $row->duration_label = $row->time_status->duration_label;
            }

            return $row;
        });
    }

    /**
     * Format a timestamp in Africa/Lagos with clear temporal recency context.
     */
    public static function formatHumanTimestamp(string|\DateTimeInterface|null $timestamp, ?\Carbon\CarbonInterface $lagosNow = null): string
    {
        if (empty($timestamp)) {
            return '—';
        }
        try {
            $tz = new DateTimeZone(self::TIMEZONE);
            $now = ($lagosNow ? Carbon::instance($lagosNow) : Carbon::now($tz))->setTimezone($tz);
            $dt = ($timestamp instanceof \DateTimeInterface
                ? Carbon::instance($timestamp)
                : Carbon::parse($timestamp)
            )->setTimezone($tz);

            if ($dt->isSameDay($now)) {
                $minsAgo = (int) $dt->diffInMinutes($now);
                if ($dt->lte($now) && $minsAgo < 60) {
                    return $minsAgo <= 1 ? 'Just now · ' . $dt->format('H:i') : $minsAgo . 'm ago · Today ' . $dt->format('H:i');
                }
                return 'Today · ' . $dt->format('H:i');
            }
            if ($dt->isSameDay($now->copy()->subDay())) {
                return 'Yesterday · ' . $dt->format('H:i');
            }
            return $dt->format('d M Y · H:i');
        } catch (Throwable) {
            return (string) $timestamp;
        }
    }

    /**
     * Get current institutional Carbon datetime.
     */
    public function getNow(): Carbon
    {
        return Carbon::now(self::TIMEZONE);
    }

    /**
     * Get today's calendar date string in Africa/Lagos.
     */
    public function getTodayDateString(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    /**
     * Resolve assessment input to a standard object.
     */
    private function resolveAssessment(object|array|int $assessment): ?object
    {
        if (is_int($assessment)) {
            return DB::table('timetables')->where('id', $assessment)->first();
        }

        if (is_array($assessment)) {
            return (object) $assessment;
        }

        return $assessment;
    }

    /**
     * Evaluate whether a new QR entry pass may currently be generated for an assessment paper.
     *
     * @return array{allowed: bool, reason: ?string, time_status: AssessmentTimeStatus}
     */
    public function checkPassEligibility(object|array|int $assessment, ?AssessmentTimeStatus $ts = null): array
    {
        $ts ??= $this->getStatus($assessment);

        if ($ts->isCancelled()) {
            return [
                'allowed'     => false,
                'reason'      => 'This examination paper has been cancelled and QR pass generation is closed.',
                'time_status' => $ts,
            ];
        }

        if ($ts->isInvalidSchedule()) {
            return [
                'allowed'     => false,
                'reason'      => 'Schedule details are incomplete for this examination paper. Contact the examination office.',
                'time_status' => $ts,
            ];
        }

        if ($ts->hasElapsed()) {
            return [
                'allowed'     => false,
                'reason'      => 'This examination paper has already ended and new QR passes can no longer be generated.',
                'time_status' => $ts,
            ];
        }

        if ($ts->isLateScanning()) {
            return [
                'allowed'     => false,
                'reason'      => 'Regular hall entry for this examination paper has closed (departure grace active). A new QR entry pass cannot be generated.',
                'time_status' => $ts,
            ];
        }

        return [
            'allowed'     => true,
            'reason'      => null,
            'time_status' => $ts,
        ];
    }

    /**
     * Determine whether an assessment requires prior school fee verification.
     * Tests and make-up examinations are unconditionally fee-exempt.
     */
    public static function requiresPayment(object $exam, ?object $examination = null): bool
    {
        $type = self::normalizeType($exam->assessment_type ?? null);
        if ($type === self::TYPE_TEST || $type === self::TYPE_MAKEUP) {
            return false;
        }

        $paymentOverride = property_exists($exam, 'payment_required') ? $exam->payment_required : null;
        if (
            self::settingBoolean('allow_payment_not_required_exams', true)
            && Schema::hasColumn('timetables', 'payment_required')
            && $paymentOverride !== null
        ) {
            return (bool) $paymentOverride;
        }

        $parentPayment = null;
        if ($examination !== null && property_exists($examination, 'payment_required')) {
            $parentPayment = $examination->payment_required;
        } elseif (
            ! empty($exam->examination_id)
            && Schema::hasTable('examinations')
            && Schema::hasColumn('examinations', 'payment_required')
        ) {
            $parentPayment = DB::table('examinations')
                ->where('id', (int) $exam->examination_id)
                ->value('payment_required');
        }

        if (
            self::settingBoolean('allow_payment_not_required_exams', true)
            && $parentPayment !== null
        ) {
            return (bool) $parentPayment;
        }

        return self::settingBoolean('default_exam_payment_required', true);
    }

    private static function settingBoolean(string $key, bool $default): bool
    {
        if (! Schema::hasTable('cernix_settings')) {
            return $default;
        }

        $value = DB::table('cernix_settings')->where('key', $key)->value('value');

        return $value === null
            ? $default
            : in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true);
    }
}
