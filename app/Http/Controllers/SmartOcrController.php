<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Ai\SmartOcr;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

final class SmartOcrController extends Controller
{
    public function __invoke(Request $request, SmartOcr $ocr): JsonResponse
    {
        $member = $request->user();
        abort_unless($member instanceof User, 401);
        $request->validate([
            'consent' => ['required', 'accepted'],
            'crop' => [
                'required', 'file', 'max:2048', 'image', 'mimes:jpg,jpeg', 'mimetypes:image/jpeg',
                'extensions:jpg,jpeg', 'dimensions:min_width=320,min_height=320,max_width=1600,max_height=1600',
            ],
        ]);
        $file = $request->file('crop');
        abort_unless($file instanceof UploadedFile, 422);
        $reading = $ocr->read($member, $file);

        return response()->json(['reading' => $reading], 200, ['Cache-Control' => 'private, no-store']);
    }
}
