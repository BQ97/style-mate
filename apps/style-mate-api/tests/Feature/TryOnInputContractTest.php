<?php

use App\Models\AiTask;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\OutfitItem;
use App\Models\Store;
use App\Models\StoreMembership;
use App\Models\Subject;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(LazilyRefreshDatabase::class);

test('a pictureless garment cannot start a try-on task', function () {
    Storage::fake('public');
    $customer = Customer::factory()->create();
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $garment = Garment::factory()->create(['customer_id' => $customer->id, 'image_ref' => null]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'garment_ids' => [$garment->id],
            'subject_id' => $subject->id,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);
});

test('accepts an outfit as the only try-on source', function () {
    Storage::fake('public');
    Queue::fake();
    $customer = Customer::factory()->create();
    $personRef = storeTestImage(UploadedFile::fake()->image('person.png'));
    $subject = Subject::factory()->create([
        'customer_id' => $customer->id,
        'store_id' => null,
        'created_by_employee_id' => null,
        'image_ref' => $personRef,
        'status' => 'succeeded',
    ]);
    $garmentRef = storeTestImage(UploadedFile::fake()->image('shirt.png'));
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id,
        'created_by_customer_id' => $customer->id,
    ]);
    OutfitItem::factory()->create(['outfit_id' => $outfit->id, 'item_snapshot' => ['image_ref' => $garmentRef]]);

    $response = $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'outfit_id' => $outfit->id,
            'subject_id' => $subject->id,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 200)
        ->assertJsonPath('data.status', 'pending');
});

test('rejects missing, conflicting and duplicate try-on sources', function () {
    $customer = Customer::factory()->create();
    $outfit = Outfit::factory()->create([
        'customer_id' => $customer->id,
        'created_by_customer_id' => $customer->id,
    ]);
    $garment = Garment::factory()->create(['customer_id' => $customer->id]);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', ['subject_id' => 999999])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'outfit_id' => $outfit->id,
            'garment_ids' => [$garment->id],
            'subject_id' => 999999,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);

    $this->actingAs($customer, 'sanctum')
        ->postJson('/api/customer/try-on/tasks', [
            'garment_ids' => [$garment->id, $garment->id],
            'subject_id' => 999999,
        ])
        ->assertOk()
        ->assertJsonPath('ret', 422);
});

test('try-on history filters tasks by outfit for customers and employees', function () {
    $customer = Customer::factory()->create();
    $customerOutfitA = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id]);
    $customerOutfitB = Outfit::factory()->create(['customer_id' => $customer->id, 'created_by_customer_id' => $customer->id]);
    $customerTaskA = AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'created_by_employee_id' => null, 'store_id' => null,
        'outfit_id' => $customerOutfitA->id, 'task_type' => 'try_on', 'operation' => 'try_on', 'status' => 'succeeded',
        'input' => ['operation' => 'try_on'], 'result' => ['image_ref' => 'generated/try_on/customer-a.png'],
    ]);
    AiTask::factory()->create([
        'created_by_customer_id' => $customer->id, 'created_by_employee_id' => null, 'store_id' => null,
        'outfit_id' => $customerOutfitB->id, 'task_type' => 'try_on', 'operation' => 'try_on', 'status' => 'succeeded',
        'input' => ['operation' => 'try_on'], 'result' => ['image_ref' => 'generated/try_on/customer-b.png'],
    ]);

    $this->actingAs($customer, 'sanctum')
        ->getJson("/api/customer/try-on/tasks?outfit_id={$customerOutfitA->id}&per_page=20")
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.task_id', $customerTaskA->id);

    $employee = Employee::factory()->create();
    $store = Store::factory()->create();
    StoreMembership::factory()->create(['employee_id' => $employee->id, 'store_id' => $store->id]);
    $employeeOutfitA = Outfit::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_customer_id' => null,
        'created_by_employee_id' => $employee->id,
    ]);
    $employeeOutfitB = Outfit::factory()->create([
        'store_id' => $store->id, 'customer_id' => null, 'created_by_customer_id' => null,
        'created_by_employee_id' => $employee->id,
    ]);
    $employeeTaskA = AiTask::factory()->create([
        'created_by_employee_id' => $employee->id, 'created_by_customer_id' => null, 'store_id' => $store->id,
        'outfit_id' => $employeeOutfitA->id, 'task_type' => 'try_on', 'operation' => 'try_on', 'status' => 'succeeded',
        'input' => ['operation' => 'try_on'], 'result' => ['image_ref' => 'generated/try_on/employee-a.png'],
    ]);
    AiTask::factory()->create([
        'created_by_employee_id' => $employee->id, 'created_by_customer_id' => null, 'store_id' => $store->id,
        'outfit_id' => $employeeOutfitB->id, 'task_type' => 'try_on', 'operation' => 'try_on', 'status' => 'succeeded',
        'input' => ['operation' => 'try_on'], 'result' => ['image_ref' => 'generated/try_on/employee-b.png'],
    ]);

    $this->actingAs($employee, 'sanctum')
        ->getJson("/api/employee/try-on/tasks?outfit_id={$employeeOutfitA->id}&per_page=20")
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.data.0.task_id', $employeeTaskA->id);

    $this->actingAs($employee, 'sanctum')
        ->getJson('/api/employee/try-on/tasks?outfit_id=invalid&per_page=20')
        ->assertOk()
        ->assertJsonPath('ret', 422);
});
