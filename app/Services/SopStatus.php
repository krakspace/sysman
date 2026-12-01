<?php

namespace App\Services;

use Illuminate\Support\Str;
use ValueError;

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

    public function label(): string
    {
        return match ($this) {
            self::NeedsRevision => 'REVISION_REQUIRED',
            self::Signed => 'PUBLISHED',
            default => strtoupper(Str::snake($this->name)),
        };
    }

    public static function fromLabel(string $label): self
    {
        foreach (self::cases() as $status) {
            if ($status->label() === $label) {
                return $status;
            }
        }

        throw new ValueError('Status SOP tidak dikenal: '.$label);
    }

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
