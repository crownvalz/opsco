<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ($roles && ! in_array($user->role, $roles, true))) {
            $message = $this->forbiddenMessage($roles);

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            abort(403, $message);
        }

        return $next($request);
    }

    /**
     * @param  list<string>  $roles
     */
    private function forbiddenMessage(array $roles): string
    {
        $labels = collect($roles)
            ->map(fn (string $role) => match ($role) {
                User::ROLE_HQ => 'Head Office Admin',
                User::ROLE_DIRECTOR => 'Director of Operations',
                User::ROLE_BRANCH => 'Branch users',
                default => $role,
            })
            ->unique()
            ->values();

        if ($labels->isEmpty()) {
            return 'You are not allowed to perform this action.';
        }

        if ($labels->count() === 1) {
            return 'Only '.$labels->first().' can perform this action.';
        }

        return 'Only '.$labels->slice(0, -1)->implode(', ').' or '.$labels->last().' can perform this action.';
    }
}
