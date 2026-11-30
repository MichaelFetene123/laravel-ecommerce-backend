<?php

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

test('unauthenticated users cannot access addresses endpoint', function () {
    getJson('/api/addresses')->assertUnauthorized();
    postJson('/api/addresses', [])->assertUnauthorized();
});

test('authenticated user can list their own addresses', function () {
    $user1 = User::factory()->create();
    $user2 = User::factory()->create();

    $address1 = Address::factory()->create([
        'user_id' => $user1->id,
        'full_name' => 'John Doe',
        'city' => 'Addis Ababa',
    ]);

    $address2 = Address::factory()->create([
        'user_id' => $user1->id,
        'full_name' => 'Jane Doe',
        'city' => 'Hawassa',
    ]);

    // Address for another user
    Address::factory()->create([
        'user_id' => $user2->id,
        'full_name' => 'Other User',
        'city' => 'Dire Dawa',
    ]);

    Sanctum::actingAs($user1);

    $response = getJson('/api/addresses');

    $response->assertOk()
        ->assertJsonCount(2)
        ->assertJsonFragment(['full_name' => 'John Doe', 'city' => 'Addis Ababa'])
        ->assertJsonFragment(['full_name' => 'Jane Doe', 'city' => 'Hawassa'])
        ->assertJsonMissing(['full_name' => 'Other User']);
});

test('authenticated user can store a new address', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $payload = [
        'full_name' => 'Abebe Bikila',
        'line1' => 'Bole Subcity, Woreda 03',
        'line2' => 'House No. 123',
        'city' => 'Arba Minch',
        'phone' => '+251911223344',
    ];

    $response = postJson('/api/addresses', $payload);

    $response->assertCreated()
        ->assertJsonFragment([
            'user_id' => $user->id,
            'full_name' => 'Abebe Bikila',
            'line1' => 'Bole Subcity, Woreda 03',
            'city' => 'Arba Minch',
            'country' => 'Ethiopia',
        ]);

    expect(Address::where('user_id', $user->id)->count())->toBe(1);
});

test('storing an address validates required fields', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $response = postJson('/api/addresses', []);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['full_name', 'line1', 'city']);
});

test('authenticated user can update their own address and cannot update another user address', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();

    $address = Address::factory()->create([
        'user_id' => $owner->id,
        'full_name' => 'Old Name',
        'line1' => 'Old Street 1',
        'city' => 'Arba Minch',
    ]);

    Sanctum::actingAs($otherUser);
    putJson("/api/addresses/{$address->id}", [
        'full_name' => 'Hacked Name',
        'line1' => 'Other St',
        'city' => 'Arba Minch',
    ])->assertNotFound();

    Sanctum::actingAs($owner);
    $response = putJson("/api/addresses/{$address->id}", [
        'full_name' => 'Updated Name',
        'line1' => 'Secha Kebele 02',
        'line2' => 'Building B',
        'city' => 'Arba Minch',
        'phone' => '+251911223344',
        'phone2' => '+251922334455',
    ]);

    $response->assertOk()
        ->assertJsonFragment([
            'id' => $address->id,
            'full_name' => 'Updated Name',
            'line1' => 'Secha Kebele 02',
            'phone2' => '+251922334455',
        ]);
});

test('authenticated user can delete an unused address', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();

    $address = Address::factory()->create(['user_id' => $owner->id]);

    Sanctum::actingAs($otherUser);
    deleteJson("/api/addresses/{$address->id}")->assertNotFound();

    Sanctum::actingAs($owner);
    deleteJson("/api/addresses/{$address->id}")->assertOk();

    expect(Address::find($address->id))->toBeNull();
});
