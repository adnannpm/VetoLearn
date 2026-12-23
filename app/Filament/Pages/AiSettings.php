<?php

namespace App\Filament\Pages;

use App\Models\AdministrativeAudit;
use App\Models\AiSetting;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\AiLearningEngine;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;
use RuntimeException;

class AiSettings extends Page
{
    use WithPagination;

    protected static ?string $title = 'Pengaturan AI';

    protected string $view = 'filament.pages.ai-settings';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->is_active && $user->role === 'superadmin';
    }

    /** @return array{active: bool, configured: bool, today: int, succeeded: int, failed: int} */
    public function overview(): array
    {
        abort_unless(static::canAccess(), 403);
        $setting = AiSetting::query()->find(1);
        $today = AiUsage::query()->where('created_at', '>=', now()->startOfDay());

        return [
            'active' => $setting->is_active ?? false,
            'configured' => $setting !== null && filled($setting->api_key),
            'today' => (clone $today)->count(),
            'succeeded' => (clone $today)->where('status', 'succeeded')->count(),
            'failed' => $today->where('status', 'failed')->count(),
        ];
    }

    /** @return Paginator<int, object> */
    public function teacherUsage(): Paginator
    {
        abort_unless(static::canAccess(), 403);

        $setting = AiSetting::query()->find(1);
        $model = $setting->model ?? null;
        $query = DB::table('ai_usages')->join('users', 'users.id', '=', 'ai_usages.user_id')
            ->where('users.role', 'teacher')->where('ai_usages.created_at', '>=', today()->subDays(6))
            ->select('users.id', 'users.name')
            ->selectRaw('COUNT(*) as request_count, SUM(CASE WHEN ai_usages.status = ? THEN 1 ELSE 0 END) as failures', ['failed'])
            ->selectRaw('SUM(input_tokens) as input_total, COUNT(input_tokens) as input_count')
            ->selectRaw('SUM(output_tokens) as output_total, COUNT(output_tokens) as output_count')
            ->selectRaw('AVG(latency_ms) as average_latency_ms')
            ->groupBy('users.id', 'users.name')->orderByDesc('request_count')->orderBy('users.id');

        if ($model !== null && $setting->input_usd_per_million !== null && $setting->output_usd_per_million !== null) {
            $query->selectRaw('COUNT(CASE WHEN ai_usages.model = ? AND input_tokens IS NOT NULL AND output_tokens IS NOT NULL THEN 1 END) as priced_count', [$model])
                ->selectRaw('SUM(CASE WHEN ai_usages.model = ? AND input_tokens IS NOT NULL AND output_tokens IS NOT NULL THEN (input_tokens * ? + output_tokens * ?) / 1000000.0 END) as estimated_usd',
                    [$model, (float) $setting->input_usd_per_million, (float) $setting->output_usd_per_million]);
        } else {
            $query->selectRaw('0 as priced_count, NULL as estimated_usd');
        }

        return $query->simplePaginate(20, pageName: 'teacherUsagePage');
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('configure')->label('Ubah konfigurasi')->authorize(fn (): bool => static::canAccess())
                ->fillForm(fn (): array => AiSetting::query()->find(1)?->only(['model', 'timeout_seconds', 'max_output_tokens', 'daily_limit', 'input_usd_per_million', 'output_usd_per_million', 'is_active']) ?? [])
                ->schema([
                    TextInput::make('model')->label('ID model')->required()->maxLength(100),
                    TextInput::make('api_key')->label('Kunci API baru')->password()->maxLength(512)
                        ->helperText('Kosongkan untuk mempertahankan kunci yang tersimpan.'),
                    TextInput::make('timeout_seconds')->label('Timeout (detik)')->required()->integer()->minValue(5)->maxValue(60)->default(20),
                    TextInput::make('max_output_tokens')->label('Batas token per respons')->required()->integer()->minValue(64)->maxValue(8192)->default(2048),
                    TextInput::make('daily_limit')->label('Batas permintaan harian per akun')->required()->integer()->minValue(1)->maxValue(1000)->default(30),
                    TextInput::make('input_usd_per_million')->label('Tarif input (USD/juta token)')->numeric()->minValue(0)->maxValue(100000)
                        ->rules(['nullable', 'decimal:0,6'])->helperText('Isi kedua tarif untuk model yang dipilih. Kosongkan jika tidak tersedia.'),
                    TextInput::make('output_usd_per_million')->label('Tarif output (USD/juta token)')->numeric()->minValue(0)->maxValue(100000)
                        ->rules(['nullable', 'decimal:0,6']),
                    Toggle::make('is_active')->label('Aktifkan untuk guru'),
                ])->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);
                    if (blank($data['api_key'] ?? null)) {
                        unset($data['api_key']);
                    }
                    DB::transaction(function () use ($data): void {
                        $settings = AiSetting::query()->updateOrCreate(['id' => 1], $data);
                        if ($settings->wasRecentlyCreated || $settings->wasChanged()) {
                            AdministrativeAudit::record('ai.settings_updated', (int) Filament::auth()->id(), 1);
                        }
                    });
                    Notification::make()->title('Konfigurasi tersimpan')->success()->send();
                }),
            Action::make('check')->label('Uji koneksi')->authorize(fn (): bool => static::canAccess())
                ->requiresConfirmation()->modalDescription('Permintaan nyata dikirim ke OpenAI dan dapat dikenai biaya.')
                ->action(function (AiLearningEngine $engine): void {
                    $user = Filament::auth()->user();
                    abort_unless(static::canAccess() && $user instanceof User, 403);
                    try {
                        $engine->checkConnection($user);
                    } catch (RuntimeException $error) {
                        Notification::make()->title('Uji koneksi gagal')->body($error::class === RuntimeException::class ? $error->getMessage() : 'Periksa konfigurasi server.')->danger()->send();

                        return;
                    }
                    Notification::make()->title('OpenAI merespons dengan valid')->success()->send();
                }),
        ];
    }
}
