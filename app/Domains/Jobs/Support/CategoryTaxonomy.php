<?php

namespace App\Domains\Jobs\Support;

use Illuminate\Support\Str;

/**
 * The fixed list of job categories. Every listing belongs to exactly one of
 * these; nothing else may create a category (see CategoryClassifier, which
 * decides where a job goes, and `jobs:recategorize`, which enforces it).
 *
 * Order here is display order (categories.position).
 */
final class CategoryTaxonomy
{
    public const TECHNOLOGY = 'technology';

    public const HOSPITALITY = 'hospitality-tourism';

    public const INTERNSHIPS = 'internships-graduate';

    /** The catch-all for anything no rule can place. */
    public const FALLBACK = 'general-other';

    private const CATEGORIES = [
        ['slug' => 'technology', 'name' => 'Technology', 'blurb' => 'Software, data, IT support and cyber security'],
        ['slug' => 'accounting-finance', 'name' => 'Accounting & Finance', 'blurb' => 'Accounts, audit, tax and financial management'],
        ['slug' => 'banking-insurance', 'name' => 'Banking & Insurance', 'blurb' => 'Banks, microfinance, investments and insurance'],
        ['slug' => 'administration-office', 'name' => 'Administration & Office', 'blurb' => 'Admin, reception, clerical and secretarial work'],
        ['slug' => 'sales-marketing', 'name' => 'Sales & Marketing', 'blurb' => 'Sales, business development, brand and digital marketing'],
        ['slug' => 'customer-service', 'name' => 'Customer Service', 'blurb' => 'Customer support, call centre and client success'],
        ['slug' => 'human-resources', 'name' => 'Human Resources', 'blurb' => 'HR, recruitment, payroll and training'],
        ['slug' => 'education-teaching', 'name' => 'Education & Teaching', 'blurb' => 'Teachers, lecturers, tutors and school leadership'],
        ['slug' => 'healthcare-medical', 'name' => 'Healthcare & Medical', 'blurb' => 'Nurses, doctors, pharmacy, laboratory and care work'],
        ['slug' => 'engineering', 'name' => 'Engineering', 'blurb' => 'Civil, mechanical, electrical and process engineering'],
        ['slug' => 'mining', 'name' => 'Mining', 'blurb' => 'Mines, metallurgy, geology and mineral processing'],
        ['slug' => 'agriculture', 'name' => 'Agriculture', 'blurb' => 'Farming, agronomy, livestock and horticulture'],
        ['slug' => 'construction-property', 'name' => 'Construction & Property', 'blurb' => 'Building, surveying, real estate and infrastructure'],
        ['slug' => 'manufacturing', 'name' => 'Manufacturing', 'blurb' => 'Production, plant operations and quality control'],
        ['slug' => 'transport-logistics', 'name' => 'Transport & Logistics', 'blurb' => 'Drivers, procurement, warehousing and supply chain'],
        ['slug' => 'hospitality-tourism', 'name' => 'Hospitality & Tourism', 'blurb' => 'Hotels, restaurants, travel and cruise ship crew'],
        ['slug' => 'ngo-development', 'name' => 'NGO & Development', 'blurb' => 'Programmes, monitoring and evaluation, social services'],
        ['slug' => 'legal', 'name' => 'Legal', 'blurb' => 'Lawyers, legal officers and compliance'],
        ['slug' => 'media-design', 'name' => 'Media & Design', 'blurb' => 'Graphic design, content, communications and PR'],
        ['slug' => 'security', 'name' => 'Security', 'blurb' => 'Guards, security officers and loss control'],
        ['slug' => 'management-executive', 'name' => 'Management & Executive', 'blurb' => 'General management, operations and senior leadership'],
        ['slug' => 'retail', 'name' => 'Retail', 'blurb' => 'Shop staff, cashiers and merchandisers'],
        ['slug' => 'skilled-trades', 'name' => 'Skilled Trades', 'blurb' => 'Electricians, mechanics, welders and technicians'],
        ['slug' => 'internships-graduate', 'name' => 'Internships & Graduate', 'blurb' => 'Attachments, internships, graduate trainees and scholarships'],
        ['slug' => 'general-other', 'name' => 'General & Other', 'blurb' => 'General work and roles that fit nowhere else'],
    ];

    /**
     * Labels in circulation before the taxonomy was fixed (the employer form,
     * old category slugs in URLs and saved filters) that are not a taxonomy
     * name or slug themselves. Keys are Str::slug() of the label.
     */
    private const ALIASES = [
        'information-technology' => 'technology',
        'it' => 'technology',
        'ict' => 'technology',
        'finance' => 'accounting-finance',
        'accounting' => 'accounting-finance',
        'banking' => 'banking-insurance',
        'insurance' => 'banking-insurance',
        'admin' => 'administration-office',
        'administration' => 'administration-office',
        'sales' => 'sales-marketing',
        'marketing' => 'sales-marketing',
        'marketing-sales' => 'sales-marketing',
        'hr' => 'human-resources',
        'education' => 'education-teaching',
        'education-training' => 'education-teaching',
        'healthcare' => 'healthcare-medical',
        'construction' => 'construction-property',
        'construction-engineering' => 'engineering',
        'manufacturing-production' => 'manufacturing',
        'logistics-supply-chain' => 'transport-logistics',
        'logistics' => 'transport-logistics',
        'transport' => 'transport-logistics',
        'tourism-travel' => 'hospitality-tourism',
        'hospitality' => 'hospitality-tourism',
        'cruise-maritime' => 'hospitality-tourism',
        'cruise' => 'hospitality-tourism',
        'retail-hospitality' => 'retail',
        'ngo' => 'ngo-development',
        'media' => 'media-design',
        'design' => 'media-design',
        'management' => 'management-executive',
        'executive' => 'management-executive',
        'operations' => 'management-executive',
        'internships' => 'internships-graduate',
        'graduate-trainee' => 'internships-graduate',
        'other' => 'general-other',
        'general' => 'general-other',
    ];

    /**
     * The categories in display order.
     *
     * @return list<array{slug: string, name: string, blurb: string}>
     */
    public static function all(): array
    {
        return self::CATEGORIES;
    }

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_column(self::CATEGORIES, 'slug');
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::CATEGORIES, 'name');
    }

    public static function has(string $slug): bool
    {
        return in_array($slug, self::slugs(), true);
    }

    /**
     * @return array{slug: string, name: string, blurb: string}|null
     */
    public static function find(string $slug): ?array
    {
        foreach (self::CATEGORIES as $category) {
            if ($category['slug'] === $slug) {
                return $category;
            }
        }

        return null;
    }

    /**
     * The taxonomy slug a label refers to: a slug, a name, a known alias or any
     * source label the classifier recognises ("ICT & Computer", "Accountancy /
     * Finance", an old category slug). Null when the label means nothing to us.
     */
    public static function resolve(?string $label): ?string
    {
        $label = trim((string) $label);
        if ($label === '') {
            return null;
        }

        $slug = Str::slug(html_entity_decode($label));

        if (self::has($slug)) {
            return $slug;
        }

        return self::ALIASES[$slug] ?? CategoryClassifier::fromSourceLabel($label);
    }

    /** Display name for a slug, name or legacy label; null when unknown. */
    public static function nameFor(?string $label): ?string
    {
        $slug = self::resolve($label);

        return $slug === null ? null : self::find($slug)['name'];
    }
}
