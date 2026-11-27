<?php

namespace Tests\Unit;

use App\Models\RcsaPeriod;
use App\Services\Dashboard\RcsaMonthlyReportService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class RcsaMonthlyCalendarTest extends TestCase
{
    private RcsaMonthlyReportService $reports;

    private RcsaPeriod $november;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reports = new RcsaMonthlyReportService;
        $this->november = RcsaPeriod::fromYearMonth(2026, 11);
    }

    public function test_november_prepare_opens_on_10_november(): void
    {
        $this->assertSame(
            '2026-11-10',
            $this->reports->prepareOpensOn(2026, 11)->format('Y-m-d')
        );
    }

    public function test_november_submit_window_is_1_to_10_december(): void
    {
        $this->assertSame(
            '2026-12-01',
            $this->reports->submitOpensOn(2026, 11)->format('Y-m-d')
        );
        $this->assertSame(
            '2026-12-10',
            $this->reports->deadlineFor(2026, 11)->format('Y-m-d')
        );
    }

    public function test_november_phases_across_the_calendar(): void
    {
        $this->assertSame('upcoming', $this->reports->phaseFor($this->november, Carbon::parse('2026-11-09')));
        $this->assertSame('prepare', $this->reports->phaseFor($this->november, Carbon::parse('2026-11-10')));
        $this->assertSame('prepare', $this->reports->phaseFor($this->november, Carbon::parse('2026-11-25')));
        $this->assertSame('submit', $this->reports->phaseFor($this->november, Carbon::parse('2026-12-01')));
        $this->assertSame('submit', $this->reports->phaseFor($this->november, Carbon::parse('2026-12-10')));
        $this->assertSame('closed', $this->reports->phaseFor($this->november, Carbon::parse('2026-12-11')));
    }

    public function test_prepare_allows_edit_but_not_submit(): void
    {
        $duringPrepare = Carbon::parse('2026-11-15');

        $this->assertTrue($this->reports->isPeriodOpen($this->november, $duringPrepare));
        $this->assertFalse($this->reports->canSubmitPeriod($this->november, $duringPrepare));
    }

    public function test_submit_window_allows_edit_and_submit(): void
    {
        $duringSubmit = Carbon::parse('2026-12-05');

        $this->assertTrue($this->reports->isPeriodOpen($this->november, $duringSubmit));
        $this->assertTrue($this->reports->canSubmitPeriod($this->november, $duringSubmit));
    }

    public function test_before_prepare_and_after_deadline_are_closed_for_edit(): void
    {
        $this->assertFalse($this->reports->isPeriodOpen($this->november, Carbon::parse('2026-11-09')));
        $this->assertFalse($this->reports->isPeriodOpen($this->november, Carbon::parse('2026-12-11')));
        $this->assertFalse($this->reports->canSubmitPeriod($this->november, Carbon::parse('2026-12-11')));
    }

    public function test_december_stays_upcoming_until_10_december(): void
    {
        $december = RcsaPeriod::fromYearMonth(2026, 12);

        $this->assertSame('upcoming', $this->reports->phaseFor($december, Carbon::parse('2026-11-12')));
        $this->assertSame('upcoming', $this->reports->phaseFor($december, Carbon::parse('2026-12-09')));
        $this->assertSame('prepare', $this->reports->phaseFor($december, Carbon::parse('2026-12-10')));
    }
}
