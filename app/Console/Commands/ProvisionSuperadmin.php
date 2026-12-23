<?php

namespace App\Console\Commands;

use App\Models\AdministrativeAudit;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ProvisionSuperadmin extends Command
{
    protected $signature = 'lms:provision-superadmin {email : Alamat email akun yang sudah ada}';

    protected $description = 'Tetapkan akun aktif tanpa role sebagai Superadmin pertama';

    public function handle(): int
    {
        try {
            $provisioned = Cache::lock('lms:provision-superadmin', 30)->block(5, fn (): bool => DB::transaction(function (): bool {
                if (User::query()->where('role', 'superadmin')->exists()) {
                    return false;
                }

                $account = User::query()->where('email', $this->argument('email'))
                    ->whereNull('role')->where('is_active', true)->lockForUpdate()->first();
                if ($account === null) {
                    return false;
                }
                $account->role = 'superadmin';
                $account->save();
                AdministrativeAudit::record('account.superadmin_provisioned', null, $account->id);

                return true;
            }));
        } catch (LockTimeoutException) {
            $this->error('Proses penetapan Superadmin sedang berjalan.');

            return self::FAILURE;
        }

        if (! $provisioned) {
            $this->error('Superadmin sudah tersedia atau akun tidak memenuhi syarat.');

            return self::FAILURE;
        }

        $this->info('Superadmin pertama berhasil ditetapkan.');

        return self::SUCCESS;
    }
}
