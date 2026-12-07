<?php

namespace Tests\Feature;

use App\Models\ProductModel;
use App\Models\Warranty;
use App\Services\WarrantyDateCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WarrantyExtensionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function warranty($brand, string $purchase, string $status): Warranty
    {
        $model = ProductModel::create(['brand_id' => $brand->id, 'sku' => 'X'.$status, 'name' => 'Taladro', 'warranty_months' => 12, 'serial_validation' => 'none']);
        $w = new Warranty(['brand_id' => $brand->id, 'buyer_id' => $this->makeBuyer($brand)->id, 'product_model_id' => $model->id,
            'serial' => 'S-'.$status, 'purchase_date' => $purchase, 'status' => $status, 'registered_at' => now()]);
        app(WarrantyDateCalculator::class)->apply($w);
        $w->save();

        return $w;
    }

    public function test_extension_recalculates_end_with_month_end_clamp(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-06-01');
        $brand = $this->makeBrand();
        $w = $this->warranty($brand, '2025-08-31', 'active');
        $this->assertSame('2026-08-30', $w->warranty_end->toDateString());

        // 12 + 6 months from 31/08/2025 → 28/02/2027 (clamped) − 1 day.
        $this->postJson("/api/v1/warranties/{$w->id}/extensions", ['months' => 6, 'source' => 'goodwill', 'notes' => 'Cliente frecuente'],
            $this->staffHeaders($this->owner($brand)))->assertOk()->assertJsonPath('data.warranty_end', '2027-02-27');
        $this->assertSame(1, $w->extensions()->count());
    }

    public function test_extension_reactivates_expired_warranty(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-06-01');
        $brand = $this->makeBrand();
        $w = $this->warranty($brand, '2025-05-01', 'expired');

        $this->postJson("/api/v1/warranties/{$w->id}/extensions", ['months' => 3, 'source' => 'promo'], $this->staffHeaders($this->owner($brand)))
            ->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.warranty_end', '2026-07-31');
    }

    public function test_technician_cannot_extend_and_source_is_validated(): void
    {
        $brand = $this->makeBrand();
        $w = $this->warranty($brand, '2026-01-01', 'active');
        $this->postJson("/api/v1/warranties/{$w->id}/extensions", ['months' => 3, 'source' => 'goodwill'],
            $this->staffHeaders($this->makeStaff($brand, 'technician', $this->makeCenter($brand))))->assertForbidden();
        $this->postJson("/api/v1/warranties/{$w->id}/extensions", ['months' => 3, 'source' => 'magic'], $this->staffHeaders($this->owner($brand)))->assertStatus(422);
    }
}
