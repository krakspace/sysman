<?php

namespace App\Services\Sop;

enum SopReviewStatus: int
{
    case Pending = 10;
    case Approved = 20;
    case Revision = 30;
    case Rejected = 40;

}
