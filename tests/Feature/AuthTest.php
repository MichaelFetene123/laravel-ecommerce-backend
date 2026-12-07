<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;
use function Pest\Laravel\withHeaders;
use function Pest\Laravel\withToken;

uses(RefreshDatabase::class);

test('mobile login returns a sanctum bearer token when device_name is provided', function () {
    $user = User::factory()->create([
        'email' => 'flutter.dev@example.com',
        'password' => Hash::make('password123'),
    ]);

    $response = postJson('/api/login', [
        'email' => 'flutter.dev@example.com',
        'password' => 'password123',
        'device_name' => 'Flutter_Pixel_7',
    ]);

    $response->assertSuccessful()
        ->assertJsonStructure([
            'user' => ['id', 'name', 'email'],
            'token',
            'token_type',
        ])
        ->assertJson([
            'token_type' => 'Bearer',
            'user' => [
                'email' => 'flutter.dev@example.com',
            ],
        ]);

    $token = $response->json('token');
    expect($token)->not->toBeEmpty();
    expect($user->tokens()->count())->toBe(1);

    // Verify token can access protected /api/me
    $meResponse = withToken($token)
        ->getJson('/api/me');

    $meResponse->assertSuccessful()
        ->assertJson([
            'id' => $user->id,
            'email' => 'flutter.dev@example.com',
        ]);
});

test('mobile user can logout and revoke their personal access token', function () {
    $user = User::factory()->create([
        'email' => 'mobile.user@example.com',
        'password' => Hash::make('secret123'),
    ]);

    $loginResponse = postJson('/api/login', [
        'email' => 'mobile.user@example.com',
        'password' => 'secret123',
        'device_name' => 'iPhone_15_Pro',
    ]);

    $token = $loginResponse->json('token');
    expect($user->tokens()->count())->toBe(1);

    // Logout with the token
    $logoutResponse = withToken($token)
        ->postJson('/api/logout');

    $logoutResponse->assertSuccessful()
        ->assertJson(['message' => 'Logged out successfully.']);

    expect($user->tokens()->count())->toBe(0);

    // Reset cached guards so Sanctum re-evaluates database token
    app('auth')->forgetGuards();

    // Attempting to access protected route with revoked token should fail
    withToken($token)
        ->getJson('/api/me')
        ->assertUnauthorized();
});

test('web login creates a stateful session when device_name is omitted', function () {
    /** @var User $user */
    $user = User::factory()->create([
        'email' => 'nextjs.user@example.com',
        'password' => Hash::make('webpassword'),
    ]);

    $response = withHeaders(['referer' => 'http://localhost:3000'])
        ->postJson('/api/login', [
            'email' => 'nextjs.user@example.com',
            'password' => 'webpassword',
        ]);

    $response->assertSuccessful()
        ->assertJson([
            'message' => 'Authenticated successfully.',
            'user' => [
                'email' => 'nextjs.user@example.com',
            ],
        ])
        ->assertJsonMissing(['token']);

    assertAuthenticatedAs($user, 'web');

    // Access /api/me via authenticated session
    withHeaders(['referer' => 'http://localhost:3000'])
        ->getJson('/api/me')
        ->assertSuccessful()
        ->assertJson([
            'id' => $user->id,
            'email' => 'nextjs.user@example.com',
        ]);
});

test('web user can logout and destroy session', function () {
    /** @var User $user */
    $user = User::factory()->create([
        'email' => 'spa.user@example.com',
        'password' => Hash::make('password123'),
    ]);

    actingAs($user, 'web');

    $response = withHeaders(['referer' => 'http://localhost:3000'])
        ->postJson('/api/logout');

    $response->assertSuccessful()
        ->assertJson(['message' => 'Logged out successfully.']);

    assertGuest('web');
});

test('login fails with invalid credentials', function () {
    User::factory()->create([
        'email' => 'valid.user@example.com',
        'password' => Hash::make('correct_password'),
    ]);

    // Wrong password
    postJson('/api/login', [
        'email' => 'valid.user@example.com',
        'password' => 'wrong_password',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);

    // Non-existent email
    postJson('/api/login', [
        'email' => 'nonexistent@example.com',
        'password' => 'some_password',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

test('unauthenticated request to protected route is rejected', function () {
    getJson('/api/me')->assertUnauthorized();
    getJson('/api/user')->assertUnauthorized();
    postJson('/api/logout')->assertUnauthorized();
    putJson('/api/account/password', [])->assertUnauthorized();
});

test('authenticated customer or admin can update their password via account endpoint', function () {
    $customer = User::factory()->create([
        'role' => 'customer',
        'email' => 'customer.pass@example.com',
        'password' => Hash::make('OldPassword1!'),
    ]);

    actingAs($customer)
        ->putJson('/api/account/password', [
            'current_password' => 'WrongPassword!',
            'password' => 'NewPassword2!',
            'password_confirmation' => 'NewPassword2!',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password']);

    actingAs($customer)
        ->putJson('/api/account/password', [
            'current_password' => 'OldPassword1!',
            'password' => 'NewPassword2!',
            'password_confirmation' => 'NewPassword2!',
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Password updated successfully.');

    $customer->refresh();
    expect(Hash::check('NewPassword2!', $customer->password))->toBeTrue();

    $admin = User::factory()->create([
        'role' => 'admin',
        'password' => Hash::make('AdminPass1!'),
    ]);

    actingAs($admin)
        ->putJson('/api/account/password', [
            'current_password' => 'AdminPass1!',
            'password' => 'AdminPass2!',
            'password_confirmation' => 'AdminPass2!',
        ])
        ->assertOk();

    $admin->refresh();
    expect(Hash::check('AdminPass2!', $admin->password))->toBeTrue();
});

test('user registration requires a valid phone number with country code and stores it normalized', function () {
    // Missing phone
    postJson('/api/register', [
        'name' => 'No Phone User',
        'email' => 'nophone@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);

    // Invalid local number (too short / invalid prefix)
    postJson('/api/register', [
        'name' => 'Bad Local Phone User',
        'email' => 'badlocal@example.com',
        'phone' => '091122',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);

    // Ethiopian 09... local format -> accepted and normalized to +251...
    $ethiopiaResponse = postJson('/api/register', [
        'name' => 'Abebe Kebede',
        'email' => 'abebe.eth@example.com',
        'phone' => '0911121314',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertCreated();

    $ethiopiaResponse->assertJsonPath('data.phone', '+251911121314');

    // Too short / invalid digits
    postJson('/api/register', [
        'name' => 'Short Phone User',
        'email' => 'shortphone@example.com',
        'phone' => '+251123',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone']);

    // Valid international phone with formatting -> stored normalized
    $response = postJson('/api/register', [
        'name' => 'Selamawit Bekele',
        'email' => 'selam@example.com',
        'phone' => '+251 911 223 344',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertCreated();

    $response->assertJsonPath('data.phone', '+251911223344');

    $user = User::where('email', 'selam@example.com')->firstOrFail();
    expect($user->phone)->toBe('+251911223344');
});

test('unauthenticated users cannot update profile', function () {
    putJson('/api/account/profile', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'phone' => '+251911121314',
    ])->assertUnauthorized();
});

test('authenticated user can update profile name, email, and normalized phone without escalating role', function () {
    /** @var User $user */
    $user = User::factory()->create([
        'name' => 'Original Name',
        'email' => 'original@example.com',
        'phone' => null,
        'role' => 'customer',
    ]);

    $response = actingAs($user)
        ->putJson('/api/account/profile', [
            'name' => '  Updated Customer  ',
            'email' => 'Updated@Example.com',
            'phone' => '0911223344',
            'role' => 'admin',
        ]);

    $response->assertSuccessful()
        ->assertJson([
            'message' => 'Profile updated successfully.',
            'data' => [
                'id' => $user->id,
                'name' => 'Updated Customer',
                'email' => 'updated@example.com',
                'phone' => '+251911223344',
                'role' => 'customer',
            ],
        ]);

    $user->refresh();
    expect($user->name)->toBe('Updated Customer')
        ->and($user->email)->toBe('updated@example.com')
        ->and($user->phone)->toBe('+251911223344')
        ->and($user->role)->toBe('customer');

    // Keeping same email and clearing phone succeeds
    actingAs($user)
        ->putJson('/api/account/profile', [
            'name' => 'Updated Customer',
            'email' => 'updated@example.com',
            'phone' => '',
        ])
        ->assertSuccessful()
        ->assertJsonPath('data.phone', null);
});

test('profile update validates name, unique email, and phone format', function () {
    $otherUser = User::factory()->create(['email' => 'taken@example.com']);
    /** @var User $user */
    $user = User::factory()->create(['email' => 'me@example.com']);

    actingAs($user)
        ->putJson('/api/account/profile', [
            'name' => 'A',
            'email' => 'taken@example.com',
            'phone' => '12345',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'email', 'phone']);
});
