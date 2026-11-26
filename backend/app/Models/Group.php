<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EnrollmentStatus;
use App\Enums\GroupStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One run of a course: a teacher, a capacity, dates and a weekly meeting time.
 *
 * @property int $id
 * @property int $course_id
 * @property int $teacher_id
 * @property string $name
 * @property int $capacity
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable $end_date
 * @property list<string> $schedule_days
 * @property string $start_time
 * @property string $end_time
 * @property string|null $room_name
 * @property GroupStatus $status
 */
class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    protected $fillable = [
        'course_id', 'teacher_id', 'name', 'capacity', 'start_date', 'end_date', 'schedule_days',
        'start_time', 'end_time', 'room_name', 'status',
    ];

    protected $attributes = ['status' => 'active'];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'schedule_days' => 'array',
            'status' => GroupStatus::class,
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function activeEnrollments(): HasMany
    {
        return $this->enrollments()->where('status', EnrollmentStatus::Active->value);
    }

    /** The group's chat room, created with the group. */
    public function conversation(): HasOne
    {
        return $this->hasOne(Conversation::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(GroupMaterial::class);
    }

    public function homework(): HasMany
    {
        return $this->hasMany(HomeworkAssignment::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(GroupSession::class);
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }
}
