<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Exams\BankQuestionRequest;
use App\Http\Resources\BankQuestionResource;
use App\Models\BankQuestion;
use App\Services\Exams\QuestionBankService;
use App\Support\Keyset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class QuestionBankController extends Controller
{
    public function __construct(private readonly QuestionBankService $bank) {}

    public function index(Request $request): JsonResponse
    {
        $filters = Keyset::parse($request, ['course_id' => 'id', 'kind' => ['single', 'multiple', 'text'], 'search' => 'text']);

        return $this->respondPage($this->bank->list($request->user(), $filters), BankQuestionResource::class);
    }

    public function store(BankQuestionRequest $request): JsonResponse
    {
        return $this->respond(new BankQuestionResource($this->bank->create($request->user(), $request->validated())), 201);
    }

    public function update(BankQuestionRequest $request, BankQuestion $question): JsonResponse
    {
        return $this->respond(new BankQuestionResource($this->bank->update($request->user(), $question, $request->validated())));
    }

    public function destroy(BankQuestion $question): Response
    {
        $this->bank->delete($question);

        return response()->noContent();
    }
}
