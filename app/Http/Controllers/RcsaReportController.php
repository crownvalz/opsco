<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesAuthBranch;
use App\Models\RcsaSubmission;
use App\Services\Dashboard\DashboardStateService;
use App\Services\Dashboard\RcsaMonthlyReportService;
use App\Services\Dashboard\RcsaSubmissionItemsImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RcsaReportController extends Controller
{
    use ResolvesAuthBranch;

    public function __construct(
        private readonly RcsaMonthlyReportService $reports,
        private readonly RcsaSubmissionItemsImportService $importer,
    ) {}

    public function index(): JsonResponse
    {
        $periods = $this->reports->periods();
        $active = $this->reports->ensureActivePeriod();

        return response()->json([
            'periods' => $periods,
            'current' => $this->reports->periodDetail($active->id),
            'activePeriodId' => $active->id,
        ]);
    }

    public function show(int $period): JsonResponse
    {
        return response()->json($this->reports->periodDetail($period));
    }

    public function storePeriod(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        return response()->json(
            $this->reports->openOrCreatePeriod(
                $validated['year'] ?? null,
                $validated['month'] ?? null
            )
        );
    }

    public function submit(Request $request, int $period): JsonResponse
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'string', 'max:150'],
            'submittedBy' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $branch = $this->resolveBranchName($request, $validated['branch'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        if (! $branch) {
            return response()->json(['message' => 'Select a branch to submit.'], 422);
        }

        if ($request->user()?->canOverseeBranches()) {
            return response()->json(['message' => 'Head Office and Directors monitor reports. Branch users submit.'], 403);
        }

        $submission = $this->reports->submitBranch(
            $period,
            $branch,
            $validated['submittedBy'] ?? $request->user()?->name,
            $validated['notes'] ?? null
        );

        return response()->json([
            'message' => 'RCSA report submitted.',
            'submission' => $submission,
            'period' => $this->reports->periodDetail($period),
        ]);
    }

    public function submission(Request $request, int $submission): JsonResponse
    {
        $detail = $this->authorizedSubmission($request, $submission);

        return response()->json([
            'submission' => $detail,
        ]);
    }

    public function submissionView(Request $request, int $submission): View
    {
        $detail = $this->authorizedSubmission($request, $submission);
        $payload = app(DashboardStateService::class)->payload();
        $user = $request->user()->loadMissing('branch');

        return view('dashboard.rcsa-report-view', [
            'report' => $detail,
            'initialState' => $payload['state'],
            'initialOptions' => $payload['options'],
            'authUser' => $user->toDashboardAuth(),
            'appName' => config('app.name', 'OpsControl'),
            'title' => ($detail['period'] ?? 'RCSA').' · '.($detail['branch'] ?? 'Report'),
        ]);
    }

    public function exportCsv(Request $request, int $submission): StreamedResponse
    {
        $detail = $this->authorizedSubmission($request, $submission);
        $filename = $this->exportFilename($detail, 'csv');

        return response()->streamDownload(function () use ($detail) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Category', 'Item', 'Status', 'Remarks', 'Action Plan', 'Target Date']);
            foreach ($detail['items'] ?? [] as $item) {
                fputcsv($out, [
                    $item['category'] ?? '',
                    $item['item'] ?? '',
                    $item['status'] ?? '',
                    $item['remarks'] ?? '',
                    $item['actionPlan'] ?? '',
                    $item['targetDate'] ?? '',
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportExcel(Request $request, int $submission): Response
    {
        $detail = $this->authorizedSubmission($request, $submission);
        $filename = $this->exportFilename($detail, 'xls');
        $html = view('dashboard.rcsa-report-excel', ['report' => $detail])->render();

        return response($html, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }

    public function importTemplate(int $submission): StreamedResponse
    {
        RcsaSubmission::query()->findOrFail($submission);

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Category', 'Item', 'Status', 'Remarks', 'Action Plan', 'Target Date']);
            fputcsv($out, ['Credit Risk', 'Loan file review completed', 'YES', 'Reviewed this month', '', '2026-12-15']);
            fputcsv($out, ['Operational Risk', 'Incident log updated', 'NO', 'Pending update', 'Update by week end', '2026-12-20']);
            fclose($out);
        }, 'rcsa-submission-items-template.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function importItems(Request $request, int $submission): JsonResponse
    {
        $this->assertHq($request);

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx,xls'],
        ], [
            'file.required' => 'Choose a CSV or Excel file to upload.',
            'file.mimes' => 'Upload a .csv, .xlsx, or .xls file only.',
            'file.max' => 'File must be 5 MB or smaller.',
        ]);

        $model = RcsaSubmission::query()->findOrFail($submission);

        try {
            $result = $this->importer->import($model, $validated['file']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => "Uploaded {$result['imported']} item(s). Existing items were replaced.",
            'imported' => $result['imported'],
            'submission' => $result['submission'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function authorizedSubmission(Request $request, int $submission): array
    {
        $detail = $this->reports->submissionDetail($submission);

        if ($request->user()?->isBranch()) {
            $own = $this->authBranchName($request);
            if (($detail['branch'] ?? null) !== $own) {
                abort(403, 'You can only view your own branch reports.');
            }
        }

        return $detail;
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function exportFilename(array $detail, string $extension): string
    {
        $period = preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($detail['period'] ?? 'rcsa')) ?: 'rcsa';
        $branch = preg_replace('/[^A-Za-z0-9]+/', '-', (string) ($detail['branch'] ?? 'branch')) ?: 'branch';

        return strtolower(trim($period.'-'.$branch, '-')).'.'.$extension;
    }

    public function checklist(Request $request, int $period): JsonResponse
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $branch = $this->resolveBranchName($request, $validated['branch'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        if ($request->user()?->isBranch()) {
            $branch = $this->authBranchName($request);
        }

        return response()->json(
            $this->reports->checklist($period, $branch)
        );
    }

    public function unlock(Request $request, int $period): JsonResponse
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $branch = $this->resolveBranchName($request, $validated['branch'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        if (! $branch) {
            return response()->json(['message' => 'Select a branch to unlock.'], 422);
        }

        $periodModel = $this->reports->findPeriodOrFail($period);

        // Branches may unlock only the current reporting month for their own branch.
        // Past months require Head Office.
        if ($request->user()?->isBranch() && ! $this->reports->isActiveReportingMonth($periodModel)) {
            return response()->json([
                'message' => 'Only Head Office can unlock past month reports.',
            ], 403);
        }

        $result = $this->reports->unlockBranch($period, $branch);

        return response()->json([
            'message' => 'Report unlocked. You can edit in workspace.',
            ...$result,
        ]);
    }

    public function extend(Request $request, int $period): JsonResponse
    {
        $validated = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:90'],
            'branch' => ['nullable', 'string', 'max:150'],
        ]);

        $result = $this->reports->extendDeadline(
            $period,
            (int) $validated['days'],
            $validated['branch'] ?? null
        );

        $scope = ($result['scope'] ?? '') === 'branch'
            ? ($result['branch'] ?? 'branch')
            : 'all branches';

        return response()->json([
            'message' => "Deadline extended by {$result['days']} day(s) for {$scope}.",
            ...$result,
        ]);
    }

    public function branchHistory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $branch = $this->resolveBranchName($request, $validated['branch'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        if (! $branch) {
            return response()->json(['message' => 'Select a branch.'], 422);
        }

        return response()->json(
            $this->reports->branchHistory($branch)
        );
    }

    public function workspace(Request $request, int $period)
    {
        $validated = $request->validate([
            'branch' => ['required', 'string', 'max:150'],
        ]);

        try {
            $branch = $this->resolveBranchName($request, $validated['branch']);
        } catch (InvalidArgumentException $e) {
            abort(403, $e->getMessage());
        }

        $checklist = $this->reports->checklist($period, $branch);

        if (! $checklist['periodOpen']) {
            abort(403, 'This RCSA month is closed.');
        }

        if (($checklist['branchStatus'] ?? null) === 'submitted') {
            return redirect('/?tab=rcsa')->with('status', 'Unlock this report before editing. Past months need Head Office.');
        }

        $payload = app(DashboardStateService::class)->payload();
        $user = $request->user()->loadMissing('branch');

        return view('dashboard.rcsa-workspace', [
            'periodId' => $period,
            'branch' => $branch,
            'checklist' => $checklist,
            'initialState' => $payload['state'],
            'initialOptions' => $payload['options'],
            'authUser' => $user->toDashboardAuth(),
            'appName' => config('app.name', 'OpsControl'),
        ]);
    }
}
