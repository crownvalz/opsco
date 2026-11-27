@extends('layouts.dashboard')

@section('content')
    <!-- Top Executive Header -->
    <header class="bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 sticky top-0 z-30 shadow-sm transition-colors duration-200">
        <div class="max-w-12xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <div class="flex items-center space-x-3">
                <div class="bg-brand-navy dark:bg-blue-600 text-white p-2.5 rounded-xl shadow-sm">
                    <i class="fa-solid fa-building-columns text-base"></i>
                </div>
                <div>
                    <div class="flex items-center space-x-2">
                        <h1 class="font-brand font-bold text-slate-900 dark:text-white text-base sm:text-xl">MONO COMMERCIAL BANK PLC</h1>
                        <span class="bg-blue-50 dark:bg-blue-950/60 text-brand-navy dark:text-blue-400 border border-blue-200 dark:border-blue-800 text-[10px] font-bold px-2 py-0.5 rounded-md uppercase tracking-wider">Risk & Audit</span>
                    </div>
                </div>
            </div>

            <div class="flex items-center space-x-2 sm:space-x-3">
                <div class="hidden sm:flex flex-col items-end leading-tight mr-1">
                    <span id="authUserName" class="text-xs font-bold text-slate-800 dark:text-slate-100">{{ $authUser['name'] ?? 'User' }}</span>
                    <span id="authUserMeta" class="text-[10px] text-slate-500 dark:text-slate-400">
                        {{ $authUser['roleLabel'] ?? (($authUser['canOversee'] ?? false) ? 'Head Office' : ($authUser['branch'] ?? 'Branch')) }}
                    </span>
                </div>

                <button type="button" data-action="toggle-theme" class="bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-amber-400 p-2 rounded-lg text-xs font-semibold border border-slate-200 dark:border-slate-700 transition flex items-center justify-center" title="Toggle Dark/Light Mode">
                    <i id="themeToggleIcon" class="fa-solid fa-moon text-sm"></i>
                </button>

                <button type="button" data-action="open-add" id="headerAddBtn" class="bg-brand-navy hover:bg-blue-900 dark:bg-blue-600 dark:hover:bg-blue-700 text-white px-3.5 py-2 rounded-lg font-semibold text-xs sm:text-sm transition flex items-center space-x-2 shadow-sm">
                    <i class="fa-solid fa-plus text-amber-400"></i>
                    <span id="headerAddBtnLabel">New record</span>
                </button>
                <div class="h-5 w-px bg-slate-200 dark:bg-slate-800 hidden sm:block"></div>
                <button type="button" data-action="export-csv" class="bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 px-3 py-2 rounded-lg text-xs font-semibold border border-slate-200 dark:border-slate-700 transition flex items-center space-x-1.5" title="Download CSV">
                    <i class="fa-solid fa-file-csv text-emerald-600 dark:text-emerald-400"></i>
                    <span class="hidden md:inline">Download</span>
                </button>
                <button type="button" id="headerRcsaImportBtn" class="hidden admin-only bg-violet-700 hover:bg-violet-800 text-white px-3 py-2 rounded-lg text-xs font-semibold transition flex items-center space-x-1.5 shadow-sm" title="Upload RCSA file (Admin)">
                    <i class="fa-solid fa-file-import"></i>
                    <span class="hidden md:inline">Upload file</span>
                </button>
                <button type="button" data-action="reset-data" class="admin-only bg-slate-50 dark:bg-slate-800 hover:bg-rose-50 dark:hover:bg-rose-950/40 text-slate-600 dark:text-slate-300 hover:text-rose-600 dark:hover:text-rose-400 px-3 py-2 rounded-lg text-xs font-semibold border border-slate-200 dark:border-slate-700 hover:border-rose-200 dark:hover:border-rose-800 transition flex items-center space-x-1.5" title="Restore starter data (Admin only)">
                    <i class="fa-solid fa-arrow-rotate-left text-xs"></i>
                    <span class="hidden lg:inline">Restore data</span>
                </button>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 px-3 py-2 rounded-lg text-xs font-semibold border border-slate-200 dark:border-slate-700 transition flex items-center space-x-1.5" title="Sign out">
                        <i class="fa-solid fa-right-from-bracket text-rose-500"></i>
                        <span class="hidden md:inline">Sign out</span>
                    </button>
                </form>
            </div>
        </div>
    </header>

    <div id="sessionPrivilegeBanner" class="bg-blue-50/80 dark:bg-blue-950/40 border-b border-blue-100 dark:border-blue-900/40 px-4 sm:px-8 py-2 text-xs flex items-center justify-between transition-colors duration-200"></div>

    <main class="flex-grow max-w-12xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
        <section id="assessmentStartCard" class="hidden rounded-2xl border border-emerald-200 dark:border-emerald-900/50 bg-gradient-to-br from-emerald-50 via-white to-sky-50 dark:from-emerald-950/40 dark:via-slate-900 dark:to-slate-900 p-5 sm:p-6 shadow-sm">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="space-y-1.5 max-w-2xl">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Branch self-assessment</p>
                    <h2 class="text-lg sm:text-xl font-bold text-slate-900 dark:text-white" id="assessmentStartTitle">Monthly RCSA self-assessment</h2>
                    <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-300" id="assessmentStartHint">Complete your branch checklist for the current reporting month, then submit when the window opens.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" id="startMonthlyAssessmentBtn" class="bg-emerald-700 hover:bg-emerald-800 text-white px-4 py-2.5 rounded-xl text-sm font-semibold shadow-sm flex items-center gap-2">
                        <i class="fa-solid fa-play"></i>
                        <span>Start Monthly Self Assessment</span>
                    </button>
                    <button type="button" id="continueAssessmentBtn" class="hidden bg-indigo-700 hover:bg-indigo-800 text-white px-4 py-2.5 rounded-xl text-sm font-semibold shadow-sm flex items-center gap-2">
                        <i class="fa-solid fa-arrow-right"></i>
                        <span>Continue Assessment</span>
                    </button>
                </div>
            </div>
        </section>

        <section id="kpiContainer" class="grid grid-cols-2 lg:grid-cols-4 gap-4"></section>

        <div class="bg-slate-200/80 dark:bg-slate-900 p-1.5 rounded-xl flex flex-wrap gap-1.5 border border-slate-300/80 dark:border-slate-800">
            <button type="button" data-tab="maintenance" id="tab-maintenance" class="tab-btn flex-1 min-w-[150px] py-2.5 px-4 rounded-lg text-xs sm:text-sm font-semibold transition flex items-center justify-center gap-2">
                <i class="fa-solid fa-screwdriver-wrench text-amber-600 dark:text-amber-400"></i>
                <span>Open Issues</span>
                <span id="badgePendingCount" class="ml-1 bg-amber-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full">0</span>
            </button>

            <button type="button" data-tab="licences" id="tab-licences" class="tab-btn flex-1 min-w-[150px] py-2.5 px-4 rounded-lg text-xs sm:text-sm font-semibold transition flex items-center justify-center gap-2">
                <i class="fa-solid fa-award text-blue-600 dark:text-blue-400"></i>
                <span>Licences</span>
                <span id="badgeLicenceAlert" class="ml-1 bg-rose-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full">0</span>
            </button>

            <button type="button" data-tab="rcsa" id="tab-rcsa" class="tab-btn flex-1 min-w-[150px] py-2.5 px-4 rounded-lg text-xs sm:text-sm font-semibold transition flex items-center justify-center gap-2">
                <i class="fa-solid fa-clipboard-check text-emerald-600 dark:text-emerald-400"></i>
                <span>Self Assessment</span>
                <span id="badgeRcsaCount" class="ml-1 bg-slate-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full">0</span>
            </button>

            <button type="button" data-tab="reports" id="tab-reports" class="tab-btn flex-1 min-w-[150px] py-2.5 px-4 rounded-lg text-xs sm:text-sm font-semibold transition flex items-center justify-center gap-2">
                <i class="fa-solid fa-calendar-check text-indigo-600 dark:text-indigo-400"></i>
                <span id="tabReportsLabel">Monthly Oversight</span>
                <span id="badgeReportsPending" class="ml-1 bg-rose-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full">0</span>
            </button>
        </div>

        <section class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-3.5 shadow-sm">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="relative">
                    <i class="fa-solid fa-magnifying-glass absolute left-3 top-2.5 text-slate-400 text-xs"></i>
                    <input type="text" id="searchInput" placeholder="Search..."
                        class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg pl-8 pr-3 py-1.5 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:bg-white dark:focus:bg-slate-900 focus:outline-none focus:border-brand-navy dark:focus:border-blue-500 transition">
                </div>
                <div>
                    <select id="branchFilter" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 focus:bg-white dark:focus:bg-slate-900 focus:outline-none">
                        <option value="ALL">All Branches</option>
                    </select>
                </div>
                <div>
                    <select id="categoryFilter" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 focus:bg-white dark:focus:bg-slate-900 focus:outline-none">
                        <option value="ALL">All Categories</option>
                    </select>
                </div>
                <div>
                    <select id="statusFilter" class="w-full bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 focus:bg-white dark:focus:bg-slate-900 focus:outline-none">
                        <option value="ALL">All Statuses</option>
                    </select>
                </div>
            </div>
        </section>

        <section id="module-maintenance" class="space-y-4 tab-content hidden">
            <div id="pendingIssuesByBranchPanel" class="hq-only hidden bg-white dark:bg-slate-900 border border-amber-200 dark:border-amber-900/40 rounded-xl shadow-sm overflow-hidden">
                <div class="p-4 border-b border-amber-100 dark:border-amber-900/40 bg-amber-50/60 dark:bg-amber-950/20 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Pending issues by branch</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Open and in-progress maintenance items the Director of Operations can review by branch.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <select id="pendingIssuesBranchFilter" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs font-semibold">
                            <option value="ALL">All branches</option>
                        </select>
                        <span id="pendingIssuesTotalBadge" class="text-[10px] font-bold uppercase tracking-wide px-2 py-1 rounded bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300">0 open</span>
                    </div>
                </div>
                <div id="pendingIssuesByBranchList" class="divide-y divide-slate-100 dark:divide-slate-800"></div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden flex flex-col">
                <div class="p-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center space-x-3">
                        <div class="p-2 bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400 rounded-lg border border-amber-200 dark:border-amber-800">
                            <i class="fa-solid fa-screwdriver-wrench text-sm"></i>
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Maintenance issues</h2>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Track open work items by branch</p>
                        </div>
                    </div>
                    <div class="flex items-center space-x-3">
                        <label class="text-xs text-slate-600 dark:text-slate-400 font-medium">Show resolved</label>
                        <input type="checkbox" id="toggleResolvedCheck" class="w-4 h-4 text-brand-navy rounded border-slate-300 dark:border-slate-700 dark:bg-slate-800 focus:ring-brand-navy">
                        <button type="button" data-action="open-add" data-module="maintenance" class="bg-brand-navy hover:bg-blue-900 dark:bg-blue-600 dark:hover:bg-blue-700 text-white px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5">
                            <i class="fa-solid fa-plus text-amber-300"></i>
                            <span>New issue</span>
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto custom-scrollbar">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300 uppercase tracking-wider font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="py-3 px-3 w-12 text-center">Ref</th>
                                <th class="py-3 px-3 whitespace-nowrap">Branch</th>
                                <th class="py-3 px-3 whitespace-nowrap">Category</th>
                                <th class="py-3 px-3 min-w-[220px]">Title</th>
                                <th class="py-3 px-3 text-center whitespace-nowrap">Priority</th>
                                <th class="py-3 px-3 whitespace-nowrap">Officer</th>
                                <th class="py-3 px-3 whitespace-nowrap">Target</th>
                                <th class="py-3 px-3 text-center whitespace-nowrap">Status</th>
                                <th class="py-3 px-3 text-center whitespace-nowrap">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="maintenanceTableBody" class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <section id="module-licences" class="space-y-4 tab-content hidden">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden flex flex-col">
                <div class="p-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center space-x-3">
                        <div class="p-2 bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-400 rounded-lg border border-blue-200 dark:border-blue-800">
                            <i class="fa-solid fa-certificate text-sm"></i>
                        </div>
                        <div>
                            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Licences</h2>
                        </div>
                    </div>
                    <button type="button" data-action="open-add" data-module="licences" class="bg-brand-navy hover:bg-blue-900 dark:bg-blue-600 dark:hover:bg-blue-700 text-white px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5 self-start sm:self-auto">
                        <i class="fa-solid fa-plus text-amber-300"></i>
                        <span>New licence</span>
                    </button>
                </div>

                <div class="overflow-x-auto custom-scrollbar">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300 uppercase tracking-wider font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="py-3 px-3 w-12 text-center">Ref</th>
                                <th class="py-3 px-3 whitespace-nowrap">Branch</th>
                                <th class="py-3 px-3 min-w-[220px]">Licence</th>
                                <th class="py-3 px-3 whitespace-nowrap">Authority</th>
                                <th class="py-3 px-3 whitespace-nowrap">Expiry</th>
                                <th class="py-3 px-3 text-center whitespace-nowrap">Days</th>
                                <th class="py-3 px-3 text-center whitespace-nowrap">Status</th>
                                <th class="py-3 px-3 text-center whitespace-nowrap">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="licenceTableBody" class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <section id="module-rcsa" class="space-y-4 tab-content hidden">
            <div id="rcsaPeriodBanner" class="rounded-xl border px-4 py-3 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2 bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-950/30 dark:border-emerald-900/40 dark:text-emerald-300">
                <div class="flex items-center gap-2 font-semibold">
                    <i class="fa-solid fa-calendar-days"></i>
                    <span id="rcsaPeriodBannerText">Current month</span>
                </div>
                <div class="flex items-center gap-2 text-[11px]">
                    <span id="rcsaDeadlineText">Deadline —</span>
                </div>
            </div>

            <div id="rcsaPendingApprovalsPanel" class="hq-only hidden bg-white dark:bg-slate-900 border border-amber-200 dark:border-amber-900/50 rounded-xl shadow-sm p-4 space-y-3">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Items awaiting approval</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">New control items proposed by branches — approve before they appear for all branches.</p>
                    </div>
                    <span id="rcsaPendingCount" class="text-[10px] font-bold uppercase tracking-wide px-2 py-1 rounded bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300">0 pending</span>
                </div>
                <div id="rcsaPendingApprovalsList" class="space-y-2"></div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm p-4 space-y-3">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white" id="rcsaFlowTitle">Monthly self-assessment</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400" id="rcsaFlowHint">Fill from the 10th · Submit 1st–10th of next month</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select id="rcsaMonthSelect" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs font-semibold"></select>
                        <select id="rcsaBranchSelect" class="hq-only bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs font-semibold"></select>
                        <span id="rcsaBranchStatusBadge" class="text-[10px] font-bold px-2 py-1 rounded bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300 uppercase">Draft</span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2" id="rcsaFlowActions">
                    <button type="button" id="rcsaWorkspaceBtn" class="hidden bg-emerald-700 hover:bg-emerald-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                        <i class="fa-solid fa-play"></i><span>Start Monthly Self Assessment</span>
                    </button>
                    <button type="button" id="rcsaSubmitBtn" class="branch-action hidden bg-indigo-700 hover:bg-indigo-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                        <i class="fa-solid fa-paper-plane"></i><span>Submit report</span>
                    </button>
                    <button type="button" id="rcsaUnlockBtn" class="hidden bg-amber-600 hover:bg-amber-700 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                        <i class="fa-solid fa-unlock"></i><span>Reopen for edits</span>
                    </button>
                    <button type="button" id="rcsaExtendBtn" class="hq-only hidden bg-sky-700 hover:bg-sky-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                        <i class="fa-solid fa-calendar-plus"></i><span>Extend deadline</span>
                    </button>
                </div>
            </div>

            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden flex flex-col">
                <div class="p-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900 flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Assessment checklist</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400" id="rcsaCountSummary">0 items · use Start Monthly Self Assessment to edit</p>
                    </div>
                </div>

                <div class="overflow-x-auto custom-scrollbar">
                    <table class="w-full text-left text-xs table-auto">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300 uppercase tracking-wider font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="py-3 px-3 w-10 text-center">ID</th>
                                <th class="py-3 px-3 whitespace-nowrap">Branch</th>
                                <th class="py-3 px-3 whitespace-nowrap">Category</th>
                                <th class="py-3 px-3 min-w-[200px] max-w-xs md:max-w-md">Item</th>
                                <th class="py-3 px-3 text-center whitespace-nowrap">Status</th>
                                <th class="py-3 px-3 min-w-[160px] max-w-xs">Remarks</th>
                                <th class="py-3 px-3 min-w-[160px] max-w-xs">Action</th>
                                <th class="py-3 px-3 whitespace-nowrap">Target</th>
                                <th class="py-3 px-3 text-center whitespace-nowrap">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="rcsaTableBody" class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <section id="module-reports" class="space-y-4 tab-content hidden">
            <div id="reportsKpi" class="grid grid-cols-2 lg:grid-cols-4 gap-4"></div>

            {{-- Head Office / Director monitoring --}}
            <div id="hqReportsPanel" class="hq-only bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden">
                <div class="p-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">Monthly oversight</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400" id="reportsPeriodMeta">See who submitted, reopen reports, and extend deadlines</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select id="reportPeriodSelect" class="bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-1.5 text-xs text-slate-700 dark:text-slate-200 focus:outline-none"></select>
                        <button type="button" id="extendAllBtn" class="bg-sky-700 hover:bg-sky-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5">
                            <i class="fa-solid fa-calendar-plus"></i>
                            <span>Extend all deadlines</span>
                        </button>
                        <button type="button" id="createPeriodBtn" class="bg-indigo-700 hover:bg-indigo-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5">
                            <i class="fa-solid fa-folder-plus"></i>
                            <span>Open reporting month</span>
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 xl:grid-cols-3 gap-0 xl:divide-x divide-slate-100 dark:divide-slate-800">
                    <div class="xl:col-span-2 overflow-x-auto custom-scrollbar">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300 uppercase tracking-wider font-semibold border-b border-slate-200 dark:border-slate-800">
                                <tr>
                                    <th class="py-3 px-3">Branch</th>
                                    <th class="py-3 px-3 text-center">Status</th>
                                    <th class="py-3 px-3 whitespace-nowrap">Deadline</th>
                                    <th class="py-3 px-3 whitespace-nowrap">Submitted</th>
                                    <th class="py-3 px-3 text-center">Rate</th>
                                    <th class="py-3 px-3 text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="reportsBranchBody" class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300"></tbody>
                        </table>
                    </div>
                    <div class="p-4 space-y-3 bg-slate-50/40 dark:bg-slate-950/30">
                        <div>
                            <h3 class="text-xs font-bold text-rose-600 dark:text-rose-400 uppercase tracking-wide">Not submitted</h3>
                            <ul id="reportsMissingList" class="mt-2 space-y-1.5 text-xs text-slate-700 dark:text-slate-300"></ul>
                        </div>
                        <div>
                            <h3 class="text-xs font-bold text-emerald-600 dark:text-emerald-400 uppercase tracking-wide">Submitted</h3>
                            <ul id="reportsSubmittedList" class="mt-2 space-y-1.5 text-xs text-slate-700 dark:text-slate-300"></ul>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Branch: own history --}}
            <div id="branchReportsPanel" class="branch-only hidden bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl shadow-sm overflow-hidden">
                <div class="p-4 border-b border-slate-100 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-900 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-bold text-slate-900 dark:text-white">My monthly reports</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400" id="branchReportsMeta">Your branch submission history</p>
                    </div>
                    <button type="button" id="branchGoRcsaBtn" class="bg-emerald-700 hover:bg-emerald-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                        <i class="fa-solid fa-play"></i>
                        <span>Start Monthly Self Assessment</span>
                    </button>
                </div>
                <div class="overflow-x-auto custom-scrollbar">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300 uppercase tracking-wider font-semibold border-b border-slate-200 dark:border-slate-800">
                            <tr>
                                <th class="py-3 px-3">Month</th>
                                <th class="py-3 px-3 text-center">Status</th>
                                <th class="py-3 px-3">Deadline</th>
                                <th class="py-3 px-3">Submitted</th>
                                <th class="py-3 px-3 text-center">Rate</th>
                                <th class="py-3 px-3 text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="branchHistoryBody" class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300"></tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>

    @include('dashboard.partials.modal')
    @include('dashboard.partials.report-modal')
    @include('dashboard.partials.extend-modal')
    @include('dashboard.partials.rcsa-import-modal')
    @include('dashboard.partials.confirm-modal')
    @include('dashboard.partials.toast')
@endsection

@push('scripts')
    <script src="{{ asset('js/dashboard/api.js') }}"></script>
    <script src="{{ asset('js/dashboard/theme.js') }}"></script>
    <script src="{{ asset('js/dashboard/render.js') }}"></script>
    <script src="{{ asset('js/dashboard/confirm.js') }}"></script>
    <script src="{{ asset('js/dashboard/modal.js') }}"></script>
    <script src="{{ asset('js/dashboard/reports.js') }}"></script>
    <script src="{{ asset('js/dashboard/app.js') }}"></script>
@endpush
