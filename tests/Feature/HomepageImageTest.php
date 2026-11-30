<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

uses(RefreshDatabase::class);

function makeHomepageTestImage(string $name, string $ext = 'jpg'): UploadedFile
{
    if (function_exists('imagecreatetruecolor')) {
        return UploadedFile::fake()->image($name, 600, 400);
    }

    if ($ext === 'png') {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    $jpg = base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=');

    return UploadedFile::fake()->createWithContent($name, $jpg);
}

test('public homepage images endpoint returns hero and department default slots', function () {
    $response = getJson('/api/homepage-images');

    $response->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'key',
                    'section',
                    'label',
                    'image_path',
                    'default_image_path',
                    'alt_text',
                    'eyebrow',
                    'title',
                    'subtitle',
                    'primary_cta_label',
                    'secondary_cta_label',
                    'url',
                    'is_custom',
                    'has_custom_content',
                ],
            ],
            'map' => ['hero', 'department_skincare', 'department_perfumes', 'department_intimates'],
        ]);

    expect($response->json('map.hero.is_custom'))->toBeFalse();
    expect($response->json('map.hero.has_custom_content'))->toBeFalse();
    expect($response->json('map.hero.title'))->toContain('TIMELESS BEAUTY');
    expect($response->json('map.department_skincare.title'))->toBe('SKINCARE & COSMETICS');
});

test('guests and non-admin customers cannot manage homepage images', function () {
    getJson('/api/admin/homepage-images')->assertUnauthorized();
    postJson('/api/admin/homepage-images/hero', ['alt_text' => 'Unauthorized'])->assertUnauthorized();
    deleteJson('/api/admin/homepage-images/hero')->assertUnauthorized();

    $customer = User::factory()->createOne(['role' => 'customer']);

    actingAs($customer)->getJson('/api/admin/homepage-images')->assertForbidden();
    actingAs($customer)->postJson('/api/admin/homepage-images/hero', ['alt_text' => 'Forbidden'])->assertForbidden();
    actingAs($customer)->deleteJson('/api/admin/homepage-images/hero')->assertForbidden();
});

test('admin can upload, replace, update alt text, and reset hero and department images', function () {
    $admin = User::factory()->createOne(['role' => 'admin']);
    $uploadedPaths = [];

    try {
        // 1. Reject invalid file and empty payload
        actingAs($admin)
            ->postJson('/api/admin/homepage-images/hero', [])
            ->assertUnprocessable();

        $invalidFile = UploadedFile::fake()->create('script.txt', 10, 'text/plain');
        actingAs($admin)
            ->postJson('/api/admin/homepage-images/hero', ['image' => $invalidFile])
            ->assertUnprocessable();

        // 2. Upload hero image
        $heroFile1 = makeHomepageTestImage('hero-banner-1.jpg', 'jpg');
        $heroUpload1 = actingAs($admin)->postJson('/api/admin/homepage-images/hero', [
            'image' => $heroFile1,
            'alt_text' => 'Updated Luxury Hero Banner',
        ]);

        $heroUpload1->assertOk()
            ->assertJsonPath('data.key', 'hero')
            ->assertJsonPath('data.alt_text', 'Updated Luxury Hero Banner')
            ->assertJsonPath('data.is_custom', true);

        $heroPath1 = $heroUpload1->json('data.image_path');
        $uploadedPaths[] = $heroPath1;

        expect($heroPath1)->toStartWith('uploads/homepage/');
        expect(File::exists(public_path($heroPath1)))->toBeTrue();

        // Public storefront reflects updated hero image immediately
        $publicAfterHero = getJson('/api/homepage-images')->assertOk();
        expect($publicAfterHero->json('map.hero.image_path'))->toBe($heroPath1);
        expect($publicAfterHero->json('map.hero.alt_text'))->toBe('Updated Luxury Hero Banner');

        // 3. Replace hero image and ensure previous local file is cleaned up
        $heroFile2 = makeHomepageTestImage('hero-banner-2.png', 'png');
        $heroUpload2 = actingAs($admin)->postJson('/api/admin/homepage-images/hero', [
            'image' => $heroFile2,
        ])->assertOk();

        $heroPath2 = $heroUpload2->json('data.image_path');
        $uploadedPaths[] = $heroPath2;

        expect($heroPath2)->not->toBe($heroPath1);
        expect(File::exists(public_path($heroPath1)))->toBeFalse();
        expect(File::exists(public_path($heroPath2)))->toBeTrue();

        // 4. Upload a department image and update overlay texts without replacing image
        $deptFile = makeHomepageTestImage('skincare-dept.jpg', 'jpg');
        $deptUpload = actingAs($admin)->postJson('/api/admin/homepage-images/department_skincare', [
            'image' => $deptFile,
        ])->assertOk();

        $deptPath = $deptUpload->json('data.image_path');
        $uploadedPaths[] = $deptPath;
        expect(File::exists(public_path($deptPath)))->toBeTrue();

        actingAs($admin)->postJson('/api/admin/homepage-images/department_skincare', [
            'alt_text' => 'Custom Botanical Skincare Banner',
            'eyebrow' => 'NEW SEASON GLOW',
            'title' => 'BOTANICAL SKINCARE',
            'subtitle' => 'Freshly harvested serums and barrier-repair cremes.',
        ])->assertOk()
            ->assertJsonPath('data.image_path', $deptPath)
            ->assertJsonPath('data.alt_text', 'Custom Botanical Skincare Banner')
            ->assertJsonPath('data.eyebrow', 'NEW SEASON GLOW')
            ->assertJsonPath('data.title', 'BOTANICAL SKINCARE')
            ->assertJsonPath('data.has_custom_content', true);

        // Update hero copy only (no file upload) and verify it resets cleanly too
        actingAs($admin)->postJson('/api/admin/homepage-images/hero', [
            'eyebrow' => 'AUTUMN EDIT',
            'title' => "GLOW WITH\nBOTANICAL LUXURY",
            'primary_cta_label' => 'Shop New Arrivals',
            'secondary_cta_label' => 'Watch Film',
        ])->assertOk()
            ->assertJsonPath('data.has_custom_content', true);

        // 5. Reset hero slot back to default and confirm physical file cleanup + text reset
        $resetHero = actingAs($admin)
            ->deleteJson('/api/admin/homepage-images/hero')
            ->assertOk()
            ->assertJsonPath('data.is_custom', false)
            ->assertJsonPath('data.has_custom_content', false)
            ->assertJsonPath('data.eyebrow', 'Pure Botanical Science • Crafted For Every Woman')
            ->assertJsonPath('data.primary_cta_label', 'Explore Beauty Collection');

        expect(File::exists(public_path($heroPath2)))->toBeFalse();
        expect($resetHero->json('data.image_path'))->toBe($resetHero->json('data.default_image_path'));

        // Public endpoint reflects reset hero + retained custom department image & text
        $publicFinal = getJson('/api/homepage-images')->assertOk();
        expect($publicFinal->json('map.hero.is_custom'))->toBeFalse();
        expect($publicFinal->json('map.department_skincare.image_path'))->toBe($deptPath);
        expect($publicFinal->json('map.department_skincare.title'))->toBe('BOTANICAL SKINCARE');

        // 6. Unknown slot returns 404
        actingAs($admin)
            ->postJson('/api/admin/homepage-images/non_existent_slot', ['alt_text' => 'Nope'])
            ->assertNotFound();
    } finally {
        foreach ($uploadedPaths as $path) {
            if ($path && File::exists(public_path($path))) {
                File::delete(public_path($path));
            }
        }
    }
});
