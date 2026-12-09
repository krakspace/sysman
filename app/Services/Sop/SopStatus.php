<?php

namespace App\Services\Sop;

use Illuminate\Support\Str;

enum SopStatus: int
{
    case Draft = 1;
    case InReview = 2;
    case NeedsRevision = 3;
    case Rejected = 4;
    case Approved = 5;
    case Signed = 6;
    case Superseded = 7;
    case Expired = 8;
    case Revoked = 9;
    case Archived = 10;

    /** @return array<string, int> */
    public static function browserCodes(): array
    {
        $codes = [];
        foreach (self::cases() as $status) {
            $codes[Str::snake($status->name)] = $status->value;
        }

        return $codes;
    }
}
