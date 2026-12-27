<?php

namespace App\Domains\Employer\Http\Controllers;

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Company logo and job flyer uploads. Returns a URL the profile/post then stores. */
class UploadController extends Controller
{
    /** POST /api/employer/uploads  (multipart: kind=logo|flyer, file) */
    public function store(Request $request): JsonResponse
    {
        // A new employer picks a logo while filling in the company form, before
        // the profile exists: those files go in a folder of the account's own.
        $profile = EmployerProfile::where('user_id', $request->user()->id)->first();
        $folder = $profile ? (string) $profile->id : 'u'.$request->user()->id;

        $kind = $request->input('kind');
        $request->validate(['kind' => ['required', Rule::in(['logo', 'flyer'])]]);

        // SVG is deliberately excluded: it can carry script.
        $request->validate($kind === 'logo'
            ? ['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.config('employer.max_logo_kb')]]
            : ['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:'.config('employer.max_flyer_kb')]]);

        $file = $request->file('file');
        // Extension from the sniffed content, never from the client's filename.
        $ext = $file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension();
        $name = Str::lower(Str::random(32)).'.'.$ext;

        $path = $file->storeAs("employers/{$folder}/{$kind}", $name, 'public');

        return ApiResponse::success([
            'url' => Storage::disk('public')->url($path),
            'kind' => $kind,
            'type' => $ext === 'pdf' ? 'pdf' : 'image',
        ], status: 201);
    }
}
