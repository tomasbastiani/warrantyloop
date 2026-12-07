<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\BrandSequence;
use App\Models\Buyer;
use App\Models\BuyerInboxMessage;
use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Models\ClaimMessage;
use App\Models\ClaimStatusHistory;
use App\Models\PointsLedgerEntry;
use App\Models\ProblemCategory;
use App\Models\ProductModel;
use App\Models\Recall;
use App\Models\RecallNotice;
use App\Models\Reward;
use App\Models\SerialNumber;
use App\Models\ServiceCenter;
use App\Models\StaffUser;
use App\Models\UsageEvent;
use App\Models\Warranty;
use App\Models\WarrantyExtension;
use App\Services\BrandProvisioner;
use App\Services\PointsLedger;
use App\Services\RecallService;
use App\Services\WarrantyDateCalculator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Fictitious demo data (brands, people, serials and @example.com mails).
 * Dates are relative to the day the seeder runs. Local credentials only.
 */
class DemoSeeder extends Seeder
{
    private const FIRST = ['Ana', 'Bruno', 'Carla', 'Diego', 'Elena', 'Facundo', 'Gabriela', 'Hernán', 'Inés', 'Joaquín', 'Karina', 'Lautaro',
        'Micaela', 'Nicolás', 'Olivia', 'Pablo', 'Romina', 'Santiago', 'Tamara', 'Ulises', 'Valentina', 'Walter', 'Ximena', 'Yamila', 'Zoe',
        'Agustín', 'Belén', 'Camila', 'Damián', 'Florencia', 'Gonzalo', 'Julieta', 'Lucas', 'Martina', 'Matías', 'Paula', 'Rodrigo', 'Sol'];

    private const LAST = ['Acosta', 'Benítez', 'Cabrera', 'Domínguez', 'Escobar', 'Ferreyra', 'Giménez', 'Herrera', 'Ibarra', 'Juárez', 'Ledesma',
        'Medina', 'Navarro', 'Ojeda', 'Pereyra', 'Quiroga', 'Ríos', 'Sosa', 'Toledo', 'Urquiza', 'Vera', 'Villalba', 'Zárate', 'Molina', 'Correa'];

    /** province => [weight, cities] */
    private const PROVINCES = [
        'Buenos Aires' => [30, ['La Plata', 'Mar del Plata', 'Bahía Blanca', 'Quilmes', 'Pilar']],
        'Ciudad Autónoma de Buenos Aires' => [20, ['CABA']],
        'Córdoba' => [18, ['Córdoba', 'Villa María', 'Río Cuarto']],
        'Santa Fe' => [14, ['Rosario', 'Santa Fe', 'Rafaela']],
        'Mendoza' => [7, ['Mendoza', 'San Rafael']],
        'Tucumán' => [4, ['San Miguel de Tucumán']],
        'Neuquén' => [3, ['Neuquén']],
        'Salta' => [2, ['Salta']],
        'Chubut' => [2, ['Comodoro Rivadavia', 'Trelew']],
    ];

    private const STORES = ['Ferretería El Tornillo', 'Corralón Los Andes', 'Casa Ejemplo Herramientas', 'Ferretería La Esquina', 'Tienda Online Ficticia'];

    private Carbon $today;

    private WarrantyDateCalculator $dates;

    private int $receiptSeq = 0;

    public function run(): void
    {
        mt_srand(2026);
        $this->today = Carbon::today();
        $this->dates = app(WarrantyDateCalculator::class);
        $provisioner = app(BrandProvisioner::class);

        ['brand' => $brand] = $provisioner->create([
            'name' => 'Herramientas Fuego Austral',
            'slug' => 'fuego-austral',
            'primary_color' => '#C2410C',
            'support_email' => 'soporte@fuegoaustral.example.com',
            'support_phone' => '0800-555-0101',
            'website' => 'https://fuegoaustral.example.com',
            'extension_offer_text' => 'Extendé tu garantía 12 meses más con el plan Fuego Austral Plus.',
            'extension_offer_url' => 'https://fuegoaustral.example.com/extension',
        ], ['name' => 'Valeria Owner', 'email' => 'owner@demo.test', 'password' => 'password']);
        $this->cleanFiles($brand);

        $centers = $this->serviceCenters($brand);
        $support = StaffUser::create(['brand_id' => $brand->id, 'name' => 'Sofía Soporte', 'email' => 'soporte@demo.test', 'password' => 'password', 'role' => 'support']);
        $techCba = StaffUser::create(['brand_id' => $brand->id, 'name' => 'Martín Técnico Córdoba', 'email' => 'tecnico.cordoba@demo.test', 'password' => 'password', 'role' => 'technician', 'service_center_id' => $centers['Córdoba']->id]);
        $techCaba = StaffUser::create(['brand_id' => $brand->id, 'name' => 'Lucía Técnica CABA', 'email' => 'tecnico.caba@demo.test', 'password' => 'password', 'role' => 'technician', 'service_center_id' => $centers['CABA']->id]);

        $models = $this->models($brand);
        $recallBatch = $this->serials($brand, $models);
        $buyers = $this->buyers($brand, 200);
        $warranties = $this->warranties($brand, $models, $buyers, 255);
        $demo = $this->demoBuyer($brand, $models, $recallBatch);
        $this->claims($brand, $warranties, $centers, $support, ['Córdoba' => $techCba, 'CABA' => $techCaba], $demo);
        $this->recalls($brand, $models, $recallBatch, $demo);
        $this->loyalty($brand);

        // Second brand to check isolation.
        ['brand' => $other] = $provisioner->create([
            'name' => 'Electro Ejemplo',
            'slug' => 'electro-ejemplo',
            'primary_color' => '#1D4ED8',
            'support_email' => 'ayuda@electroejemplo.example.com',
        ], ['name' => 'Owner Electro', 'email' => 'owner@electro.test', 'password' => 'password']);
        $this->cleanFiles($other);
        ServiceCenter::create(['brand_id' => $other->id, 'name' => 'Service Electro Mendoza', 'city' => 'Mendoza', 'province' => 'Mendoza']);
        $this->otherBrand($other);
        mt_srand();
    }

    private function cleanFiles(Brand $brand): void
    {
        Storage::disk('private')->deleteDirectory((string) $brand->id);
        Storage::disk('public')->deleteDirectory("models/{$brand->id}");
    }

    /** @return array<string, ServiceCenter> */
    private function serviceCenters(Brand $brand): array
    {
        return [
            'CABA' => ServiceCenter::create(['brand_id' => $brand->id, 'name' => 'Service Fuego Austral CABA', 'address' => 'Av. Ejemplo 1234', 'city' => 'CABA', 'province' => 'Ciudad Autónoma de Buenos Aires', 'phone' => '011-5555-0001', 'email' => 'caba@service.example.com']),
            'Córdoba' => ServiceCenter::create(['brand_id' => $brand->id, 'name' => 'Service Fuego Austral Córdoba', 'address' => 'Bv. Ficticio 456', 'city' => 'Córdoba', 'province' => 'Córdoba', 'phone' => '0351-555-0002', 'email' => 'cordoba@service.example.com']),
            'Rosario' => ServiceCenter::create(['brand_id' => $brand->id, 'name' => 'Service Fuego Austral Rosario', 'address' => 'Calle Inventada 789', 'city' => 'Rosario', 'province' => 'Santa Fe', 'phone' => '0341-555-0003', 'email' => 'rosario@service.example.com']),
        ];
    }

    /** @return array<string, ProductModel> keyed by code */
    private function models(Brand $brand): array
    {
        $launch = $this->today->copy()->subMonths(30)->startOfMonth()->toDateString();
        $defs = [
            'TP650' => ['Taladro percutor 650 W', 'Taladros', 12, 'list', null, 'Está en la etiqueta plateada, debajo del mango. Ej.: FA-TP650-2601-000001', '#C2410C'],
            'AA115' => ['Amoladora angular 115 mm', 'Amoladoras', 12, 'list', null, 'Está en la etiqueta del cuerpo del motor. Ej.: FA-AA115-2603-000001', '#9A3412'],
            'AT12' => ['Atornillador inalámbrico 12 V', 'Inalámbricos', 18, 'pattern', 'FA-AT12-[0-9]{6}', 'Formato FA-AT12- y 6 números. Está en la base, junto a la batería.', '#B45309'],
            'SC185' => ['Sierra circular 185 mm', 'Sierras', 12, 'pattern', 'FA-SC185-[A-Z][0-9]{5}', 'Formato FA-SC185- más una letra y 5 números.', '#78350F'],
            'HL1600' => ['Hidrolavadora 1600 W', 'Limpieza', 6, 'none', null, 'Lo encontrás en la etiqueta trasera.', '#0F766E'],
        ];
        $out = [];
        foreach ($defs as $code => [$name, $cat, $months, $validation, $pattern, $hint, $color]) {
            $path = "models/{$brand->id}/".Str::lower($code).'.png';
            Storage::disk('public')->put($path, DemoImages::product($code, $color));
            $out[$code] = ProductModel::create([
                'brand_id' => $brand->id, 'sku' => "FA-{$code}", 'name' => $name, 'category' => $cat, 'image_path' => $path,
                'description' => "{$name} de uso profesional (producto ficticio).", 'warranty_months' => $months, 'launch_date' => $launch,
                'serial_validation' => $validation, 'serial_pattern' => $pattern, 'serial_hint' => $hint,
                'public_token' => ProductModel::newToken(), 'is_registrable' => true, 'is_active' => true,
            ]);
        }

        return $out;
    }

    /** ~2000 serials in batches (yymm); returns the batch used by the safety recall. */
    private function serials(Brand $brand, array $models): string
    {
        $batches = [];
        foreach ([18, 14, 9, 5] as $monthsAgo) {
            $d = $this->today->copy()->subMonthsNoOverflow($monthsAgo)->startOfMonth();
            $batches[$d->format('ym')] = $d->toDateString();
        }
        $now = now();
        foreach (['TP650', 'AA115'] as $code) {
            $rows = [];
            foreach ($batches as $batch => $manufactured) {
                for ($i = 1; $i <= 250; $i++) {
                    $rows[] = [
                        'brand_id' => $brand->id, 'product_model_id' => $models[$code]->id, 'serial' => sprintf('FA-%s-%s-%06d', $code, $batch, $i),
                        'batch' => (string) $batch, 'manufactured_at' => $manufactured, 'unit_token' => Str::random(32),
                        'status' => $i % 97 === 0 ? SerialNumber::STATUS_BLOCKED : SerialNumber::STATUS_AVAILABLE,
                        'created_at' => $now, 'updated_at' => $now,
                    ];
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                SerialNumber::insert($chunk);
            }
        }

        return (string) array_keys($batches)[2]; // 9 months ago
    }

    private function pickProvince(): string
    {
        $total = array_sum(array_column(self::PROVINCES, 0));
        $r = mt_rand(1, $total);
        foreach (self::PROVINCES as $p => [$w]) {
            if (($r -= $w) <= 0) {
                return $p;
            }
        }

        return 'Buenos Aires';
    }

    /** @return Buyer[] */
    private function buyers(Brand $brand, int $count): array
    {
        $out = [];
        for ($i = 1; $i <= $count; $i++) {
            $first = self::FIRST[mt_rand(0, count(self::FIRST) - 1)];
            $last = self::LAST[mt_rand(0, count(self::LAST) - 1)];
            $province = $this->pickProvince();
            $cities = self::PROVINCES[$province][1];
            $created = now()->subDays(mt_rand(1, 540))->setTime(mt_rand(8, 21), mt_rand(0, 59));
            $marketing = mt_rand(1, 100) <= 45;
            $out[] = Buyer::forceCreate([
                'brand_id' => $brand->id,
                'email' => Str::slug(Str::ascii("{$first} {$last}"), '.').".{$i}@example.com",
                'name' => "{$first} {$last}", 'phone' => mt_rand(0, 1) ? '11-5555-'.str_pad((string) mt_rand(0, 9999), 4, '0', STR_PAD_LEFT) : null,
                'province' => $province, 'city' => $cities[mt_rand(0, count($cities) - 1)],
                'privacy_consent_at' => $created, 'marketing_consent' => $marketing, 'marketing_consent_at' => $marketing ? $created : null,
                'last_login_at' => $created->copy()->addDays(mt_rand(0, 30))->min(now()), 'created_at' => $created, 'updated_at' => $created,
            ]);
        }

        return $out;
    }

    private function serialFor(ProductModel $model, ?string $batch = null): array
    {
        $code = Str::after($model->sku, '-');
        switch ($model->serial_validation) {
            case 'list':
                $sn = SerialNumber::withoutGlobalScopes()->where('product_model_id', $model->id)->where('status', 'available')
                    ->when($batch, fn ($q) => $q->where('batch', $batch))->inRandomOrder()->first();
                $sn->update(['status' => 'registered']);

                return [$sn->serial, $sn->id];
            case 'pattern':
                return $code === 'AT12'
                    ? [sprintf('FA-AT12-%06d', mt_rand(1, 999999)), null]
                    : [sprintf('FA-SC185-%s%05d', chr(mt_rand(65, 90)), mt_rand(1, 99999)), null];
            default:
                return [sprintf('HL%08d', mt_rand(1, 99999999)), null];
        }
    }

    private function storeReceipt(Brand $brand, ProductModel $model, Carbon $purchase): array
    {
        $bytes = DemoImages::receipt(self::STORES[mt_rand(0, count(self::STORES) - 1)], $purchase->format('d/m/Y'), $model->name, ++$this->receiptSeq);
        $path = "{$brand->id}/receipts/demo-".Str::random(24).'.jpg';
        Storage::disk('private')->put($path, $bytes);

        return [$path, hash('sha256', $bytes)];
    }

    private function makeWarranty(Brand $brand, Buyer $buyer, ProductModel $model, Carbon $purchase, array $attrs = [], ?string $batch = null, bool $receipt = true): Warranty
    {
        [$serial, $serialId] = $this->serialFor($model, $batch);
        [$path, $sha] = $receipt ? $this->storeReceipt($brand, $model, $purchase) : [null, null];
        $registered = $attrs['registered_at'] ?? $purchase->copy()->addDays(mt_rand(0, 20))->setTime(mt_rand(8, 22), mt_rand(0, 59))->min(now());

        $w = new Warranty(array_merge([
            'brand_id' => $brand->id, 'buyer_id' => $buyer->id, 'product_model_id' => $model->id, 'serial_number_id' => $serialId,
            'serial' => $serial, 'purchase_date' => $purchase->toDateString(), 'retailer_name' => self::STORES[mt_rand(0, 4)],
            'retailer_city' => $buyer->city, 'receipt_path' => $path, 'receipt_sha256' => $sha, 'status' => 'active',
            'registered_at' => $registered, 'source' => mt_rand(0, 2) ? 'qr' : 'web',
        ], $attrs));
        $this->dates->apply($w);
        if ($w->status === 'active' && $w->warranty_end->lt($this->today)) {
            $w->status = 'expired';
        }
        $w->created_at = $registered;
        $w->save();

        return $w;
    }

    /** @return Warranty[] */
    private function warranties(Brand $brand, array $models, array $buyers, int $count): array
    {
        $weights = ['TP650' => 30, 'AA115' => 25, 'AT12' => 20, 'SC185' => 12, 'HL1600' => 13];
        $pickModel = function () use ($weights, $models) {
            $r = mt_rand(1, array_sum($weights));
            foreach ($weights as $code => $w) {
                if (($r -= $w) <= 0) {
                    return $models[$code];
                }
            }

            return $models['TP650'];
        };
        $randomBuyer = fn () => $buyers[mt_rand(0, count($buyers) - 1)];

        $out = [];
        // General population over the last 18 months (every buyer gets at least one).
        for ($i = 0; $i < $count - 17; $i++) {
            $buyer = $i < count($buyers) ? $buyers[$i] : $randomBuyer();
            $out[] = $this->makeWarranty($brand, $buyer, $pickModel(), $this->today->copy()->subDays(mt_rand(3, 540)));
        }

        // About to expire (to see reminders): ends in 1..60 days, including exactly 7, 30 and 60.
        foreach ([1, 3, 5, 7, 12, 20, 30, 45, 60] as $daysLeft) {
            $model = $pickModel();
            $end = $this->today->copy()->addDays($daysLeft);
            $purchase = $end->copy()->addDay()->subMonthsNoOverflow($model->warranty_months);
            $out[] = $this->makeWarranty($brand, $randomBuyer(), $model, $purchase);
        }

        // In review: late registration and reused receipt.
        $late = (int) $brand->registration_window_days + 20;
        for ($i = 0; $i < 3; $i++) {
            $out[] = $this->makeWarranty($brand, $randomBuyer(), $models['AT12'], $this->today->copy()->subDays($late + $i * 3),
                ['status' => 'pending_review', 'review_flags' => ['late_registration'], 'registered_at' => now()->subDays($i + 1)]);
        }
        $source = $out[5];
        for ($i = 0; $i < 3; $i++) {
            $w = $this->makeWarranty($brand, $randomBuyer(), $models['TP650'], $this->today->copy()->subDays(10 + $i),
                ['status' => 'pending_review', 'review_flags' => ['receipt_reused'], 'registered_at' => now()->subDays($i)], null, false);
            $w->update(['receipt_path' => $source->receipt_path, 'receipt_sha256' => $source->receipt_sha256]);
            $out[] = $w;
        }

        // Rejected.
        foreach (['El ticket no corresponde al producto registrado.', 'El número de serie de la foto no coincide con el informado.'] as $reason) {
            $out[] = $this->makeWarranty($brand, $randomBuyer(), $models['SC185'], $this->today->copy()->subDays(mt_rand(20, 90)),
                ['status' => 'rejected', 'rejection_reason' => $reason, 'review_flags' => ['manual_review'], 'reviewed_at' => now()->subDays(5)]);
        }

        // A few promotional extensions.
        foreach (array_slice($out, 10, 4) as $w) {
            if ($w->status !== 'active') {
                continue;
            }
            WarrantyExtension::create(['warranty_id' => $w->id, 'months' => 6, 'source' => 'promo', 'reference' => 'Promo Día del Padre', 'notes' => 'Extensión promocional (demo)']);
            $this->dates->apply($w);
            $w->save();
        }

        foreach ($out as $w) {
            if (! in_array($w->status, ['pending_review', 'rejected'], true)) {
                UsageEvent::forceCreate(['brand_id' => $brand->id, 'type' => 'WARRANTY_REGISTERED', 'payload' => ['warranty_id' => $w->id], 'created_at' => $w->registered_at, 'updated_at' => $w->registered_at]);
            }
        }

        return $out;
    }

    private function demoBuyer(Brand $brand, array $models, string $recallBatch): array
    {
        $buyer = Buyer::create([
            'brand_id' => $brand->id, 'email' => 'comprador@example.com', 'name' => 'Carla Demo', 'phone' => '351-555-0199',
            'province' => 'Córdoba', 'city' => 'Córdoba', 'privacy_consent_at' => now()->subMonths(8),
            'marketing_consent' => true, 'marketing_consent_at' => now()->subMonths(8), 'last_login_at' => now()->subDays(2),
        ]);
        $grinder = $this->makeWarranty($brand, $buyer, $models['AA115'], $this->today->copy()->subMonths(7), [], $recallBatch);
        $drill = $this->makeWarranty($brand, $buyer, $models['TP650'], $this->today->copy()->subMonths(4));
        $washerEnd = $this->today->copy()->addDays(25);
        $washer = $this->makeWarranty($brand, $buyer, $models['HL1600'], $washerEnd->copy()->addDay()->subMonthsNoOverflow(6));

        BuyerInboxMessage::forceCreate(['buyer_id' => $buyer->id, 'type' => 'expiry_reminder', 'title' => "Tu garantía del {$models['HL1600']->name} vence el ".$washer->warranty_end->format('d/m/Y'),
            'body' => 'Quedan 30 días de garantía. Si tenés algún problema con el producto, iniciá el reclamo antes del vencimiento.', 'link' => "/garantias/{$washer->id}",
            'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5), 'read_at' => now()->subDays(4)]);

        return ['buyer' => $buyer, 'grinder' => $grinder, 'drill' => $drill, 'washer' => $washer];
    }

    private function claims(Brand $brand, array $warranties, array $centers, StaffUser $support, array $techs, array $demo): void
    {
        $categories = ProblemCategory::withoutGlobalScopes()->where('brand_id', $brand->id)->pluck('id', 'label')->all();
        $descriptions = [
            'No enciende' => 'Lo enchufo y no hace nada, ni un ruido. Probé en otro tomacorriente y pasa lo mismo.',
            'Pierde potencia' => 'Arranca bien pero a los pocos minutos pierde fuerza y se frena con poca carga.',
            'Ruido o vibración anormal' => 'Hace un ruido metálico fuerte y vibra más de lo normal desde la semana pasada.',
            'Recalienta' => 'Se calienta mucho la carcasa a los diez minutos de uso y larga olor a quemado.',
            'Batería o cargador' => 'La batería no carga completa y dura muy poco, el cargador titila en rojo.',
            'Rotura de pieza' => 'Se partió la traba del mandril usándolo normalmente, sin golpes.',
        ];
        $plan = array_merge(array_fill(0, 5, 'submitted'), array_fill(0, 5, 'in_review'), array_fill(0, 4, 'approved'),
            array_fill(0, 4, 'in_repair'), array_fill(0, 3, 'ready'), array_fill(0, 3, 'rejected'), array_fill(0, 5, 'closed'));

        $eligible = array_values(array_filter($warranties, fn ($w) => in_array($w->status, ['active', 'expired'], true)));
        usort($eligible, fn ($a, $b) => ($a->id * 7919) % 211 <=> ($b->id * 7919) % 211); // deterministic shuffle

        foreach ($plan as $i => $status) {
            $this->makeClaim($brand, $eligible[$i], $status, $categories, $descriptions, $centers, $support, $techs, $i);
        }
        // Demo buyer: one open claim on the drill, in repair.
        $this->makeClaim($brand, $demo['drill'], 'in_repair', $categories, $descriptions, $centers, $support, $techs, 99, 'Pierde potencia');
    }

    private function makeClaim(Brand $brand, Warranty $w, string $status, array $categories, array $descriptions, array $centers, StaffUser $support, array $techs, int $i, ?string $category = null): void
    {
        $buyer = Buyer::withoutGlobalScopes()->find($w->buyer_id);
        $category ??= array_keys($descriptions)[$i % count($descriptions)];
        $daysAgo = match ($status) {
            'submitted' => mt_rand(0, 2), 'in_review' => mt_rand(2, 6), 'approved' => mt_rand(4, 10), 'in_repair' => mt_rand(6, 20),
            'ready' => mt_rand(10, 25), default => mt_rand(15, 120),
        };
        $created = now()->subDays($daysAgo)->setTime(mt_rand(8, 20), mt_rand(0, 59))->min(now());
        if ($created->lt($w->registered_at)) {
            $created = Carbon::parse($w->registered_at)->addHours(2)->min(now());
        }
        $failure = $created->copy()->subDays(mt_rand(0, 5))->startOfDay();
        $inWarranty = $failure->betweenIncluded($w->warranty_start, $w->warranty_end);

        $centerKey = match ($buyer->province) {
            'Córdoba' => 'Córdoba', 'Santa Fe' => 'Rosario', default => 'CABA',
        };
        $tech = $techs[$centerKey] ?? null;
        $assigned = ! in_array($status, ['submitted', 'in_review', 'rejected'], true);
        $flow = ['submitted', 'in_review', 'approved', 'in_repair', 'ready', 'closed'];
        $path = $status === 'rejected' ? ['submitted', 'in_review', 'rejected'] : array_slice($flow, 0, array_search($status, $flow, true) + 1);

        $seq = BrandSequence::next($brand->id, 'claim', (int) $created->format('Y'));
        $claim = new Claim([
            'brand_id' => $brand->id, 'number' => sprintf('R-%s-%05d', $created->format('Y'), $seq), 'warranty_id' => $w->id, 'buyer_id' => $buyer->id,
            'problem_category_id' => $categories[$category], 'description' => $descriptions[$category], 'failure_date' => $failure->toDateString(),
            'in_warranty' => $inWarranty, 'status' => $status,
            'resolution' => $status === 'rejected' ? ($inWarranty ? 'rejected' : 'out_of_warranty_quote') : ($status === 'closed' ? (mt_rand(0, 3) ? 'repair' : 'replacement') : null),
            'service_center_id' => $assigned ? $centers[$centerKey]->id : null,
            'assigned_user_id' => $assigned && $tech ? $tech->id : null,
        ]);
        $claim->created_at = $created;
        $claim->updated_at = $created;
        $claim->save();

        $photos = mt_rand(1, 2);
        for ($p = 0; $p < $photos; $p++) {
            $bytes = DemoImages::claimPhoto($category, $claim->id * 10 + $p);
            $file = "{$brand->id}/claims/{$claim->id}/demo-{$p}.jpg";
            Storage::disk('private')->put($file, $bytes);
            ClaimAttachment::create(['claim_id' => $claim->id, 'uploaded_by_type' => 'buyer', 'uploaded_by_id' => $buyer->id, 'path' => $file, 'mime' => 'image/jpeg', 'size' => strlen($bytes)]);
        }

        $centerName = $centers[$centerKey]->name;
        $publicTexts = [
            'in_review' => 'Hola, recibimos tu reclamo y lo estamos revisando. Te escribimos a la brevedad.',
            'approved' => "Aprobamos tu reclamo. Llevá el equipo a {$centerName} con este número de reclamo.",
            'in_repair' => "El equipo ingresó a {$centerName} y ya está en reparación.",
            'ready' => 'Tu equipo está listo para retirar. Horario de atención: lunes a viernes de 9 a 18.',
            'closed' => 'Retiraste el equipo reparado. ¡Gracias por tu paciencia!',
            'rejected' => $inWarranty ? 'Revisamos las fotos y el daño corresponde a un golpe, que no está cubierto por la garantía.' : 'La falla ocurrió fuera del período de garantía. Podemos ofrecerte un presupuesto de reparación.',
        ];
        $internalTexts = [
            'in_review' => 'Pedir al comprador una foto de la etiqueta de serie si no se lee bien.',
            'in_repair' => 'Pedido de repuesto: escobillas y rodamiento. Demora estimada 5 días.',
            'rejected' => 'Se ve marca de impacto en la carcasa. Rechazar con explicación clara.',
        ];

        // History and messages along the path; each step a few hours after the previous one.
        $steps = count($path);
        $span = max(1, (int) $created->diffInMinutes(now()));
        $prev = null;
        foreach ($path as $k => $step) {
            $t = $created->copy()->addMinutes((int) ($span * $k / max(1, $steps)));
            $actor = $step === 'submitted' ? ['buyer', $buyer->id] : (in_array($step, ['in_repair', 'ready'], true) && $tech ? ['staff', $tech->id] : ['staff', $support->id]);
            $h = new ClaimStatusHistory(['claim_id' => $claim->id, 'actor_type' => $actor[0], 'actor_id' => $actor[1], 'from_status' => $prev, 'to_status' => $step]);
            $h->created_at = $t;
            $h->updated_at = $t;
            $h->save();
            if (isset($internalTexts[$step])) {
                $this->message($claim, 'staff', $support->id, $internalTexts[$step], 'internal', $t->copy()->addMinutes(5));
            }
            if (isset($publicTexts[$step])) {
                $this->message($claim, 'staff', $actor[0] === 'staff' ? $actor[1] : $support->id, $publicTexts[$step], 'public', $t->copy()->addMinutes(10));
                $claim->first_response_at ??= $t->copy()->addMinutes(10)->min(now());
            }
            if ($step === 'in_review' && mt_rand(0, 1)) {
                $this->message($claim, 'buyer', $buyer->id, 'Gracias. Quedo atento, lo necesito para trabajar.', 'public', $t->copy()->addMinutes(40));
            }
            $prev = $step;
            if (in_array($step, ['rejected', 'closed'], true)) {
                $claim->closed_at = $t;
                UsageEvent::forceCreate(['brand_id' => $brand->id, 'type' => 'CLAIM_CLOSED', 'payload' => ['claim_id' => $claim->id], 'created_at' => $t, 'updated_at' => $t]);
            }
        }
        $claim->save();
        UsageEvent::forceCreate(['brand_id' => $brand->id, 'type' => 'CLAIM_CREATED', 'payload' => ['claim_id' => $claim->id], 'created_at' => $created, 'updated_at' => $created]);

        if ($steps > 1) {
            BuyerInboxMessage::forceCreate(['buyer_id' => $buyer->id, 'type' => 'claim_update', 'title' => "Reclamo {$claim->number}: ".Claim::STATUS_LABELS[$status],
                'body' => $publicTexts[$status] ?? "Tu reclamo {$claim->number} cambió de estado.", 'link' => "/reclamos/{$claim->id}",
                'created_at' => now()->subHours(1), 'updated_at' => now()->subHours(1)]);
        }
    }

    private function message(Claim $claim, string $type, int $authorId, string $body, string $visibility, Carbon $at): void
    {
        $m = new ClaimMessage(['claim_id' => $claim->id, 'author_type' => $type, 'author_id' => $authorId, 'body' => $body, 'visibility' => $visibility]);
        $m->created_at = $at->copy()->min(now());
        $m->updated_at = $m->created_at;
        $m->save();
    }

    private function recalls(Brand $brand, array $models, string $batch, array $demo): void
    {
        $published = now()->subDays(12);
        $recall = Recall::create([
            'brand_id' => $brand->id, 'title' => "Revisión de protector en amoladoras del lote {$batch}", 'severity' => 'safety',
            'description' => "En algunas amoladoras angulares 115 mm del lote {$batch} el protector del disco puede aflojarse con el uso.",
            'instructions' => 'Dejá de usar la amoladora y llevala a cualquier service oficial: cambiamos el protector sin costo, en el momento.',
            'criteria' => ['product_model_ids' => [$models['AA115']->id], 'batches' => [$batch]],
            'status' => 'published', 'published_at' => $published,
        ]);
        $warranties = app(RecallService::class)->matching($recall)->orderBy('warranties.id')->get(['warranties.id', 'warranties.buyer_id']);
        foreach ($warranties as $k => $w) {
            $isDemo = $w->id === $demo['grinder']->id;
            $seen = ! $isDemo && $k % 10 < 7 ? $published->copy()->addDays(mt_rand(0, 5)) : null;
            $ack = $seen && $k % 10 < 5 ? $seen->copy()->addMinutes(3) : null;
            $resolved = $ack && $k % 10 < 2 ? $ack->copy()->addDays(mt_rand(1, 6)) : null;
            RecallNotice::create(['recall_id' => $recall->id, 'warranty_id' => $w->id, 'buyer_id' => $w->buyer_id,
                'sent_at' => $published->copy()->addMinutes(2), 'seen_at' => $seen, 'acknowledged_at' => $ack, 'resolved_at' => $resolved]);
            BuyerInboxMessage::forceCreate(['buyer_id' => $w->buyer_id, 'type' => 'recall', 'title' => "Aviso de seguridad: {$recall->title}",
                'body' => "Afecta a tu {$models['AA115']->name}.\n\n{$recall->description}", 'link' => "/garantias/{$w->id}",
                'read_at' => $seen, 'created_at' => $published, 'updated_at' => $published]);
        }
        UsageEvent::forceCreate(['brand_id' => $brand->id, 'type' => 'RECALL_PUBLISHED', 'payload' => ['recall_id' => $recall->id, 'notices' => $warranties->count()], 'created_at' => $published, 'updated_at' => $published]);

        Recall::create([
            'brand_id' => $brand->id, 'title' => 'Cambio de manguera en hidrolavadoras', 'severity' => 'important',
            'description' => 'Algunas mangueras de alta presión pueden perder agua en el acople.',
            'instructions' => 'Pedí una manguera de reemplazo sin costo en el service más cercano.',
            'criteria' => ['product_model_ids' => [$models['HL1600']->id]], 'status' => 'draft',
        ]);
    }

    /** Stage 9: rewards and registration points (credited at registration time, with past expirations applied). */
    private function loyalty(Brand $brand): void
    {
        Reward::create(['brand_id' => $brand->id, 'name' => 'Extensión de garantía 3 meses', 'type' => 'warranty_extension', 'months' => 3, 'points_cost' => 150, 'is_active' => true]);
        Reward::create(['brand_id' => $brand->id, 'name' => 'Extensión de garantía 6 meses', 'type' => 'warranty_extension', 'months' => 6, 'points_cost' => 250, 'is_active' => true]);
        Reward::create(['brand_id' => $brand->id, 'name' => 'Extensión 12 meses para inalámbricos', 'type' => 'warranty_extension', 'months' => 12, 'points_cost' => 400,
            'applicable_categories' => ['Inalámbricos'], 'is_active' => true]);

        $points = (int) $brand->points_per_registration;
        $months = (int) $brand->points_expiry_months;
        $rows = Warranty::withoutGlobalScopes()->where('brand_id', $brand->id)->whereIn('status', ['active', 'expired'])->get(['id', 'buyer_id', 'registered_at'])
            ->map(fn ($w) => [
                'brand_id' => $brand->id, 'buyer_id' => $w->buyer_id, 'delta' => $points, 'reason' => 'registration',
                'reference_type' => 'warranty', 'reference_id' => $w->id,
                'expires_at' => $months > 0 ? Carbon::parse($w->registered_at)->addMonthsNoOverflow($months)->endOfDay() : null,
                'created_at' => $w->registered_at, 'updated_at' => $w->registered_at,
            ])->all();
        foreach (array_chunk($rows, 200) as $chunk) {
            PointsLedgerEntry::insert($chunk);
        }
        app(PointsLedger::class)->expireAll();
    }

    private function otherBrand(Brand $brand): void
    {
        $model = ProductModel::create(['brand_id' => $brand->id, 'sku' => 'EE-LIC1', 'name' => 'Licuadora 600 W', 'category' => 'Cocina',
            'warranty_months' => 12, 'serial_validation' => 'list', 'public_token' => ProductModel::newToken(), 'is_registrable' => true, 'is_active' => true,
            'launch_date' => $this->today->copy()->subYears(2)->toDateString()]);
        $now = now();
        $rows = [];
        for ($i = 1; $i <= 60; $i++) {
            $rows[] = ['brand_id' => $brand->id, 'product_model_id' => $model->id, 'serial' => sprintf('EE-LIC1-%05d', $i), 'batch' => 'A1',
                'manufactured_at' => $this->today->copy()->subYear()->toDateString(), 'unit_token' => Str::random(32), 'status' => 'available', 'created_at' => $now, 'updated_at' => $now];
        }
        SerialNumber::insert($rows);
        foreach ($this->buyers($brand, 10) as $k => $buyer) {
            $this->makeWarranty($brand, $buyer, $model, $this->today->copy()->subDays(30 + $k * 20));
        }
    }
}
