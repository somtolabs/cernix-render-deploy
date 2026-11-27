@extends('layouts.admin-control')

@section('admin-title', 'Photo Approvals')

@section('admin-content')
@php
    $labels = [
        'pending_admin_approval' => 'Pending Review',
        'approved'               => 'Approved',
        'rejected'               => 'Rejected',
        'flagged'                => 'Flagged',
        'pending_photo_upload'   => 'Awaiting Upload',
    ];
    $statusBadge = fn ($value) => match($value) {
        'approved'               => 'green',
        'rejected'               => 'red',
        'flagged'                => 'amber',
        'pending_admin_approval' => 'amber',
        default                  => 'neutral',
    };
    $pendingCount = (int) ($counts['pending_admin_approval'] ?? 0);
    $approvedCount = (int) ($counts['approved'] ?? 0);
    $rejectedCount = (int) ($counts['rejected'] ?? 0);
    $flaggedCount  = (int) ($counts['flagged'] ?? 0);
    $resubCount    = (int) ($resubmissionCount ?? 0);
    $changePending = (int) ($pendingChangeRequestCount ?? 0);

    $rejectReasons = [
        'Face not visible in selfie',
        'Photo too dark or blurry',
        'Not a valid school ID card',
        'ID card belongs to someone else',
        'Selfie does not match ID card',
        'File appears manipulated or edited',
        'Other',
    ];
    $tabOrder = ['pending_admin_approval', 'approved', 'rejected', 'flagged', 'pending_photo_upload'];
    $selectedMatricParam = request('selected');
@endphp

<style>
    /* Identity Workspace Tabs */
    .pa-ws-tabs {
        display:flex; gap:6px; flex-wrap:wrap; margin-bottom:14px;
        border-bottom:1px solid var(--line); padding-bottom:10px;
    }
    .pa-ws-tab {
        display:inline-flex; align-items:center; gap:7px; min-height:36px;
        padding:0 14px; border-radius:8px; font-size:12.5px; font-weight:800;
        text-decoration:none; color:var(--ink-2); background:#fff; border:1px solid var(--line);
    }
    .pa-ws-tab:hover { border-color:var(--navy); color:var(--navy); }
    .pa-ws-tab.active { background:var(--navy); color:#fff; border-color:var(--navy); }

    /* Compact Photo Review Metrics */
    .pa-kpi-grid {
        display:grid; grid-template-columns:repeat(4, minmax(0, 1fr));
        border:1px solid var(--line); border-radius:12px; overflow:hidden;
        background:#fff; margin-bottom:14px;
    }
    .pa-kpi-cell { padding:11px 14px; border-right:1px solid var(--line); min-width:0; }
    .pa-kpi-cell:last-child { border-right:0; }
    .pa-kpi-lbl { display:block; font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.08em; color:var(--ink-4); }
    .pa-kpi-val { display:block; margin-top:4px; font-size:21px; font-weight:900; line-height:1.05; font-family:'JetBrains Mono',monospace; color:var(--navy); }
    .pa-kpi-val.warn { color:var(--amber); }
    .pa-kpi-val.ok { color:var(--emerald); }
    .pa-kpi-val.bad { color:var(--red); }
    .pa-kpi-sub { display:block; margin-top:3px; font-size:11px; color:var(--ink-3); }

    /* Filter Bar */
    .pa-toolbar {
        display:flex; justify-content:space-between; align-items:center;
        gap:10px; flex-wrap:wrap; margin-bottom:14px;
    }
    .pa-status-pills { display:flex; gap:5px; flex-wrap:wrap; }
    .pa-pill {
        padding:5px 11px; border-radius:999px; font-size:12px; font-weight:700;
        border:1px solid var(--line-2); background:#fff; color:var(--ink-2); text-decoration:none;
    }
    .pa-pill:hover { border-color:var(--navy); color:var(--navy); }
    .pa-pill.active { background:var(--navy); color:#fff; border-color:var(--navy); }

    /* Focused Split-View Workspace */
    .pa-split {
        display:grid; grid-template-columns:310px minmax(0, 1fr); gap:16px; align-items:start;
    }
    .pa-queue {
        background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden;
    }
    .pa-queue-head {
        padding:10px 14px; border-bottom:1px solid var(--line); background:var(--bg);
        display:flex; justify-content:space-between; align-items:center;
        font-size:11px; font-weight:900; text-transform:uppercase; letter-spacing:.07em; color:var(--ink-3);
    }
    .pa-queue-list { max-height:660px; overflow-y:auto; }
    .pa-queue-item {
        width:100%; text-align:left; background:#fff; border:0; border-bottom:1px solid var(--line);
        padding:11px 14px; cursor:pointer; display:flex; align-items:center; gap:10px;
        transition:background .12s ease; border-left:3px solid transparent;
    }
    .pa-queue-item:last-child { border-bottom:0; }
    .pa-queue-item:hover { background:var(--bg); }
    .pa-queue-item.is-selected { background:rgba(51,71,95,.06); border-left-color:var(--navy); }
    .pa-queue-thumb {
        width:36px; height:36px; border-radius:8px; background:var(--navy); color:#fff;
        display:grid; place-items:center; font-size:11px; font-weight:800; flex-shrink:0;
        overflow:hidden; position:relative;
    }
    .pa-queue-thumb img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; object-position:center top; }
    .pa-queue-name { font-size:12.5px; font-weight:800; color:var(--ink); display:block; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .pa-queue-sub { font-size:11px; color:var(--ink-3); display:block; margin-top:2px; }

    /* Right Review Stage */
    .pa-stage {
        background:#fff; border:1px solid var(--line); border-radius:12px; overflow:hidden; min-width:0;
    }
    .pa-stage-panel[hidden] { display:none !important; }
    .pa-stage-head {
        padding:14px 18px; border-bottom:1px solid var(--line); background:var(--bg);
        display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;
    }
    .pa-stage-name { margin:0; font-size:18px; font-weight:900; color:var(--ink); letter-spacing:-.02em; }
    .pa-stage-meta { margin-top:3px; font-size:12px; color:var(--ink-3); }
    .pa-stage-nav { display:flex; align-items:center; gap:6px; flex-wrap:wrap; }

    .pa-compare-grid {
        display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));
        gap:16px; padding:18px;
    }
    .pa-img-frame { display:flex; flex-direction:column; gap:8px; min-width:0; }
    .pa-img-lbl {
        display:flex; justify-content:space-between; align-items:center; gap:6px;
        font-size:10.5px; font-weight:900; text-transform:uppercase; letter-spacing:.07em; color:var(--ink-3);
    }
    .pa-photo-img {
        width:100%; aspect-ratio:3/4; max-height:360px; object-fit:cover; object-position:center top;
        border-radius:10px; border:1px solid var(--line-2); background:var(--bg); display:block;
    }
    .pa-photo-placeholder {
        width:100%; aspect-ratio:3/4; max-height:320px; border-radius:10px;
        border:1px dashed var(--line-2); background:var(--bg);
        display:flex; flex-direction:column; align-items:center; justify-content:center; gap:6px;
        color:var(--ink-3); font-size:12px; font-weight:700; text-align:center; padding:12px;
    }
    .pa-callout {
        margin:0 18px 14px; padding:10px 14px; border-radius:8px; font-size:12px; font-weight:700;
    }
    .pa-callout.red { background:rgba(138,91,91,.08); border-left:3px solid var(--red); color:var(--red); }
    .pa-callout.amber { background:rgba(138,117,85,.08); border-left:3px solid var(--amber); color:var(--amber); }

    .pa-history-box {
        margin:0 18px 14px; padding:10px 14px; border-radius:8px;
        border:1px solid var(--line); background:var(--bg); font-size:12px;
    }
    .pa-history-title {
        font-size:10px; font-weight:900; text-transform:uppercase; letter-spacing:.07em;
        color:var(--ink-4); margin-bottom:6px;
    }

    .pa-footer {
        border-top:1px solid var(--line); padding:14px 18px; background:var(--bg); display:grid; gap:10px;
    }
    .pa-actions { display:flex; gap:8px; flex-wrap:wrap; align-items:center; justify-content:space-between; }
    .pa-reject-panel { display:none; border:1px solid rgba(138,91,91,.28); border-radius:10px; background:#fff; padding:14px; }
    .pa-reject-panel.is-open { display:grid; gap:10px; }

    @media (max-width: 960px) {
        .pa-split { grid-template-columns:1fr; }
        .pa-queue-list { max-height:240px; }
        .pa-kpi-grid { grid-template-columns:repeat(2, minmax(0, 1fr)); }
        .pa-kpi-cell:nth-child(2n) { border-right:0; }
        .pa-kpi-cell { border-bottom:1px solid var(--line); }
        .pa-kpi-cell:nth-last-child(-n+2) { border-bottom:0; }
    }
    @media (max-width: 520px) {
        .pa-kpi-grid { grid-template-columns:1fr; }
        .pa-kpi-cell { border-right:0; border-bottom:1px solid var(--line); }
        .pa-kpi-cell:last-child { border-bottom:0; }
        .pa-compare-grid { grid-template-columns:1fr; padding:14px; }
        .pa-stage-head { padding:12px 14px; }
        .pa-footer { padding:12px 14px; }
    }
</style>

<div class="admin-page-head">
    <div>
        <div class="cx-eyebrow">Identity &amp; Photo Verification</div>
        <h1>Photo Approvals</h1>
        <p>Inspect submitted school ID cards, live selfies, and existing approved photos side-by-side to unlock QR credentials.</p>
    </div>
</div>

{{-- Unified Identity Review Tabs --}}
<nav class="pa-ws-tabs" aria-label="Photo review queues">
    <a class="pa-ws-tab active" href="{{ route('admin.photo-approvals') }}">
        Identity Submissions
        @if($pendingCount > 0)<span class="mono" style="font-size:11px;opacity:.85">{{ $pendingCount }} pending</span>@endif
    </a>
    <a class="pa-ws-tab" href="{{ route('admin.profile-photo-change-requests') }}">
        Photo Change Requests
        @if($changePending > 0)<span class="mono" style="font-size:11px;color:var(--amber)">{{ $changePending }} pending</span>@endif
    </a>
</nav>

@if(session('status'))
    <div class="admin-notice success" style="margin-bottom:14px">{{ session('status') }}</div>
@endif
@if($errors->any())
    <div class="admin-notice error" style="margin-bottom:14px">{{ $errors->first() }}</div>
@endif
@if(isset($photoSchemaReady) && ! $photoSchemaReady)
    <div class="admin-notice error" style="margin-bottom:14px">Photo approval storage is not ready. Run pending migrations before reviewing student photos.</div>
@endif

{{-- Photo Approval Metrics --}}
<div class="pa-kpi-grid">
    <div class="pa-kpi-cell">
        <span class="pa-kpi-lbl">Pending Review</span>
        <span class="pa-kpi-val {{ $pendingCount > 0 ? 'warn' : 'ok' }}">{{ number_format($pendingCount) }}</span>
        <span class="pa-kpi-sub">{{ number_format($resubCount) }} resubmission{{ $resubCount === 1 ? '' : 's' }} awaiting review</span>
    </div>
    <div class="pa-kpi-cell">
        <span class="pa-kpi-lbl">Approved Photos</span>
        <span class="pa-kpi-val ok">{{ number_format($approvedCount) }}</span>
        <span class="pa-kpi-sub">Cleared for QR pass generation</span>
    </div>
    <div class="pa-kpi-cell">
        <span class="pa-kpi-lbl">Rejected</span>
        <span class="pa-kpi-val {{ $rejectedCount > 0 ? 'bad' : '' }}">{{ number_format($rejectedCount) }}</span>
        <span class="pa-kpi-sub">Returned to students with reason</span>
    </div>
    <div class="pa-kpi-cell">
        <span class="pa-kpi-lbl">Flagged &amp; Changes</span>
        <span class="pa-kpi-val {{ ($flaggedCount + $changePending) > 0 ? 'warn' : '' }}">{{ number_format($flaggedCount + $changePending) }}</span>
        <span class="pa-kpi-sub">{{ $flaggedCount }} flagged &middot; <a href="{{ route('admin.profile-photo-change-requests') }}" style="color:var(--navy);text-decoration:none;font-weight:700">{{ $changePending }} change req</a></span>
    </div>
</div>

{{-- Filter Bar --}}
<div class="pa-toolbar">
    <div class="pa-status-pills">
        @foreach($tabOrder as $tab)
            @if(in_array($tab, $allowedStatuses))
                <a class="pa-pill {{ $status === $tab ? 'active' : '' }}"
                   href="{{ request()->fullUrlWithQuery(['status' => $tab, 'page' => 1, 'selected' => null]) }}">
                    {{ $labels[$tab] ?? $tab }} ({{ $counts[$tab] ?? 0 }})
                </a>
            @endif
        @endforeach
    </div>

    <form class="admin-filter" method="GET" style="margin:0;display:flex;gap:8px;flex-wrap:wrap">
        <input type="hidden" name="status" value="{{ $status }}">
        <input name="q" value="{{ request('q') }}" placeholder="Search name, matric, dept" style="min-height:36px">
        <button class="admin-action" type="submit" style="min-height:36px">Search</button>
        @if(request()->filled('q'))
            <a class="admin-action ghost" href="{{ route('admin.photo-approvals', ['status' => $status]) }}" style="min-height:36px">Reset</a>
        @endif
    </form>
</div>

@if($students->count())
    @php
        $items = collect($students->items());
        $initialIndex = 0;
        if ($selectedMatricParam) {
            $foundIdx = $items->search(fn ($s) => $s->matric_no === $selectedMatricParam);
            if ($foundIdx !== false) $initialIndex = (int) $foundIdx;
        }
    @endphp
    <div class="pa-split">
        {{-- Left Queue List --}}
        <aside class="pa-queue" aria-label="Submissions queue">
            <div class="pa-queue-head">
                <span>{{ $labels[$status] ?? 'Queue' }} ({{ $students->total() }})</span>
                <span>Page {{ $students->currentPage() }}/{{ $students->lastPage() }}</span>
            </div>
            <div class="pa-queue-list">
                @foreach($items as $idx => $stItem)
                    @php
                        $qInit = collect(explode(' ', trim((string) $stItem->full_name)))->filter()->take(2)->map(fn($w) => strtoupper(substr($w, 0, 1)))->implode('') ?: 'ST';
                        $qResub = ($stItem->photo_submission_count ?? 1) > 1;
                    @endphp
                    <button type="button"
                            class="pa-queue-item {{ $idx === $initialIndex ? 'is-selected' : '' }}"
                            data-pa-select="{{ $idx }}"
                            onclick="paSelectIndex({{ $idx }})">
                        <span class="pa-queue-thumb">
                            {{ $qInit }}
                            @if(!empty($stItem->photo_path))
                                <img src="{{ route('admin.verification-selfie', $stItem->matric_no) }}" alt="" onerror="this.remove()">
                            @endif
                        </span>
                        <span style="min-width:0;flex:1">
                            <span class="pa-queue-name">{{ $stItem->full_name }}</span>
                            <span class="pa-queue-sub">
                                <span class="mono">{{ $stItem->matric_no }}</span>
                                &middot; {{ $stItem->dept_name ?? 'Dept' }}@if($stItem->level) {{ $stItem->level }}L @endif
                                @if($qResub)
                                    &middot; <strong style="color:var(--amber)">Resub #{{ $stItem->photo_submission_count }}</strong>
                                @endif
                            </span>
                        </span>
                    </button>
                @endforeach
            </div>
            @if($students->hasPages())
                <div style="padding:10px 12px;border-top:1px solid var(--line)">{{ $students->links() }}</div>
            @endif
        </aside>

        {{-- Right Focused Review Workspace --}}
        <div class="pa-stage">
            @foreach($items as $idx => $student)
                @php
                    $selfieUrl    = route('admin.verification-selfie', $student->matric_no);
                    $idCardUrl    = route('admin.id-card', $student->matric_no);
                    $hasSelfie    = !empty($student->photo_path);
                    $hasIdCard    = !empty($student->id_card_path);
                    $profilePhoto = !empty($student->profile_photo_path) ? url('/photo-thumb/' . ltrim(str_replace('\\', '/', $student->profile_photo_path), '/')) : null;
                    $submittedAt  = $student->updated_at ? \Illuminate\Support\Carbon::parse($student->updated_at)->format('d M Y, H:i') : 'Unknown';
                    $cid          = 'pa-' . md5($student->matric_no);
                    $historyList  = $reviewHistoryByMatric[$student->matric_no] ?? [];
                @endphp
                <div class="pa-stage-panel" data-pa-panel="{{ $idx }}" {{ $idx !== $initialIndex ? 'hidden' : '' }}>
                    <div class="pa-stage-head">
                        <div>
                            <h2 class="pa-stage-name">{{ $student->full_name }}</h2>
                            <div class="pa-stage-meta">
                                <span class="mono" style="font-weight:700;color:var(--navy)">{{ $student->matric_no }}</span>
                                &middot; {{ $student->dept_name ?? 'Department N/A' }}
                                @if(!empty($student->faculty)) &middot; {{ $student->faculty }} @endif
                                &middot; {{ $student->level ? $student->level . ' Level' : 'Level N/A' }}
                                &middot; Submitted {{ $submittedAt }}
                            </div>
                        </div>
                        <div class="pa-stage-nav">
                            <span class="admin-status {{ $statusBadge($student->photo_status ?? 'pending_photo_upload') }}">
                                {{ $labels[$student->photo_status ?? 'pending_photo_upload'] ?? 'Pending' }}
                            </span>
                            <a class="admin-action ghost" style="min-height:30px;padding:0 10px;font-size:11.5px"
                               href="{{ route('admin.students.show', $student->matric_no) }}">Student Profile &rarr;</a>
                            @if($items->count() > 1)
                                <button type="button" class="admin-action ghost" style="min-height:30px;padding:0 9px;font-size:11.5px" onclick="paStep(-1)">&larr; Prev</button>
                                <button type="button" class="admin-action ghost" style="min-height:30px;padding:0 9px;font-size:11.5px" onclick="paStep(1)">Next &rarr;</button>
                            @endif
                        </div>
                    </div>

                    {{-- Large High-Visibility Comparison Stage --}}
                    <div class="pa-compare-grid">
                        <div class="pa-img-frame">
                            <div class="pa-img-lbl">
                                <span>Submitted Verification Selfie</span>
                                @if($hasSelfie)<a href="{{ $selfieUrl }}" download="selfie-{{ $student->matric_no }}" style="color:var(--navy);text-decoration:none">Download</a>@endif
                            </div>
                            @if($hasSelfie)
                                <img class="pa-photo-img" src="{{ $selfieUrl }}" alt="Selfie — {{ $student->full_name }}"
                                     onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                                <div class="pa-photo-placeholder" style="display:none">Image file unavailable</div>
                            @else
                                <div class="pa-photo-placeholder">No verification selfie uploaded</div>
                            @endif
                        </div>

                        <div class="pa-img-frame">
                            <div class="pa-img-lbl">
                                <span>School ID Card</span>
                                @if($hasIdCard)<a href="{{ $idCardUrl }}" download="id-card-{{ $student->matric_no }}" style="color:var(--navy);text-decoration:none">Download</a>@endif
                            </div>
                            @if($hasIdCard)
                                <img class="pa-photo-img" src="{{ $idCardUrl }}" alt="ID Card — {{ $student->full_name }}"
                                     onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                                <div class="pa-photo-placeholder" style="display:none">ID card file unavailable</div>
                            @else
                                <div class="pa-photo-placeholder">No school ID card uploaded</div>
                            @endif
                        </div>

                        @if($profilePhoto || ($student->photo_submission_count ?? 1) > 1)
                            <div class="pa-img-frame">
                                <div class="pa-img-lbl">
                                    <span>Existing Profile Photo</span>
                                    @if(($student->photo_submission_count ?? 1) > 1)<span style="color:var(--amber)">Resubmission #{{ $student->photo_submission_count }}</span>@endif
                                </div>
                                @if($profilePhoto)
                                    <img class="pa-photo-img" src="{{ $profilePhoto }}" alt="Existing profile — {{ $student->full_name }}"
                                         onerror="this.style.display='none';this.nextElementSibling.style.display='flex'">
                                    <div class="pa-photo-placeholder" style="display:none">No existing photo preview</div>
                                @else
                                    <div class="pa-photo-placeholder">No prior approved photo</div>
                                @endif
                            </div>
                        @endif
                    </div>

                    @if(!empty($student->photo_rejection_reason))
                        <div class="pa-callout red">Previously rejected: {{ $student->photo_rejection_reason }}</div>
                    @endif
                    @if(!empty($student->photo_flag_reason))
                        <div class="pa-callout amber">Flagged note: {{ $student->photo_flag_reason }}</div>
                    @endif

                    <div class="pa-history-box">
                        <div class="pa-history-title">Previous Review History</div>
                        @forelse(array_slice($historyList ?? [], 0, 3) as $hr)
                            <div style="display:flex;justify-content:space-between;gap:8px;padding:3px 0;color:var(--ink-2)">
                                <strong>{{ ucwords(str_replace(['student_profile.', 'admin.', '_'], ['', '', ' '], (string) $hr->action)) }}</strong>
                                <span class="mono" style="color:var(--ink-4)">{{ \Carbon\Carbon::parse($hr->timestamp)->format('d M Y, H:i') }}</span>
                            </div>
                        @empty
                            <div style="color:var(--ink-3);font-size:11.5px">No prior photo reviews logged for this student.</div>
                        @endforelse
                    </div>

                    {{-- Action Controls --}}
                    <div class="pa-footer">
                        <div class="pa-actions">
                            <div style="display:flex;gap:8px;flex-wrap:wrap">
                                <form method="POST" action="{{ route('admin.photo-approvals.approve') }}" style="display:contents">
                                    @csrf
                                    <input type="hidden" name="matric_no" value="{{ $student->matric_no }}">
                                    <input type="hidden" name="session_id" value="{{ $student->session_id }}">
                                    <button class="admin-action" type="submit">Approve</button>
                                </form>
                                <button class="admin-action ghost" type="button" onclick="paToggleReject('{{ $cid }}')">Reject</button>
                                <form method="POST" action="{{ route('admin.photo-approvals.flag') }}" style="display:contents">
                                    @csrf
                                    <input type="hidden" name="matric_no" value="{{ $student->matric_no }}">
                                    <input type="hidden" name="session_id" value="{{ $student->session_id }}">
                                    <input type="hidden" name="reason" value="Flagged for manual review">
                                    <button class="admin-action ghost" type="submit">Flag</button>
                                </form>
                            </div>
                            <span style="font-size:11.5px;color:var(--ink-3)">Submission {{ $idx + 1 }} of {{ $items->count() }}</span>
                        </div>

                        <div class="pa-reject-panel" id="{{ $cid }}-panel">
                            <form method="POST" action="{{ route('admin.photo-approvals.reject') }}" onsubmit="return paConfirmReject('{{ $cid }}')">
                                @csrf
                                <input type="hidden" name="matric_no" value="{{ $student->matric_no }}">
                                <input type="hidden" name="session_id" value="{{ $student->session_id }}">
                                <input type="hidden" name="reason" id="{{ $cid }}-final" value="">

                                <div style="margin-bottom:8px">
                                    <label for="{{ $cid }}-sel" style="display:block;font-size:11.5px;font-weight:800;margin-bottom:4px">Rejection Reason (shown to student)</label>
                                    <select class="att-select" id="{{ $cid }}-sel" onchange="paHandleOther('{{ $cid }}',this.value)" style="width:100%;min-height:38px;border:1px solid var(--line-2);border-radius:8px;padding:0 10px">
                                        <option value="">&mdash; Select a reason &mdash;</option>
                                        @foreach($rejectReasons as $r)
                                            <option value="{{ $r }}">{{ $r }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div id="{{ $cid }}-other" style="display:none;margin-bottom:8px">
                                    <label for="{{ $cid }}-notes" style="display:block;font-size:11.5px;font-weight:800;margin-bottom:4px">Describe Issue</label>
                                    <input type="text" id="{{ $cid }}-notes" placeholder="Enter rejection reason..." style="width:100%;min-height:38px;border:1px solid var(--line-2);border-radius:8px;padding:0 10px">
                                </div>
                                <p id="{{ $cid }}-err" style="margin:0 0 8px;font-size:12px;font-weight:700;color:var(--red)"></p>
                                <div style="display:flex;gap:8px;flex-wrap:wrap">
                                    <button class="admin-action danger" type="submit">Confirm Rejection</button>
                                    <button class="admin-action ghost" type="button" onclick="paToggleReject('{{ $cid }}')">Cancel</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@else
    <div class="admin-empty" style="text-align:center;padding:40px 20px">
        <strong style="display:block;color:var(--ink);font-size:14px">No Submissions in This Queue</strong>
        <span style="display:block;margin-top:4px;font-size:12.5px;color:var(--ink-3)">All pending submissions matching this view have been actioned.</span>
    </div>
@endif

<script>
var _paCurrentIdx = {{ (int) ($initialIndex ?? 0) }};
var _paTotal = {{ $students->count() ? count($students->items()) : 0 }};

function paSelectIndex(idx) {
    if (idx < 0 || idx >= _paTotal) return;
    _paCurrentIdx = idx;
    document.querySelectorAll('[data-pa-panel]').forEach(function(el) {
        el.hidden = (parseInt(el.getAttribute('data-pa-panel'), 10) !== idx);
    });
    document.querySelectorAll('[data-pa-select]').forEach(function(btn) {
        btn.classList.toggle('is-selected', parseInt(btn.getAttribute('data-pa-select'), 10) === idx);
    });
}
function paStep(delta) {
    if (_paTotal <= 1) return;
    var next = (_paCurrentIdx + delta + _paTotal) % _paTotal;
    paSelectIndex(next);
}
function paToggleReject(id) {
    var panel = document.getElementById(id + '-panel');
    if (!panel) return;
    panel.classList.toggle('is-open');
    var errEl = document.getElementById(id + '-err');
    if (errEl) errEl.textContent = '';
}
function paHandleOther(id, val) {
    var other = document.getElementById(id + '-other');
    if (other) other.style.display = (val === 'Other') ? '' : 'none';
    var errEl = document.getElementById(id + '-err');
    if (errEl) errEl.textContent = '';
}
function paConfirmReject(id) {
    var sel   = document.getElementById(id + '-sel');
    var notes = document.getElementById(id + '-notes');
    var final = document.getElementById(id + '-final');
    var errEl = document.getElementById(id + '-err');
    var val   = sel ? sel.value : '';
    if (!val) {
        if (errEl) errEl.textContent = 'Please select a rejection reason.';
        if (sel) sel.focus();
        return false;
    }
    if (val === 'Other') {
        var txt = notes ? notes.value.trim() : '';
        if (!txt) {
            if (errEl) errEl.textContent = 'Please describe the issue for "Other".';
            if (notes) notes.focus();
            return false;
        }
        final.value = txt;
    } else {
        final.value = val;
    }
    return true;
}
</script>
@endsection
