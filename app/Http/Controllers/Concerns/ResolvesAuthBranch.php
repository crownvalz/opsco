<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use InvalidArgumentException;

trait ResolvesAuthBranch
{
    protected function authBranchName(Request $request): ?string
    {
        $user = $request->user();
        if (! $user || $user->canOverseeBranches()) {
            return null;
        }

        $user->loadMissing('branch');

        return $user->branch?->name;
    }

    protected function resolveBranchName(Request $request, ?string $requested = null): ?string
    {
        $user = $request->user();
        if (! $user) {
            return $requested;
        }

        if ($user->isBranch()) {
            $branch = $this->authBranchName($request);
            if (! $branch) {
                throw new InvalidArgumentException('Your account is not linked to a branch.');
            }

            if ($requested && $requested !== $branch && $requested !== 'HQ' && $requested !== 'ALL') {
                throw new InvalidArgumentException('You can only access your own branch.');
            }

            return $branch;
        }

        return $requested && ! in_array($requested, ['HQ', 'ALL'], true) ? $requested : $requested;
    }

    protected function assertHq(Request $request): void
    {
        if (! $request->user()?->isHeadOfficeAdmin()) {
            abort(403, 'Only Head Office Admin can perform this action.');
        }
    }

    protected function assertCanOversee(Request $request): void
    {
        if (! $request->user()?->canOverseeBranches()) {
            abort(403, 'Only Head Office or Director of Operations can perform this action.');
        }
    }
}
