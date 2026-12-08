<?php

declare(strict_types=1);

namespace App\Infrastructure\Sau;

/**
 * Which call failed. The same HTTP status means different things on different endpoints
 * (403 is "quota used up" on AI drafts and "access denied" elsewhere), so errors are mapped per call.
 */
enum SauOperation
{
    case VerifyToken;
    case ListLocations;
    case ListSites;
    case ListReviews;
    case GetReview;
    case DraftAiReply;
    case PostReply;
    case DeleteReply;
}
