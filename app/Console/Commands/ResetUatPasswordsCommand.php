<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Console\Command;

class ResetUatPasswordsCommand extends Command
{
    /** @var list<string> */
    private const KEEP_EMAILS = [
        'hq@mono.local',
        'director@mono.local',
        'branch@mono.local',
    ];

    protected $signature = 'users:reset-uat-passwords {--password=OfficeMate@2026 : Plain-text password to apply}';

    protected $description = 'Keep only the three mono.local UAT users and reset their passwords';

    public function handle(): int
    {
        $password = (string) $this->option('password');

        if ($password === '') {
            $this->error('Password cannot be empty.');

            return self::FAILURE;
        }

        $deleted = User::query()
            ->whereNotIn('email', self::KEEP_EMAILS)
            ->delete();

        $this->info("Deleted {$deleted} extra user(s).");

        $branch = Branch::query()->where('is_active', true)->orderBy('name')->first();

        $accounts = [
            'hq@mono.local' => [
                'name' => 'Head Office Admin',
                'role' => User::ROLE_HQ,
                'branch_id' => null,
            ],
            'director@mono.local' => [
                'name' => 'Director of Operations',
                'role' => User::ROLE_DIRECTOR,
                'branch_id' => null,
            ],
            'branch@mono.local' => [
                'name' => ($branch?->name ?: 'Branch').' User',
                'role' => User::ROLE_BRANCH,
                'branch_id' => $branch?->id,
            ],
        ];

        foreach ($accounts as $email => $attrs) {
            if ($email === 'branch@mono.local' && ! $branch) {
                $this->warn('Skipped branch@mono.local — no active branch found.');

                continue;
            }

            $user = User::query()->updateOrCreate(
                ['email' => $email],
                [
                    ...$attrs,
                    'password' => $password,
                ]
            );

            $this->line($user->email.' ready ('.$user->role.')');
        }

        $this->info('UAT users synced to the three mono.local accounts.');

        return self::SUCCESS;
    }
}
