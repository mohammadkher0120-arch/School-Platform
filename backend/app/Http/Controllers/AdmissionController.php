<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\AdmissionStatusRequest;
use App\Http\Requests\ConvertAdmissionRequest;
use App\Http\Requests\StoreAdmissionDocumentRequest;
use App\Http\Requests\StoreAdmissionRequest;
use App\Http\Requests\UpdateAdmissionRequest;
use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\AdmissionDocument;
use App\Models\GradeLevel;
use App\Services\AdmissionConversion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdmissionController extends Controller
{
    use RespondsWithJson;

    private const MAX_DOCUMENTS = 20;

    private const DISK = 'local';

    public function index(Request $request): JsonResponse
    {
        $filters = $this->listQuery($request, [
            'q' => 'text', 'status' => AdmissionApplication::STATUSES, 'academic_year_id' => 'id', 'grade_level_id' => 'id',
        ]);
        $query = AdmissionApplication::query()->orderBy('id')->limit(self::PAGE_SIZE + 1);
        if ($filters['after_id'] !== null) {
            $query->where('id', '>', $filters['after_id']);
        }
        foreach (['status', 'academic_year_id', 'grade_level_id'] as $column) {
            if ($filters[$column] !== null) {
                $query->where($column, $filters[$column]);
            }
        }
        if ($filters['q'] !== null) {
            $pattern = $this->likePattern($filters['q']);
            $query->where(fn ($match) => $match->where('application_number', 'ilike', $pattern)->orWhere('student_name_ar', 'ilike', $pattern)
                ->orWhere('student_name_en', 'ilike', $pattern)->orWhere('guardian_name_ar', 'ilike', $pattern)
                ->orWhere('guardian_phone', 'ilike', $pattern));
        }

        return $this->page($query->get(), $this->summary(...));
    }

    public function show(string $application): JsonResponse
    {
        return $this->respond($this->detail($this->find($application)));
    }

    public function store(StoreAdmissionRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($attributes, $request): AdmissionApplication {
            $record = new AdmissionApplication($attributes);
            $this->requireOpenPlacement($record);
            $record->created_by_user_id = $request->user('web')->getAuthIdentifier();
            $record->save();

            return $record->refresh();
        });

        return $this->respond($this->detail($record), 201);
    }

    public function update(UpdateAdmissionRequest $request, string $application): JsonResponse
    {
        $attributes = $request->validated();
        $record = DB::transaction(function () use ($attributes, $application): AdmissionApplication {
            $record = $this->find($application, lock: true);
            if (! in_array($record->status, ['submitted', 'under_review'], true)) {
                $this->conflict('Only an application that has not been decided can be changed.');
            }
            $record->fill($attributes);
            if ($record->isDirty(['academic_year_id', 'grade_level_id'])) {
                $this->requireOpenPlacement($record);
            }
            if ($record->isDirty()) {
                $record->save();
            }

            return $record;
        });

        return $this->respond($this->detail($record));
    }

    public function transition(AdmissionStatusRequest $request, string $application): JsonResponse
    {
        $next = $request->validated('status');
        $notes = $request->validated('notes');
        $record = DB::transaction(function () use ($application, $next, $notes, $request): AdmissionApplication {
            $record = $this->find($application, lock: true);
            if (! in_array($next, AdmissionApplication::TRANSITIONS[$record->status] ?? [], true)) {
                $this->conflict("An application that is {$record->status} cannot become {$next}.");
            }
            $record->status = $next;
            if ($next !== 'under_review') {
                $record->decided_by_user_id = $request->user('web')->getAuthIdentifier();
                $record->decided_at = now();
            }
            if ($notes !== null) {
                $record->decision_notes = $notes;
            }
            $record->save();

            return $record;
        });

        return $this->respond($this->detail($record));
    }

    public function convert(ConvertAdmissionRequest $request, AdmissionConversion $conversion, string $application): JsonResponse
    {
        $record = $conversion->convert(
            $this->identifier($application), $request->validated('student_number'),
            (int) $request->validated('class_section_id'), $request->validated('enrollment_date'),
        );

        return $this->respond($this->detail($record));
    }

    public function documents(string $application): JsonResponse
    {
        $record = $this->find($application);

        return $this->respond($record->documents()->orderBy('id')->get()->map($this->documentData(...))->all());
    }

    public function storeDocument(StoreAdmissionDocumentRequest $request, string $application): JsonResponse
    {
        $file = $request->file('file');
        $document = DB::transaction(function () use ($request, $application, $file): AdmissionDocument {
            $record = $this->find($application, lock: true);
            if (in_array($record->status, ['rejected', 'withdrawn'], true)) {
                $this->conflict('Documents cannot be added to a closed application.');
            }
            if ($record->documents()->count() >= self::MAX_DOCUMENTS) {
                $this->conflict('The application already has the maximum number of documents.');
            }

            $document = new AdmissionDocument;
            $document->admission_application_id = $record->getKey();
            $document->document_type = $request->validated('document_type');
            $document->original_name = $this->cleanName($file->getClientOriginalName());
            $document->storage_path = $file->storeAs('admissions/'.$record->getKey(), Str::uuid()->toString().'.'.$file->extension(), self::DISK);
            $document->mime_type = $file->getMimeType() ?? 'application/octet-stream';
            $document->size_bytes = max(1, (int) $file->getSize());
            $document->uploaded_by_user_id = $request->user('web')->getAuthIdentifier();
            $document->save();

            return $document;
        });

        return $this->respond($this->documentData($document), 201);
    }

    public function downloadDocument(string $application, string $document): StreamedResponse
    {
        $record = $this->findDocument($application, $document);
        abort_unless(Storage::disk(self::DISK)->exists($record->storage_path), 404);

        return Storage::disk(self::DISK)->download($record->storage_path, $record->original_name, [
            'Content-Type' => $record->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
        ]);
    }

    public function destroyDocument(string $application, string $document): JsonResponse
    {
        $path = DB::transaction(function () use ($application, $document): string {
            $application = $this->find($application, lock: true);
            if ($application->status === 'enrolled') {
                $this->conflict('Documents of an enrolled application cannot be removed.');
            }
            $record = $this->findDocument((string) $application->getKey(), $document);
            $record->delete();

            return $record->storage_path;
        });
        Storage::disk(self::DISK)->delete($path);

        return $this->message('The document was deleted.', 200);
    }

    /**
     * The target year must be open for new applications and the grade must be active.
     */
    private function requireOpenPlacement(AdmissionApplication $record): void
    {
        $year = AcademicYear::query()->find($record->academic_year_id);
        if ($year === null) {
            abort(404);
        }
        if ($year->is_locked) {
            $this->conflict('The academic year is locked.');
        }
        $grade = GradeLevel::query()->find($record->grade_level_id);
        if ($grade === null) {
            abort(404);
        }
        if (! $grade->is_active) {
            $this->conflict('The grade level is inactive.');
        }
    }

    private function find(string $id, bool $lock = false): AdmissionApplication
    {
        $this->identifier($id);
        $query = AdmissionApplication::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        $record = $query->find($id);
        abort_if($record === null, 404);

        return $record;
    }

    private function findDocument(string $application, string $document): AdmissionDocument
    {
        $this->identifier($application);
        $this->identifier($document);
        $record = AdmissionDocument::query()->where('admission_application_id', $application)->find($document);
        abort_if($record === null, 404);

        return $record;
    }

    /** A client-supplied file name is shown back to operators, so path parts and control characters are removed. */
    private function cleanName(string $name): string
    {
        $name = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '', $name) ?? '');

        return mb_substr($name === '' ? 'document' : $name, 0, 255);
    }

    private function summary(AdmissionApplication $record): array
    {
        return [
            'id' => (string) $record->getKey(),
            'application_number' => $record->application_number,
            'academic_year_id' => (string) $record->academic_year_id,
            'grade_level_id' => (string) $record->grade_level_id,
            'student_name_ar' => $record->student_name_ar,
            'student_name_en' => $record->student_name_en,
            'guardian_name_ar' => $record->guardian_name_ar,
            'status' => $record->status,
        ];
    }

    private function detail(AdmissionApplication $record): array
    {
        return [
            ...$this->summary($record),
            'gender' => $record->gender,
            'birth_date' => $record->birth_date?->format('Y-m-d'),
            'birth_place' => $record->birth_place,
            'nationality' => $record->nationality,
            'student_national_id' => $record->student_national_id,
            'guardian_name_en' => $record->guardian_name_en,
            'guardian_national_id' => $record->guardian_national_id,
            'guardian_phone' => $record->guardian_phone,
            'guardian_email' => $record->guardian_email,
            'relationship_type' => $record->relationship_type,
            'decision_notes' => $record->decision_notes,
            'decided_at' => $record->decided_at?->toIso8601String(),
            'student_id' => $record->student_id === null ? null : (string) $record->student_id,
            'enrollment_id' => $record->enrollment_id === null ? null : (string) $record->enrollment_id,
        ];
    }

    private function documentData(AdmissionDocument $document): array
    {
        return [
            'id' => (string) $document->getKey(),
            'document_type' => $document->document_type,
            'original_name' => $document->original_name,
            'mime_type' => $document->mime_type,
            'size_bytes' => $document->size_bytes,
        ];
    }
}
