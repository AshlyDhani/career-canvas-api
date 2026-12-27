<?php

namespace App\Domains\Admin\Models;

use Illuminate\Database\Eloquent\Model;

/** One admin-editable site setting. Read through App\Domains\Admin\Services\SiteSettings. */
class SiteSetting extends Model
{
    protected $fillable = ['key', 'value'];
}
