<?php

namespace App\Policies;

use App\Models\Buyer;
use App\Models\Claim;
use App\Models\StaffUser;
use Illuminate\Auth\Access\Response;

class ClaimPolicy
{
    public function view(Buyer|StaffUser $user, Claim $claim): Response
    {
        if ($user instanceof Buyer) {
            return $claim->buyer_id === $user->id ? Response::allow() : Response::denyAsNotFound();
        }
        if ($claim->brand_id !== $user->brand_id) {
            return Response::denyAsNotFound();
        }
        if ($user->isTechnician()) {
            // Technicians only see claims assigned to their service center.
            return $claim->service_center_id !== null && $claim->service_center_id === $user->service_center_id
                ? Response::allow() : Response::denyAsNotFound();
        }

        return Response::allow();
    }

    public function assign(StaffUser $user, Claim $claim): bool
    {
        return $user->hasRole('owner', 'support') && $claim->brand_id === $user->brand_id;
    }
}
