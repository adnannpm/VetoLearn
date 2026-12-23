<?php

namespace App\Filament\Resources\Materials;

use App\Filament\Resources\Materials\Pages\ManageMaterials;
use App\Jobs\GenerateAiMaterialDraft;
use App\Models\AdministrativeAudit;
use App\Models\AiMaterialDraft;
use App\Models\Material;
use App\Models\Subject;
use App\Models\SubjectTopic;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MaterialResource extends Resource
{
    protected static ?string $model = Material::class;

    protected static ?string $modelLabel = 'materi';

    protected static ?string $pluralModelLabel = 'materi';

    /** @return array<string, string> */
    private static function statuses(): array
    {
        return ['draft' => 'Draf', 'published' => 'Terbit', 'scheduled' => 'Terjadwal', 'archived' => 'Arsip'];
    }

    /** @return Builder<Material> */
    public static function getEloquentQuery(): Builder
    {
        return Material::query()->whereHas('subject', fn (Builder $subjects) => $subjects->forTeacher(Filament::auth()->id()))
            ->addSelect(['latest_ai_status' => AiMaterialDraft::query()->select('status')->whereColumn('reference_material_id', 'materials.id')->where('teacher_id', Filament::auth()->id())->latest('id')->limit(1)]);
    }

    /** @return Builder<Subject> */
    public static function teacherSubjects(): Builder
    {
        return Subject::query()->with('learningClass')->forTeacher(Filament::auth()->id())->whereRelation('learningClass', 'is_active', true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('subject_id')->label('Mata pelajaran')->visibleOn('create')->required()->searchable()->live()
                ->getSearchResultsUsing(fn (string $search): array => self::teacherSubjects()->whereLike('name', '%'.$search.'%')
                    ->orderBy('name')->limit(30)->get()->mapWithKeys(fn (Subject $subject): array => [$subject->id => self::subjectLabel($subject)])->all())
                ->getOptionLabelUsing(function (mixed $value): ?string {
                    $subject = self::teacherSubjects()->whereKey(is_scalar($value) ? (string) $value : null)->first();

                    return $subject === null ? null : self::subjectLabel($subject);
                }),
            TextInput::make('title')->label('Judul')->required()->maxLength(150),
            self::topicPicker(),
            TextInput::make('topic')->label('Keterangan topik bebas')->maxLength(150),
            Textarea::make('description')->label('Deskripsi')->maxLength(5000),
            Textarea::make('learning_objectives')->label('Tujuan pembelajaran')->maxLength(5000),
            RichEditor::make('body')->label('Isi')->maxLength(100000)
                ->toolbarButtons(['bold', 'italic', 'bulletList', 'orderedList', 'h2', 'h3', 'link', 'undo', 'redo'])
                ->dehydrateStateUsing(fn (?string $state): ?string => $state === null ? null : app(HtmlSanitizerInterface::class)->sanitize($state))
                ->columnSpanFull(),
            TextInput::make('source_url')->label('Tautan sumber')->rules(['url:http,https'])->maxLength(2048),
            FileUpload::make('attachment_path')->label('Lampiran')->disk('local')->directory('materials')->visibility('private')
                ->previewable(false)->preventFilePathTampering()->maxSize(20480)
                ->acceptedFileTypes(['application/pdf', 'application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']),
            TextInput::make('position')->label('Urutan')->integer()->minValue(0)->maxValue(100000)->default(0)->required(),
            Select::make('status')->label('Status')->options(self::statuses())->default('draft')->required()->live(),
            DateTimePicker::make('published_at')->label('Waktu terbit')->seconds(false)
                ->visible(fn (Get $get): bool => $get('status') === 'scheduled')
                ->required(fn (Get $get): bool => $get('status') === 'scheduled')->after('now'),
        ]);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function publicationData(array $data): array
    {
        $data['published_at'] = match ($data['status']) {
            'published' => now(),
            'scheduled' => $data['published_at'],
            default => null,
        };

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Judul')->searchable()->sortable(),
            TextColumn::make('subject.name')->label('Mata pelajaran'),
            TextColumn::make('subjectTopic.name')->label('Bab atau topik')->placeholder('—'),
            TextColumn::make('status')->label('Status')->formatStateUsing(fn (string $state): string => self::statuses()[$state]),
            TextColumn::make('published_at')->label('Waktu terbit')->dateTime(),
            TextColumn::make('document_status')->label('Ekstraksi')->badge()->placeholder('Tanpa lampiran')
                ->formatStateUsing(fn (string $state): string => match ($state) {
                    'pending' => 'Menunggu',
                    'processing' => 'Diproses',
                    'ready' => 'Siap',
                    'failed' => 'Gagal',
                    default => $state,
                })->description(fn (Material $record): ?string => $record->document_error),
        ])->filters([
            SelectFilter::make('status')->label('Status')->options(self::statuses()),
        ])->recordActions([
            EditAction::make()->using(function (Material $record, array $data): Material {
                return DB::transaction(function () use ($record, $data): Material {
                    $material = Material::query()->lockForUpdate()->findOrFail($record->id);
                    Gate::authorize('update', $material);
                    $changes = self::publicationData($data);
                    if ($data['status'] === 'published' && $material->getAttribute('status') === 'published') {
                        $changes['published_at'] = $material->published_at;
                    }
                    $material->update($changes);
                    if ($material->wasChanged(['status', 'published_at'])) {
                        AdministrativeAudit::record('material.publication_updated', (int) Filament::auth()->id(), $material->id);
                    }

                    return $material;
                });
            }),
            Action::make('history')->label('Riwayat versi')->authorize('view')->modal()->modalSubmitAction(false)
                ->modalContent(function (Material $record): View {
                    Gate::authorize('view', $record);

                    return view('filament.material-history', ['revisions' => $record->revisions()->latest('id')->limit(20)->get()]);
                }),
            Action::make('generateAiDraft')->label('Buat materi dengan AI')->authorize('update')
                ->visible(fn (Material $record): bool => $record->document_status === 'ready')
                ->modalDescription('Cuplikan lampiran yang relevan akan dikirim ke OpenAI. Hasil disimpan sebagai draf terpisah.')
                ->fillForm(fn (Material $record): array => ['topic' => $record->topic ?? $record->title, 'objectives' => $record->learning_objectives])
                ->schema(self::aiDraftFields())->action(function (Material $record, array $data): void {
                    Gate::authorize('update', $record);
                    $teacher = Filament::auth()->user();
                    abort_unless($teacher instanceof User && $record->document_status === 'ready', 403);
                    $run = AiMaterialDraft::query()->create([
                        ...$data, 'teacher_id' => $teacher->id, 'subject_id' => $record->subject_id, 'reference_material_id' => $record->id,
                    ]);
                    GenerateAiMaterialDraft::dispatch($run->id)->afterCommit();
                    Notification::make()->title('Permintaan draf diterima')->success()->send();
                }),
            Action::make('aiDraftStatus')->label('Status draf AI')->authorize('view')
                ->visible(fn (Material $record): bool => $record->getAttribute('latest_ai_status') !== null)
                ->action(function (Material $record): void {
                    Gate::authorize('view', $record);
                    $run = AiMaterialDraft::query()->where('teacher_id', Filament::auth()->id())
                        ->where('reference_material_id', $record->id)->latest('id')->firstOrFail();
                    Notification::make()->title(match ($run->status) {
                        'ready' => 'Draf tersedia di daftar materi',
                        'failed' => 'Pembuatan draf gagal',
                        'processing' => 'Draf sedang dibuat',
                        default => 'Draf dalam antrean',
                    })->body($run->error)->send();
                }),
            Action::make('download')->label('Unduh lampiran')->authorize('view')
                ->visible(fn (Material $record): bool => $record->attachment_path !== null)
                ->action(function (Material $record): StreamedResponse {
                    Gate::authorize('view', $record);
                    $disk = Storage::disk('local');
                    $path = $record->attachment_path;
                    abort_unless($path !== null && str_starts_with($path, 'materials/') && $disk->exists($path), 404);

                    return $disk->download($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
                }),
        ]);
    }

    /** @return list<TextInput|Textarea|Select> */
    public static function aiDraftFields(): array
    {
        return [
            TextInput::make('topic')->label('Topik')->required()->maxLength(150),
            Textarea::make('objectives')->label('Tujuan')->maxLength(2000),
            Textarea::make('instructions')->label('Instruksi tambahan')->maxLength(2000),
            Select::make('language')->label('Bahasa')->required()->options(['id' => 'Indonesia', 'en' => 'Inggris'])->default('id'),
            Select::make('format')->label('Jenis')->required()->options(['module' => 'Modul ajar', 'summary' => 'Rangkuman', 'outline' => 'Kerangka presentasi'])->default('module'),
        ];
    }

    public static function topicPicker(): Select
    {
        return Select::make('subject_topic_id')->label('Bab atau topik terdaftar')->searchable()
            ->getSearchResultsUsing(fn (string $search, Get $get, Material|\App\Models\Question|null $record): array => self::topics($record->subject_id ?? $get('subject_id'))
                ->whereLike('name', '%'.$search.'%')->orderBy('position')->orderBy('id')->limit(30)->pluck('name', 'id')->all())
            ->getOptionLabelUsing(fn (mixed $value, Get $get, Material|\App\Models\Question|null $record): ?string => self::topics($record->subject_id ?? $get('subject_id'))
                ->whereKey(is_scalar($value) ? (string) $value : null)->value('name'))
            ->rule(fn (Get $get, Material|\App\Models\Question|null $record): Exists => Rule::exists('subject_topics', 'id')
                ->where('subject_id', $record->subject_id ?? $get('subject_id')));
    }

    /** @return Builder<SubjectTopic> */
    private static function topics(mixed $subjectId): Builder
    {
        return SubjectTopic::query()->where('subject_id', is_numeric($subjectId) ? (int) $subjectId : 0)
            ->whereHas('subject', fn (Builder $subjects) => $subjects->forTeacher(Filament::auth()->id()));
    }

    private static function subjectLabel(Subject $subject): string
    {
        return $subject->name.' — '.$subject->learningClass?->name;
    }

    /** @return array<string, PageRegistration> */
    public static function getPages(): array
    {
        return ['index' => ManageMaterials::route('/')];
    }
}
