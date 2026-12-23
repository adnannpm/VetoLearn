<?php

use App\Filament\Pages\AiSettings;
use App\Models\AiSetting;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\AiLearningEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('uses the saved OpenAI configuration and records only provider-reported usage', function () {
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/chat/completions' => Http::response([
        'choices' => [['message' => ['content' => '{"ok":true}']]],
        'usage' => ['prompt_tokens' => 12],
    ])]);
    $admin = User::factory()->create(['role' => 'superadmin']);
    AiSetting::query()->create(['id' => 1, 'model' => 'test-model', 'api_key' => 'test-credential', 'is_active' => true]);

    expect(DB::table('ai_settings')->value('api_key'))->not->toBe('test-credential');
    app(AiLearningEngine::class)->checkConnection($admin);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-credential') && $request['model'] === 'test-model');
    $this->assertDatabaseHas('ai_usages', ['user_id' => $admin->id, 'status' => 'succeeded', 'input_tokens' => 12, 'output_tokens' => null]);
});

it('retries a temporary provider rejection once within the same quota reservation', function () {
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/chat/completions' => Http::sequence()
        ->pushStatus(503, ['Retry-After' => '0'])
        ->push(['choices' => [['message' => ['content' => '{"ok":true}']]]])]);
    $admin = User::factory()->create(['role' => 'superadmin']);
    AiSetting::query()->create(['id' => 1, 'model' => 'test-model', 'api_key' => 'fake', 'daily_limit' => 1]);

    app(AiLearningEngine::class)->checkConnection($admin);

    Http::assertSentCount(2);
    $this->assertDatabaseCount('ai_usages', 1);
    $this->assertDatabaseHas('ai_usages', ['status' => 'succeeded']);
});

it('does not retry authentication errors or service delays beyond its retry window', function (int $status, array $headers) {
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/chat/completions' => Http::response([], $status, $headers)]);
    $admin = User::factory()->create(['role' => 'superadmin']);
    AiSetting::query()->create(['id' => 1, 'model' => 'test-model', 'api_key' => 'fake']);

    expect(fn () => app(AiLearningEngine::class)->checkConnection($admin))->toThrow(RuntimeException::class);
    Http::assertSentCount(1);
})->with([[401, []], [503, ['Retry-After' => '120']]]);

it('records provider failures and stops at the per-account daily limit', function () {
    Http::preventStrayRequests();
    Http::fake(['https://api.openai.com/v1/chat/completions' => Http::response(['error' => 'private-provider-detail'], 429)]);
    $admin = User::factory()->create(['role' => 'superadmin']);
    AiSetting::query()->create(['id' => 1, 'model' => 'test-model', 'api_key' => 'test-credential', 'daily_limit' => 1]);
    $engine = app(AiLearningEngine::class);

    expect(fn () => $engine->checkConnection($admin))->toThrow(RuntimeException::class, 'Batas penggunaan OpenAI tercapai.');
    expect(fn () => $engine->checkConnection($admin))->toThrow(RuntimeException::class, 'Kuota AI harian telah tercapai.');
    Http::assertSentCount(1);
    $this->assertDatabaseHas('ai_usages', ['user_id' => $admin->id, 'status' => 'failed', 'input_tokens' => null]);
});

it('shows per-teacher usage without inventing token counts or including old requests', function () {
    $admin = User::factory()->create(['role' => 'superadmin']);
    $teacher = User::factory()->create(['role' => 'teacher', 'name' => 'Guru Pemakai AI']);
    $oldTeacher = User::factory()->create(['role' => 'teacher', 'name' => 'Guru Hanya Riwayat Lama']);
    $values = ['operation' => 'material_draft', 'model' => 'test-model', 'status' => 'succeeded', 'latency_ms' => 200];
    AiUsage::query()->create([...$values, 'user_id' => $teacher->id, 'input_tokens' => 123]);
    AiUsage::query()->create([...$values, 'user_id' => $teacher->id, 'status' => 'failed']);
    AiUsage::query()->create([...$values, 'user_id' => $admin->id, 'input_tokens' => 876]);
    $old = AiUsage::query()->create([...$values, 'user_id' => $oldTeacher->id]);
    $old->created_at = now()->subDays(7);
    $old->save();

    $this->actingAs($admin)->get('/dashboard/ai-settings')->assertOk()
        ->assertSee('Penggunaan AI per guru')->assertSee('Guru Pemakai AI')->assertSee('123 (1/2 permintaan)')
        ->assertSee('Tidak dilaporkan')->assertDontSee('Guru Hanya Riwayat Lama')->assertDontSee('876 (');
});

it('estimates cost only for matching models with complete reported tokens', function () {
    $admin = User::factory()->create(['role' => 'superadmin']);
    $teacher = User::factory()->create(['role' => 'teacher']);
    $this->actingAs($admin);
    Livewire::test(AiSettings::class)->callAction('configure', data: [
        'model' => 'test-model', 'timeout_seconds' => 20, 'max_output_tokens' => 2048, 'daily_limit' => 30,
        'input_usd_per_million' => '2', 'output_usd_per_million' => '4',
    ])->assertHasNoActionErrors();
    $values = ['operation' => 'material_draft', 'model' => 'test-model', 'status' => 'succeeded', 'user_id' => $teacher->id, 'input_tokens' => 1000, 'output_tokens' => 500];
    AiUsage::query()->create($values);
    AiUsage::query()->create([...$values, 'model' => 'archived-model']);
    AiUsage::query()->create([...$values, 'output_tokens' => null]);

    $this->get('/dashboard/ai-settings')->assertOk()->assertSee('US$0.004000 (1/3 permintaan)');
});

it('restricts AI settings to superadmins', function () {
    $teacher = User::factory()->create(['role' => 'teacher']);
    $admin = User::factory()->create(['role' => 'superadmin']);
    $this->actingAs($teacher)->get('/dashboard/ai-settings')->assertForbidden();
    $this->actingAs($admin)->get('/dashboard/ai-settings')->assertOk();
});
