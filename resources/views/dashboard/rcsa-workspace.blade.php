@extends('layouts.dashboard')

@section('content')
    @php
        $isHq = (bool) ($authUser['isHq'] ?? false);
        $workspaceStatus = $checklist['branchStatus'] ?? 'pending';
        $phase = $checklist['phase'] ?? ($checklist['period']['phase'] ?? 'prepare');
        $canSubmit = (bool) ($checklist['canSubmit'] ?? false);
        $windowText = $checklist['period']['windowText']
            ?? ('Prepare from '.($checklist['prepareOpensLabel'] ?? '—').' · Submit by '.($checklist['deadlineLabel'] ?? '—'));
        if ($workspaceStatus === 'unlocked') {
            $workspaceBanner = $canSubmit
                ? 'Unlocked — revise items, then submit again before '.$checklist['deadlineLabel'].'.'
                : 'Unlocked — revise items now. Submit opens '.$checklist['submitOpensLabel'].'.';
            $workspaceBannerIcon = 'fa-unlock';
        } elseif ($phase === 'prepare') {
            $workspaceBanner = 'Prepare phase — fill the '.$checklist['period']['label'].' checklist. Submit opens '.$checklist['submitOpensLabel'].'.';
            $workspaceBannerIcon = 'fa-pen-to-square';
        } elseif ($phase === 'submit') {
            $workspaceBanner = 'Submit window open — finish edits and submit by '.$checklist['deadlineLabel'].'.';
            $workspaceBannerIcon = 'fa-paper-plane';
        } else {
            $workspaceBanner = 'Workspace for '.$checklist['period']['label'].'.';
            $workspaceBannerIcon = 'fa-clipboard-check';
        }
    @endphp

    <header class="sticky top-0 z-30 border-b border-slate-200/80 dark:border-slate-800 bg-white/90 dark:bg-slate-950/90 backdrop-blur-xl">
        <div class="max-w-12xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="h-10 w-10 rounded-2xl bg-gradient-to-br from-brand-navy to-brand-blue text-white flex items-center justify-center shadow-sm">
                    <i class="fa-solid fa-clipboard-check"></i>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <h1 class="font-extrabold text-slate-900 dark:text-white text-sm sm:text-base truncate">Assessment Workspace</h1>
                        <span class="hidden sm:inline rounded-full bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 text-[10px] font-bold px-2 py-0.5 uppercase tracking-[0.14em]">UAT</span>
                    </div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                        Officemate RCSA · {{ $checklist['period']['label'] ?? '' }} · {{ $branch }}
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2 flex-wrap justify-end">
                <span id="workspaceStatusBadge" class="text-[10px] font-bold px-2 py-1 rounded bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300 uppercase">
                    {{ $workspaceStatus === 'unlocked' ? 'Unlocked' : 'Draft' }}
                </span>
                <span id="workspaceSaveHint" class="hidden sm:inline text-[11px] text-emerald-700 dark:text-emerald-400 font-medium">
                    <i class="fa-solid fa-check mr-1"></i>Autosaved
                </span>
                <a href="{{ url('/') }}?tab=rcsa" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800">
                    Back
                </a>
                <button type="button" id="workspaceSaveBtn" class="bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5" title="Save your checklist and return to RCSA">
                    <i class="fa-solid fa-floppy-disk"></i>
                    <span>Save &amp; Close</span>
                </button>
                <button type="button" id="workspaceSubmitBtn"
                    class="bg-indigo-700 hover:bg-indigo-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5 {{ $canSubmit ? '' : 'hidden' }}"
                    @disabled(! $canSubmit)
                    data-can-submit="{{ $canSubmit ? '1' : '0' }}"
                    title="{{ $canSubmit ? 'Submit '.$checklist['period']['label'].' report' : 'Submit opens on '.$checklist['submitOpensLabel'] }}">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>Submit</span>
                </button>
                <button type="button" data-action="open-add" data-module="rcsa" class="bg-emerald-700 hover:bg-emerald-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                    <i class="fa-solid fa-plus"></i>
                    <span>Add</span>
                </button>
            </div>
        </div>
    </header>

    <div class="{{ $phase === 'submit' ? 'bg-indigo-50 dark:bg-indigo-950/30 border-indigo-200 dark:border-indigo-900/40 text-indigo-800 dark:text-indigo-300' : 'bg-amber-50 dark:bg-amber-950/30 border-amber-200 dark:border-amber-900/40 text-amber-800 dark:text-amber-300' }} border-b px-4 sm:px-8 py-2 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <span><i class="fa-solid {{ $workspaceBannerIcon }} mr-1"></i> {{ $workspaceBanner }}</span>
        <span>{{ $windowText }}</span>
    </div>

    <main class="flex-grow max-w-12xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-4">
        <section class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden">
            <div class="p-3 sm:p-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">RCSA checklist</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400" id="rcsaCountSummary">0 items</p>
                    </div>
                    <button type="button" id="workspaceClearFilters" class="self-start sm:self-auto text-[11px] font-semibold text-slate-500 hover:text-emerald-700 dark:hover:text-emerald-400 px-2 py-1 rounded border border-transparent hover:border-slate-200 dark:hover:border-slate-700">
                        Clear filters
                    </button>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 {{ $isHq ? 'xl:grid-cols-6' : 'xl:grid-cols-5' }} gap-2">
                    <div class="relative sm:col-span-2 xl:col-span-1">
                        <i class="fa-solid fa-magnifying-glass absolute left-3 top-2.5 text-slate-400 text-xs"></i>
                        <input type="text" id="searchInput" placeholder="Search item, remarks, action..."
                            class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg pl-8 pr-3 py-1.5 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:border-emerald-600">
                    </div>

                    @if ($isHq)
                        <div>
                            <select id="branchFilter" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:border-emerald-600">
                                <option value="{{ $branch }}">{{ $branch }}</option>
                            </select>
                        </div>
                    @endif

                    <div>
                        <select id="categoryFilter" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:border-emerald-600">
                            <option value="ALL">All Categories</option>
                        </select>
                    </div>

                    <div>
                        <select id="statusFilter" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:border-emerald-600">
                            <option value="ALL">All Statuses</option>
                            <option value="YES">YES</option>
                            <option value="NO">NO</option>
                            <option value="N/A">N/A</option>
                            <option value="N/E">N/E</option>
                        </select>
                    </div>

                    <div>
                        <select id="completenessFilter" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:border-emerald-600">
                            <option value="ALL">All items</option>
                            <option value="needs_attention">Needs attention (NO / N/E)</option>
                            <option value="missing_remarks">Missing remarks</option>
                            <option value="missing_action">Missing action plan</option>
                            <option value="missing_target">Missing target date</option>
                            <option value="incomplete">Incomplete follow-up</option>
                        </select>
                    </div>

                    <div>
                        <select id="targetFilter" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:border-emerald-600">
                            <option value="ALL">All targets</option>
                            <option value="has_date">Has target date</option>
                            <option value="no_date">No target date</option>
                            <option value="overdue">Overdue target</option>
                            <option value="this_month">Due this month</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left text-xs table-auto" id="rcsaWorkspaceTable" data-hide-branch="{{ $isHq ? '0' : '1' }}">
                    <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300 uppercase tracking-wider font-semibold border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th class="py-3 px-3 w-10 text-center">ID</th>
                            @if ($isHq)
                                <th class="py-3 px-3 whitespace-nowrap" data-rcsa-branch-col>Branch</th>
                            @endif
                            <th class="py-3 px-3 whitespace-nowrap">Category</th>
                            <th class="py-3 px-3 min-w-[200px]">Item</th>
                            <th class="py-3 px-3 text-center">Status</th>
                            <th class="py-3 px-3 min-w-[140px]">Remarks</th>
                            <th class="py-3 px-3 min-w-[140px]">Action</th>
                            <th class="py-3 px-3">Target</th>
                            <th class="py-3 px-3 text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="rcsaTableBody" class="divide-y divide-slate-100 dark:divide-slate-800"></tbody>
                </table>
            </div>
        </section>
    </main>

    @include('dashboard.partials.modal')
    @include('dashboard.partials.confirm-modal')
    @include('dashboard.partials.toast')
@endsection

@push('scripts')
    <script>
        window.OpsControl.workspace = {
            periodId: {{ (int) $periodId }},
            branch: @json($branch),
            checklist: @json($checklist),
            isHq: @json($isHq),
            canSubmit: @json($canSubmit),
            phase: @json($phase),
        };
    </script>
    <script src="{{ asset('js/dashboard/api.js') }}"></script>
    <script src="{{ asset('js/dashboard/theme.js') }}"></script>
    <script src="{{ asset('js/dashboard/render.js') }}"></script>
    <script src="{{ asset('js/dashboard/confirm.js') }}"></script>
    <script src="{{ asset('js/dashboard/modal.js') }}"></script>
    <script src="{{ asset('js/dashboard/workspace.js') }}"></script>
@endpush
