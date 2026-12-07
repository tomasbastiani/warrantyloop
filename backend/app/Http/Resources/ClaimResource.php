<?php

namespace App\Http\Resources;

use App\Models\Brand;
use App\Models\Claim;
use App\Models\ClaimMessage;
use App\Models\StaffUser;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Claim payload. For buyers ($forStaff = false) internal messages are never
 * included and staff authors are shown as the brand.
 */
class ClaimResource extends JsonResource
{
    public static bool $forStaff = false;

    /** @var array<string, mixed> extra keys for the staff detail */
    public array $extra = [];

    public function toArray($request): array
    {
        $staff = self::$forStaff;
        $brandName = $this->relationLoaded('messages') || $this->relationLoaded('history')
            ? Brand::where('id', $this->brand_id)->value('name') : null;
        $staffNames = [];
        if ($this->relationLoaded('messages') || $this->relationLoaded('history')) {
            $ids = collect($this->relationLoaded('messages') ? $this->messages->where('author_type', 'staff')->pluck('author_id') : [])
                ->merge($this->relationLoaded('history') ? $this->history->where('actor_type', 'staff')->pluck('actor_id') : [])
                ->filter()->unique();
            $staffNames = $ids->isEmpty() ? [] : StaffUser::withoutGlobalScopes()->whereIn('id', $ids)->pluck('name', 'id')->all();
        }

        $warranty = $this->whenLoaded('warranty');

        return array_merge([
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'status_label' => Claim::STATUS_LABELS[$this->status] ?? $this->status,
            'resolution' => $this->resolution,
            'description' => $this->description,
            'failure_date' => $this->failure_date?->toDateString(),
            'in_warranty' => $this->in_warranty,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'first_response_at' => $this->first_response_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'problem_category' => $this->whenLoaded('problemCategory', fn () => $this->problemCategory?->only('id', 'label')),
            'service_center' => $this->whenLoaded('serviceCenter', fn () => $this->serviceCenter?->only('id', 'name', 'address', 'city', 'province', 'phone')),
            'assigned_user' => $staff ? $this->whenLoaded('assignedUser', fn () => $this->assignedUser?->only('id', 'name')) : null,
            'warranty' => $warranty ? [
                'id' => $warranty->id,
                'serial' => $warranty->serial,
                'status' => $warranty->status,
                'purchase_date' => $warranty->purchase_date?->toDateString(),
                'warranty_start' => $warranty->warranty_start?->toDateString(),
                'warranty_end' => $warranty->warranty_end?->toDateString(),
                'has_receipt' => $warranty->hasReceipt(),
                'product_model' => $warranty->relationLoaded('productModel') && $warranty->productModel
                    ? $warranty->productModel->only('id', 'sku', 'name', 'image_url') : null,
            ] : null,
            'buyer' => $staff ? $this->whenLoaded('buyer', fn () => $this->buyer ? $this->buyer->only('id', 'name', 'email', 'phone', 'province', 'city') : null) : null,
            'attachments' => $this->whenLoaded('attachments', fn () => $this->attachments
                ->filter(fn ($a) => $staff || $this->attachmentVisibleToBuyer($a))
                ->map(fn ($a) => [
                    'id' => $a->id, 'mime' => $a->mime, 'size' => $a->size, 'uploaded_by_type' => $a->uploaded_by_type,
                    'claim_message_id' => $a->claim_message_id, 'created_at' => $a->created_at?->toIso8601String(),
                ])->values()),
            'messages' => $this->whenLoaded('messages', fn () => $this->messages
                ->filter(fn ($m) => $staff || $m->visibility === ClaimMessage::PUBLIC)
                ->sortBy('id')
                ->map(fn ($m) => [
                    'id' => $m->id,
                    'author_type' => $m->author_type,
                    'author_name' => $m->author_type === 'buyer'
                        ? ($staff ? ($this->buyer->name ?? 'Comprador') : 'Vos')
                        : ($staff ? ($staffNames[$m->author_id] ?? 'Personal') : $brandName),
                    'body' => $m->body,
                    'visibility' => $staff ? $m->visibility : ClaimMessage::PUBLIC,
                    'created_at' => $m->created_at?->toIso8601String(),
                ])->values()),
            'history' => $this->whenLoaded('history', fn () => $this->history->sortBy('id')->map(fn ($h) => [
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'actor_type' => $h->actor_type,
                'actor_name' => $staff && $h->actor_type === 'staff' ? ($staffNames[$h->actor_id] ?? null) : null,
                'note' => $staff ? $h->note : null,
                'created_at' => $h->created_at?->toIso8601String(),
            ])->values()),
        ], $this->extra);
    }

    private function attachmentVisibleToBuyer($attachment): bool
    {
        if (! $attachment->claim_message_id) {
            return true;
        }
        $message = $this->messages->firstWhere('id', $attachment->claim_message_id);

        return $message && $message->visibility === ClaimMessage::PUBLIC;
    }
}
