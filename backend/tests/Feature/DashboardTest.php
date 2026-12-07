<?php

namespace Tests\Feature;

use App\Models\ProductModel;
use App\Models\Warranty;
use App\Services\WarrantyDateCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dashboard_metrics_and_brand_isolation(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $brand = $this->makeBrand('acme');
        $model = ProductModel::create(['brand_id' => $brand->id, 'sku' => 'A', 'name' => 'Amoladora', 'warranty_months' => 12, 'serial_validation' => 'none']);
        $make = function ($buyer, string $purchase, string $status, string $registered, int $i) use ($brand, $model) {
            $w = new Warranty(['brand_id' => $brand->id, 'buyer_id' => $buyer->id, 'product_model_id' => $model->id, 'serial' => "S{$i}",
                'purchase_date' => $purchase, 'status' => $status, 'registered_at' => $registered]);
            app(WarrantyDateCalculator::class)->apply($w);
            $w->save();
        };
        $cba = $this->makeBuyer($brand, ['province' => 'Córdoba']);
        $sfe = $this->makeBuyer($brand, ['province' => 'Santa Fe']);
        $make($cba, '2026-06-10', 'active', '2026-06-10 10:00', 1);
        $make($cba, '2025-07-01', 'active', '2026-06-12 10:00', 2); // ends 30/06/2026 → expiring in 30 days
        $make($sfe, '2026-06-14', 'pending_review', '2026-06-14 10:00', 3);

        $other = $this->makeBrand('otra');
        $om = ProductModel::create(['brand_id' => $other->id, 'sku' => 'O', 'name' => 'Otro', 'warranty_months' => 12, 'serial_validation' => 'none']);
        $ob = $this->makeBuyer($other);
        Warranty::create(['brand_id' => $other->id, 'buyer_id' => $ob->id, 'product_model_id' => $om->id, 'serial' => 'X', 'purchase_date' => '2026-06-01',
            'warranty_start' => '2026-06-01', 'warranty_end' => '2027-05-31', 'status' => 'active', 'registered_at' => '2026-06-11 10:00']);

        $r = $this->getJson('/api/v1/dashboard?from=2026-06-01&to=2026-06-15', $this->staffHeaders($this->owner($brand)))->assertOk();
        $r->assertJsonPath('registrations_total', 3)
            ->assertJsonPath('active', 2)
            ->assertJsonPath('expiring_30', 1)
            ->assertJsonPath('review_pending', 1)
            ->assertJsonPath('buyers_by_model.0.buyers', 2);
        $this->assertCount(15, $r->json('registrations_per_day'));
        $provinces = collect($r->json('buyers_by_province'))->pluck('buyers', 'province')->all();
        $this->assertSame(['Córdoba' => 1, 'Santa Fe' => 1], $provinces);

        $tech = $this->makeStaff($brand, 'technician', $this->makeCenter($brand));
        $this->getJson('/api/v1/dashboard', $this->staffHeaders($tech))->assertForbidden();
    }
}
