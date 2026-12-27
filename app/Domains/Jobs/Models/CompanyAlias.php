<?php

namespace App\Domains\Jobs\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The address and name a company had before it was merged into another
 * (CompanyMerger). Its old page forwards to the survivor, and an advert that
 * still carries the old name is filed there too.
 *
 * @property int $company_id
 * @property string $slug
 * @property string|null $name
 */
class CompanyAlias extends Model
{
    protected $fillable = ['company_id', 'slug', 'name'];

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
