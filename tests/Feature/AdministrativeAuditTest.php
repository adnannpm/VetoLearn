<?php

use App\Filament\Pages\AiSettings;
use App\Models\AdministrativeAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('audits sensitive settings without recording their values and restricts the audit panel', function () {
    $admin = User::factory()->create(['role' => 'superadmin']);
    $teacher = User::factory()->create(['role' => 'teacher']);
    $this->actingAs($admin);
    Livewire::test(AiSettings::class)->callAction('configure', data: [
        'model' => 'test-model', 'api_key' => 'server-test-secret', 'timeout_seconds' => 20,
        'max_output_tokens' => 2048, 'daily_limit' => 30, 'is_active' => true,
    ])->assertHasNoActionErrors();
    $audit = AdministrativeAudit::query()->sole();
    expect($audit->event)->toBe('ai.settings_updated')->and($audit->actor_id)->toBe($admin->id);
    expect($audit->toJson())->not->toContain('server-test-secret')->not->toContain('test-model');
    $this->get('/dashboard/administrative-audits')->assertOk()->assertSee('Konfigurasi AI diubah')->assertDontSee('server-test-secret');
    $this->actingAs($teacher)->get('/dashboard/administrative-audits')->assertForbidden();
});
