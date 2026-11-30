<?php

namespace App;

enum SopReviewStatus: int
{
    case Pending = 10;
    case Approved = 20;
    case Revision = 30;
    case Rejected = 40;

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Belum diputuskan',
            self::Approved => 'Disetujui',
            self::Revision => 'Perlu revisi',
            self::Rejected => 'Ditolak',
        };
    }
}
