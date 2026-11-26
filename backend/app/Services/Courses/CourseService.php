<?php

declare(strict_types=1);

namespace App\Services\Courses;

use App\Exceptions\ResourceInUseException;
use App\Models\Course;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class CourseService
{
    /**
     * One keyset page of courses ordered by name.
     *
     * @param  array{after_id: int|null, is_active: string|null, search: string|null}  $filters
     * @return Collection<int, Course>
     */
    public function list(array $filters): Collection
    {
        $query = Course::query()->withCount('groups')
            ->when($filters['is_active'] !== null, fn (Builder $q) => $q->where('is_active', $filters['is_active'] === 'true'))
            ->when($filters['search'] !== null, fn (Builder $q) => $q->where(fn (Builder $match) => $match
                ->whereRaw('lower(name) like ?', [Keyset::contains((string) $filters['search'])])
                ->orWhereRaw('lower(code) like ?', [Keyset::contains((string) $filters['search'])])));
        Keyset::apply($query, $filters['after_id'], 'courses', ['name' => 'asc']);

        return $query->get();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Course
    {
        return Course::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Course $course, array $attributes): Course
    {
        $course->fill($attributes)->save();

        return $course;
    }

    /**
     * A course that has ever run as a group is kept for its history. Deactivate it instead.
     */
    public function delete(Course $course): void
    {
        DB::transaction(function () use ($course): void {
            $locked = Course::query()->lockForUpdate()->findOrFail($course->id);
            if ($locked->groups()->exists()) {
                throw new ResourceInUseException(['course_id' => $course->id], 'A course with groups cannot be deleted. Deactivate it instead.');
            }
            $locked->delete();
        });
    }
}
