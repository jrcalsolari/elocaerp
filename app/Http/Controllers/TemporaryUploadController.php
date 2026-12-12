<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Storage\TemporaryObjectTransfer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TemporaryUploadController extends Controller
{
    public function store(Request $request, TemporaryObjectTransfer $transfer): JsonResponse
    {
        $max = max(1, (int) config('filesystems.temporary_upload_max_bytes', 512000 * 1024));

        $data = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'content_type' => ['nullable', 'string', 'max:120'],
            'bytes' => ['required', 'integer', 'min:1', 'max:'.$max],
        ]);

        return response()->json($transfer->presignUpload(
            $data['filename'],
            (string) ($data['content_type'] ?? 'application/octet-stream'),
        ));
    }
}
