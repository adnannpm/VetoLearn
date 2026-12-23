<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveAttemptAnswersRequest;
use App\Http\Resources\AttemptResource;
use App\Http\Resources\ReleasedGradeResource;
use App\Models\User;
use App\Services\AssessmentAttempts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StudentAttemptController extends Controller
{
    public function __construct(private AssessmentAttempts $attempts) {}

    public function start(Request $request, int $assessment): JsonResponse
    {
        [$attempt, $created] = $this->attempts->start($this->student($request), $assessment);
        abort_unless($attempt->status === 'in_progress', 409, 'Batas percobaan telah tercapai.');

        return AttemptResource::make($attempt)->response()->setStatusCode($created ? 201 : 200);
    }

    public function show(Request $request, int $attempt): AttemptResource
    {
        return AttemptResource::make($this->attempts->show($this->student($request), $attempt));
    }

    public function save(SaveAttemptAnswersRequest $request, int $attempt): AttemptResource
    {
        return AttemptResource::make($this->attempts->save($this->student($request), $attempt, $request->validated('answers')));
    }

    public function submit(Request $request, int $attempt): AttemptResource
    {
        return AttemptResource::make($this->attempts->submit($this->student($request), $attempt));
    }

    public function result(Request $request, int $attempt): ReleasedGradeResource
    {
        return ReleasedGradeResource::make($this->attempts->released($this->student($request))->findOrFail($attempt));
    }

    public function grades(Request $request): AnonymousResourceCollection
    {
        return ReleasedGradeResource::collection($this->attempts->released($this->student($request))->latest('released_at')->orderByDesc('id')->paginate());
    }

    private function student(Request $request): User
    {
        $student = $request->user();
        abort_unless($student instanceof User && $student->isActiveStudent(), 403);

        return $student;
    }
}
