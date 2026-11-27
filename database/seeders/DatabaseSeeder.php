<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(MonoDashboardSeeder::class);

        User::query()->updateOrCreate(
            ['email' => 'hq@mono.local'],
            [
                'name' => 'Head Office Admin',
                'password' => 'OfficeMate@2026',
                'role' => User::ROLE_HQ,
                'branch_id' => null,
            ]
        );

        User::query()->updateOrCreate(
            ['email' => 'director@mono.local'],
            [
                'name' => 'Director of Operations',
                'password' => 'OfficeMate@2026',
                'role' => User::ROLE_DIRECTOR,
                'branch_id' => null,
            ]
        );

        $branch = Branch::query()->where('is_active', true)->orderBy('name')->first();
        if ($branch) {
            User::query()->updateOrCreate(
                ['email' => 'branch@mono.local'],
                [
                    'name' => $branch->name.' User',
                    'password' => 'OfficeMate@2026',
                    'role' => User::ROLE_BRANCH,
                    'branch_id' => $branch->id,
                ]
            );
        }
    }
}
