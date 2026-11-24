<?php

namespace App\Services\Grading;

use App\Exceptions\DomainConflict;
use Illuminate\Support\Facades\DB;

/**
 * Marks, assessments and weights of a published term cannot change until the publication is revoked,
 * so the live data never drifts away from the frozen snapshot.
 */
class PublicationGuard
{
    public function assertTermOpen(int $yearId, int $termId, ?int $sectionId = null): void
    {
        $published = DB::table('public.result_publications')->where('academic_year_id', $yearId)->where('academic_term_id', $termId)
            ->where('status', 'published')->when($sectionId !== null, fn ($query) => $query->where('class_section_id', $sectionId))->exists();
        if ($published) {
            throw new DomainConflict('The results of this term are published. Revoke the publication before changing marks, assessments or weights.');
        }
    }
}
