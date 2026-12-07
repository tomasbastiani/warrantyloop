<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBrand;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Claim extends Model
{
    use BelongsToBrand, HasFactory;

    public const STATUSES = ['submitted', 'in_review', 'approved', 'rejected', 'in_repair', 'ready', 'closed'];

    public const OPEN_STATUSES = ['submitted', 'in_review', 'approved', 'in_repair', 'ready'];

    public const RESOLUTIONS = ['repair', 'replacement', 'refund', 'rejected', 'out_of_warranty_quote'];

    public const STATUS_LABELS = [
        'submitted' => 'Recibido',
        'in_review' => 'En revisión',
        'approved' => 'Aprobado',
        'rejected' => 'Rechazado',
        'in_repair' => 'En reparación',
        'ready' => 'Listo para retirar',
        'closed' => 'Cerrado',
    ];

    protected $fillable = [
        'brand_id', 'number', 'warranty_id', 'buyer_id', 'problem_category_id', 'description',
        'failure_date', 'in_warranty', 'status', 'resolution', 'service_center_id', 'assigned_user_id',
        'first_response_at', 'closed_at',
    ];

    protected $casts = ['brand_id' => 'integer', 'warranty_id' => 'integer', 'buyer_id' => 'integer', 'problem_category_id' => 'integer', 'service_center_id' => 'integer', 'assigned_user_id' => 'integer',
        'failure_date' => 'date:Y-m-d',
        'in_warranty' => 'boolean',
        'first_response_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function warranty(): BelongsTo
    {
        return $this->belongsTo(Warranty::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Buyer::class);
    }

    public function problemCategory(): BelongsTo
    {
        return $this->belongsTo(ProblemCategory::class);
    }

    public function serviceCenter(): BelongsTo
    {
        return $this->belongsTo(ServiceCenter::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'assigned_user_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ClaimAttachment::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ClaimMessage::class);
    }

    public function publicMessages(): HasMany
    {
        return $this->hasMany(ClaimMessage::class)->where('visibility', ClaimMessage::PUBLIC);
    }

    public function history(): HasMany
    {
        return $this->hasMany(ClaimStatusHistory::class);
    }
}
