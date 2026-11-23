<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\StoreSchoolHolidayRequest;
use App\Http\Requests\UpdateSchoolHolidayRequest;
use App\Models\AcademicYear;
use App\Models\SchoolHoliday;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SchoolHolidayController extends Controller
{
    use RespondsWithJson;

    public function index(Request $request, string $year): JsonResponse
    {
        $filters = $this->listQuery($request, ['holiday_type' => SchoolHoliday::TYPES, 'from' => 'date', 'to' => 'date']);
        $yearId = $this->year($year)->getKey();
        $query = SchoolHoliday::query()->where('academic_year_id', $yearId)->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }
        if ($filters['holiday_type'] !== null) {
            $query->where('holiday_type', $filters['holiday_type']);
        }
        // Holidays overlapping the requested window.
        if ($filters['from'] !== null) {
            $query->where('end_date', '>=', $filters['from']);
        }
        if ($filters['to'] !== null) {
            $query->where('start_date', '<=', $filters['to']);
        }

        return $this->page($query->get(), $this->present(...));
    }

    public function show(string $year, string $holiday): JsonResponse
    {
        return $this->respond($this->present($this->find($year, $holiday)));
    }

    public function store(StoreSchoolHolidayRequest $request, string $year): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($year, $attributes): SchoolHoliday {
            $academicYear = $this->writableYear($year);
            $this->requireWithinYear($academicYear, $attributes['start_date'], $attributes['end_date']);
            $record = new SchoolHoliday($attributes);
            $record->academic_year_id = $academicYear->getKey();
            $record->save();

            return $record->refresh();
        });

        return $this->respond($this->present($record), 201);
    }

    public function update(UpdateSchoolHolidayRequest $request, string $year, string $holiday): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($year, $holiday, $attributes): SchoolHoliday {
            $academicYear = $this->writableYear($year);
            $record = $this->find($year, $holiday, lock: true);
            $record->fill($attributes);
            if ($record->end_date < $record->start_date) {
                throw ValidationException::withMessages(['end_date' => 'The end date must be on or after the start date.']);
            }
            $this->requireWithinYear($academicYear, $record->start_date->format('Y-m-d'), $record->end_date->format('Y-m-d'));
            if ($record->isDirty()) {
                $record->save();
            }

            return $record;
        });

        return $this->respond($this->present($record));
    }

    public function destroy(string $year, string $holiday): JsonResponse
    {
        DB::transaction(function () use ($year, $holiday): void {
            $this->writableYear($year);
            $this->find($year, $holiday, lock: true)->delete();
        });

        return $this->message('The holiday was deleted.', 200);
    }

    private function year(string $id): AcademicYear
    {
        $this->identifier($id);
        $year = AcademicYear::query()->find($id);
        abort_if($year === null, 404);

        return $year;
    }

    private function writableYear(string $id): AcademicYear
    {
        $this->identifier($id);
        $year = AcademicYear::query()->lockForUpdate()->find($id);
        abort_if($year === null, 404);
        if ($year->is_locked) {
            $this->conflict('The academic year is locked.');
        }

        return $year;
    }

    private function requireWithinYear(AcademicYear $year, string $start, string $end): void
    {
        if ($start < $year->start_date->format('Y-m-d') || $end > $year->end_date->format('Y-m-d')) {
            throw ValidationException::withMessages(['start_date' => 'The holiday must fall within the academic year.']);
        }
    }

    private function find(string $year, string $holiday, bool $lock = false): SchoolHoliday
    {
        $this->identifier($year);
        $this->identifier($holiday);
        $query = SchoolHoliday::query()->where('academic_year_id', $year);
        if ($lock) {
            $query->lockForUpdate();
        }
        $record = $query->find($holiday);
        abort_if($record === null, 404);

        return $record;
    }

    private function present(SchoolHoliday $record): array
    {
        return [
            'id' => (string) $record->getKey(),
            'academic_year_id' => (string) $record->academic_year_id,
            'name_ar' => $record->name_ar,
            'name_en' => $record->name_en,
            'holiday_type' => $record->holiday_type,
            'start_date' => $record->start_date->format('Y-m-d'),
            'end_date' => $record->end_date->format('Y-m-d'),
        ];
    }
}
