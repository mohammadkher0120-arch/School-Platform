<?php

namespace Tests\Feature\Schema;

use Illuminate\Support\Facades\DB;
use Tests\Support\PostgresSchemaInvariantTestCase;

class AcademicCalendarConstraintTest extends PostgresSchemaInvariantTestCase
{
    /**
     * Confirms that the partial unique index allows at most one current academic year across the system.
     */
    public function test_allows_only_one_current_academic_year(): void
    {
        // 1. Create first current academic year
        $this->createAcademicYear([
            'name' => '2026-2027 Current',
            'is_current' => true,
        ]);

        // 2. Attempt to create second current academic year -> must violate idx_academic_years_single_current
        $this->assertUniqueViolation(function () {
            $this->createAcademicYear([
                'name' => '2027-2028 Another Current',
                'is_current' => true,
            ]);
        }, 'idx_academic_years_single_current');
    }

    /**
     * Confirms that multiple non-current academic years can coexist cleanly.
     */
    public function test_allows_multiple_non_current_academic_years(): void
    {
        $yearId1 = $this->createAcademicYear([
            'name' => '2024-2025 Past',
            'is_current' => false,
        ]);

        $yearId2 = $this->createAcademicYear([
            'name' => '2025-2026 Archive',
            'is_current' => false,
        ]);

        $this->assertGreaterThan(0, $yearId1);
        $this->assertGreaterThan(0, $yearId2);
        $this->assertDatabaseHas('academic_years', ['id' => $yearId1, 'is_current' => false]);
        $this->assertDatabaseHas('academic_years', ['id' => $yearId2, 'is_current' => false]);
    }

    /**
     * Confirms that the check constraint rejects academic year end_date equal to or preceding start_date.
     */
    public function test_academic_year_date_check_rejects_invalid_date_ranges(): void
    {
        // Equal dates
        $this->assertCheckViolation(function () {
            $this->createAcademicYear([
                'start_date' => '2026-09-01',
                'end_date' => '2026-09-01',
            ]);
        }, 'chk_academic_years_dates');

        // Inverted dates
        $this->assertCheckViolation(function () {
            $this->createAcademicYear([
                'start_date' => '2026-09-01',
                'end_date' => '2026-08-31',
            ]);
        }, 'chk_academic_years_dates');
    }

    /**
     * Confirms that the partial unique index allows only one current term per academic year.
     */
    public function test_allows_only_one_current_term_per_academic_year(): void
    {
        $yearId = $this->createAcademicYear();

        // 1. Create first current term in this year
        $this->createAcademicTerm($yearId, [
            'name_ar' => 'الفصل الأول',
            'term_order' => 1,
            'is_current' => true,
        ]);

        // 2. Attempt to create second current term in the same year -> must violate idx_academic_terms_single_current_per_year
        $this->assertUniqueViolation(function () use ($yearId) {
            $this->createAcademicTerm($yearId, [
                'name_ar' => 'الفصل الثاني',
                'term_order' => 2,
                'is_current' => true,
            ]);
        }, 'idx_academic_terms_single_current_per_year');
    }

    /**
     * Confirms that current terms in different academic years do not conflict with each other.
     */
    public function test_allows_current_terms_in_distinct_academic_years(): void
    {
        $yearId1 = $this->createAcademicYear();
        $yearId2 = $this->createAcademicYear();

        $termId1 = $this->createAcademicTerm($yearId1, [
            'term_order' => 1,
            'is_current' => true,
        ]);

        $termId2 = $this->createAcademicTerm($yearId2, [
            'term_order' => 1,
            'is_current' => true,
        ]);

        $this->assertGreaterThan(0, $termId1);
        $this->assertGreaterThan(0, $termId2);
        $this->assertDatabaseHas('academic_terms', ['id' => $termId1, 'is_current' => true]);
        $this->assertDatabaseHas('academic_terms', ['id' => $termId2, 'is_current' => true]);
    }

    /**
     * Confirms that the check constraint rejects academic term end_date equal to or preceding start_date.
     */
    public function test_academic_term_date_check_rejects_invalid_date_ranges(): void
    {
        $yearId = $this->createAcademicYear();

        // Equal dates
        $this->assertCheckViolation(function () use ($yearId) {
            $this->createAcademicTerm($yearId, [
                'start_date' => '2026-10-01',
                'end_date' => '2026-10-01',
            ]);
        }, 'chk_academic_terms_dates');

        // Inverted dates
        $this->assertCheckViolation(function () use ($yearId) {
            $this->createAcademicTerm($yearId, [
                'start_date' => '2026-10-01',
                'end_date' => '2026-09-01',
            ]);
        }, 'chk_academic_terms_dates');
    }

    /**
     * Confirms that the check constraint rejects non-positive term orders.
     */
    public function test_academic_term_rejects_non_positive_term_order(): void
    {
        $yearId = $this->createAcademicYear();

        // Order = 0
        $this->assertCheckViolation(function () use ($yearId) {
            $this->createAcademicTerm($yearId, [
                'term_order' => 0,
            ]);
        }, 'chk_academic_terms_order_positive');

        // Order = -1
        $this->assertCheckViolation(function () use ($yearId) {
            $this->createAcademicTerm($yearId, [
                'term_order' => -1,
            ]);
        }, 'chk_academic_terms_order_positive');
    }
}
