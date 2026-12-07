<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Mail\BrandMessageMail;
use App\Models\Brand;
use App\Models\BrandSequence;
use App\Models\Buyer;
use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Models\ClaimMessage;
use App\Models\ClaimStatusHistory;
use App\Models\ProblemCategory;
use App\Models\ServiceCenter;
use App\Models\StaffUser;
use App\Models\UsageEvent;
use App\Models\Warranty;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Claims (SPEC 6.4): creation, role-based state machine, assignment,
 * public/internal messages and buyer notifications.
 */
class ClaimWorkflow
{
    /**
     * Allowed transitions: from => [to => roles that may do it].
     * The owner can do everything in their brand.
     */
    public const TRANSITIONS = [
        'submitted' => ['in_review' => ['owner', 'support']],
        'in_review' => ['approved' => ['owner', 'support'], 'rejected' => ['owner', 'support']],
        'approved' => ['in_repair' => ['owner', 'technician']],
        'in_repair' => ['ready' => ['owner', 'technician']],
        'ready' => ['closed' => ['owner', 'support']],
        'closed' => ['in_review' => ['owner']],
    ];

    /** Transitions that need a resolution and a public message to the buyer. */
    public const NEEDS_RESOLUTION = ['rejected', 'closed'];

    public function __construct(private PhotoProcessor $photos, private BuyerNotifier $notifier)
    {
    }

    /**
     * @param  UploadedFile[]  $photos
     */
    public function create(Buyer $buyer, array $data, array $photos): Claim
    {
        $warranty = Warranty::where('buyer_id', $buyer->id)->find($data['warranty_id']);
        if (! $warranty || ! in_array($warranty->status, [Warranty::STATUS_ACTIVE, Warranty::STATUS_EXPIRED], true)) {
            throw new DomainException('Solo podés hacer reclamos sobre garantías vigentes o vencidas.', 422, ['errors' => ['warranty_id' => ['Garantía no válida para reclamos.']]]);
        }
        $category = ProblemCategory::where('is_active', true)->find($data['problem_category_id']);
        if (! $category) {
            throw new DomainException('Elegí una categoría de problema.', 422, ['errors' => ['problem_category_id' => ['Elegí una categoría de problema.']]]);
        }
        $failure = Carbon::parse($data['failure_date'])->startOfDay();
        if ($failure->gt(Carbon::today())) {
            throw new DomainException('La fecha de falla no puede ser futura.', 422, ['errors' => ['failure_date' => ['La fecha de falla no puede ser futura.']]]);
        }
        if ($failure->lt($warranty->purchase_date)) {
            throw new DomainException('La fecha de falla no puede ser anterior a la compra.', 422, ['errors' => ['failure_date' => ['La fecha de falla no puede ser anterior a la compra.']]]);
        }
        $max = (int) config('warrantyloop.claims.max_photos');
        if (count($photos) < 1 || count($photos) > $max) {
            throw new DomainException("Subí entre 1 y {$max} fotos del problema.", 422, ['errors' => ['photos' => ["Subí entre 1 y {$max} fotos del problema."]]]);
        }

        $inWarranty = $warranty->warranty_end !== null
            && $failure->betweenIncluded($warranty->warranty_start, $warranty->warranty_end);

        // Process photos first (validation errors must not leave a half-created claim).
        $stored = [];
        try {
            foreach ($photos as $photo) {
                $stored[] = $this->photos->store($photo, 'private', "{$buyer->brand_id}/claims/tmp");
            }
        } catch (\Throwable $e) {
            foreach ($stored as $s) {
                Storage::disk('private')->delete($s['path']);
            }
            throw $e;
        }

        $claim = DB::transaction(function () use ($buyer, $warranty, $category, $data, $failure, $inWarranty, $stored) {
            $year = (int) now()->format('Y');
            $seq = BrandSequence::next($buyer->brand_id, 'claim', $year);
            $claim = Claim::create([
                'brand_id' => $buyer->brand_id,
                'number' => sprintf('R-%d-%05d', $year, $seq),
                'warranty_id' => $warranty->id,
                'buyer_id' => $buyer->id,
                'problem_category_id' => $category->id,
                'description' => trim($data['description']),
                'failure_date' => $failure->toDateString(),
                'in_warranty' => $inWarranty,
                'status' => 'submitted',
            ]);
            foreach ($stored as $s) {
                $final = "{$buyer->brand_id}/claims/{$claim->id}/".basename($s['path']);
                Storage::disk('private')->move($s['path'], $final);
                ClaimAttachment::create([
                    'claim_id' => $claim->id, 'uploaded_by_type' => 'buyer', 'uploaded_by_id' => $buyer->id,
                    'path' => $final, 'mime' => $s['mime'], 'size' => $s['size'],
                ]);
            }
            ClaimStatusHistory::create(['claim_id' => $claim->id, 'actor_type' => 'buyer', 'actor_id' => $buyer->id, 'from_status' => null, 'to_status' => 'submitted']);
            UsageEvent::record($buyer->brand_id, 'CLAIM_CREATED', ['claim_id' => $claim->id, 'product_model_id' => $warranty->product_model_id, 'in_warranty' => $inWarranty]);

            return $claim;
        });

        $this->notifier->notify($buyer, 'claim_update', "Recibimos tu reclamo {$claim->number}",
            "Tu reclamo {$claim->number} fue recibido. Te vamos a avisar cada vez que cambie su estado."
            .($inWarranty ? '' : ' Fuera de garantía: la marca puede ofrecerte un presupuesto de reparación.'),
            "/reclamos/{$claim->id}", [], 'Ver mi reclamo');

        $this->notifyStaff($claim);

        return $claim;
    }

    public function canTransition(StaffUser $user, Claim $claim, string $to): bool
    {
        $roles = self::TRANSITIONS[$claim->status][$to] ?? null;
        if (! $roles || ! in_array($user->role, $roles, true)) {
            return false;
        }
        if ($user->isTechnician()) {
            return $claim->service_center_id !== null && $claim->service_center_id === $user->service_center_id;
        }

        return true;
    }

    /** @return string[] statuses this user may move the claim to */
    public function allowedNext(StaffUser $user, Claim $claim): array
    {
        return array_values(array_filter(
            array_keys(self::TRANSITIONS[$claim->status] ?? []),
            fn ($to) => $this->canTransition($user, $claim, $to),
        ));
    }

    public function transition(Claim $claim, StaffUser $user, string $to, ?string $resolution = null, ?string $message = null, ?string $note = null): Claim
    {
        if (! $this->canTransition($user, $claim, $to)) {
            throw new DomainException('No podés pasar este reclamo de "'.Claim::STATUS_LABELS[$claim->status].'" a "'.(Claim::STATUS_LABELS[$to] ?? $to).'".', 403);
        }
        if (in_array($to, self::NEEDS_RESOLUTION, true)) {
            $errors = [];
            if (! $resolution || ! in_array($resolution, Claim::RESOLUTIONS, true)) {
                $errors['resolution'] = ['Indicá la resolución.'];
            }
            if (! $message || trim($message) === '') {
                $errors['message'] = ['Escribí un mensaje para el comprador.'];
            }
            if ($errors) {
                throw new DomainException('Para rechazar o cerrar hace falta la resolución y un mensaje al comprador.', 422, ['errors' => $errors]);
            }
        }

        $from = $claim->status;
        DB::transaction(function () use ($claim, $user, $to, $from, $resolution, $message, $note) {
            $claim->status = $to;
            if ($resolution) {
                $claim->resolution = $resolution;
            }
            if ($to === 'closed') {
                $claim->closed_at = now();
            }
            if ($from === 'closed') {
                $claim->closed_at = null;
            }
            $claim->first_response_at ??= now();
            $claim->save();

            ClaimStatusHistory::create(['claim_id' => $claim->id, 'actor_type' => 'staff', 'actor_id' => $user->id, 'from_status' => $from, 'to_status' => $to, 'note' => $note]);
            if ($message && trim($message) !== '') {
                ClaimMessage::create(['claim_id' => $claim->id, 'author_type' => 'staff', 'author_id' => $user->id, 'body' => trim($message), 'visibility' => ClaimMessage::PUBLIC]);
            }
            if ($to === 'closed') {
                UsageEvent::record($claim->brand_id, 'CLAIM_CLOSED', ['claim_id' => $claim->id, 'resolution' => $claim->resolution]);
            }
        });

        $this->notifyBuyerStatus($claim, $message);

        return $claim;
    }

    public function assign(Claim $claim, StaffUser $user, int $serviceCenterId, ?int $technicianId = null): Claim
    {
        if (! $user->hasRole('owner', 'support')) {
            throw new DomainException('No tenés permiso para asignar reclamos.', 403);
        }
        $center = ServiceCenter::where('is_active', true)->find($serviceCenterId);
        if (! $center) {
            throw new DomainException('Service técnico inválido.', 422, ['errors' => ['service_center_id' => ['Service técnico inválido.']]]);
        }
        if ($technicianId) {
            $tech = StaffUser::where('role', 'technician')->where('is_active', true)->where('service_center_id', $center->id)->find($technicianId);
            if (! $tech) {
                throw new DomainException('El técnico no pertenece a ese service.', 422, ['errors' => ['assigned_user_id' => ['El técnico no pertenece a ese service.']]]);
            }
        }
        $previous = $claim->service_center_id;
        $claim->update(['service_center_id' => $center->id, 'assigned_user_id' => $technicianId]);
        ClaimStatusHistory::create([
            'claim_id' => $claim->id, 'actor_type' => 'staff', 'actor_id' => $user->id,
            'from_status' => $claim->status, 'to_status' => $claim->status, 'note' => "Asignado a {$center->name}",
        ]);

        if ($previous !== $center->id) {
            $this->notifier->notify($claim->buyer()->withoutGlobalScopes()->first(), 'claim_update',
                "Tu reclamo {$claim->number} fue asignado",
                "Tu reclamo {$claim->number} va a ser atendido por {$center->name}".($center->city ? " ({$center->city})" : '').'.',
                "/reclamos/{$claim->id}");
        }

        return $claim;
    }

    public function suggestedServiceCenter(Claim $claim): ?ServiceCenter
    {
        $province = $claim->buyer()->withoutGlobalScopes()->value('province');
        if (! $province) {
            return null;
        }

        return ServiceCenter::where('brand_id', $claim->brand_id)->where('is_active', true)->where('province', $province)->orderBy('id')->first();
    }

    public function addMessage(Claim $claim, Buyer|StaffUser $author, string $body, string $visibility = ClaimMessage::PUBLIC, ?UploadedFile $photo = null): ClaimMessage
    {
        $isBuyer = $author instanceof Buyer;
        if ($isBuyer) {
            $visibility = ClaimMessage::PUBLIC;
            if ($claim->status === 'closed') {
                throw new DomainException('El reclamo está cerrado. Si necesitás algo más, iniciá un reclamo nuevo.');
            }
        }
        $stored = $photo ? $this->photos->store($photo, 'private', "{$claim->brand_id}/claims/{$claim->id}") : null;

        $message = DB::transaction(function () use ($claim, $author, $isBuyer, $body, $visibility, $stored) {
            $message = ClaimMessage::create([
                'claim_id' => $claim->id,
                'author_type' => $isBuyer ? 'buyer' : 'staff',
                'author_id' => $author->id,
                'body' => trim($body),
                'visibility' => $visibility,
            ]);
            if ($stored) {
                ClaimAttachment::create([
                    'claim_id' => $claim->id, 'claim_message_id' => $message->id,
                    'uploaded_by_type' => $isBuyer ? 'buyer' : 'staff', 'uploaded_by_id' => $author->id,
                    'path' => $stored['path'], 'mime' => $stored['mime'], 'size' => $stored['size'],
                ]);
            }
            if (! $isBuyer && $visibility === ClaimMessage::PUBLIC && ! $claim->first_response_at) {
                $claim->update(['first_response_at' => now()]);
            }

            return $message;
        });

        if (! $isBuyer && $visibility === ClaimMessage::PUBLIC) {
            $brandName = Brand::where('id', $claim->brand_id)->value('name');
            $this->notifier->notify($claim->buyer()->withoutGlobalScopes()->first(), 'claim_update',
                "Nueva respuesta en tu reclamo {$claim->number}",
                "{$brandName} respondió tu reclamo {$claim->number}: \"".mb_strimwidth($message->body, 0, 300, '…').'"',
                "/reclamos/{$claim->id}");
        }

        return $message;
    }

    public function addStaffAttachment(Claim $claim, StaffUser $user, UploadedFile $file): ClaimAttachment
    {
        $stored = $this->photos->store($file, 'private', "{$claim->brand_id}/claims/{$claim->id}");

        return ClaimAttachment::create([
            'claim_id' => $claim->id, 'uploaded_by_type' => 'staff', 'uploaded_by_id' => $user->id,
            'path' => $stored['path'], 'mime' => $stored['mime'], 'size' => $stored['size'],
        ]);
    }

    private function notifyBuyerStatus(Claim $claim, ?string $message): void
    {
        $center = $claim->service_center_id ? ServiceCenter::find($claim->service_center_id) : null;
        $n = $claim->number;
        $text = match ($claim->status) {
            'in_review' => "Tu reclamo {$n} está en revisión.",
            'approved' => "Tu reclamo {$n} fue aprobado.".($center ? " Lo atiende {$center->name}." : ''),
            'rejected' => "Tu reclamo {$n} fue rechazado.",
            'in_repair' => "Tu reclamo {$n} está en reparación".($center ? " en {$center->name}" : '').'.',
            'ready' => "Tu producto del reclamo {$n} está listo para retirar".($center ? " en {$center->name}".($center->address ? " ({$center->address}, {$center->city})" : '') : '').'.',
            'closed' => "Tu reclamo {$n} fue cerrado.",
            default => "Tu reclamo {$n} cambió de estado: ".(Claim::STATUS_LABELS[$claim->status] ?? $claim->status).'.',
        };
        $this->notifier->notify(
            $claim->buyer()->withoutGlobalScopes()->first(),
            'claim_update',
            "Reclamo {$n}: ".Claim::STATUS_LABELS[$claim->status],
            $text,
            "/reclamos/{$claim->id}",
            $message ? ['Mensaje: '.$message] : [],
            'Ver mi reclamo',
        );
    }

    private function notifyStaff(Claim $claim): void
    {
        $recipients = StaffUser::withoutGlobalScopes()->where('brand_id', $claim->brand_id)
            ->where('role', 'support')->where('is_active', true)->pluck('email');
        if ($recipients->isEmpty()) {
            $recipients = StaffUser::withoutGlobalScopes()->where('brand_id', $claim->brand_id)
                ->where('role', 'owner')->where('is_active', true)->pluck('email');
        }
        $brand = Brand::find($claim->brand_id);
        $url = rtrim(config('warrantyloop.frontend_url'), '/')."/admin/reclamos/{$claim->id}";
        foreach ($recipients as $email) {
            Mail::to($email)->queue(new BrandMessageMail($brand, "Nuevo reclamo {$claim->number}",
                ["Se recibió el reclamo {$claim->number}".($claim->in_warranty ? '' : ' (fuera de garantía)').'.'], 'Ver en el panel', $url));
        }
    }
}
