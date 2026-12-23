<?php

namespace App\Http\Controllers;

use App\Http\Resources\MaterialResource;
use App\Models\LearningClass;
use App\Models\Material;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentMaterialController extends Controller
{
    public function index(Request $request, int $learningClass): AnonymousResourceCollection
    {
        $this->authorizedClasses($request)->findOrFail($learningClass);

        return MaterialResource::collection($this->available($request)
            ->whereHas('subject', fn (Builder $query) => $query->where('learning_class_id', $learningClass))
            ->orderBy('position')->orderBy('id')->paginate());
    }

    public function show(Request $request, int $material): MaterialResource
    {
        return MaterialResource::make($this->available($request)->findOrFail($material));
    }

    public function download(Request $request, int $material): StreamedResponse
    {
        $record = $this->available($request)->findOrFail($material);
        $path = $record->attachment_path;
        $disk = Storage::disk('local');
        abort_unless($path !== null && str_starts_with($path, 'materials/') && $disk->exists($path), 404);

        return $disk->download($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return Builder<LearningClass> */
    private function authorizedClasses(Request $request): Builder
    {
        return LearningClass::query()->where('is_active', true)
            ->whereHas('students', fn (Builder $students) => $students->whereKey($request->user()?->getAuthIdentifier()));
    }

    /** @return Builder<Material> */
    private function available(Request $request): Builder
    {
        return Material::query()->whereIn('status', ['published', 'scheduled'])
            ->where('published_at', '<=', now())
            ->whereHas('subject.learningClass', fn (Builder $classes) => $classes->whereIn('learning_classes.id', $this->authorizedClasses($request)->select('learning_classes.id')));
    }
}
