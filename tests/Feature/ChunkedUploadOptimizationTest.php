<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withHeaders;

uses(RefreshDatabase::class);

test('guest and non-admin users cannot access chunked upload endpoints', function () {
    postJson('/api/admin/uploads/init', [
        'filename' => 'lookbook.mp4',
        'mime_type' => 'video/mp4',
        'total_size' => 1024,
        'total_chunks' => 1,
        'kind' => 'video',
    ])->assertStatus(401);

    $customer = User::factory()->create(['role' => 'customer']);

    actingAs($customer)
        ->postJson('/api/admin/uploads/init', [
            'filename' => 'lookbook.mp4',
            'mime_type' => 'video/mp4',
            'total_size' => 1024,
            'total_chunks' => 1,
            'kind' => 'video',
        ])
        ->assertStatus(403);
});

test('admin can upload a multi-chunk video, save it locally, and bind it to homepage video slot', function () {
    config(['services.imagekit.private_key' => null]);

    $admin = User::factory()->create(['role' => 'admin']);

    // Minimal valid WebM EBML header recognized as video/webm by finfo, split into 3 chunks
    $rawVideo = hex2bin('1a45dfa39f4286810142f7810142f2810442f381084282847765626d4287810242858102').str_repeat('A', 60);
    $chunkParts = str_split($rawVideo, 32);

    $initResponse = actingAs($admin)->postJson('/api/admin/uploads/init', [
        'filename' => 'large-lookbook.webm',
        'mime_type' => 'video/webm',
        'total_size' => strlen($rawVideo),
        'total_chunks' => count($chunkParts),
        'kind' => 'video',
        'sub_directory' => 'videos',
    ]);

    $initResponse->assertStatus(201);
    $uploadId = $initResponse->json('data.upload_id');
    expect($uploadId)->not->toBeEmpty();

    foreach ($chunkParts as $index => $bytes) {
        $tmpChunk = tempnam(sys_get_temp_dir(), 'chunk_');
        file_put_contents($tmpChunk, $bytes);

        $chunkFile = new UploadedFile($tmpChunk, "part_{$index}.bin", 'application/octet-stream', null, true);

        actingAs($admin)
            ->post('/api/admin/uploads/'.$uploadId.'/chunk', [
                'chunk_index' => $index,
                'chunk' => $chunkFile,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.chunk_index', $index);
    }

    $completeResponse = actingAs($admin)
        ->postJson('/api/admin/uploads/'.$uploadId.'/complete');

    $completeResponse->assertStatus(200);
    $storedPath = $completeResponse->json('data.path');

    expect($storedPath)->toStartWith('uploads/videos/');
    expect(File::exists(public_path($storedPath)))->toBeTrue();
    expect(file_get_contents(public_path($storedPath)))->toBe($rawVideo);

    // Bind the staged local path to the homepage video slot
    $bindResponse = actingAs($admin)
        ->postJson('/api/admin/homepage-videos/lookbook', [
            'staged_video_path' => $storedPath,
            'title' => '4K Atelier Film',
        ]);

    $bindResponse->assertStatus(200)
        ->assertJsonPath('data.video_path', $storedPath)
        ->assertJsonPath('data.has_video', true);

    assertDatabaseHas('homepage_videos', [
        'key' => 'lookbook',
        'video_path' => $storedPath,
        'title' => '4K Atelier Film',
    ]);

    File::delete(public_path($storedPath));
});

test('imagekit optimization uploads temporarily, downloads compressed asset locally, and immediately deletes cloud copy', function () {
    config([
        'services.imagekit.private_key' => 'test_private_key_123',
        'services.imagekit.url_endpoint' => 'https://ik.imagekit.io/quickblog123/wendeCosmotic',
        'services.imagekit.temp_folder' => '/wendeCosmotic/_tmp_optimize',
    ]);

    Http::fake([
        'https://upload.imagekit.io/api/v1/files/upload' => Http::response([
            'fileId' => 'ik_temp_file_999',
            'url' => 'https://ik.imagekit.io/quickblog123/wendeCosmotic/_tmp_optimize/sample.png',
        ], 200),
        'https://ik.imagekit.io/quickblog123/wendeCosmotic/_tmp_optimize/sample.png*' => Http::response(
            'OPTIMIZED_WEBP_BINARY_DATA',
            200,
            ['Content-Type' => 'image/webp']
        ),
        'https://api.imagekit.io/v1/files/ik_temp_file_999' => Http::response([], 204),
    ]);

    $admin = User::factory()->create(['role' => 'admin']);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $fakeImage = UploadedFile::fake()->createWithContent('hero-large.png', $png);

    $response = actingAs($admin)->post('/api/admin/homepage-images/hero', [
        'image' => $fakeImage,
        'title' => 'Optimized Hero Banner',
    ]);

    $response->assertStatus(200);
    $storedPath = $response->json('data.image_path');

    expect($storedPath)->toStartWith('uploads/homepage/');
    expect($storedPath)->toEndWith('.webp');
    expect(File::exists(public_path($storedPath)))->toBeTrue();
    expect(file_get_contents(public_path($storedPath)))->toBe('OPTIMIZED_WEBP_BINARY_DATA');

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://upload.imagekit.io/api/v1/files/upload');

    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && str_contains($request->url(), 'tr=f-webp,q-82,w-1920,c-at_max'));

    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && $request->url() === 'https://api.imagekit.io/v1/files/ik_temp_file_999');

    File::delete(public_path($storedPath));
});

test('video chunked upload init rejects videos larger than 1GB', function () {
    $admin = User::factory()->create(['role' => 'admin']);

    $response = actingAs($admin)->postJson('/api/admin/uploads/init', [
        'filename' => 'too-large.mp4',
        'mime_type' => 'video/mp4',
        'total_size' => (1024 * 1024 * 1024) + 1,
        'total_chunks' => 103,
        'kind' => 'video',
        'sub_directory' => 'videos',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['total_size']);
});

test('media stream endpoint supports HTTP Range 206 partial content for full video playback', function () {
    $dir = public_path('uploads/videos');
    if (! File::isDirectory($dir)) {
        File::makeDirectory($dir, 0755, true, true);
    }

    $filename = 'test_range_stream_'.uniqid().'.mp4';
    $path = $dir.DIRECTORY_SEPARATOR.$filename;
    $content = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    file_put_contents($path, $content);

    try {
        $fullRes = get('/api/media/videos/'.$filename);
        $fullRes->assertStatus(200)
            ->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Content-Length', (string) strlen($content));
        expect($fullRes->streamedContent())->toBe($content);

        $rangeRes = withHeaders(['Range' => 'bytes=10-19'])
            ->get('/api/media/videos/'.$filename);
        $rangeRes->assertStatus(206)
            ->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Content-Range', 'bytes 10-19/'.strlen($content))
            ->assertHeader('Content-Length', '10');
        expect($rangeRes->streamedContent())->toBe('ABCDEFGHIJ');
    } finally {
        File::delete($path);
    }
});
