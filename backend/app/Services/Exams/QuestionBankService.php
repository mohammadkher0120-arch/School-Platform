<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Models\BankQuestion;
use App\Models\Course;
use App\Models\Group;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Support\Keyset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The question bank of each course, shared by the teachers of that course. A teacher works with the banks of the
 * courses they teach a group of; the administration with every bank.
 */
final class QuestionBankService
{
    public function __construct(private readonly AccessScope $scope) {}

    /**
     * @param  array{after_id: int|null, course_id: string|null, kind: string|null, search: string|null}  $filters
     * @return Collection<int, BankQuestion>
     */
    public function list(User $user, array $filters): Collection
    {
        $query = BankQuestion::query()
            ->with(['course:id,code,name', 'creator:id,name'])
            ->whereIn('course_id', $this->courses($user))
            ->when($filters['course_id'] !== null, fn (Builder $q) => $q->where('course_id', (int) $filters['course_id']))
            ->when($filters['kind'] !== null, fn (Builder $q) => $q->where('kind', $filters['kind']))
            ->when($filters['search'] !== null, fn (Builder $q) => $q->whereRaw('lower(body) like ?', [Keyset::contains((string) $filters['search'])]));
        Keyset::apply($query, $filters['after_id'], 'bank_questions', ['id' => 'desc']);

        return $query->get();
    }

    /**
     * @param  array{course_id: int, kind: string, body: string, points: string|int|float, options?: list<array{body: string, is_correct?: bool}>}  $attributes
     */
    public function create(User $author, array $attributes): BankQuestion
    {
        $this->assertCourse($author, (int) $attributes['course_id']);
        $question = new BankQuestion($this->normalized($attributes));
        $question->created_by = $author->id;
        $question->save();

        return $question->load(['course:id,code,name', 'creator:id,name']);
    }

    /**
     * @param  array{course_id: int, kind: string, body: string, points: string|int|float, options?: list<array{body: string, is_correct?: bool}>}  $attributes
     */
    public function update(User $user, BankQuestion $question, array $attributes): BankQuestion
    {
        $this->assertCourse($user, (int) $attributes['course_id']);
        $question->fill($this->normalized($attributes))->save();

        return $question->load(['course:id,code,name', 'creator:id,name']);
    }

    public function delete(BankQuestion $question): void
    {
        $question->delete();
    }

    /** Whether the account may use the bank of this course. */
    public function canUseCourse(User $user, int $courseId): bool
    {
        return $this->courses($user)->whereKey($courseId)->exists();
    }

    /**
     * @return Builder<Course>
     */
    private function courses(User $user): Builder
    {
        if ($this->scope->managesAllGroups($user)) {
            return Course::query()->select('id');
        }

        return Course::query()->select('id')->whereIn('id', Group::query()->select('course_id')->where('teacher_id', $this->scope->teacherId($user) ?? 0));
    }

    private function assertCourse(User $user, int $courseId): void
    {
        if (! $this->canUseCourse($user, $courseId)) {
            throw ValidationException::withMessages(['course_id' => 'Choose a course you teach.']);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalized(array $attributes): array
    {
        $attributes['points'] = number_format((float) $attributes['points'], 2, '.', '');
        $attributes['options'] = $attributes['kind'] === 'text' ? [] : array_values(array_map(
            static fn (array $option): array => ['body' => (string) $option['body'], 'is_correct' => (bool) ($option['is_correct'] ?? false)],
            $attributes['options'] ?? [],
        ));

        return $attributes;
    }
}
