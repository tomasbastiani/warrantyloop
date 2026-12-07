<?php

namespace App\Support;

/**
 * Holds the brand of the current request (set from the authenticated staff
 * user or buyer, or from the public brand slug). Brand-owned models are
 * filtered by it through the BelongsToBrand global scope.
 */
class BrandContext
{
    private ?int $brandId = null;

    public function set(?int $brandId): void
    {
        $this->brandId = $brandId;
    }

    public function id(): ?int
    {
        return $this->brandId;
    }

    public function has(): bool
    {
        return $this->brandId !== null;
    }

    public function clear(): void
    {
        $this->brandId = null;
    }
}
