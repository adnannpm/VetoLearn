<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\AiSettings;
use App\Filament\Resources\AssessmentAttempts\AssessmentAttemptResource;
use App\Filament\Resources\Assessments\AssessmentResource;
use App\Filament\Resources\AttendanceSessions\AttendanceSessionResource;
use App\Filament\Resources\LearningClasses\LearningClassResource;
use App\Filament\Resources\Materials\MaterialResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\LearningDashboard;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class LearningOverview extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    /** @return list<Stat> */
    protected function getStats(): array
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User, 403);
        $dashboard = app(LearningDashboard::class);
        if ($actor->role === 'superadmin') {
            $data = $dashboard->admin($actor);

            return [
                Stat::make('Guru', $data['teachers'])->url(UserResource::getUrl()),
                Stat::make('Siswa', $data['students'])->url(UserResource::getUrl()),
                Stat::make('Kelas aktif', $data['active_classes']),
                Stat::make('Akun aktif', $data['active_accounts']),
                Stat::make('Status OpenAI', $data['ai_status'])->description('Status konfigurasi, bukan uji koneksi')->url(AiSettings::getUrl()),
                Stat::make('Permintaan AI hari ini', $data['ai_requests'])->description($data['ai_failures'].' gagal')->url(AiSettings::getUrl()),
            ];
        }
        $data = $dashboard->teacher($actor);

        return [
            Stat::make('Kelas aktif', $data['active_classes'])->url(LearningClassResource::getUrl()),
            Stat::make('Siswa aktif', $data['students'])->description('Siswa unik di kelas aktif'),
            Stat::make('Materi', $data['materials'])->url(MaterialResource::getUrl()),
            Stat::make('Asesmen sedang dibuka', $data['open_assessments'])->description($data['upcoming_assessments'].' dibuka dalam 7 hari')->url(AssessmentResource::getUrl()),
            Stat::make('Submission menunggu koreksi', $data['pending_reviews'])->url(AssessmentAttemptResource::getUrl()),
            Stat::make('Tingkat kehadiran tercatat', $this->percentage($data['attendance_percent']))
                ->description($data['attendance_recorded'].' catatan dalam 30 hari')->url(AttendanceSessionResource::getUrl()),
            Stat::make('Penyelesaian asesmen', $this->percentage($data['completion_percent']))->description('Pengumpulan unik untuk asesmen yang sedang dibuka'),
            Stat::make('Rata-rata poin dirilis', $data['average_released_points'] ?? 'Belum ada data')->description('Poin mentah, bukan persentase'),
        ];
    }

    private function percentage(?float $value): string
    {
        return $value === null ? 'Belum ada data' : number_format($value, 1, ',', '.').'%';
    }
}
