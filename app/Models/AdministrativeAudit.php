<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $event
 * @property int|null $actor_id
 */
class AdministrativeAudit extends Model
{
    public const UPDATED_AT = null;

    /** @return array<string,string> */
    public static function events(): array
    {
        return [
            'ai.settings_updated' => 'Konfigurasi AI diubah',
            'api.limits_updated' => 'Batas API siswa diubah',
            'account.created' => 'Akun dibuat',
            'account.role_assigned' => 'Peran akun ditetapkan',
            'account.access_updated' => 'Akses akun diubah',
            'account.credentials_updated' => 'Kredensial akun diubah',
            'account.superadmin_provisioned' => 'Superadmin pertama ditetapkan',
            'subject.teacher_assignment_updated' => 'Penugasan guru diubah',
            'assessment.published' => 'Asesmen diterbitkan',
            'material.publication_updated' => 'Publikasi materi diubah',
            'grade.reviewed' => 'Nilai dikoreksi',
            'grade.released' => 'Nilai dirilis',
        ];
    }

    public static function record(string $event, ?int $actorId, int $targetId): void
    {
        (new self)->forceFill(['event' => $event, 'actor_id' => $actorId, 'target_id' => $targetId])->save();
    }
}
