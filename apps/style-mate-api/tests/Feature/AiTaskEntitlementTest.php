<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Manager;
use App\Models\Outfit;
use App\Models\OutfitItem;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\StoreSubscription;
use App\Models\Subject;
use App\Support\AiTaskEntitlement;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('customer daily usage counts only active plan and try-on tasks even after deletion', function () {
    $this->travelTo(Carbon::parse('2026-12-13 12:00:00', 'Asia/Shanghai'));
    $customer = Customer::factory()->create();
    $other = Customer::factory()->create();

    $this->getJson('/api/customer/system/daily-usage')->assertOk()->assertJsonPath('ret', 401);

    AiTask::factory()->create(['created_by_customer_id' => $customer->id, 'task_type' => 'outfit', 'operation' => 'plan', 'status' => 'succeeded'])->delete();
    AiTask::factory()->create(['created_by_customer_id' => $customer->id, 'task_type' => 'try_on', 'operation' => 'try_on', 'status' => 'pending']);
    AiTask::factory()->create(['created_by_customer_id' => $customer->id, 'task_type' => 'outfit', 'operation' => 'plan', 'status' => 'failed']);
    AiTask::factory()->create(['created_by_customer_id' => $customer->id, 'task_type' => 'recognition', 'operation' => 'recognition']);
    AiTask::factory()->create(['created_by_customer_id' => $customer->id, 'task_type' => 'outfit', 'operation' => 'mannequin_render']);
    AiTask::factory()->create(['created_by_customer_id' => $other->id, 'task_type' => 'outfit', 'operation' => 'plan']);
    AiTask::factory()->create(['created_by_customer_id' => $customer->id, 'task_type' => 'outfit', 'operation' => 'plan', 'created_at' => Carbon::parse('2026-12-12 23:59:59', 'Asia/Shanghai')->utc()]);

    $this->actingAs($customer, 'sanctum')->getJson('/api/customer/system/daily-usage')
        ->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.limit', 10)
        ->assertJsonPath('data.used', 2)
        ->assertJsonPath('data.remaining', 8)
        ->assertJsonPath('data.resets_at', '2026-12-13T16:00:00.000000Z');
});

test('customer plan and try-on share ten daily uses and reset on the next Shanghai day', function () {
    $this->travelTo(Carbon::parse('2026-12-13 23:59:00', 'Asia/Shanghai'));
    Queue::fake();
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => $imageRef]);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'top_role' => null, 'image_ref' => $imageRef]);
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);

    foreach (range(1, 10) as $number) {
        AiTask::factory()->create([
            'created_by_customer_id' => $customer->id,
            'task_type' => $number % 2 === 0 ? 'try_on' : 'outfit',
            'operation' => $number % 2 === 0 ? 'try_on' : 'plan',
            'status' => 'succeeded',
        ]);
    }

    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id],
    ])->assertOk()->assertJsonPath('ret', 429);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/try-on/tasks', [
        'garment_ids' => [$garment->id], 'subject_id' => $subject->id,
    ])->assertOk()->assertJsonPath('ret', 429);

    $outfit = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'garment_id' => $garment->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($imageRef)]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 1, 'item_snapshot' => outfitBottomSnapshot($imageRef)]);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/wardrobe/recognition-tasks', [
        'image_ref' => $imageRef,
    ])->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')->postJson("/api/customer/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('ret', 200);

    $this->travelTo(Carbon::parse('2026-12-14 00:01:00', 'Asia/Shanghai'));
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id],
    ])->assertOk()->assertJsonPath('ret', 200);
});

test('an in-flight duplicate does not consume another use at the daily limit', function () {
    $this->travelTo(Carbon::parse('2026-12-13 12:00:00', 'Asia/Shanghai'));
    Queue::fake();
    $customer = Customer::factory()->create();
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => 'private/test-garment.png']);
    $pants = Garment::factory()->create(['customer_id' => $customer->id, 'category' => 'bottoms', 'top_role' => null, 'image_ref' => 'private/test-garment.png']);
    $payload = ['plan_gender' => 'male', 'source' => 'personal_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id]];

    foreach (range(1, 9) as $number) {
        AiTask::factory()->create(['created_by_customer_id' => $customer->id, 'task_type' => 'outfit', 'operation' => 'plan', 'status' => 'succeeded']);
    }

    $first = $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', $payload)
        ->assertOk()->assertJsonPath('ret', 200);
    $this->actingAs($customer, 'sanctum')->postJson('/api/customer/outfit-generations', $payload)
        ->assertOk()->assertJsonPath('ret', 200)
        ->assertJsonPath('data.task_id', $first->json('data.task_id'));
    expect(app(AiTaskEntitlement::class)->customerUsage($customer)['used'])->toBe(10);
});

test('employee task creation needs an active subscription while recognition remains available', function () {
    $this->travelTo(Carbon::parse('2026-12-13 12:00:00', 'Asia/Shanghai'));
    Queue::fake();
    Storage::fake('public');
    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'image_ref' => $imageRef]);
    $pants = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'category' => 'bottoms', 'top_role' => null, 'image_ref' => $imageRef]);
    $subject = Subject::factory()->create([
        'customer_id' => null,
        'store_id' => $store->id,
        'created_by_employee_id' => $employee->id,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $outfit = Outfit::factory()->create(['store_id' => $store->id, 'created_by_employee_id' => $employee->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'garment_id' => $garment->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($imageRef)]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 1, 'item_snapshot' => outfitBottomSnapshot($imageRef)]);

    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'store_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id],
    ])->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($employee, 'sanctum')->postJson("/api/employee/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/try-on/tasks', [
        'garment_ids' => [$garment->id], 'subject_id' => $subject->id,
    ])->assertOk()->assertJsonPath('ret', 403);
    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/wardrobe/recognition-tasks', [
        'image_ref' => $imageRef,
    ])->assertOk()->assertJsonPath('ret', 200);

    $subscription = StoreSubscription::factory()->create(['store_id' => $store->id, 'expires_at' => now()->addDay()]);
    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/outfit-generations', [
        'plan_gender' => 'male', 'source' => 'store_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id],
    ])->assertOk()->assertJsonPath('ret', 200);

    $subscription->update(['expires_at' => now()->subSecond()]);
    $this->actingAs($employee, 'sanctum')->postJson("/api/employee/outfits/{$outfit->id}/mannequin-renders", [])
        ->assertOk()->assertJsonPath('ret', 403);
});

test('disabling a subscribed store blocks paid task creation for both store roles', function (string $role) {
    Queue::fake();
    Storage::fake('public');
    $admin = Manager::factory()->create();
    $employee = Employee::factory()->create(['role' => $role]);
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    StoreSubscription::factory()->create(['store_id' => $store->id, 'expires_at' => now()->addDay()]);
    $imageRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $garment = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'image_ref' => $imageRef]);
    $pants = Garment::factory()->create(['store_id' => $store->id, 'customer_id' => null, 'created_by_employee_id' => $employee->id, 'category' => 'bottoms', 'top_role' => null, 'image_ref' => $imageRef]);
    $subject = Subject::factory()->create([
        'customer_id' => null,
        'store_id' => $store->id,
        'created_by_employee_id' => $employee->id,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $outfit = Outfit::factory()->create(['store_id' => $store->id, 'created_by_employee_id' => $employee->id, 'status' => 'saved']);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'garment_id' => $garment->id, 'position' => 0, 'item_snapshot' => outfitTopSnapshot($imageRef)]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'position' => 1, 'item_snapshot' => outfitBottomSnapshot($imageRef)]);
    $plan = ['plan_gender' => 'male', 'source' => 'store_wardrobe', 'occasion_id' => taxonomyOptionId('occasion', 'work'), 'garment_ids' => [$garment->id, $pants->id]];
    $tryOn = ['garment_ids' => [$garment->id], 'subject_id' => $subject->id];

    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/stores/{$store->id}/status", ['status' => 'disabled'])->assertJsonPath('ret', 200);
    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/outfit-generations', $plan)->assertJsonPath('ret', 403);
    $this->postJson("/api/employee/outfits/{$outfit->id}/mannequin-renders", [])->assertJsonPath('ret', 403);
    $this->postJson('/api/employee/try-on/tasks', $tryOn)->assertJsonPath('ret', 403);
    expect(AiTask::query()->count())->toBe(0);
    Queue::assertNothingPushed();

    $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/stores/{$store->id}/status", ['status' => 'active'])->assertJsonPath('ret', 200);
    $this->actingAs($employee, 'sanctum')->postJson('/api/employee/outfit-generations', $plan)->assertJsonPath('ret', 200);
    $this->postJson("/api/employee/outfits/{$outfit->id}/mannequin-renders", [])->assertJsonPath('ret', 200);
    $this->postJson('/api/employee/try-on/tasks', $tryOn)->assertJsonPath('ret', 200);
})->with(['store_manager', 'employee']);
