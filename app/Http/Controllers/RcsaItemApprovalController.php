<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\RcsaItemApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class RcsaItemApprovalController extends Controller
{
    public function __construct(
        private readonly RcsaItemApprovalService $approvals,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'pending' => $this->approvals->pendingItems(),
        ]);
    }

    public function approve(Request $request, int $template): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $result = $this->approvals->approve($request->user(), $template, $validated['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json($result);
    }

    public function reject(Request $request, int $template): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $result = $this->approvals->reject($request->user(), $template, $validated['notes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json($result);
    }
}
