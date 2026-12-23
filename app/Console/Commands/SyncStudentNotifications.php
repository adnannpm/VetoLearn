<?php

namespace App\Console\Commands;

use App\Services\StudentNotifications;
use Illuminate\Console\Command;

class SyncStudentNotifications extends Command
{
    protected $signature = 'lms:sync-notifications';

    protected $description = 'Sinkronkan notifikasi publikasi dan tenggat siswa';

    public function handle(StudentNotifications $notifications): int
    {
        $this->info('Notifikasi baru: '.$notifications->sync());

        return self::SUCCESS;
    }
}
