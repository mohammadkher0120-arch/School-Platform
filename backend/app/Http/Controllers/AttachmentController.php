<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Services\Exams\ExamService;
use App\Services\Exams\OnlineExamService;
use App\Services\Files\AttachmentStore;
use App\Services\Homework\HomeworkService;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AttachmentController extends Controller
{
    public function __construct(
        private readonly AttachmentStore $attachments,
        private readonly HomeworkService $homework,
        private readonly ExamService $exams,
        private readonly OnlineExamService $online,
    ) {}

    public function download(Attachment $attachment): StreamedResponse
    {
        return $this->attachments->download($attachment);
    }

    /** Each owner has its own rule for when a file may still be removed. */
    public function destroy(Attachment $attachment): Response
    {
        match (true) {
            $attachment->assignment_id !== null => $this->homework->removeAssignmentFile($attachment),
            $attachment->submission_id !== null => $this->homework->removeSubmissionFile($attachment),
            $attachment->exam_id !== null => $this->exams->removeAttachment($attachment),
            default => $this->online->removeFile($attachment),
        };

        return response()->noContent();
    }
}
