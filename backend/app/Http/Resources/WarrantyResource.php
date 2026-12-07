<?php

namespace App\Http\Resources;

use App\Services\WarrantyRegistrar;
use Illuminate\Http\Resources\Json\JsonResource;

class WarrantyResource extends JsonResource
{
    /** Set to true for staff responses (adds review/buyer data). */
    public static bool $forStaff = false;

    public function toArray($request): array
    {
        $model = $this->whenLoaded('productModel');
        $total = null;
        if ($this->warranty_start && $this->warranty_end) {
            $total = max(1, $this->warranty_start->diffInDays($this->warranty_end) + 1);
        }

        $data = [
            'id' => $this->id,
            'status' => $this->status,
            'serial' => $this->serial,
            'purchase_date' => $this->purchase_date?->toDateString(),
            'retailer_name' => $this->retailer_name,
            'retailer_city' => $this->retailer_city,
            'warranty_start' => $this->warranty_start?->toDateString(),
            'warranty_end' => $this->warranty_end?->toDateString(),
            'days_remaining' => $this->daysRemaining(),
            'total_days' => $total,
            'registered_at' => $this->registered_at?->toIso8601String(),
            'source' => $this->source,
            'has_receipt' => $this->hasReceipt(),
            'rejection_reason' => $this->rejection_reason,
            'product_model' => $model ? [
                'id' => $model->id,
                'sku' => $model->sku,
                'name' => $model->name,
                'category' => $model->category,
                'image_url' => $model->image_url,
                'warranty_months' => $model->warranty_months,
            ] : null,
            'extensions' => $this->whenLoaded('extensions', fn () => $this->extensions->map(fn ($e) => [
                'id' => $e->id, 'months' => $e->months, 'source' => $e->source, 'reference' => $e->reference,
                'notes' => self::$forStaff ? $e->notes : null, 'created_at' => $e->created_at?->toIso8601String(),
            ])),
            'claims' => $this->whenLoaded('claims', fn () => $this->claims->map(fn ($c) => [
                'id' => $c->id, 'number' => $c->number, 'status' => $c->status, 'created_at' => $c->created_at?->toIso8601String(),
            ])),
            'recall_notices' => $this->whenLoaded('recallNotices', fn () => $this->recallNotices->map(fn ($n) => [
                'id' => $n->id,
                'acknowledged_at' => $n->acknowledged_at?->toIso8601String(),
                'resolved_at' => $n->resolved_at?->toIso8601String(),
                'recall' => $n->recall ? [
                    'id' => $n->recall->id, 'title' => $n->recall->title, 'severity' => $n->recall->severity,
                    'description' => $n->recall->description, 'instructions' => $n->recall->instructions, 'status' => $n->recall->status,
                ] : null,
            ])),
        ];

        if (self::$forStaff) {
            $data['review_flags'] = collect($this->review_flags ?? [])->map(fn ($f) => [
                'code' => $f, 'label' => WarrantyRegistrar::FLAG_LABELS[$f] ?? $f,
            ])->values();
            $data['reviewed_at'] = $this->reviewed_at?->toIso8601String();
            $data['reviewer'] = $this->whenLoaded('reviewer', fn () => $this->reviewer?->only('id', 'name'));
            $data['buyer'] = $this->whenLoaded('buyer', fn () => $this->buyer ? [
                'id' => $this->buyer->id, 'name' => $this->buyer->name, 'email' => $this->buyer->email,
                'province' => $this->buyer->province, 'city' => $this->buyer->city,
            ] : null);
            $data['serial_number'] = $this->whenLoaded('serialNumber', fn () => $this->serialNumber?->only('id', 'batch', 'manufactured_at', 'status'));
        }

        return $data;
    }
}
