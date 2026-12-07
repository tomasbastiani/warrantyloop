<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Buyer;
use App\Models\PointsLedgerEntry;
use App\Models\ProductModel;
use App\Models\Redemption;
use App\Models\Reward;
use App\Models\Warranty;
use App\Services\ExpiryAlertDispatcher;
use App\Services\PointsLedger;
use App\Services\RedemptionService;
use App\Services\WarrantyDateCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Tests\TestCase;

class LoyaltyTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    private Buyer $buyer;

    private ProductModel $model;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-06-15 10:00:00');
        $this->brand = $this->makeBrand('acme', ['points_per_registration' => 100, 'points_expiry_months' => 12]);
        $this->buyer = $this->makeBuyer($this->brand);
        $this->model = ProductModel::create(['brand_id' => $this->brand->id, 'sku' => 'T', 'name' => 'Taladro', 'category' => 'Taladros',
            'warranty_months' => 12, 'serial_validation' => 'none']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function warranty(string $purchase = '2026-06-01', string $status = 'active'): Warranty
    {
        static $n = 0;
        $w = new Warranty(['brand_id' => $this->brand->id, 'buyer_id' => $this->buyer->id, 'product_model_id' => $this->model->id,
            'serial' => 'P-'.(++$n), 'purchase_date' => $purchase, 'status' => $status, 'registered_at' => now()]);
        app(WarrantyDateCalculator::class)->apply($w);
        $w->save();

        return $w;
    }

    private function ledger(): PointsLedger
    {
        return app(PointsLedger::class);
    }

    private function reward(int $cost = 150, int $months = 6, ?array $categories = null): Reward
    {
        return Reward::create(['brand_id' => $this->brand->id, 'name' => "Extensión {$months} meses", 'type' => 'warranty_extension',
            'months' => $months, 'points_cost' => $cost, 'applicable_categories' => $categories, 'is_active' => true]);
    }

    public function test_registration_credits_points_once_through_the_registrar(): void
    {
        $this->brand->update(['require_receipt' => false]);
        $this->postJson('/api/v1/buyer/warranties', [
            'product_model_id' => $this->model->id, 'serial' => 'ABC123', 'purchase_date' => '2026-06-10',
        ], $this->buyerHeaders($this->buyer))->assertCreated();

        $this->assertSame(100, $this->ledger()->balance($this->buyer));
        $entry = PointsLedgerEntry::where('buyer_id', $this->buyer->id)->first();
        $this->assertSame('registration', $entry->reason);
        $this->assertSame('2027-06-15', $entry->expires_at->toDateString());

        // Calling the hook again does not credit twice.
        $this->ledger()->creditRegistration(Warranty::first());
        $this->assertSame(100, $this->ledger()->balance($this->buyer));
    }

    public function test_balance_is_computed_from_the_immutable_ledger(): void
    {
        $this->ledger()->creditRegistration($this->warranty());
        $this->ledger()->creditRegistration($this->warranty());
        $this->ledger()->debit($this->buyer, 30, 'adjustment', 'manual', 1);
        $this->assertSame(170, $this->ledger()->balance($this->buyer));

        $this->expectException(LogicException::class);
        PointsLedgerEntry::first()->update(['delta' => 9999]);
    }

    public function test_points_expire_fifo_and_only_the_unused_part(): void
    {
        $this->ledger()->creditRegistration($this->warranty());           // 100, expires 15/06/2027
        Carbon::setTestNow('2026-09-01 10:00:00');
        $this->ledger()->creditRegistration($this->warranty('2026-08-20')); // 100, expires 01/09/2027
        $this->ledger()->debit($this->buyer, 60, 'adjustment', 'manual', 1); // consumes the oldest credit first

        $this->assertSame(140, $this->ledger()->balance($this->buyer, Carbon::parse('2027-06-15 12:00')));
        // At 16/06/2027 the first credit expires: only its unused 40 points.
        $this->assertSame(100, $this->ledger()->balance($this->buyer, Carbon::parse('2027-06-16')));
        $this->assertSame(1, PointsLedgerEntry::where('reason', 'expiry')->count());
        $this->assertSame(-40, PointsLedgerEntry::where('reason', 'expiry')->value('delta'));
        // Running again does not expire twice.
        $this->assertSame(100, $this->ledger()->balance($this->buyer, Carbon::parse('2027-07-01')));
        $this->assertSame(0, $this->ledger()->balance($this->buyer, Carbon::parse('2027-09-02')));
    }

    public function test_redemption_applies_extension_and_recalculates_end(): void
    {
        $w = $this->warranty('2026-06-01');
        $this->ledger()->creditRegistration($w);
        $this->ledger()->creditRegistration($this->warranty());
        $reward = $this->reward(150, 6);
        $this->assertSame('2027-05-31', $w->warranty_end->toDateString());

        $r = $this->postJson('/api/v1/buyer/redemptions', ['reward_id' => $reward->id, 'warranty_id' => $w->id], $this->buyerHeaders($this->buyer));
        $r->assertCreated()->assertJsonPath('data.warranty_end', '2027-11-30')->assertJsonPath('data.balance', 50);

        $w->refresh();
        $this->assertSame('2027-11-30', $w->warranty_end->toDateString());
        $ext = $w->extensions()->first();
        $this->assertSame('points', $ext->source);
        $this->assertSame($ext->id, Redemption::first()->warranty_extension_id);
        $this->assertSame(-150, PointsLedgerEntry::where('reason', 'redemption')->value('delta'));
    }

    public function test_insufficient_balance_is_rejected(): void
    {
        $w = $this->warranty();
        $this->ledger()->creditRegistration($w);
        $reward = $this->reward(150);

        $this->postJson('/api/v1/buyer/redemptions', ['reward_id' => $reward->id, 'warranty_id' => $w->id], $this->buyerHeaders($this->buyer))
            ->assertStatus(422)->assertJsonPath('balance', 100);
        $this->assertSame(0, Redemption::count());
        $this->assertSame(0, $w->extensions()->count());
    }

    public function test_no_double_redemption_of_the_same_points(): void
    {
        $w = $this->warranty();
        $this->ledger()->creditRegistration($w);
        $reward = $this->reward(100);
        $service = app(RedemptionService::class);

        // Two requests racing for the same 100 points: the buyer row lock serializes them,
        // the second sees the updated balance and fails.
        $service->redeem($this->buyer, $reward->id, $w->id);
        try {
            $service->redeem($this->buyer, $reward->id, $w->id);
            $this->fail('Second redemption should fail');
        } catch (\App\Exceptions\DomainException $e) {
            $this->assertStringContainsString('No te alcanzan los puntos', $e->getMessage());
        }
        $this->assertSame(1, Redemption::count());
        $this->assertSame(0, $this->ledger()->balance($this->buyer));
    }

    public function test_reward_must_apply_to_category_and_warranty_must_be_active_and_own(): void
    {
        $w = $this->warranty();
        $this->ledger()->creditRegistration($w);
        $this->ledger()->creditRegistration($this->warranty());
        $other = $this->makeBuyer($this->brand);

        $wrongCat = $this->reward(50, 3, ['Sierras']);
        $this->postJson('/api/v1/buyer/redemptions', ['reward_id' => $wrongCat->id, 'warranty_id' => $w->id], $this->buyerHeaders($this->buyer))->assertStatus(422);

        $ok = $this->reward(50, 3, ['Taladros']);
        $this->postJson('/api/v1/buyer/redemptions', ['reward_id' => $ok->id, 'warranty_id' => $w->id], $this->buyerHeaders($other))->assertNotFound();

        $expired = $this->warranty('2024-01-01', 'expired');
        $this->postJson('/api/v1/buyer/redemptions', ['reward_id' => $ok->id, 'warranty_id' => $expired->id], $this->buyerHeaders($this->buyer))->assertStatus(422);
    }

    public function test_buyer_points_endpoint_and_rewards_listing(): void
    {
        $w = $this->warranty();
        $this->ledger()->creditRegistration($w);
        $this->reward(80, 3);
        $this->getJson('/api/v1/buyer/points', $this->buyerHeaders($this->buyer))->assertOk()
            ->assertJsonPath('balance', 100)->assertJsonPath('expirations.0.points', 100)->assertJsonPath('movements.0.label', 'Registro de producto');
        $this->getJson('/api/v1/buyer/rewards', $this->buyerHeaders($this->buyer))->assertOk()->assertJsonPath('data.0.warranties.0.id', $w->id);
    }

    public function test_rewards_crud_is_owner_only_and_brand_scoped(): void
    {
        $owner = $this->owner($this->brand);
        $id = $this->postJson('/api/v1/rewards', ['name' => '+6 meses', 'months' => 6, 'points_cost' => 200], $this->staffHeaders($owner))->assertCreated()->json('data.id');
        $this->putJson("/api/v1/rewards/{$id}", ['points_cost' => 250], $this->staffHeaders($owner))->assertOk()->assertJsonPath('data.points_cost', 250);
        $this->getJson('/api/v1/rewards', $this->staffHeaders($this->makeStaff($this->brand, 'support')))->assertForbidden();
        $this->putJson("/api/v1/rewards/{$id}", ['points_cost' => 1], $this->staffHeaders($this->owner($this->makeBrand('otra'))))->assertNotFound();
        $this->deleteJson("/api/v1/rewards/{$id}", [], $this->staffHeaders($owner))->assertNoContent();
    }

    public function test_expiry_reminder_offers_points_redemption(): void
    {
        $w = $this->warranty('2025-07-15'); // ends 14/07/2026 → 29 days left on 15/06/2026
        $this->ledger()->creditRegistration($w);
        $this->ledger()->creditRegistration($this->warranty());
        $this->reward(150, 6);

        $extras = app(\App\Services\Hooks::class)->expiryReminderExtras($w);
        $this->assertCount(1, $extras);
        $this->assertStringContainsString('canjeando 150 puntos', $extras[0]);

        $this->assertSame(1, app(ExpiryAlertDispatcher::class)->run(Carbon::today())['alerts']);
    }
}
