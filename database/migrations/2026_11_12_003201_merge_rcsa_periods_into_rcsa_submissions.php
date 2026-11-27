<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rcsa_submissions', function (Blueprint $table) {
            $table->unsignedInteger('period_key')->nullable()->after('id');
            $table->unsignedSmallInteger('year')->nullable()->after('period_key');
            $table->unsignedTinyInteger('month')->nullable()->after('year');
            $table->string('label', 40)->nullable()->after('month');
            $table->date('starts_on')->nullable()->after('label');
            $table->date('ends_on')->nullable()->after('starts_on');
            $table->boolean('is_open')->default(true)->after('ends_on');
        });

        $this->backfillPeriodColumnsOntoSubmissions();

        DB::table('rcsa_submissions')->whereNull('period_key')->delete();

        Schema::table('rcsa_submissions', function (Blueprint $table) {
            $table->dropForeign(['rcsa_period_id']);
        });

        Schema::table('rcsa_submissions', function (Blueprint $table) {
            $table->dropUnique(['rcsa_period_id', 'branch_id']);
            $table->dropIndex(['rcsa_period_id', 'status']);
            $table->dropColumn('rcsa_period_id');
        });

        Schema::table('rcsa_submissions', function (Blueprint $table) {
            $table->unique(['period_key', 'branch_id']);
            $table->index(['period_key', 'status']);
            $table->index(['year', 'month']);
        });

        Schema::dropIfExists('rcsa_periods');
    }

    public function down(): void
    {
        Schema::create('rcsa_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('label', 40);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('deadline_extended_to')->nullable();
            $table->boolean('is_open')->default(true);
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        $periods = DB::table('rcsa_submissions')
            ->select('year', 'month', 'label', 'starts_on', 'ends_on', 'is_open')
            ->selectRaw('MAX(deadline_extended_to) as deadline_extended_to')
            ->groupBy('year', 'month', 'label', 'starts_on', 'ends_on', 'is_open')
            ->get();

        foreach ($periods as $period) {
            DB::table('rcsa_periods')->insert([
                'year' => $period->year,
                'month' => $period->month,
                'label' => $period->label,
                'starts_on' => $period->starts_on,
                'ends_on' => $period->ends_on,
                'deadline_extended_to' => $period->deadline_extended_to,
                'is_open' => $period->is_open,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        Schema::table('rcsa_submissions', function (Blueprint $table) {
            $table->unsignedBigInteger('rcsa_period_id')->nullable()->after('id');
        });

        $this->backfillPeriodIdOntoSubmissions();

        Schema::table('rcsa_submissions', function (Blueprint $table) {
            $table->dropUnique(['period_key', 'branch_id']);
            $table->dropIndex(['period_key', 'status']);
            $table->dropIndex(['year', 'month']);
            $table->dropColumn([
                'period_key', 'year', 'month', 'label', 'starts_on', 'ends_on', 'is_open',
            ]);
        });

        Schema::table('rcsa_submissions', function (Blueprint $table) {
            $table->foreign('rcsa_period_id')->references('id')->on('rcsa_periods')->cascadeOnDelete();
            $table->unique(['rcsa_period_id', 'branch_id']);
            $table->index(['rcsa_period_id', 'status']);
        });
    }

    private function backfillPeriodColumnsOntoSubmissions(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('
                UPDATE rcsa_submissions AS s
                SET
                    period_key = (p.year * 100) + p.month,
                    year = p.year,
                    month = p.month,
                    label = p.label,
                    starts_on = p.starts_on,
                    ends_on = p.ends_on,
                    is_open = p.is_open,
                    deadline_extended_to = COALESCE(s.deadline_extended_to, p.deadline_extended_to)
                FROM rcsa_periods AS p
                WHERE p.id = s.rcsa_period_id
            ');

            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('
                UPDATE rcsa_submissions
                SET
                    period_key = (SELECT (year * 100) + month FROM rcsa_periods WHERE rcsa_periods.id = rcsa_submissions.rcsa_period_id),
                    year = (SELECT year FROM rcsa_periods WHERE rcsa_periods.id = rcsa_submissions.rcsa_period_id),
                    month = (SELECT month FROM rcsa_periods WHERE rcsa_periods.id = rcsa_submissions.rcsa_period_id),
                    label = (SELECT label FROM rcsa_periods WHERE rcsa_periods.id = rcsa_submissions.rcsa_period_id),
                    starts_on = (SELECT starts_on FROM rcsa_periods WHERE rcsa_periods.id = rcsa_submissions.rcsa_period_id),
                    ends_on = (SELECT ends_on FROM rcsa_periods WHERE rcsa_periods.id = rcsa_submissions.rcsa_period_id),
                    is_open = (SELECT is_open FROM rcsa_periods WHERE rcsa_periods.id = rcsa_submissions.rcsa_period_id),
                    deadline_extended_to = COALESCE(
                        deadline_extended_to,
                        (SELECT deadline_extended_to FROM rcsa_periods WHERE rcsa_periods.id = rcsa_submissions.rcsa_period_id)
                    )
            ');

            return;
        }

        DB::statement('
            UPDATE rcsa_submissions s
            INNER JOIN rcsa_periods p ON p.id = s.rcsa_period_id
            SET
                s.period_key = (p.year * 100) + p.month,
                s.year = p.year,
                s.month = p.month,
                s.label = p.label,
                s.starts_on = p.starts_on,
                s.ends_on = p.ends_on,
                s.is_open = p.is_open,
                s.deadline_extended_to = COALESCE(s.deadline_extended_to, p.deadline_extended_to)
        ');
    }

    private function backfillPeriodIdOntoSubmissions(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('
                UPDATE rcsa_submissions AS s
                SET rcsa_period_id = p.id
                FROM rcsa_periods AS p
                WHERE p.year = s.year AND p.month = s.month
            ');

            return;
        }

        if ($driver === 'sqlite') {
            DB::statement('
                UPDATE rcsa_submissions
                SET rcsa_period_id = (
                    SELECT id FROM rcsa_periods
                    WHERE rcsa_periods.year = rcsa_submissions.year
                      AND rcsa_periods.month = rcsa_submissions.month
                )
            ');

            return;
        }

        DB::statement('
            UPDATE rcsa_submissions s
            INNER JOIN rcsa_periods p ON p.year = s.year AND p.month = s.month
            SET s.rcsa_period_id = p.id
        ');
    }
};
