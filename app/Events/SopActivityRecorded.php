<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class SopActivityRecorded implements ShouldDispatchAfterCommit
{
    /** @param list<string> $recipientUserIds */
    public function __construct(
        public readonly int $eventId,
        public readonly string $action,
        public readonly string $versionId,
        public readonly array $recipientUserIds,
    ) {}
}
