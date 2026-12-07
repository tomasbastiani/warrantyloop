<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Brand;
use App\Models\Buyer;
use App\Models\ProductModel;
use App\Models\SerialNumber;
use App\Models\StaffUser;
use App\Models\UsageEvent;
use App\Models\Warranty;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Registration of a product by a buyer (SPEC 6.1) and the review actions on it.
 */
class WarrantyRegistrar
{
    public const FLAG_LATE = 'late_registration';

    public const FLAG_RECEIPT_REUSED = 'receipt_reused';

    public const FLAG_MANUAL = 'manual_review';

    public const FLAG_LABELS = [
        self::FLAG_LATE => 'Registro tardío (fuera de la ventana de registro)',
        self::FLAG_RECEIPT_REUSED => 'Ticket ya usado por otro comprador',
        self::FLAG_MANUAL => 'Aprobación manual configurada',
    ];

    public function __construct(
        private SerialValidator $serials,
        private WarrantyDateCalculator $dates,
        private PhotoProcessor $photos,
        private BuyerNotifier $notifier,
    ) {
    }

    /**
     * @param  array{product_model_id:int, serial:string, purchase_date:string, retailer_name?:?string, retailer_city?:?string}  $data
     */
    public function register(Buyer $buyer, array $data, ?UploadedFile $receipt, string $source = 'web'): Warranty
    {
        $brand = Brand::findOrFail($buyer->brand_id);
        $model = ProductModel::withoutGlobalScopes()->where('brand_id', $brand->id)->where('is_active', true)
            ->where('is_registrable', true)->find($data['product_model_id']);
        if (! $model) {
            throw new DomainException('Este producto no se puede registrar.', 422, ['errors' => ['product_model_id' => ['Este producto no se puede registrar.']]]);
        }

        // 1-2. Normalise and validate the serial.
        $serial = SerialValidator::normalize($data['serial']);
        $check = $this->serials->validate($model, $serial);
        if (! $check['ok']) {
            throw new DomainException($check['error'], 422, ['errors' => ['serial' => [$check['error']]]]);
        }

        // 3. Duplicate.
        $this->assertNotDuplicate($brand, $buyer, $serial);

        // 4. Dates.
        $purchase = Carbon::parse($data['purchase_date'])->startOfDay();
        $today = Carbon::today();
        if ($purchase->gt($today)) {
            throw new DomainException('La fecha de compra no puede ser futura.', 422, ['errors' => ['purchase_date' => ['La fecha de compra no puede ser futura.']]]);
        }
        if ($model->launch_date && $purchase->lt($model->launch_date->copy()->startOfDay())) {
            $msg = 'La fecha de compra es anterior al lanzamiento del producto ('.$model->launch_date->format('d/m/Y').').';
            throw new DomainException($msg, 422, ['errors' => ['purchase_date' => [$msg]]]);
        }
        $flags = [];
        if ($purchase->diffInDays($today) > $brand->registration_window_days) {
            $flags[] = self::FLAG_LATE;
        }

        // 5. Receipt.
        if (! $receipt && $brand->require_receipt) {
            throw new DomainException('Subí una foto del ticket o factura de compra.', 422, ['errors' => ['receipt' => ['Subí una foto del ticket o factura de compra.']]]);
        }
        $stored = $receipt ? $this->photos->store($receipt, 'private', "{$brand->id}/receipts") : null;

        if ($stored && Warranty::withoutGlobalScopes()->where('brand_id', $brand->id)
            ->where('receipt_sha256', $stored['sha256'])->where('buyer_id', '!=', $buyer->id)->exists()) {
            $flags[] = self::FLAG_RECEIPT_REUSED;
        }

        // 6. Decide.
        if (! $flags && ! $brand->auto_approve) {
            $flags[] = self::FLAG_MANUAL;
        }
        $status = $flags ? Warranty::STATUS_PENDING : Warranty::STATUS_ACTIVE;

        try {
            $warranty = DB::transaction(function () use ($brand, $buyer, $model, $check, $serial, $purchase, $data, $stored, $status, $flags, $source) {
                $warranty = new Warranty([
                    'brand_id' => $brand->id,
                    'buyer_id' => $buyer->id,
                    'product_model_id' => $model->id,
                    'serial_number_id' => $check['serial_number']?->id,
                    'serial' => $serial,
                    'purchase_date' => $purchase->toDateString(),
                    'retailer_name' => $data['retailer_name'] ?? null,
                    'retailer_city' => $data['retailer_city'] ?? null,
                    'receipt_path' => $stored['path'] ?? null,
                    'receipt_sha256' => $stored['sha256'] ?? null,
                    'status' => $status,
                    'warranty_start' => $purchase->toDateString(),
                    'registered_at' => now(),
                    'source' => $source,
                    'review_flags' => $flags ?: null,
                ]);
                $this->dates->apply($warranty);
                $warranty->save();

                if ($status === Warranty::STATUS_ACTIVE) {
                    $this->onActivated($warranty);
                }

                return $warranty;
            });
        } catch (QueryException $e) {
            // Unique (brand_id, serial_lock) hit by a concurrent registration.
            if ($stored) {
                Storage::disk('private')->delete($stored['path']);
            }
            if (str_contains(strtolower($e->getMessage()), 'unique')) {
                $this->duplicate($brand, $buyer, $serial);
            }
            throw $e;
        }

        if ($status === Warranty::STATUS_ACTIVE) {
            $this->sendActivatedMail($warranty);
        } else {
            $this->notifier->notify($buyer, null, 'Recibimos tu registro',
                "Tu registro del {$model->name} (serie {$serial}) está en revisión. Te avisamos por mail cuando esté listo.",
                "/garantias/{$warranty->id}");
        }

        return $warranty->fresh(['productModel', 'extensions']);
    }

    public function approve(Warranty $warranty, StaffUser $reviewer): Warranty
    {
        if ($warranty->status !== Warranty::STATUS_PENDING) {
            throw new DomainException('Solo se pueden aprobar registros en revisión.');
        }
        try {
            DB::transaction(function () use ($warranty, $reviewer) {
                $warranty->status = Warranty::STATUS_ACTIVE;
                $warranty->reviewed_by = $reviewer->id;
                $warranty->reviewed_at = now();
                $this->dates->apply($warranty);
                $warranty->save();
                $this->onActivated($warranty);
                UsageEvent::record($warranty->brand_id, 'WARRANTY_APPROVED', ['warranty_id' => $warranty->id, 'staff_id' => $reviewer->id]);
            });
        } catch (QueryException $e) {
            throw new DomainException('Ya hay otra garantía vigente para este número de serie.');
        }
        $this->sendActivatedMail($warranty);

        return $warranty;
    }

    public function reject(Warranty $warranty, StaffUser $reviewer, string $reason): Warranty
    {
        if ($warranty->status !== Warranty::STATUS_PENDING) {
            throw new DomainException('Solo se pueden rechazar registros en revisión.');
        }
        $warranty->update([
            'status' => Warranty::STATUS_REJECTED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ]);
        UsageEvent::record($warranty->brand_id, 'WARRANTY_REJECTED', ['warranty_id' => $warranty->id, 'staff_id' => $reviewer->id]);

        $model = $warranty->productModel()->withoutGlobalScopes()->first();
        $this->notifier->notify($warranty->buyer()->withoutGlobalScopes()->first(), 'claim_update',
            'No pudimos aprobar tu registro',
            "El registro del {$model->name} (serie {$warranty->serial}) fue rechazado. Motivo: {$reason}",
            "/garantias/{$warranty->id}");

        return $warranty;
    }

    /**
     * Adds months to a warranty and recomputes warranty_end. An expired
     * warranty whose new end is today or later becomes active again.
     */
    public function addExtension(Warranty $warranty, int $months, string $source, ?StaffUser $actor = null, ?string $reference = null, ?string $notes = null): Warranty
    {
        if (! in_array($warranty->status, [Warranty::STATUS_ACTIVE, Warranty::STATUS_EXPIRED], true)) {
            throw new DomainException('Solo se pueden extender garantías activas o vencidas.');
        }
        if ($months < 1) {
            throw new DomainException('La extensión debe ser de al menos 1 mes.');
        }
        try {
            DB::transaction(function () use ($warranty, $months, $source, $actor, $reference, $notes) {
                $warranty->extensions()->create([
                    'months' => $months, 'source' => $source, 'reference' => $reference,
                    'created_by' => $actor?->id, 'notes' => $notes,
                ]);
                $this->dates->apply($warranty);
                if ($warranty->status === Warranty::STATUS_EXPIRED && $warranty->warranty_end->gte(Carbon::today())) {
                    $warranty->status = Warranty::STATUS_ACTIVE;
                }
                $warranty->save();
            });
        } catch (QueryException $e) {
            throw new DomainException('Ya hay otra garantía vigente para este número de serie.');
        }

        $model = ProductModel::withoutGlobalScopes()->find($warranty->product_model_id);
        $buyer = Buyer::withoutGlobalScopes()->find($warranty->buyer_id);
        if ($buyer && $model) {
            $this->notifier->notify($buyer, null, 'Extendimos tu garantía',
                "La garantía de tu {$model->name} (serie {$warranty->serial}) ahora vence el ".$warranty->warranty_end->format('d/m/Y').'.',
                "/garantias/{$warranty->id}");
        }

        return $warranty;
    }

    public function void(Warranty $warranty, StaffUser $actor, ?string $reason = null): Warranty
    {
        if (! in_array($warranty->status, [Warranty::STATUS_ACTIVE, Warranty::STATUS_PENDING, Warranty::STATUS_EXPIRED], true)) {
            throw new DomainException('Esta garantía no se puede anular.');
        }
        DB::transaction(function () use ($warranty, $actor, $reason) {
            $warranty->update([
                'status' => Warranty::STATUS_VOIDED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ]);
            if ($warranty->serial_number_id) {
                SerialNumber::where('id', $warranty->serial_number_id)
                    ->where('status', SerialNumber::STATUS_REGISTERED)
                    ->update(['status' => SerialNumber::STATUS_AVAILABLE]);
            }
        });

        return $warranty;
    }

    /** Side effects of a warranty becoming active (inside the transaction). */
    private function onActivated(Warranty $warranty): void
    {
        if ($warranty->serial_number_id) {
            SerialNumber::withoutGlobalScopes()->where('id', $warranty->serial_number_id)
                ->update(['status' => SerialNumber::STATUS_REGISTERED]);
        }
        UsageEvent::record($warranty->brand_id, 'WARRANTY_REGISTERED', [
            'warranty_id' => $warranty->id,
            'product_model_id' => $warranty->product_model_id,
            'source' => $warranty->source,
        ]);
        app(Hooks::class)->warrantyActivated($warranty);
    }

    private function sendActivatedMail(Warranty $warranty): void
    {
        $brand = Brand::find($warranty->brand_id);
        $model = $warranty->productModel()->withoutGlobalScopes()->first();
        $end = $warranty->warranty_end->format('d/m/Y');
        $extra = array_filter([
            $brand->warranty_terms_text ? "Condiciones de garantía:\n".$brand->warranty_terms_text : null,
        ]);
        $this->notifier->notify(
            $warranty->buyer()->withoutGlobalScopes()->first(),
            null,
            'Tu garantía está activa',
            "Registraste tu {$model->name} (serie {$warranty->serial}). Tu garantía vence el {$end}.",
            "/garantias/{$warranty->id}",
            $extra,
            'Ver mi garantía',
        );
    }

    private function assertNotDuplicate(Brand $brand, Buyer $buyer, string $serial): void
    {
        $exists = Warranty::withoutGlobalScopes()->where('brand_id', $brand->id)->where('serial', $serial)
            ->whereIn('status', Warranty::CURRENT_STATUSES)->exists();
        if ($exists) {
            $this->duplicate($brand, $buyer, $serial);
        }
    }

    private function duplicate(Brand $brand, Buyer $buyer, string $serial): void
    {
        UsageEvent::record($brand->id, 'REGISTRATION_DUPLICATE_ATTEMPT', ['buyer_id' => $buyer->id, 'serial' => $serial]);
        $msg = 'Este producto ya fue registrado. Si creés que es un error, contactá a soporte';

        throw new DomainException($msg, 409, [
            'errors' => ['serial' => [$msg]],
            'support' => ['email' => $brand->support_email, 'phone' => $brand->support_phone, 'website' => $brand->website],
        ]);
    }
}
