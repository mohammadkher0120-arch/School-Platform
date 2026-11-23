<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\PromoteStudentsRequest;
use App\Services\YearEndPromotion;
use Illuminate\Http\JsonResponse;

class PromotionController extends Controller
{
    use RespondsWithJson;

    public function store(PromoteStudentsRequest $request, YearEndPromotion $promotion, string $year): JsonResponse
    {
        $decisions = array_map(static fn (array $decision): array => [
            'enrollment_id' => (int) $decision['enrollment_id'],
            'outcome' => $decision['outcome'],
            'class_section_id' => isset($decision['class_section_id']) ? (int) $decision['class_section_id'] : null,
        ], $request->validated('decisions'));

        return $this->respond($promotion->promote(
            $this->identifier($year), (int) $request->validated('target_year_id'), $decisions,
        ), 201);
    }
}
