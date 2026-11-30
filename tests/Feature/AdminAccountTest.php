<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

uses(RefreshDatabase::class);

test('guest and non-admin customers cannot update admin password', function () {
    putJson('/api/admin/account/password', [
        'current_password' => 'password123',
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ])->assertUnauthorized();

    $customer = User::factory()->createOne([
        'role' => 'customer',
        'password' => Hash::make('password123'),
    ]);

    actingAs($customer)
        ->putJson('/api/admin/account/password', [
            'current_password' => 'password123',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])
        ->assertForbidden();
});

test('admin password update validates current password, confirmation, and uniqueness', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
        'password' => Hash::make('OldSecret123!'),
    ]);

    actingAs($admin)
        ->putJson('/api/admin/account/password', [
            'current_password' => 'WrongPass123',
            'password' => 'NewSecret456!',
            'password_confirmation' => 'NewSecret456!',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password']);

    actingAs($admin)
        ->putJson('/api/admin/account/password', [
            'current_password' => 'OldSecret123!',
            'password' => 'OldSecret123!',
            'password_confirmation' => 'OldSecret123!',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    actingAs($admin)
        ->putJson('/api/admin/account/password', [
            'current_password' => 'OldSecret123!',
            'password' => 'NewSecret456!',
            'password_confirmation' => 'Mismatch789!',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);
});

test('authenticated admin can update their password and sign in with the new password', function () {
    $admin = User::factory()->createOne([
        'role' => 'admin',
        'email' => 'admin.security@example.com',
        'password' => Hash::make('OldSecret123!'),
    ]);

    $existingToken = $admin->createToken('old-device');

    actingAs($admin)
        ->putJson('/api/admin/account/password', [
            'current_password' => 'OldSecret123!',
            'password' => 'NewStrongPass789!',
            'password_confirmation' => 'NewStrongPass789!',
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Password updated successfully.');

    $admin->refresh();
    expect(Hash::check('NewStrongPass789!', $admin->password))->toBeTrue();
    expect(Hash::check('OldSecret123!', $admin->password))->toBeFalse();
    expect($admin->tokens()->where('id', $existingToken->accessToken->id)->exists())->toBeFalse();

    postJson('/api/login', [
        'email' => 'admin.security@example.com',
        'password' => 'NewStrongPass789!',
        'device_name' => 'verified-device',
    ])->assertSuccessful();
});
