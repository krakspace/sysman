<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    use HasFactory;
    use HasUuids;

    public const BUILT_IN_NAMES = [...User::ADMIN_ROLES, 'Drafter', 'Reviewer', 'Establisher', 'Viewer'];

    protected $primaryKey = 'uuid';

    protected $keyType = 'string';

    public $incrementing = false;

    public function canBeRenamed(): bool
    {
        return $this->guard_name === 'web' && ! in_array($this->name, self::BUILT_IN_NAMES, true);
    }
}
