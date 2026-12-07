<?php

namespace App\Services;

use App\Models\Warranty;

/**
 * Extension points between modules (kept explicit and synchronous).
 */
class Hooks
{
    public function warrantyActivated(Warranty $warranty): void
    {
        // Loyalty (stage 9) plugs in here.
    }
}
