<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\StoreFeeStructureRequest;
use App\Http\Requests\UpdateFeeStructureRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * What each grade pays in an academic year, per fee category.
 */
class FeeStructureController extends Controller
{
    use RespondsWithJson;

    public function index(Request $request, string $year): JsonResponse
    {
        $filters = $this->listQuery($request, ['grade_level_id' => 'id', 'fee_category_id' => 'id', 'is_active' => ['true', 'false']]);
        $yearId = $this->year($year)->id;
        $query = DB::table('public.fee_structures')->where('academic_year_id', $yearId)->orderBy('id')->limit(self::PAGE_SIZE + 1);
        foreach (['grade_level_id', 'fee_category_id'] as $column) {
            if ($filters[$column] !== null) {
                $query->where($column, (int) $filters[$column]);
            }
        }
        if ($filters['is_active'] !== null) {
            $query->where('is_active', $filters['is_active'] === 'true');
        }
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }

        return $this->page($query->get(), $this->present(...));
    }

    public function store(StoreFeeStructureRequest $request, string $year): JsonResponse
    {
        $attributes = $request->validated();
        $row = DB::transaction(function () use ($year, $attributes): object {
            $academicYear = $this->year($year, lock: true);
            if ($academicYear->is_locked) {
                $this->conflict('The academic year is locked.');
            }
            $this->requireActive('grade_levels', $attributes['grade_level_id'], 'The grade level is inactive or does not exist.');
            $this->requireActive('fee_categories', $attributes['fee_category_id'], 'The fee category is inactive or does not exist.');
            $id = DB::table('public.fee_structures')->insertGetId([
                'academic_year_id' => $academicYear->id, 'grade_level_id' => $attributes['grade_level_id'], 'fee_category_id' => $attributes['fee_category_id'],
                'amount' => $attributes['amount'], 'is_mandatory' => $attributes['is_mandatory'] ?? true,
            ]);

            return DB::table('public.fee_structures')->find($id);
        });

        return $this->respond($this->present($row), 201);
    }

    public function update(UpdateFeeStructureRequest $request, string $year, string $structure): JsonResponse
    {
        $attributes = $request->validated();
        $row = DB::transaction(function () use ($year, $structure, $attributes): object {
            $academicYear = $this->year($year, lock: true);
            if ($academicYear->is_locked) {
                $this->conflict('The academic year is locked.');
            }
            $id = $this->identifier($structure);
            abort_if(DB::table('public.fee_structures')->where('academic_year_id', $academicYear->id)->where('id', $id)->lockForUpdate()->first() === null, 404);
            if ($attributes !== []) {
                DB::table('public.fee_structures')->where('id', $id)->update([...$attributes, 'updated_at' => now()]);
            }

            return DB::table('public.fee_structures')->find($id);
        });

        return $this->respond($this->present($row));
    }

    private function year(string $id, bool $lock = false): object
    {
        $this->identifier($id);
        $year = DB::table('public.academic_years')->where('id', $id)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_if($year === null, 404);

        return $year;
    }

    private function requireActive(string $table, int $id, string $message): void
    {
        if (! DB::table('public.'.$table)->where('id', $id)->where('is_active', true)->exists()) {
            $this->conflict($message);
        }
    }

    private function present(object $row): array
    {
        return [
            'id' => (string) $row->id, 'academic_year_id' => (string) $row->academic_year_id, 'grade_level_id' => (string) $row->grade_level_id,
            'fee_category_id' => (string) $row->fee_category_id, 'amount' => $row->amount, 'is_mandatory' => (bool) $row->is_mandatory, 'is_active' => (bool) $row->is_active,
        ];
    }
}
