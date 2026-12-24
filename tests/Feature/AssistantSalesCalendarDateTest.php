<?php

namespace Tests\Feature;

use App\Services\Assistant\AssistantSalesCalendarDate;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class AssistantSalesCalendarDateTest extends TestCase
{
    public function test_calendar_day_reference_detection_distinguishes_a_pdf_follow_up_from_a_changed_day(): void
    {
        $dates = app(AssistantSalesCalendarDate::class);

        $this->assertFalse($dates->hasCalendarDayReference('Can you put that in a PDF?'));
        $this->assertTrue($dates->hasCalendarDayReference('Make that PDF for December 2 instead.'));
        $this->assertTrue($dates->hasCalendarDayReference('Use 2026-12-02 for the PDF.'));
        $this->assertTrue($dates->hasCalendarDayReference('Could you use 2 Dec 2026?'));
    }

    public function test_explicit_and_yearless_dates_resolve_to_a_verified_philippine_day(): void
    {
        $dates = app(AssistantSalesCalendarDate::class);
        $today = CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Manila');

        $this->assertSame('2026-11-25', $dates->dateFromEvidence('November 25', $today));
        $this->assertSame('2026-11-25', $dates->dateFromEvidence('25th of November, 2026', $today));
        $this->assertSame('2026-11-25', $dates->dateFromEvidence('Nov 25', $today));
        $this->assertSame('2025-12-25', $dates->dateFromEvidence('December 25', $today));
        $this->assertSame('2026-11-25', $dates->dateFromEvidence('2026-11-25', $today));
        $this->assertTrue($dates->validDate('2026-11-25', $today));
    }

    public function test_invalid_future_and_ambiguous_dates_are_not_accepted(): void
    {
        $dates = app(AssistantSalesCalendarDate::class);
        $today = CarbonImmutable::parse('2026-12-02 10:00:00', 'Asia/Manila');

        foreach (['November 31', '2026-02-29', '2026-12-25', '11/25', 'November'] as $evidence) {
            $this->assertNull($dates->dateFromEvidence($evidence, $today), $evidence);
        }

        $this->assertFalse($dates->validDate('2026-02-29', $today));
        $this->assertFalse($dates->validDate('2026-12-25', $today));
    }
}
