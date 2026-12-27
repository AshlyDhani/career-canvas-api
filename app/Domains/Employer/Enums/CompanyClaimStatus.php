<?php

namespace App\Domains\Employer\Enums;

/**
 * Where an employer's request to be linked to an already listed company
 * stands (see CompanyClaims).
 */
enum CompanyClaimStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
