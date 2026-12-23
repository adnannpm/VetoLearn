<?php

namespace App\Filament\Pages;

use App\Models\AdministrativeAudit;
use App\Models\StudentApiSetting;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class StudentApiMonitoring extends Page
{
    protected static ?string $title = 'Monitoring API siswa';

    protected string $view = 'filament.pages.student-api-monitoring';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->is_active && $user->role === 'superadmin';
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('configureLimits')->label('Atur batas API')->authorize(fn (): bool => static::canAccess())
                ->fillForm(StudentApiSetting::limits(...))
                ->schema([
                    TextInput::make('login_per_minute')->label('Login per menit per IP')->integer()->required()->minValue(1)->maxValue(30),
                    TextInput::make('student_per_minute')->label('Permintaan per menit per siswa')->integer()->required()->minValue(1)->maxValue(300),
                    TextInput::make('join_per_minute')->label('Gabung kelas per menit per siswa')->integer()->required()->minValue(1)->maxValue(30),
                ])->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);
                    DB::transaction(function () use ($data): void {
                        $setting = StudentApiSetting::query()->updateOrCreate(['id' => 1], $data);
                        if ($setting->wasRecentlyCreated || $setting->wasChanged()) {
                            AdministrativeAudit::record('api.limits_updated', (int) Filament::auth()->id(), 1);
                        }
                    });
                    Notification::make()->title('Batas API disimpan')->success()->send();
                }),
        ];
    }

    /** @return list<array{route: string, requests: int, errors_4xx: int, errors_5xx: int, throttled: int}> */
    public function statistics(): array
    {
        abort_unless(self::canAccess(), 403);

        return array_values(DB::table('student_api_metrics')->where('day', '>=', today()->subDays(6)->toDateString())
            ->select('route')->selectRaw('SUM(requests) as total')
            ->selectRaw('SUM(CASE WHEN status BETWEEN 400 AND 499 THEN requests ELSE 0 END) as client_errors')
            ->selectRaw('SUM(CASE WHEN status BETWEEN 500 AND 599 THEN requests ELSE 0 END) as server_errors')
            ->selectRaw('SUM(CASE WHEN status = 429 THEN requests ELSE 0 END) as rate_limited')
            ->groupBy('route')->orderByDesc('total')->orderBy('route')->get()->map(fn (object $row): array => [
                'route' => (string) $row->route, 'requests' => (int) $row->total, 'errors_4xx' => (int) $row->client_errors,
                'errors_5xx' => (int) $row->server_errors, 'throttled' => (int) $row->rate_limited,
            ])->all());
    }
}
