<?php

namespace App\Enum;

enum ListingStatus: string
{
    case Draft = 'draft';
    case PendingPayment = 'pending_payment';
    case PendingReview = 'pending_review';
    case Published = 'published';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Expired = 'expired';
    case Archived = 'archived';
}
