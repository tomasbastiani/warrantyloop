<?php

namespace App\Models\Concerns;

use App\Models\Brand;
use App\Support\BrandContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToBrand
{
    public static function bootBelongsToBrand(): void
    {
        static::addGlobalScope('brand', function (Builder $builder) {
            $context = app(BrandContext::class);
            if ($context->has()) {
                $builder->where($builder->getModel()->getTable().'.brand_id', $context->id());
            }
        });

        static::creating(function ($model) {
            $context = app(BrandContext::class);
            if (empty($model->brand_id) && $context->has()) {
                $model->brand_id = $context->id();
            }
        });
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
