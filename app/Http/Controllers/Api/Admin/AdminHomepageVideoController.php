<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\HomepageVideoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class AdminHomepageVideoController extends Controller
{
    public function __construct(
        protected HomepageVideoService $homepageVideoService
    ) {}

    /**
     * List all managed homepage video slots.
     */
    public function index(): JsonResponse
    {
        $slots = $this->homepageVideoService->getAll();

        return response()->json([
            'data' => $slots,
            'map' => $slots->keyBy('key'),
        ]);
    }

    /**
     * Upload/replace video, thumbnail image, title, and/or description for a slot.
     */
    public function update(Request $request, string $key): JsonResponse
    {
        $validated = $request->validate([
            'video' => [
                'nullable',
                'file',
                'mimetypes:video/mp4,video/x-m4v,application/mp4,video/webm,video/ogg,video/quicktime,video/x-matroska,video/matroska',
                'max:1048576',
                'required_without_all:staged_video_path,thumbnail,staged_thumbnail_path,title,description',
            ],
            'staged_video_path' => [
                'nullable',
                'string',
                'regex:#^uploads/videos/[a-zA-Z0-9_.-]+$#',
            ],
            'thumbnail' => [
                'nullable',
                'file',
                'image',
                'mimes:jpeg,png,jpg,webp,gif,svg',
                'max:5120',
            ],
            'staged_thumbnail_path' => [
                'nullable',
                'string',
                'regex:#^uploads/(homepage|videos)/[a-zA-Z0-9_.-]+$#',
            ],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $slot = $this->homepageVideoService->updateSlot(
            key: $key,
            videoFile: $request->file('video'),
            thumbnailFile: $request->file('thumbnail'),
            attributes: Arr::only($validated, ['title', 'description', 'staged_video_path', 'staged_thumbnail_path'])
        );

        return response()->json([
            'message' => 'Homepage video updated successfully.',
            'data' => $slot,
        ]);
    }

    /**
     * Remove the uploaded video file from a slot while preserving its thumbnail and copy.
     */
    public function destroyVideo(string $key): JsonResponse
    {
        $slot = $this->homepageVideoService->removeVideo($key);

        return response()->json([
            'message' => 'Homepage video removed successfully.',
            'data' => $slot,
        ]);
    }
}
