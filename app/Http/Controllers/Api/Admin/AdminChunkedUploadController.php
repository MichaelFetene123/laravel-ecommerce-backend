<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\ChunkedUploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminChunkedUploadController extends Controller
{
    public function __construct(
        protected ChunkedUploadService $chunkedUploadService
    ) {}

    /**
     * Start a new chunked upload session for large images or videos.
     */
    public function init(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', 'max:100'],
            'total_size' => ['required', 'integer', 'min:1'],
            'total_chunks' => ['required', 'integer', 'min:1'],
            'kind' => ['required', 'in:image,video'],
            'sub_directory' => ['nullable', 'in:homepage,videos,products'],
        ]);

        $defaultSubDir = $validated['kind'] === 'video' ? 'videos' : 'homepage';

        $result = $this->chunkedUploadService->init(
            filename: $validated['filename'],
            mimeType: $validated['mime_type'],
            totalSize: (int) $validated['total_size'],
            totalChunks: (int) $validated['total_chunks'],
            kind: $validated['kind'],
            subDirectory: $validated['sub_directory'] ?? $defaultSubDir
        );

        return response()->json([
            'data' => $result,
        ], 201);
    }

    /**
     * Receive and persist a single chunk for an active upload session.
     */
    public function chunk(Request $request, string $uploadId): JsonResponse
    {
        set_time_limit(0);

        $validated = $request->validate([
            'chunk_index' => ['required', 'integer', 'min:0'],
            'chunk' => ['required', 'file', 'max:20480'],
        ]);

        $result = $this->chunkedUploadService->storeChunk(
            uploadId: $uploadId,
            chunkIndex: (int) $validated['chunk_index'],
            chunk: $request->file('chunk')
        );

        return response()->json([
            'data' => $result,
        ]);
    }

    /**
     * Assemble chunks, optimize via ImageKit, and save locally under public/uploads/.
     */
    public function complete(string $uploadId): JsonResponse
    {
        set_time_limit(0);

        $result = $this->chunkedUploadService->complete($uploadId);

        return response()->json([
            'message' => 'File uploaded and optimized successfully.',
            'data' => $result,
        ]);
    }
}
