<?php

use App\Models\Customer;
use App\Models\Manager;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Enums\Lab;

uses(LazilyRefreshDatabase::class);

test('only an active administrator can view AI configuration', function () {
    $this->getJson('/api/admin/ai-config')->assertOk()->assertJsonPath('ret', 401);
    $this->actingAs(Customer::factory()->create(), 'sanctum')
        ->getJson('/api/admin/ai-config')->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs(Manager::factory()->create(['status' => 'disabled']), 'sanctum')
        ->getJson('/api/admin/ai-config')->assertOk()->assertJsonPath('ret', 403);
});

test('AI configuration reports runtime settings without credentials or unverified success claims', function () {
    Storage::fake('public');
    config()->set('filesystems.default', 'public');
    config()->set('ai.default', 'test-text');
    config()->set('ai.providers.test-text', [
        'driver' => 'openai-compatible', 'url' => 'https://private.example.test/v1',
        'key' => 'secret-text-key', 'models' => ['text' => ['default' => 'text-model']],
    ]);
    config()->set('ai.default_for_images', 'test-image');
    config()->set('ai.providers.test-image', [
        'driver' => 'openai', 'url' => 'https://private.example.test/images',
        'key' => 'secret-image-key', 'models' => ['image' => ['default' => 'image-model']],
    ]);

    $this->actingAs(Manager::factory()->create(), 'sanctum')->getJson('/api/admin/ai-config')
        ->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.operations.recognition.provider', 'test-text')
        ->assertJsonPath('data.operations.recognition.model', 'text-model')
        ->assertJsonPath('data.operations.recognition.state', 'unverified')
        ->assertJsonPath('data.operations.mannequin_render.model', 'image-model')
        ->assertJsonPath('data.operations.try_on.state', 'unverified')
        ->assertJsonPath('data.operations.plan.job_timeout_seconds', 60)
        ->assertJsonPath('data.operations.plan.max_attempts', 3)
        ->assertJsonPath('data.quota.enforced', false)
        ->assertJsonPath('data.quota.limits', null)
        ->assertDontSee('secret-text-key')->assertDontSee('secret-image-key')
        ->assertDontSee('private.example.test');
});

test('AI configuration reports invalid providers as unavailable on a public disk', function () {
    Storage::fake('public');
    config()->set('ai.default', 'not-configured');
    config()->set('ai.default_for_images', 'test-invalid');
    config()->set('ai.providers.test-invalid', ['driver' => 'openai-compatible', 'key' => 'secret']);
    config()->set('filesystems.default', 'public');

    $this->actingAs(Manager::factory()->create(), 'sanctum')->getJson('/api/admin/ai-config')
        ->assertOk()->assertJsonPath('data.operations.plan.provider', null)
        ->assertJsonPath('data.operations.plan.state', 'unavailable')
        ->assertJsonPath('data.operations.mannequin_render.state', 'unavailable')
        ->assertJsonPath('data.operations.try_on.reason', '服务端 AI 服务商配置缺失或不支持当前任务能力。')
        ->assertDontSee('secret');
});

test('AI configuration reports an unsupported capability and a missing model without leaking configuration', function () {
    config()->set('ai.default', 'test-no-model');
    config()->set('ai.providers.test-no-model', ['driver' => 'openai-compatible', 'key' => 'private-token']);
    config()->set('ai.default_for_images', 'test-no-image');
    config()->set('ai.providers.test-no-image', ['driver' => 'openai-compatible', 'key' => 'private-token']);

    $this->actingAs(Manager::factory()->create(), 'sanctum')->getJson('/api/admin/ai-config')
        ->assertOk()->assertJsonPath('data.operations.plan.model', null)
        ->assertJsonPath('data.operations.plan.state', 'unavailable')
        ->assertJsonPath('data.operations.mannequin_render.state', 'unavailable')
        ->assertDontSee('private-token');
});

test('AI configuration accepts an SDK provider enum for the default text provider', function () {
    config()->set('ai.default', Lab::OpenAI);
    config()->set('ai.providers.openai.models.text.default', 'text-model');

    $this->actingAs(Manager::factory()->create(), 'sanctum')->getJson('/api/admin/ai-config')
        ->assertOk()->assertJsonPath('data.operations.plan.provider', 'openai')
        ->assertJsonPath('data.operations.plan.model', 'text-model')
        ->assertJsonPath('data.operations.plan.state', 'unverified');
});
