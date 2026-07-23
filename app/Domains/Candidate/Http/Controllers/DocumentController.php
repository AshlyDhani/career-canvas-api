<?php

namespace App\Domains\Candidate\Http\Controllers;

use App\Domains\Candidate\Enums\DocumentType;
use App\Domains\Candidate\Http\Requests\StoreDocumentRequest;
use App\Domains\Candidate\Http\Resources\DocumentResource;
use App\Domains\Candidate\Models\Document;
use App\Domains\Shared\Http\Controllers\Controller;
use App\Domains\Shared\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Document storage (Module 3). Files live on the PRIVATE `local` disk
 * (storage/app/private); the binary is only ever streamed back to its owner.
 */
class DocumentController extends Controller
{
    private const DISK = 'local';

    /**
     * GET /api/candidate/documents
     */
    public function index(Request $request): JsonResponse
    {
        $documents = Document::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return ApiResponse::success(DocumentResource::collection($documents));
    }

    /**
     * POST /api/candidate/documents — upload to the private disk.
     */
    public function store(StoreDocumentRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $userId = $request->user()->id;

        // Namespaced by user so paths never collide and stay easy to purge.
        $path = $file->store("candidate/{$userId}/documents", self::DISK);

        $document = Document::create([
            'user_id' => $userId,
            'type' => $request->validated()['type'] ?? DocumentType::CvUpload->value,
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
        ]);

        return ApiResponse::success(new DocumentResource($document), status: 201);
    }

    /**
     * GET /api/candidate/documents/{document}/download — owner-only stream.
     */
    public function download(Request $request, Document $document): StreamedResponse
    {
        abort_unless($document->user_id === $request->user()->id, 404);

        $disk = Storage::disk($document->disk);
        abort_unless($disk->exists($document->path), 404);

        return $disk->download($document->path, $document->original_name);
    }

    /**
     * DELETE /api/candidate/documents/{document}
     */
    public function destroy(Request $request, Document $document): JsonResponse
    {
        abort_unless($document->user_id === $request->user()->id, 404);

        Storage::disk($document->disk)->delete($document->path);
        $document->delete();

        return ApiResponse::success(['message' => 'Document deleted.']);
    }
}
