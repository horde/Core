<?php

declare(strict_types=1);

namespace Horde\Core\Service;

enum ServiceTargetOwnership: string
{
    case Organization = 'organization';
    case OrganizationApproved = 'organization_approved';
    case UserSupplied = 'user_supplied';
}
