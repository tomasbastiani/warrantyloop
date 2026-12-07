<?php

namespace Tests\Feature;

use App\Mail\BrandMessageMail;
use App\Models\Brand;
use App\Models\Buyer;
use App\Models\BuyerInboxMessage;
use App\Models\ProductModel;
use App\Models\SentAlert;
use App\Models\Warranty;
use App\Services\ExpiryAlertDispatcher;
use App\Services\WarrantyDateCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ExpiryAlertTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    private Buyer $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->brand = $this->makeBrand('acme', ['alert_settings' => ['expiry_days' => [60, 30, 7]]]);
        $this->buyer = $this->makeBuyer($this->brand);
    }

    private function warrantyEnding(string $end, string $status = 'active'): Warranty
    {
        static $n = 0;
        $model = ProductModel::firstOrCreate(['brand_id' => $this->brand->id, 'sku' => 'T1'], ['name' => 'Taladro Percutor 650W', 'warranty_months' => 12, 'serial_validation' => 'none']);
        $purchase = Carbon::parse($end)->addDay()->subMonthsNoOverflow(12)->toDateString();
        $w = new Warranty(['brand_id' => $this->brand->id, 'buyer_id' => $this->buyer->id, 'product_model_id' => $model->id,
            'serial' => 'EXP-'.(++$n), 'purchase_date' => $purchase, 'status' => $status, 'registered_at' => now()]);
        app(WarrantyDateCalculator::class)->apply($w);
        $w->save();
        $this->assertSame($end, $w->warranty_end->toDateString());

        return $w;
    }

    private function dispatch(string $today): array
    {
        return app(ExpiryAlertDispatcher::class)->run(Carbon::parse($today));
    }

    public function test_sends_reminder_on_configured_offsets_only_once(): void
    {
        $w = $this->warrantyEnding('2027-03-15');

        $this->assertSame(0, $this->dispatch('2027-01-13')['alerts']); // 61 days: nothing yet
        $this->assertSame(1, $this->dispatch('2027-01-14')['alerts']); // 60 days
        $this->assertSame(0, $this->dispatch('2027-01-14')['alerts']); // same day again: no duplicate
        $this->assertSame(0, $this->dispatch('2027-01-20')['alerts']); // between offsets
        $this->assertSame(1, $this->dispatch('2027-02-13')['alerts']); // 30 days
        $this->assertSame(1, $this->dispatch('2027-03-08')['alerts']); // 7 days

        $this->assertEqualsCanonicalizing([60, 30, 7], SentAlert::where('warranty_id', $w->id)->pluck('offset_days')->all());
        $inbox = BuyerInboxMessage::where('buyer_id', $this->buyer->id)->where('type', 'expiry_reminder')->get();
        $this->assertCount(3, $inbox);
        $this->assertSame('Tu garantía del Taladro Percutor 650W vence el 15/03/2027', $inbox->first()->title);
        Mail::assertQueued(BrandMessageMail::class, 3);
    }

    public function test_late_recovery_sends_nearest_pending_alert_once(): void
    {
        $w = $this->warrantyEnding('2027-03-15');

        // The job did not run for weeks: 20 days left → only the 30-day reminder is sent (late), once.
        $this->assertSame(1, $this->dispatch('2027-02-23')['alerts']);
        $this->assertSame([30], SentAlert::where('warranty_id', $w->id)->pluck('offset_days')->all());
        $this->assertSame(0, $this->dispatch('2027-02-24')['alerts']);
        // The 7-day one still arrives.
        $this->assertSame(1, $this->dispatch('2027-03-10')['alerts']);
        $this->assertSame(0, $this->dispatch('2027-03-12')['alerts']);
    }

    public function test_uses_brand_configured_offsets(): void
    {
        $this->brand->update(['alert_settings' => ['expiry_days' => [15]]]);
        $this->warrantyEnding('2027-03-15');

        $this->assertSame(0, $this->dispatch('2027-01-14')['alerts']);
        $this->assertSame(1, $this->dispatch('2027-02-28')['alerts']);
    }

    public function test_expires_warranties_after_end_and_frees_serial(): void
    {
        $active = $this->warrantyEnding('2027-03-15');
        $other = $this->warrantyEnding('2027-06-01');

        $this->assertSame(0, $this->dispatch('2027-03-15')['expired']); // last day still valid
        $this->assertSame(1, $this->dispatch('2027-03-16')['expired']);

        $this->assertSame('expired', $active->fresh()->status);
        $this->assertNull($active->fresh()->serial_lock);
        $this->assertSame('active', $other->fresh()->status);
    }

    public function test_non_active_warranties_get_no_reminder(): void
    {
        $this->warrantyEnding('2027-03-15', 'pending_review');
        $this->assertSame(0, $this->dispatch('2027-01-14')['alerts']);
    }

    public function test_artisan_command_runs(): void
    {
        $this->warrantyEnding('2027-03-15');
        $this->artisan('warranties:daily', ['--date' => '2027-01-14'])->assertSuccessful();
        $this->assertSame(1, SentAlert::count());
    }
}
