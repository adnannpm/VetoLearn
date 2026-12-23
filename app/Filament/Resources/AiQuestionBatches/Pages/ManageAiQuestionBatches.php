<?php

namespace App\Filament\Resources\AiQuestionBatches\Pages;

use App\Filament\Resources\AiQuestionBatches\AiQuestionBatchResource;
use App\Filament\Resources\Materials\MaterialResource;
use App\Jobs\GenerateAiQuestions;
use App\Models\AiQuestionBatch;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Validation\ValidationException;

class ManageAiQuestionBatches extends ManageRecords
{
    protected static string $resource = AiQuestionBatchResource::class;

    /** @return list<CreateAction> */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Buat soal dengan AI')->modalDescription('Instruksi dan cuplikan materi referensi, jika dipilih, dikirim ke OpenAI.')
                ->using(function (array $data): AiQuestionBatch {
                    $path = $this->getMountedActionSchema()?->getStatePath();
                    $subject = MaterialResource::teacherSubjects()->whereKey($data['subject_id'] ?? null)->first();
                    if ($subject === null) {
                        throw ValidationException::withMessages([$path.'.subject_id' => 'Mata pelajaran aktif tidak tersedia.']);
                    }
                    if (isset($data['material_id']) && ! MaterialResource::getEloquentQuery()->where('subject_id', $subject->id)->whereKey($data['material_id'])->exists()) {
                        throw ValidationException::withMessages([$path.'.material_id' => 'Materi ini tidak tersedia untuk mata pelajaran tersebut.']);
                    }
                    $batch = AiQuestionBatch::query()->create([...$data, 'teacher_id' => Filament::auth()->id(), 'subject_id' => $subject->id]);
                    GenerateAiQuestions::dispatch($batch->id)->afterCommit();

                    return $batch;
                }),
        ];
    }
}
