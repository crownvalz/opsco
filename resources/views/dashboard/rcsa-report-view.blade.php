@extends('layouts.dashboard')

@section('content')
    @php
        $status = $report['status'] ?? 'submitted';
        $canEdit = (bool) ($report['canEdit'] ?? false);
        $statusTone = match ($status) {
            'unlocked' => 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300',
            'pending' => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
            default => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300',
        };
        $statusLabel = match ($status) {
            'unlocked' => 'Unlocked',
            'pending' => 'Draft',
            default => 'Submitted',
        };
    @endphp

    <header class="bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 sticky top-0 z-30 shadow-sm print:static print:shadow-none print:border-slate-300">
        <div class="max-w-12xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0 space-y-1">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">RCSA monthly report</p>
                    <h1 class="font-bold text-slate-900 dark:text-white text-lg sm:text-xl truncate">
                        {{ $report['period'] ?? 'RCSA Report' }}
                    </h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ $report['branch'] ?? '—' }}
                        @if (!empty($report['submittedAt']))
                            · Submitted {{ $report['submittedAt'] }}
                            @if (!empty($report['submittedBy']))
                                by {{ $report['submittedBy'] }}
                            @endif
                        @endif
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 print:hidden">
                    <span class="text-[10px] font-bold px-2 py-1 rounded uppercase {{ $statusTone }}">{{ $statusLabel }}</span>
                    <a href="{{ url('/') }}?tab=reports" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800">
                        Back
                    </a>
                    @if ($canEdit && !empty($report['workspaceUrl']))
                        <a href="{{ $report['workspaceUrl'] }}" class="bg-emerald-700 hover:bg-emerald-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                            <i class="fa-solid fa-pen-to-square"></i>
                            <span>Edit in Workspace</span>
                        </a>
                    @endif
                    <button type="button" id="reportPrintBtn" class="bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                        <i class="fa-solid fa-print"></i>
                        <span>Print / PDF</span>
                    </button>
                    <a href="{{ $report['exportCsvUrl'] }}" class="bg-sky-700 hover:bg-sky-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                        <i class="fa-solid fa-file-csv"></i>
                        <span>CSV</span>
                    </a>
                    <a href="{{ $report['exportExcelUrl'] }}" class="bg-indigo-700 hover:bg-indigo-800 text-white px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5">
                        <i class="fa-solid fa-file-excel"></i>
                        <span>Excel</span>
                    </a>
                </div>
            </div>
        </div>
    </header>

    <main class="flex-grow max-w-12xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-5 space-y-4">
        <section class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 print:grid-cols-6">
            <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-3.5 shadow-sm">
                <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium">Items</p>
                <p class="mt-1 text-lg font-bold text-slate-900 dark:text-white">{{ $report['total'] ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-emerald-200 dark:border-emerald-900/50 bg-emerald-50/70 dark:bg-emerald-950/20 p-3.5 shadow-sm">
                <p class="text-[11px] text-emerald-700 dark:text-emerald-400 font-medium">YES</p>
                <p class="mt-1 text-lg font-bold text-emerald-800 dark:text-emerald-300">{{ $report['yes'] ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-rose-200 dark:border-rose-900/50 bg-rose-50/70 dark:bg-rose-950/20 p-3.5 shadow-sm">
                <p class="text-[11px] text-rose-700 dark:text-rose-400 font-medium">NO</p>
                <p class="mt-1 text-lg font-bold text-rose-800 dark:text-rose-300">{{ $report['no'] ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 p-3.5 shadow-sm">
                <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium">N/A</p>
                <p class="mt-1 text-lg font-bold text-slate-900 dark:text-white">{{ $report['na'] ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-amber-200 dark:border-amber-900/50 bg-amber-50/70 dark:bg-amber-950/20 p-3.5 shadow-sm">
                <p class="text-[11px] text-amber-700 dark:text-amber-400 font-medium">N/E</p>
                <p class="mt-1 text-lg font-bold text-amber-800 dark:text-amber-300">{{ $report['ne'] ?? 0 }}</p>
            </div>
            <div class="rounded-xl border border-indigo-200 dark:border-indigo-900/50 bg-indigo-50/70 dark:bg-indigo-950/20 p-3.5 shadow-sm">
                <p class="text-[11px] text-indigo-700 dark:text-indigo-400 font-medium">Completion</p>
                <p class="mt-1 text-lg font-bold text-indigo-800 dark:text-indigo-300">{{ $report['rate'] ?? 0 }}%</p>
            </div>
        </section>

        <section class="rounded-xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-sm overflow-hidden">
            <div class="px-4 sm:px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">Checklist detail</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ count($report['items'] ?? []) }} control items · {{ $report['windowText'] ?? '' }}</p>
                </div>
                @if (! $canEdit)
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium">
                        Read-only snapshot
                        @if ($status === 'submitted')
                            · unlock to edit in Workspace
                        @endif
                    </p>
                @endif
            </div>

            <div class="p-0">
                <table class="w-full table-fixed text-left text-xs">
                    <colgroup>
                        <col class="w-[14%]">
                        <col class="w-[28%]">
                        <col class="w-[8%]">
                        <col class="w-[20%]">
                        <col class="w-[20%]">
                        <col class="w-[10%]">
                    </colgroup>
                    <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300 uppercase tracking-wider font-semibold border-b border-slate-200 dark:border-slate-800">
                        <tr>
                            <th class="py-3 px-3 sm:px-4">Category</th>
                            <th class="py-3 px-3 sm:px-4">Item</th>
                            <th class="py-3 px-3 text-center">Status</th>
                            <th class="py-3 px-3 sm:px-4">Remarks</th>
                            <th class="py-3 px-3 sm:px-4">Action</th>
                            <th class="py-3 px-3 sm:px-4 whitespace-nowrap">Target</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
                        @forelse (($report['items'] ?? []) as $item)
                            @php
                                $itemStatus = $item['status'] ?? 'N/E';
                                $badge = match ($itemStatus) {
                                    'YES' => 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-900',
                                    'NO' => 'bg-rose-100 text-rose-800 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-900',
                                    'N/A' => 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
                                    default => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-900',
                                };
                            @endphp
                            <tr class="align-top hover:bg-slate-50/80 dark:hover:bg-slate-800/30">
                                <td class="py-3 px-3 sm:px-4 break-words font-medium text-slate-800 dark:text-slate-200">{{ $item['category'] ?: '—' }}</td>
                                <td class="py-3 px-3 sm:px-4 break-words leading-snug">{{ $item['item'] ?: '—' }}</td>
                                <td class="py-3 px-3 text-center">
                                    <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold border {{ $badge }}">{{ $itemStatus }}</span>
                                </td>
                                <td class="py-3 px-3 sm:px-4 break-words leading-snug text-slate-600 dark:text-slate-400">{{ $item['remarks'] ?: '—' }}</td>
                                <td class="py-3 px-3 sm:px-4 break-words leading-snug text-slate-600 dark:text-slate-400">{{ $item['actionPlan'] ?: '—' }}</td>
                                <td class="py-3 px-3 sm:px-4 whitespace-nowrap text-slate-600 dark:text-slate-400">{{ $item['targetDate'] ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-10 text-center text-slate-400">No checklist items in this report.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </main>

@endsection

@push('head')
    <style>
        @media print {
            body { background: #fff !important; color: #0f172a !important; }
            header { border-bottom: 1px solid #cbd5e1 !important; }
            .print\:hidden, .print\:hidden * { display: none !important; }
            main { max-width: 100% !important; padding: 0.5rem !important; }
            table { font-size: 10px !important; }
            th, td { padding: 6px 8px !important; }
            .shadow-sm, .shadow-xl { box-shadow: none !important; }
        }
    </style>
@endpush

@push('scripts')
    <script src="{{ asset('js/dashboard/theme.js') }}"></script>
    <script>
        window.addEventListener('DOMContentLoaded', () => {
            window.DashboardTheme?.initTheme?.();
            document.getElementById('reportPrintBtn')?.addEventListener('click', () => window.print());
        });
    </script>
@endpush
