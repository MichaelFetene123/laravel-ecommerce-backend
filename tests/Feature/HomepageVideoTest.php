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

function makeHomepageVideoThumb(string $name): UploadedFile
{
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

    return UploadedFile::fake()->createWithContent($name, $png);
}

function makeFakeVideo(string $name): UploadedFile
{
    // Minimal valid WebM EBML header recognized as video/webm by finfo
    $webmHeader = hex2bin('1a45dfa39f4286810142f7810142f2810442f381084282847765626d4287810242858102');

    return UploadedFile::fake()->createWithContent($name, $webmHeader);
}

test('public homepage videos endpoint returns default lookbook slot', function () {
    $response = getJson('/api/homepage-videos');

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'key',
                    'label',
                    'title',
                    'description',
                    'video_path',
                    'thumbnail_path',
                    'default_thumbnail_path',
                    'video_url',
                    'thumbnail_url',
                    'has_video',
                ],
            ],
            'map' => ['lookbook'],
        ]);

    expect($response->json('map.lookbook.has_video'))->toBeFalse();
    expect($response->json('map.lookbook.thumbnail_path'))->toBe('uploads/homepage/lookbook-banner.jpg');
});

test('guests and non-admin customers cannot manage homepage videos', function () {
    getJson('/api/admin/homepage-videos')->assertUnauthorized();
    postJson('/api/admin/homepage-videos/lookbook', ['title' => 'Unauthorized'])->assertUnauthorized();
    deleteJson('/api/admin/homepage-videos/lookbook')->assertUnauthorized();

    $customer = User::factory()->createOne(['role' => 'customer']);

    actingAs($customer)->getJson('/api/admin/homepage-videos')->assertForbidden();
    actingAs($customer)->postJson('/api/admin/homepage-videos/lookbook', ['title' => 'Forbidden'])->assertForbidden();
    actingAs($customer)->deleteJson('/api/admin/homepage-videos/lookbook')->assertForbidden();
});

test('admin can upload, replace, update text, and remove homepage video and thumbnail', function () {
    $admin = User::factory()->createOne(['role' => 'admin']);
    $createdFiles = [];

    try {
        // 1. Reject empty payload & invalid video file
        actingAs($admin)->postJson('/api/admin/homepage-videos/lookbook', [])->assertUnprocessable();

        $invalidVideo = UploadedFile::fake()->create('malware.txt', 10, 'text/plain');
        actingAs($admin)
            ->postJson('/api/admin/homepage-videos/lookbook', ['video' => $invalidVideo])
            ->assertUnprocessable();

        // 2. Upload video, thumbnail, title, and description
        $video1 = makeFakeVideo('beauty-story-1.webm');
        $thumb1 = makeHomepageVideoThumb('thumb-1.png');

        $upload1 = actingAs($admin)->postJson('/api/admin/homepage-videos/lookbook', [
            'video' => $video1,
            'thumbnail' => $thumb1,
            'title' => 'Botanical Essence Film',
            'description' => 'Behind the scenes in our botanical fragrance atelier.',
        ])->assertOk()
            ->assertJsonPath('data.key', 'lookbook')
            ->assertJsonPath('data.title', 'Botanical Essence Film')
            ->assertJsonPath('data.description', 'Behind the scenes in our botanical fragrance atelier.')
            ->assertJsonPath('data.has_video', true);

        $videoPath1 = $upload1->json('data.video_path');
        $thumbPath1 = $upload1->json('data.thumbnail_path');
        $createdFiles[] = $videoPath1;
        $createdFiles[] = $thumbPath1;

        expect($videoPath1)->toStartWith('uploads/videos/');
        expect($thumbPath1)->toStartWith('uploads/homepage/');
        expect(File::exists(public_path($videoPath1)))->toBeTrue();
        expect(File::exists(public_path($thumbPath1)))->toBeTrue();

        // Public storefront endpoint reflects uploaded video and thumbnail immediately
        $publicRes = getJson('/api/homepage-videos')->assertOk();
        expect($publicRes->json('map.lookbook.video_path'))->toBe($videoPath1);
        expect($publicRes->json('map.lookbook.thumbnail_path'))->toBe($thumbPath1);
        expect($publicRes->json('map.lookbook.title'))->toBe('Botanical Essence Film');

        // 3. Replace video & thumbnail and ensure old files are cleaned up
        $video2 = makeFakeVideo('beauty-story-2.webm');
        $thumb2 = makeHomepageVideoThumb('thumb-2.png');

        $upload2 = actingAs($admin)->postJson('/api/admin/homepage-videos/lookbook', [
            'video' => $video2,
            'thumbnail' => $thumb2,
        ])->assertOk();

        $videoPath2 = $upload2->json('data.video_path');
        $thumbPath2 = $upload2->json('data.thumbnail_path');
        $createdFiles[] = $videoPath2;
        $createdFiles[] = $thumbPath2;

        expect(File::exists(public_path($videoPath1)))->toBeFalse();
        expect(File::exists(public_path($thumbPath1)))->toBeFalse();
        expect(File::exists(public_path($videoPath2)))->toBeTrue();
        expect(File::exists(public_path($thumbPath2)))->toBeTrue();

        // 4. Remove uploaded video file and verify cleanup
        actingAs($admin)
            ->deleteJson('/api/admin/homepage-videos/lookbook')
            ->assertOk()
            ->assertJsonPath('data.has_video', false)
            ->assertJsonPath('data.video_path', null);

        expect(File::exists(public_path($videoPath2)))->toBeFalse();
    } finally {
        foreach ($createdFiles as $path) {
            if ($path && File::exists(public_path($path))) {
                File::delete(public_path($path));
            }
        }
    }
});
