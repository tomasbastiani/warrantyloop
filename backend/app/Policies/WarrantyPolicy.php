<?php

namespace App\Policies;

use App\Models\Buyer;
use App\Models\StaffUser;
use App\Models\Warranty;
use Illuminate\Auth\Access\Response;

class WarrantyPolicy
{
    public function view(Buyer|StaffUser $user, Warranty $warranty): Response
    {
        if ($user instanceof Buyer) {
            // 404 instead of 403: a buyer must not learn that someone else's id exists.
            return $warranty->buyer_id === $user->id ? Response::allow() : Response::denyAsNotFound();
        }

        return $warranty->brand_id === $user->brand_id && ! $user->isTechnician()
            ? Response::allow() : Response::denyAsNotFound();
    }
}
