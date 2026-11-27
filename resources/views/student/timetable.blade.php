@extends('layouts.student-portal')

@section('title', 'Student Timetable')

@section('student-content')
@php
    $tf = \App\Services\AssessmentTimeService::normalizeType($timetableTypeFilter ?? 'exam');
    $typeHeading = match($tf) {
        'test'   => 'In-Semester Tests',
        'makeup' => 'Make-up Examinations',
        default  => 'Regular Examinations',
    };
    $typeDescription = match($tf) {
        'test'   => 'Continuous assessment schedule for your department and level.',
        'makeup' => 'Supplementary and make-up examination schedule.',
        default  => 'Official examinations assigned for your active session.',
    };

    $filteredTimetable = $timetable->filter(function($e) use ($tf) {
        return \App\Services\AssessmentTimeService::normalizeType($e->assessment_type ?? null) === $tf;
    })->values();

    $examTotal   = $timetable->filter(fn($e) => \App\Services\AssessmentTimeService::isExam($e->assessment_type ?? null))->count();
    $testTotal   = $timetable->filter(fn($e) => \App\Services\AssessmentTimeService::isTest($e->assessment_type ?? null))->count();
    $makeupTotal = $timetable->filter(fn($e) => \App\Services\AssessmentTimeService::isMakeup($e->assessment_type ?? null))->count();
@endphp

<style>
    .tt-page-head { margin: 0 0 14px; }
    .tt-page-head .stu-head-eyebrow { margin-bottom: 4px; }
    .tt-page-head h1 { margin: 0; font-size: clamp(22px, 4vw, 28px); font-weight: 800; letter-spacing: -.03em; line-height: 1.1; color: var(--ink); }
    .tt-page-head p { margin: 5px 0 0; font-size: 13px; color: var(--ink-3); }

    .tt-tabs-bar {
        display: flex; align-items: center; justify-content: space-between;
        gap: 8px; flex-wrap: wrap; margin-bottom: 14px;
        border-bottom: 1px solid var(--line); padding-bottom: 10px;
    }
    .tt-tabs { display: flex; gap: 6px; flex-wrap: wrap; }
    .tt-tab {
        display: inline-flex; align-items: center; gap: 6px;
        min-height: 34px; padding: 0 12px; border-radius: 8px;
        font-size: 12.5px; font-weight: 700; text-decoration: none;
        color: var(--ink-2); background: var(--bg-2); border: 1px solid var(--line);
        transition: border-color .12s, background .12s;
    }
    .tt-tab:hover { border-color: var(--navy); color: var(--navy); }
    .tt-tab.is-active { background: var(--navy); color: #fff; border-color: var(--navy); }
    .tt-tab-count {
        font-family: 'JetBrains Mono', ui-monospace, monospace;
        font-size: 10.5px; opacity: .82;
    }
    @media (max-width: 480px) {
        .tt-tabs { width: 100%; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .tt-tab { justify-content: center; padding: 0 6px; font-size: 11.5px; }
    }
</style>

<div class="tt-page-head">
    <p class="stu-head-eyebrow">Assessment Schedule</p>
    <h1>{{ $typeHeading }}</h1>
    <p>{{ $typeDescription }}</p>
</div>

<div class="tt-tabs-bar">
    <div class="tt-tabs" role="tablist" aria-label="Assessment categories">
        <a href="{{ route('student.timetable', ['type' => 'exam']) }}"
           class="tt-tab {{ $tf === 'exam' ? 'is-active' : '' }}">
            <span>Examinations</span>
            <span class="tt-tab-count">{{ $examTotal }}</span>
        </a>
        <a href="{{ route('student.timetable', ['type' => 'test']) }}"
           class="tt-tab {{ $tf === 'test' ? 'is-active' : '' }}">
            <span>Tests</span>
            <span class="tt-tab-count">{{ $testTotal }}</span>
        </a>
        <a href="{{ route('student.timetable', ['type' => 'makeup']) }}"
           class="tt-tab {{ $tf === 'makeup' ? 'is-active' : '' }}">
            <span>Make-up</span>
            <span class="tt-tab-count">{{ $makeupTotal }}</span>
        </a>
    </div>
    <span style="font-size:11.5px;font-weight:700;color:var(--ink-3)">
        {{ $filteredTimetable->count() }} {{ $filteredTimetable->count() === 1 ? 'assessment' : 'assessments' }}
    </span>
</div>

@php $timetable = $filteredTimetable; @endphp
@include('student.partials.timetable-list')

@if($tf === 'test' || $tf === 'makeup')
    <div style="margin-top:12px;padding:10px 14px;border:1px solid var(--line);border-radius:8px;background:var(--bg-2);font-size:12px;color:var(--ink-3)">
        Arrive at the designated venue on time with your institutional ID and generated course QR pass.
    </div>
@endif
@endsection
