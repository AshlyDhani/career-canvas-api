<?php

namespace App\Domains\Jobs\Models;

use App\Domains\Employer\Models\EmployerProfile;
use App\Domains\Jobs\Support\CompanyName;
use Database\Factories\Jobs\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A company jobs are attributed to (aggregation/attribution record).
 * Owned by Stream A. Distinct from Stream C's `employer_profiles`.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 */
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected $fillable = [
        'slug', 'name', 'logo', 'logo_url', 'logo_bg', 'logo_fg', 'logo_bordered',
        'industry', 'size', 'location', 'website', 'description', 'is_featured',
    ];

    protected $casts = [
        'logo_bordered' => 'boolean',
        'is_featured' => 'boolean',
    ];

    protected static function newFactory(): Factory
    {
        return CompanyFactory::new();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** @return HasMany<Job, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }

    /**
     * Employer accounts that publish under this company: they proved it is
     * theirs (CompanyClaims), or the row was made for them.
     *
     * @return HasMany<EmployerProfile, $this>
     */
    public function employers(): HasMany
    {
        return $this->hasMany(EmployerProfile::class);
    }

    /** @return HasMany<CompanyAlias, $this> */
    public function aliases(): HasMany
    {
        return $this->hasMany(CompanyAlias::class);
    }

    /**
     * The company at this address, or the one a merged company's old address
     * now belongs to.
     */
    public static function findBySlugOrAlias(string $slug): ?self
    {
        if ($slug === '') {
            return null;
        }

        return self::where('slug', $slug)->first()
            ?? CompanyAlias::where('slug', $slug)->first()?->company;
    }

    /**
     * The company a name belongs to, however a source spells it: by its
     * address, an address it had before a merge, or the same name with or
     * without "The", a legal ending or its short name in brackets
     * (CompanyName::key). Null when there is none yet.
     */
    public static function findByName(?string $name): ?self
    {
        $name = CompanyName::clean($name);

        if ($name === '') {
            return null;
        }

        if ($found = self::findBySlugOrAlias(Str::slug($name))) {
            return $found;
        }

        $key = CompanyName::key($name);
        $base = Str::slug($key);

        if ($base === '') {
            return null;
        }

        $found = self::query()
            ->where(fn ($q) => $q->whereIn('slug', [$base, 'the-'.$base])->orWhere('slug', 'like', $base.'-%')->orWhere('slug', 'like', 'the-'.$base.'-%'))
            ->orderBy('id')->limit(50)->get()
            ->first(fn (self $company) => CompanyName::key($company->name) === $key);

        return $found ?? self::findBySlugOrAlias($base);
    }

    /** A page address no company has, and none had before a merge. */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug(Str::limit($name, 120, '')) ?: 'company';
        $slug = $base;
        $n = 2;

        while (self::where('slug', $slug)->exists() || CompanyAlias::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
