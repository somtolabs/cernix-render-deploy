@extends('layouts.student-portal')

@section('title', 'Course QR Pass')

@section('student-content')
<style>
    .qr-pass-top {
        width: min(560px, 100%);
        margin: 0 auto 14px;
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 10px;
        flex-wrap: wrap;
    }
    .qr-pass-top h1 {
        margin: 0;
        font-size: 20px;
        font-weight: 700;
        letter-spacing: -0.02em;
        color: var(--ink);
    }
    .qr-pass-actions {
        width: min(560px, 100%);
        margin: 14px auto 0;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .qr-pass-actions .btn {
        min-height: 38px;
        padding-inline: 14px;
        border-radius: 8px;
        font-size: 13px;
    }
    @media (max-width: 520px) {
        .qr-pass-actions {
            display: grid;
            grid-template-columns: 1fr;
        }
        .qr-pass-actions .btn { width: 100%; }
    }
</style>

<div class="qr-pass-top no-print">
    <div>
        <span style="display:block;font-size:10px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:var(--ink-4)">Examination Credential</span>
        <h1>Course QR Pass</h1>
    </div>
    <a class="btn btn-ghost" style="min-height:34px;padding:0 12px;font-size:12px;border-radius:8px" href="{{ route('student.timetable', ['type' => \App\Services\AssessmentTimeService::normalizeType($passExam->assessment_type ?? null)]) }}">&larr; Schedule</a>
</div>
@if($token)
    @include('student.partials.exam-access-id')
    <p id="save-qr-err" style="text-align:center;font-size:12px;font-weight:700;color:var(--red);margin:10px 0 0;display:none"></p>
    <div class="qr-pass-actions no-print">
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn btn-ghost" href="{{ route('student.generate-exam-pass') }}">&larr; All Exam Passes</a>
            <a class="btn btn-ghost" href="{{ route('student.timetable', ['type' => \App\Services\AssessmentTimeService::normalizeType($passExam->assessment_type ?? null)]) }}">Schedule</a>
        </div>
        <div style="display:flex;gap:9px;flex-wrap:wrap">
            <a class="btn btn-ghost" href="{{ route('student.exam-pass.course', ['timetable' => $passExam->id]) }}">Print Course QR</a>
            <button class="btn btn-primary" type="button" id="saveExamAccessId">Save Course QR</button>
        </div>
    </div>
@else
    <div class="stu-empty">
        <span class="stu-empty-icon" aria-hidden="true">
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="6" height="6" rx="1"/><rect x="11" y="3" width="6" height="6" rx="1"/><rect x="3" y="11" width="6" height="6" rx="1"/><path d="M11 11h2v2h-2zM15 15h2v2h-2z"/></svg>
        </span>
        <b>QR not generated for this course</b>
        <span>Select a course to generate or view its QR pass.</span>
        <div style="margin-top:16px"><a class="btn btn-primary stu-btn-sm" href="{{ route('student.timetable') }}">Open My Exams</a></div>
    </div>
@endif
@endsection

@push('student-scripts')
<script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js" defer></script>
<script>
    const _saveErrEl = document.getElementById('save-qr-err');
    function _showSaveErr(msg) {
        if (_saveErrEl) { _saveErrEl.textContent = msg; _saveErrEl.style.display = ''; }
    }
    document.getElementById('saveExamAccessId')?.addEventListener('click', async () => {
        if (_saveErrEl) _saveErrEl.style.display = 'none';
        const card = document.getElementById('exam-access-id-card');
        if (!card || !window.html2canvas) {
            _showSaveErr('Could not save — use Print Course QR instead.');
            return;
        }

        try {
            const canvas = await window.html2canvas(card, {
                backgroundColor: null,
                scale: Math.min(window.devicePixelRatio || 2, 2),
                useCORS: true
            });
            const link = document.createElement('a');
            link.download = 'exam-pass-{{ preg_replace('/[^A-Za-z0-9_-]/', '-', $passExam->course_code ?? 'course') }}-{{ preg_replace('/[^A-Za-z0-9_-]/', '-', $student->matric_no ?? 'student') }}.png';
            link.href = canvas.toDataURL('image/png');
            link.click();
        } catch (error) {
            _showSaveErr('Could not save — use Print Course QR instead.');
        }
    });
</script>
@endpush
