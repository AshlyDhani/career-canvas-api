<?php

namespace App\Domains\Candidate\Models;

use App\Domains\Candidate\Enums\DocumentType;
use App\Models\User;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Metadata for a file stored on the private disk (Module 3). The `path`/`disk`
 * are internal and must never be exposed to clients — downloads are streamed
 * through an owner-authorised controller action instead.
 */
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'type',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
    ];

    /**
     * Storage internals are hidden from serialization — clients get a download
     * URL, never the raw disk path.
     *
     * @var list<string>
     */
    protected $hidden = [
        'disk',
        'path',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'size' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function newFactory(): Factory
    {
        return DocumentFactory::new();
    }
}
