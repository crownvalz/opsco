<div id="rcsaImportModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-slate-900/55 backdrop-blur-sm" data-action="close-rcsa-import-modal"></div>
    <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-xl w-full max-w-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-start justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Upload RCSA submission items</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Head Office only · replaces all items on this report</p>
            </div>
            <button type="button" data-action="close-rcsa-import-modal" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 p-1">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form id="rcsaImportForm" class="p-5 space-y-4" enctype="multipart/form-data">
            <div class="rounded-xl border border-amber-200 dark:border-amber-900/50 bg-amber-50/80 dark:bg-amber-950/20 p-3.5 text-xs text-amber-900 dark:text-amber-200 space-y-2">
                <p class="font-bold flex items-center gap-1.5"><i class="fa-solid fa-triangle-exclamation"></i> Follow this format exactly</p>
                <ol class="list-decimal pl-4 space-y-1 text-[11px] leading-relaxed">
                    <li>Row 1 must be the header row with these column names (in any order):</li>
                </ol>
                <div class="overflow-x-auto rounded-lg border border-amber-200 dark:border-amber-900/60 bg-white/80 dark:bg-slate-950/40">
                    <table class="w-full text-[10px] text-left">
                        <thead class="bg-amber-100/80 dark:bg-amber-950/40 font-bold uppercase tracking-wide">
                            <tr>
                                <th class="px-2 py-1.5">Category</th>
                                <th class="px-2 py-1.5">Item</th>
                                <th class="px-2 py-1.5">Status</th>
                                <th class="px-2 py-1.5">Remarks</th>
                                <th class="px-2 py-1.5">Action Plan</th>
                                <th class="px-2 py-1.5">Target Date</th>
                            </tr>
                        </thead>
                        <tbody class="text-slate-700 dark:text-slate-300">
                            <tr class="border-t border-amber-100 dark:border-amber-900/40">
                                <td class="px-2 py-1.5">Credit Risk</td>
                                <td class="px-2 py-1.5">Loan file review completed</td>
                                <td class="px-2 py-1.5">YES</td>
                                <td class="px-2 py-1.5">Reviewed</td>
                                <td class="px-2 py-1.5">N/A</td>
                                <td class="px-2 py-1.5">2026-12-15</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <ul class="list-disc pl-4 space-y-1 text-[11px] leading-relaxed">
                    <li><strong>Item</strong> is required on every data row.</li>
                    <li><strong>Status</strong> must be exactly one of: <code class="font-mono">YES</code>, <code class="font-mono">NO</code>, <code class="font-mono">N/A</code>, <code class="font-mono">N/E</code>.</li>
                    <li><strong>Target Date</strong> must be <code class="font-mono">YYYY-MM-DD</code> (example <code class="font-mono">2026-12-15</code>) or left blank.</li>
                    <li>Accepted files: <strong>.csv</strong>, <strong>.xlsx</strong>, <strong>.xls</strong> (max 5 MB, max 2000 rows).</li>
                    <li>Upload <strong>replaces</strong> all existing items on this submission.</li>
                </ul>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a id="rcsaImportTemplateLink" href="#" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800">
                    <i class="fa-solid fa-download"></i>
                    Download CSV template
                </a>
                <span class="text-[11px] text-slate-500 dark:text-slate-400">Use the template, fill rows, then upload.</span>
            </div>

            <div>
                <label for="rcsaImportFile" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Choose file</label>
                <input type="file" id="rcsaImportFile" name="file" accept=".csv,.xlsx,.xls,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required
                    class="block w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:rounded-lg file:border-0 file:bg-indigo-700 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-indigo-800">
                <p id="rcsaImportFileName" class="mt-1 text-[11px] text-slate-400">No file selected</p>
            </div>

            <p id="rcsaImportError" class="hidden text-xs text-rose-600 dark:text-rose-400 font-medium"></p>
            <p id="rcsaImportSuccess" class="hidden text-xs text-emerald-700 dark:text-emerald-400 font-medium"></p>

            <div class="flex items-center justify-end gap-2 pt-1">
                <button type="button" data-action="close-rcsa-import-modal" class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300">Cancel</button>
                <button type="submit" id="rcsaImportSubmitBtn" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-indigo-700 hover:bg-indigo-800 text-white flex items-center gap-1.5">
                    <i class="fa-solid fa-cloud-arrow-up"></i>
                    <span>Upload &amp; Replace</span>
                </button>
            </div>
        </form>
    </div>
</div>
