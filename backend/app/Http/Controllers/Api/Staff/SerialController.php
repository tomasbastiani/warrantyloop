<?php

namespace App\Http\Controllers\Api\Staff;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\SerialNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SerialController extends Controller
{
    public function update(Request $request, SerialNumber $serial): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([SerialNumber::STATUS_AVAILABLE, SerialNumber::STATUS_BLOCKED])],
        ]);
        if ($serial->status === SerialNumber::STATUS_REGISTERED) {
            throw new DomainException('Este serie ya está registrado por un comprador. Para anularlo, anulá su garantía.');
        }
        $serial->update($data);

        return response()->json($serial);
    }
}
