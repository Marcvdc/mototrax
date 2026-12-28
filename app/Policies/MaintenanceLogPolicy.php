<?php

namespace App\Policies;

use App\Models\MaintenanceLog;
use App\Models\User;

class MaintenanceLogPolicy
{
    public function delete(User $user, MaintenanceLog $maintenanceLog): bool
    {
        return $user->id === $maintenanceLog->user_id;
    }
}
