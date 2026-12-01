<?php

namespace App\Services;

use Carbon\Carbon;

class AssessmentTimeStatus
{
    public function __construct(
        public readonly string $state,
        public readonly bool $can_scan,
        public readonly bool $can_start_session,
        public readonly bool $can_enter,
        public readonly bool $can_depart,
        public readonly bool $can_submit,
        public readonly ?string $scan_classification,
        public readonly ?Carbon $early_window_start,
        public readonly ?Carbon $start_time,
        public readonly ?Carbon $end_time,
        public readonly ?Carbon $late_window_end,
        public readonly string $explanation,
        public readonly string $badge_label,
        public readonly string $badge_class,
        public readonly ?string $admin_action_required = null,
        public readonly ?string $relative_label = null,
        public readonly ?string $duration_label = null,
        public readonly string $temporal_tier = AssessmentTimeService::TIER_UPCOMING,
        public readonly string $tier_label = 'Upcoming',
        public readonly bool $is_cross_midnight = false,
    ) {}

    public function isUpcoming(): bool
    {
        return $this->state === AssessmentTimeService::STATE_UPCOMING;
    }

    public function isEarlyScanning(): bool
    {
        return $this->state === AssessmentTimeService::STATE_EARLY_SCANNING;
    }

    public function isInProgress(): bool
    {
        return $this->state === AssessmentTimeService::STATE_IN_PROGRESS;
    }

    public function isLateScanning(): bool
    {
        return $this->state === AssessmentTimeService::STATE_LATE_SCANNING;
    }

    public function isEnded(): bool
    {
        return $this->state === AssessmentTimeService::STATE_ENDED;
    }

    public function isCompleted(): bool
    {
        return $this->state === AssessmentTimeService::STATE_COMPLETED;
    }

    public function isCancelled(): bool
    {
        return $this->state === AssessmentTimeService::STATE_CANCELLED;
    }

    public function isInvalidSchedule(): bool
    {
        return $this->state === AssessmentTimeService::STATE_INVALID_SCHEDULE;
    }

    /** Whether scanning / hall operation is currently active (early, regular, or departure grace). */
    public function isOperational(): bool
    {
        return in_array($this->state, [
            AssessmentTimeService::STATE_EARLY_SCANNING,
            AssessmentTimeService::STATE_IN_PROGRESS,
            AssessmentTimeService::STATE_LATE_SCANNING,
        ], true);
    }

    /** Whether assessment has not finished yet (upcoming, early, in-progress, or departure grace). */
    public function isActiveOrUpcoming(): bool
    {
        return $this->state === AssessmentTimeService::STATE_UPCOMING || $this->isOperational();
    }

    /** Whether assessment belongs in historical records (ended, completed, or cancelled). */
    public function isHistorical(): bool
    {
        return in_array($this->state, [
            AssessmentTimeService::STATE_ENDED,
            AssessmentTimeService::STATE_COMPLETED,
            AssessmentTimeService::STATE_CANCELLED,
        ], true);
    }

    public function hasElapsed(): bool
    {
        return $this->isHistorical();
    }

    public function isRecentlyCompleted(): bool
    {
        return $this->temporal_tier === AssessmentTimeService::TIER_RECENTLY_COMPLETED;
    }

    public function isOldHistorical(): bool
    {
        return $this->temporal_tier === AssessmentTimeService::TIER_HISTORICAL;
    }

    /** Context-aware candidate attendance label reflecting live vs elapsed period. */
    public function attendanceStatusLabel(string $rawStatus, bool $assisted = false): string
    {
        $status = strtolower(trim($rawStatus));

        if ($this->hasElapsed()) {
            return match ($status) {
                'submitted'               => 'Submitted',
                'checked_in', 'writing'   => $assisted ? 'Was Writing (Assisted · No Exit)' : 'Was Writing (No Exit)',
                'flagged'                 => 'Flagged (Post-Exam)',
                default                   => 'Not Checked In',
            };
        }

        return match ($status) {
            'submitted'             => 'Submitted',
            'checked_in', 'writing' => $assisted ? 'Writing (Assisted)' : ($this->isLateScanning() ? 'Grace Period (Writing)' : 'Still Writing'),
            'flagged'               => 'Flagged',
            default                 => $this->isLateScanning() ? 'Entry Closed' : ($this->isOperational() ? 'Awaiting Entry' : 'No Attendance'),
        };
    }

    public function presenceMetricLabel(): string
    {
        return $this->hasElapsed() ? 'Was Present' : 'Present';
    }

    public function inProgressMetricLabel(): string
    {
        return $this->hasElapsed() ? 'Was Writing (No Exit)' : 'Still Writing';
    }

    public function absentMetricLabel(): string
    {
        return $this->hasElapsed() ? 'Not Checked In' : 'Awaiting Entry';
    }

    /** Centralised hall operational window message for Examiner & Admin hall activity panels. */
    public function hallWindowSummary(): array
    {
        return match ($this->state) {
            AssessmentTimeService::STATE_EARLY_SCANNING => [
                'headline' => 'Early Check-In Open',
                'subline'  => $this->relative_label ?: 'Entry verification active ahead of start time.',
                'tone'     => 'navy',
            ],
            AssessmentTimeService::STATE_IN_PROGRESS => [
                'headline' => 'Examination Currently In Progress',
                'subline'  => $this->relative_label ?: 'Hall entry and script submission scans are active.',
                'tone'     => 'emerald',
            ],
            AssessmentTimeService::STATE_LATE_SCANNING => [
                'headline' => 'Departure Grace Active',
                'subline'  => $this->relative_label ?: 'New entry closed; script submission scans remain open.',
                'tone'     => 'amber',
            ],
            AssessmentTimeService::STATE_ENDED, AssessmentTimeService::STATE_COMPLETED => [
                'headline' => $this->isRecentlyCompleted() ? 'Recently Completed · Grace Period Ended' : 'Historical Examination · Window Ended',
                'subline'  => $this->relative_label ?: 'Operational hall window has elapsed; attendance records preserved for review.',
                'tone'     => 'neutral',
            ],
            AssessmentTimeService::STATE_CANCELLED => [
                'headline' => 'Assessment Cancelled',
                'subline'  => 'Hall operations closed for this cancelled assessment.',
                'tone'     => 'red',
            ],
            AssessmentTimeService::STATE_INVALID_SCHEDULE => [
                'headline' => 'Schedule Incomplete',
                'subline'  => $this->explanation,
                'tone'     => 'red',
            ],
            default => [
                'headline' => 'Yet to Begin',
                'subline'  => $this->relative_label ?: 'Waiting for early check-in window to open.',
                'tone'     => 'neutral',
            ],
        };
    }

    public function __get(string $name)
    {
        return match ($name) {
            'is_upcoming'         => $this->isUpcoming(),
            'is_early_scanning'   => $this->isEarlyScanning(),
            'is_regular_scanning',
            'is_in_progress'      => $this->isInProgress(),
            'is_late_scanning'    => $this->isLateScanning(),
            'is_ended',
            'is_closed'           => $this->isEnded(),
            'is_completed'        => $this->isCompleted(),
            'is_cancelled'        => $this->isCancelled(),
            'is_invalid_schedule' => $this->isInvalidSchedule(),
            default               => null,
        };
    }

    public function __isset(string $name): bool
    {
        return in_array($name, [
            'is_upcoming', 'is_early_scanning', 'is_regular_scanning',
            'is_in_progress', 'is_late_scanning', 'is_ended', 'is_closed',
            'is_completed', 'is_cancelled', 'is_invalid_schedule'
        ], true);
    }

    public function canScan(): bool
    {
        return $this->can_scan;
    }

    public function canEnter(): bool
    {
        return $this->can_enter;
    }

    public function canDepart(): bool
    {
        return $this->can_depart;
    }

    public function canSubmit(): bool
    {
        return $this->can_submit;
    }

    public function toArray(): array
    {
        return [
            'state'                  => $this->state,
            'can_scan'               => $this->can_scan,
            'can_start_session'      => $this->can_start_session,
            'can_enter'              => $this->can_enter,
            'can_depart'             => $this->can_depart,
            'can_submit'             => $this->can_submit,
            'scan_classification'    => $this->scan_classification,
            'early_window_start'     => $this->early_window_start?->toIso8601String(),
            'start_time'             => $this->start_time?->toIso8601String(),
            'end_time'               => $this->end_time?->toIso8601String(),
            'late_window_end'        => $this->late_window_end?->toIso8601String(),
            'explanation'            => $this->explanation,
            'badge_label'            => $this->badge_label,
            'badge_class'            => $this->badge_class,
            'admin_action_required'  => $this->admin_action_required,
            'relative_label'         => $this->relative_label,
            'duration_label'         => $this->duration_label,
            'temporal_tier'          => $this->temporal_tier,
            'tier_label'             => $this->tier_label,
            'is_cross_midnight'      => $this->is_cross_midnight,
        ];
    }
}
