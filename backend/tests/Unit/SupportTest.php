<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\GroupStatus;
use App\Enums\Weekday;
use App\Support\Keyset;
use PHPUnit\Framework\TestCase;

final class SupportTest extends TestCase
{
    public function test_weekdays_follow_carbon_numbering_from_sunday(): void
    {
        $this->assertSame(Weekday::Sunday, Weekday::fromDayOfWeek(0));
        $this->assertSame(Weekday::Saturday, Weekday::fromDayOfWeek(6));
    }

    public function test_search_patterns_match_wildcards_literally(): void
    {
        $this->assertSame('%50\%\_off%', Keyset::contains('50%_OFF'));
    }

    public function test_only_planned_and_active_groups_accept_enrollments(): void
    {
        $this->assertTrue(GroupStatus::Planned->acceptsEnrollments());
        $this->assertTrue(GroupStatus::Active->acceptsEnrollments());
        $this->assertFalse(GroupStatus::Completed->acceptsEnrollments());
        $this->assertFalse(GroupStatus::Cancelled->acceptsEnrollments());
    }
}
