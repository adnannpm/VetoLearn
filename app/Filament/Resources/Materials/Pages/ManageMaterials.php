<?php

namespace App\Filament\Resources\Materials\Pages;

use App\Filament\Resources\Materials\MaterialResource;
use App\Jobs\GenerateAiMaterialDraft;
use App\Models\AdministrativeAudit;
use App\Models\AiMaterialDraft;
use App\Models\Material;
use App\Models\Subject;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageMaterials extends ManageRecords
{
    protected static string $resource = MaterialResource::class;

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateWithoutAttachment')->label('Buat draf AI dari instruksi')->authorize(fn (): bool => Gate::allows('create', Material::class))
                ->modalDescription('Instruksi dan konteks mata pelajaran dikirim ke OpenAI. Tidak ada lampiran yang dikirim.')
                ->schema([
                    Select::make('subject_id')->label('Mata pelajaran')->searchable()->required()
                        ->getSearchResultsUsing(fn (string $search): array => MaterialResource::teacherSubjects()->whereLike('name', '%'.$search.'%')->orderBy('name')->limit(30)->get()
                            ->mapWithKeys(fn (Subject $subject): array => [$subject->id => $subject->name.' — '.$subject->learningClass?->name])->all())
                        ->getOptionLabelUsing(fn (mixed $value): ?string => MaterialResource::teacherSubjects()->whereKey(is_scalar($value) ? (string) $value : null)->first()?->name),
                    ...MaterialResource::aiDraftFields(),
                ])->action(function (array $data): void {
                    Gate::authorize('create', Material::class);
                    $subject = MaterialResource::teacherSubjects()->whereKey($data['subject_id'] ?? null)->first();
                    if ($subject === null) {
                        $path = $this->getMountedActionSchema()?->getStatePath();
                        throw ValidationException::withMessages([$path.'.subject_id' => 'Mata pelajaran aktif tidak tersedia.']);
                    }
                    $run = AiMaterialDraft::query()->create([...$data, 'teacher_id' => Filament::auth()->id(),
                        'subject_id' => $subject->id, 'reference_material_id' => null]);
                    GenerateAiMaterialDraft::dispatch($run->id)->afterCommit();
                    Notification::make()->title('Permintaan diterima. Periksa riwayat draf AI.')->success()->send();
                }),
            Action::make('aiDraftHistory')->label('Riwayat draf AI')->authorize(fn (): bool => Gate::allows('viewAny', Material::class))
                ->modal()->modalSubmitAction(false)->modalContent(function (): View {
                    Gate::authorize('viewAny', Material::class);
                    $teacher = Filament::auth()->user();
                    abort_unless($teacher instanceof User, 403);
                    $subjects = Subject::query()->forTeacher($teacher->id)->select('id');
                    $runs = AiMaterialDraft::query()->where('teacher_id', $teacher->id)->whereIn('subject_id', $subjects)->latest('id')->limit(20)->get();

                    return view('filament.ai-material-history', ['runs' => $runs]);
                }),
            CreateAction::make()->using(function (array $data): Material {
                $subject = MaterialResource::teacherSubjects()->find($data['subject_id']);
                if ($subject === null) {
                    throw ValidationException::withMessages(['subject_id' => 'Mata pelajaran tidak tersedia.']);
                }
                $material = new Material(MaterialResource::publicationData($data));
                $material->subject()->associate($subject);
                DB::transaction(function () use ($material): void {
                    $material->save();
                    if ($material->published_at !== null) {
                        AdministrativeAudit::record('material.publication_updated', (int) Filament::auth()->id(), $material->id);
                    }
                });

                return $material;
            }),
        ];
    }
}
