<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Business-rule failure with a message meant for the end user (in Spanish).
 */
class DomainException extends RuntimeException
{
    public function __construct(string $message, public int $status = 422, public array $extra = [])
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(array_merge(['message' => $this->getMessage()], $this->extra), $this->status);
    }
}
