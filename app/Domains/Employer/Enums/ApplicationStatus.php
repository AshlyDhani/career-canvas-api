<?php

namespace App\Domains\Employer\Enums;

/**
 * The hiring pipeline an application moves through:
 * new → reviewed → shortlisted → interview → offer → hired, or rejected at any
 * point. `withdrawn` is the candidate pulling out themselves.
 */
enum ApplicationStatus: string
{
    case New = 'new';
    case Reviewed = 'reviewed';
    case Shortlisted = 'shortlisted';
    case Interview = 'interview';
    case Offer = 'offer';
    case Hired = 'hired';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::New => 'New',
            self::Reviewed => 'Reviewed',
            self::Shortlisted => 'Shortlisted',
            self::Interview => 'Interview',
            self::Offer => 'Offer made',
            self::Hired => 'Hired',
            self::Rejected => 'Not selected',
            self::Withdrawn => 'Withdrawn',
        };
    }

    /**
     * value => label, in pipeline order.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * The stages an employer can move an application to (not `withdrawn`).
     *
     * @return array<string, string>
     */
    public static function employerOptions(): array
    {
        return array_diff_key(self::options(), [self::Withdrawn->value => true]);
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Shortlisted, self::Interview => 'warning',
            self::Offer, self::Hired => 'success',
            self::Rejected => 'danger',
            self::Reviewed, self::Withdrawn => 'gray',
        };
    }

    /** Still in play: not hired, rejected or withdrawn. */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Hired, self::Rejected, self::Withdrawn], true);
    }

    /**
     * Read a status typed in a spreadsheet ("Short listed", "REJECTED",
     * "Not selected"). Null when it is not recognisable.
     */
    public static function fromLabel(?string $label): ?self
    {
        $squash = fn (?string $value): string => strtolower(preg_replace('/[^a-z]/i', '', (string) $value) ?? '');
        $key = $squash($label);

        if ($key === '') {
            return null;
        }

        foreach (self::cases() as $case) {
            if ($key === $case->value || $key === $squash($case->label())) {
                return $case;
            }
        }

        return match ($key) {
            'shortlist' => self::Shortlisted,
            'interviewing', 'interviewed' => self::Interview,
            'offered' => self::Offer,
            'reject', 'declined', 'unsuccessful', 'regret' => self::Rejected,
            'hire', 'placed', 'appointed' => self::Hired,
            'review', 'screened', 'screening' => self::Reviewed,
            'applied', 'received' => self::New,
            default => null,
        };
    }
}
