@extends('layouts.student-portal')

@section('title', 'Print Course QR Pass')

@section('student-content')
<style>
    .qr-print-actions {
        width: min(560px, 100%);
        margin: 0 auto 14px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .qr-print-actions .btn {
        min-height: 38px;
        padding-inline: 14px;
        border-radius: 8px;
        font-size: 13px;
    }
    @media (max-width: 520px) {
        .qr-print-actions { display: grid; grid-template-columns: 1fr; }
        .qr-print-actions .btn { width: 100%; }
    }
</style>

<div class="no-print" style="width:min(560px,100%);margin:0 auto 10px">
    <span style="display:block;font-size:10px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--ink-4)">Print Document</span>
    <h1 style="margin:2px 0 0;font-size:20px;font-weight:700;letter-spacing:-.02em;color:var(--ink)">Printable Course QR Pass</h1>
</div>

@if($token)
    <div class="qr-print-actions no-print">
        <a class="btn btn-ghost" href="{{ route('student.exam-access-id.course', ['timetable' => $passExam->id]) }}">&larr; Back to Course QR Pass</a>
        <button type="button" class="btn btn-primary" onclick="window.print()">Print Course QR</button>
    </div>
    @include('student.partials.exam-access-id')
@else
    <div class="stu-empty no-print">
        <span class="stu-empty-icon" aria-hidden="true">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h8v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h12a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="8" height="4"/></svg>
        </span>
        <b>No course QR pass is ready to print</b>
        <span>Open My Exams / My Tests / Make-up Tests to generate a pass for a specific course.</span>
        <div style="margin-top:16px"><a class="btn btn-primary stu-btn-sm" href="{{ route('student.timetable') }}">Open My Exams</a></div>
    </div>
@endif
@endsection
