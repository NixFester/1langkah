<?php

namespace App\Policies;

use App\Models\SiapPartner;
use App\Models\User;
use App\Services\Siap\SiapPartnerTreeService;

class SiapPartnerPolicy
{
    public function __construct(private SiapPartnerTreeService $treeService) {}

    public function view(User $user, SiapPartner $target): bool
    {
        if ($user->canAccessAdmin()) {
            return true;
        }

        $actingPartner = $user->siapPartner;
        if (! $actingPartner) {
            return false;
        }

        if ($actingPartner->id === $target->id) {
            return true;
        }

        return $actingPartner->isDistributor()
            && $this->treeService->isWithinSubtree($actingPartner, $target, true);
    }

    public function createChild(User $user, SiapPartner $parent): bool
    {
        if ($user->canAccessAdmin()) {
            return $parent->isDistributor();
        }

        $actingPartner = $user->siapPartner;
        if (! $actingPartner || ! $actingPartner->isDistributor()) {
            return false;
        }

        return $this->treeService->isWithinSubtree($actingPartner, $parent, true);
    }

    public function transferTokens(User $user, SiapPartner $from, SiapPartner $to): bool
    {
        if ($user->canAccessAdmin()) {
            return $from->isDistributor() && $this->treeService->isWithinSubtree($from, $to, false);
        }

        $actingPartner = $user->siapPartner;
        if (! $actingPartner || $actingPartner->id !== $from->id || ! $from->isDistributor()) {
            return false;
        }

        return $this->treeService->isWithinSubtree($from, $to, false);
    }
}
