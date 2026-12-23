<?php

namespace App\Http\Controllers;

use App\Http\Resources\AssessmentResource;
use App\Models\Assessment;
use App\Models\LearningClass;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StudentAssessmentController extends Controller
{
    public function index(Request $request, int $learningClass): AnonymousResourceCollection
    {
        LearningClass::query()->where('is_active', true)->whereHas('students', fn (Builder $students) => $students->whereKey($request->user()?->getAuthIdentifier()))->findOrFail($learningClass);

        return AssessmentResource::collection($this->available($request)->whereHas('subject', fn (Builder $subjects) => $subjects->where('learning_class_id', $learningClass))->orderBy('opens_at')->orderBy('id')->paginate());
    }

    public function show(Request $request, int $assessment): AssessmentResource
    {
        return AssessmentResource::make($this->available($request)->findOrFail($assessment));
    }

    /** @return Builder<Assessment> */
    private function available(Request $request): Builder
    {
        return Assessment::query()->where('status', 'published')->where('opens_at', '<=', now())->where('closes_at', '>', now())
            ->whereHas('subject.learningClass', fn (Builder $classes) => $classes->where('is_active', true)
                ->whereHas('students', fn (Builder $students) => $students->whereKey($request->user()?->getAuthIdentifier())));
    }
}
