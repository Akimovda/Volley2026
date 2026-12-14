<?php

namespace App\Observers;

use App\Models\EventTeamMember;
use App\Services\MinorLevelHoldService;

/** Участник команды подтвердился/вышел — подростки с неподтверждённым уровнем (MinorLevelHoldService). */
class EventTeamMemberObserver
{
    public function created(EventTeamMember $m): void
    {
        app(MinorLevelHoldService::class)->onTeamMember($m);
    }

    public function updated(EventTeamMember $m): void
    {
        if ($m->wasChanged('confirmation_status')) {
            app(MinorLevelHoldService::class)->onTeamMember($m);
        }
    }

    public function deleted(EventTeamMember $m): void
    {
        app(MinorLevelHoldService::class)->onTeamMemberRemoved($m);
    }
}
