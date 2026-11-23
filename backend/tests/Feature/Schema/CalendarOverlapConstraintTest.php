<?php

namespace Tests\Feature\Schema;

use Tests\Support\PostgresSchemaInvariantTestCase;

class CalendarOverlapConstraintTest extends PostgresSchemaInvariantTestCase
{
    public function test_academic_years_cannot_overlap_but_adjacent_years_are_allowed(): void
    {
        $this->createAcademicYear(['start_date' => '2030-09-01', 'end_date' => '2031-06-30']);

        $this->assertThrowsSqlState(
            fn () => $this->createAcademicYear(['start_date' => '2031-06-30', 'end_date' => '2031-12-31']),
            '23P01',
            null,
            'ex_academic_years_no_overlap',
        );
        $this->assertThrowsSqlState(
            fn () => $this->createAcademicYear(['start_date' => '2030-10-01', 'end_date' => '2030-11-01']),
            '23P01',
            null,
            'ex_academic_years_no_overlap',
        );

        $this->assertGreaterThan(0, $this->createAcademicYear(['start_date' => '2031-07-01', 'end_date' => '2032-06-30']));
        $this->assertGreaterThan(0, $this->createAcademicYear(['start_date' => '2029-09-01', 'end_date' => '2030-08-31']));
    }

    public function test_terms_cannot_overlap_inside_one_year_but_other_years_are_independent(): void
    {
        $year = $this->createAcademicYear(['start_date' => '2030-09-01', 'end_date' => '2031-06-30']);
        $this->createAcademicTerm($year, ['term_order' => 1, 'start_date' => '2030-09-01', 'end_date' => '2030-12-20']);

        $this->assertThrowsSqlState(
            fn () => $this->createAcademicTerm($year, ['term_order' => 2, 'start_date' => '2030-12-20', 'end_date' => '2031-03-01']),
            '23P01',
            null,
            'ex_academic_terms_no_overlap',
        );
        $this->assertGreaterThan(0, $this->createAcademicTerm($year, ['term_order' => 2, 'start_date' => '2030-12-21', 'end_date' => '2031-03-01']));

        $other = $this->createAcademicYear(['start_date' => '2031-07-01', 'end_date' => '2032-06-30']);
        $this->assertGreaterThan(0, $this->createAcademicTerm($other, ['term_order' => 1, 'start_date' => '2031-07-01', 'end_date' => '2031-12-20']));
    }

    public function test_users_have_an_enabled_flag_defaulting_to_active(): void
    {
        $user = $this->createUser();

        $this->assertDatabaseHas('users', ['id' => $user, 'is_active' => true]);
    }
}
