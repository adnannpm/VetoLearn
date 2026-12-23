<?php

namespace App\Http\Controllers;

use App\Http\Requests\JoinLearningClassRequest;
use App\Http\Resources\LearningClassResource;
use App\Http\Resources\SubjectResource;
use App\Models\LearningClass;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentClassController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return LearningClassResource::collection($this->availableClasses($request)->orderBy('id')->paginate());
    }

    public function subjects(Request $request, int $learningClass): AnonymousResourceCollection
    {
        $class = $this->availableClasses($request)->findOrFail($learningClass);

        return SubjectResource::collection($class->subjects()->orderBy('id')->paginate());
    }

    /** @return Builder<LearningClass> */
    private function availableClasses(Request $request): Builder
    {
        return LearningClass::query()->where('is_active', true)
            ->whereExists(fn (QueryBuilder $query) => $query->from('enrollments')
                ->whereColumn('enrollments.learning_class_id', 'learning_classes.id')
                ->where('enrollments.student_id', $request->user()?->getAuthIdentifier()));
    }

    public function join(JoinLearningClassRequest $request): JsonResponse
    {
        return DB::transaction(function () use ($request): JsonResponse {
            $class = LearningClass::query()->where('is_active', true)
                ->where('join_code', strtoupper($request->validated('code')))->lockForUpdate()->first();
            if ($class === null) {
                throw ValidationException::withMessages(['code' => 'Kode bergabung tidak tersedia.']);
            }
            $now = now();
            $inserted = DB::table('enrollments')->insertOrIgnore([
                'learning_class_id' => $class->id,
                'student_id' => $request->user()?->getAuthIdentifier(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return LearningClassResource::make($class)->response()->setStatusCode($inserted ? 201 : 200);
        }, attempts: 3);
    }
}
