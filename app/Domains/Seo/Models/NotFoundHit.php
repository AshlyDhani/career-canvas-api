<?php

namespace App\Domains\Seo\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An address visitors asked for that does not exist, with how often.
 * Written by App\Domains\Seo\Services\NotFoundLog.
 *
 * @property string $path
 * @property int $hits
 * @property ?string $referrer
 */
class NotFoundHit extends Model
{
    protected $table = 'seo_not_found';

    protected $fillable = ['path', 'hits', 'referrer', 'last_seen_at'];

    protected $casts = [
        'hits' => 'integer',
        'last_seen_at' => 'datetime',
    ];
}
