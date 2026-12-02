<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaStreamController extends Controller
{
    /**
     * Stream a local uploaded video with full HTTP Range (206 Partial Content) support
     * so browsers can buffer, seek, and play the complete video smoothly at normal speed.
     */
    public function streamVideo(Request $request, string $filename): StreamedResponse
    {
        if (! preg_match('/^[a-zA-Z0-9_.-]+$/', $filename)) {
            abort(404);
        }

        $path = public_path('uploads/videos/'.basename($filename));
        if (! File::exists($path) || ! File::isFile($path)) {
            abort(404);
        }

        $fileSize = (int) filesize($path);
        $mimeType = mime_content_type($path) ?: 'video/mp4';

        $start = 0;
        $end = max(0, $fileSize - 1);
        $status = 200;

        $rangeHeader = $request->header('Range');
        if (is_string($rangeHeader) && preg_match('/bytes=(\d*)-(\d*)/i', $rangeHeader, $matches)) {
            $rangeStart = $matches[1] !== '' ? (int) $matches[1] : null;
            $rangeEnd = $matches[2] !== '' ? (int) $matches[2] : null;

            if ($rangeStart === null && $rangeEnd !== null) {
                $start = max(0, $fileSize - $rangeEnd);
                $end = max(0, $fileSize - 1);
            } else {
                $start = $rangeStart ?? 0;
                $end = $rangeEnd !== null ? min($rangeEnd, $fileSize - 1) : max(0, $fileSize - 1);
            }

            if ($start > $end || $start >= $fileSize) {
                return response()->stream(function (): void {}, 416, [
                    'Content-Range' => "bytes */{$fileSize}",
                ]);
            }

            $status = 206;
        }

        $length = $end - $start + 1;

        $headers = [
            'Content-Type' => $mimeType,
            'Content-Length' => (string) $length,
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'public, max-age=31536000',
        ];

        if ($status === 206) {
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$fileSize}";
        }

        return response()->stream(function () use ($path, $start, $length): void {
            if (function_exists('set_time_limit')) {
                set_time_limit(0);
            }

            $handle = fopen($path, 'rb');
            if ($handle === false) {
                return;
            }

            try {
                if ($start > 0) {
                    fseek($handle, $start);
                }

                $remaining = $length;
                $bufferSize = 1024 * 1024; // 1MB chunks

                while ($remaining > 0 && ! feof($handle)) {
                    $readBytes = min($bufferSize, $remaining);
                    $data = fread($handle, $readBytes);
                    if ($data === false || $data === '') {
                        break;
                    }
                    echo $data;
                    flush();
                    $remaining -= strlen($data);
                }
            } finally {
                fclose($handle);
            }
        }, $status, $headers);
    }
}
