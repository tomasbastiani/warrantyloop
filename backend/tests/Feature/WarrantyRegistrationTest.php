<?php

namespace Tests\Feature;

use App\Mail\BrandMessageMail;
use App\Models\Brand;
use App\Models\Buyer;
use App\Models\ProductModel;
use App\Models\SerialNumber;
use App\Models\UsageEvent;
use App\Models\Warranty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WarrantyRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    private ProductModel $list;

    private ProductModel $pattern;

    private ProductModel $none;

    private Buyer $buyer;

    private static int $imgSize = 100;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Mail::fake();
        Carbon::setTestNow('2026-06-15 10:00:00');
        $this->brand = $this->makeBrand('acme');
        $this->list = ProductModel::create(['brand_id' => $this->brand->id, 'sku' => 'L', 'name' => 'Taladro', 'warranty_months' => 12, 'serial_validation' => 'list', 'launch_date' => '2025-01-01']);
        $this->pattern = ProductModel::create(['brand_id' => $this->brand->id, 'sku' => 'P', 'name' => 'Atornillador', 'warranty_months' => 18, 'serial_validation' => 'pattern', 'serial_pattern' => 'AT-\d{4}']);
        $this->none = ProductModel::create(['brand_id' => $this->brand->id, 'sku' => 'N', 'name' => 'Hidrolavadora', 'warranty_months' => 6, 'serial_validation' => 'none']);
        foreach (['S-0001', 'S-0002', 'S-0003'] as $s) {
            SerialNumber::create(['brand_id' => $this->brand->id, 'product_model_id' => $this->list->id, 'serial' => $s]);
        }
        SerialNumber::create(['brand_id' => $this->brand->id, 'product_model_id' => $this->list->id, 'serial' => 'S-BLOCK', 'status' => 'blocked']);
        $this->buyer = $this->makeBuyer($this->brand);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function receipt(): UploadedFile
    {
        return UploadedFile::fake()->image('ticket.jpg', self::$imgSize++, 100);
    }

    private function register(array $data = [], ?Buyer $buyer = null, $receipt = 'auto')
    {
        $payload = array_merge(['product_model_id' => $this->list->id, 'serial' => 's-0001', 'purchase_date' => '2026-06-01'], $data);
        if ($receipt === 'auto') {
            $payload['receipt'] = $this->receipt();
        } elseif ($receipt) {
            $payload['receipt'] = $receipt;
        }

        return $this->post('/api/v1/buyer/warranties', $payload, $this->buyerHeaders($buyer ?? $this->buyer) + ['Accept' => 'application/json']);
    }

    public function test_valid_list_serial_is_auto_approved(): void
    {
        $this->register()->assertCreated()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.serial', 'S-0001')
            ->assertJsonPath('data.warranty_start', '2026-06-01')
            ->assertJsonPath('data.warranty_end', '2027-05-31');

        $this->assertSame('registered', SerialNumber::where('serial', 'S-0001')->value('status'));
        $this->assertTrue(UsageEvent::where('type', 'WARRANTY_REGISTERED')->exists());
        Mail::assertQueued(BrandMessageMail::class, fn ($m) => $m->title === 'Tu garantía está activa' && str_contains($m->paragraphs[0], '31/05/2027'));
        $w = Warranty::first();
        Storage::disk('private')->assertExists($w->receipt_path);
        $this->assertStringStartsWith($this->brand->id.'/receipts/', $w->receipt_path);
    }

    public function test_serial_validation_modes(): void
    {
        $this->register(['serial' => 'NOT-IN-LIST'])->assertStatus(422)->assertJsonValidationErrors('serial');
        $this->register(['serial' => 'S-BLOCK'])->assertStatus(422)->assertJsonValidationErrors('serial');
        $this->register(['product_model_id' => $this->pattern->id, 'serial' => 'AT-12'])->assertStatus(422);
        $this->register(['product_model_id' => $this->pattern->id, 'serial' => 'at-1234'])->assertCreated()->assertJsonPath('data.warranty_end', '2027-11-30');
        $this->register(['product_model_id' => $this->none->id, 'serial' => 'whatever 1'])->assertCreated()->assertJsonPath('data.serial', 'WHATEVER1');
    }

    public function test_duplicate_serial_is_rejected_and_logged(): void
    {
        $this->register()->assertCreated();
        $other = $this->makeBuyer($this->brand);
        $this->register(['serial' => 'S - 0001'], $other)->assertStatus(409)
            ->assertJsonPath('message', 'Este producto ya fue registrado. Si creés que es un error, contactá a soporte')
            ->assertJsonStructure(['support' => ['email', 'phone']]);
        $this->register([], $this->buyer)->assertStatus(409);

        $this->assertSame(1, Warranty::count());
        $this->assertSame(2, UsageEvent::where('type', 'REGISTRATION_DUPLICATE_ATTEMPT')->count());
    }

    public function test_pending_review_also_blocks_duplicates_and_voided_releases_serial(): void
    {
        $this->brand->update(['auto_approve' => false]);
        $this->register()->assertCreated()->assertJsonPath('data.status', 'pending_review');
        $this->register([], $this->makeBuyer($this->brand))->assertStatus(409);

        Warranty::first()->update(['status' => 'voided']);
        $this->register([], $this->makeBuyer($this->brand))->assertCreated();
    }

    public function test_database_prevents_two_current_warranties_per_serial(): void
    {
        $this->register()->assertCreated();
        $this->expectException(\Illuminate\Database\QueryException::class);
        Warranty::create(['brand_id' => $this->brand->id, 'buyer_id' => $this->buyer->id, 'product_model_id' => $this->none->id, 'serial' => 'S-0001', 'purchase_date' => '2026-01-01', 'warranty_start' => '2026-01-01', 'status' => 'pending_review']);
    }

    public function test_purchase_date_rules(): void
    {
        $this->register(['purchase_date' => '2026-06-16'])->assertStatus(422)->assertJsonValidationErrors('purchase_date');
        $this->register(['purchase_date' => '2024-12-31'])->assertStatus(422)->assertJsonPath('errors.purchase_date.0', 'La fecha de compra es anterior al lanzamiento del producto (01/01/2025).');
        $this->register(['purchase_date' => '2026-06-15'])->assertCreated();
    }

    public function test_late_registration_goes_to_review(): void
    {
        $this->brand->update(['registration_window_days' => 30]);
        $this->register(['purchase_date' => '2026-05-01'])->assertCreated()->assertJsonPath('data.status', 'pending_review');
        $this->assertSame(['late_registration'], Warranty::first()->review_flags);
        $this->assertNotSame('registered', SerialNumber::where('serial', 'S-0001')->value('status'));
    }

    public function test_reused_receipt_by_another_buyer_goes_to_review(): void
    {
        $file = $this->receipt();
        $content = file_get_contents($file->getRealPath());
        $this->register([], null, $file)->assertCreated()->assertJsonPath('data.status', 'active');

        // Same buyer, same receipt (two products on one ticket): OK.
        $this->register(['serial' => 'S-0002'], null, UploadedFile::fake()->createWithContent('t.jpg', $content))->assertJsonPath('data.status', 'active');

        $other = $this->makeBuyer($this->brand);
        $this->register(['serial' => 'S-0003'], $other, UploadedFile::fake()->createWithContent('t.jpg', $content))
            ->assertCreated()->assertJsonPath('data.status', 'pending_review');
        $this->assertSame(['receipt_reused'], Warranty::where('serial', 'S-0003')->first()->review_flags);
    }

    public function test_manual_approval_when_auto_approve_is_off(): void
    {
        $this->brand->update(['auto_approve' => false]);
        $this->register()->assertCreated()->assertJsonPath('data.status', 'pending_review');
        $this->assertSame(['manual_review'], Warranty::first()->review_flags);
        Mail::assertQueued(BrandMessageMail::class, fn ($m) => $m->title === 'Recibimos tu registro');
    }

    public function test_receipt_required_by_setting(): void
    {
        $this->register([], null, null)->assertStatus(422)->assertJsonValidationErrors('receipt');
        $this->brand->update(['require_receipt' => false]);
        $this->register([], null, null)->assertCreated();
    }

    public function test_staff_approves_and_rejects(): void
    {
        $this->brand->update(['auto_approve' => false]);
        $this->register()->assertCreated();
        $this->register(['serial' => 'S-0002'])->assertCreated();
        [$w1, $w2] = Warranty::orderBy('id')->get();
        $support = $this->makeStaff($this->brand, 'support');
        $h = $this->staffHeaders($support);

        $this->getJson('/api/v1/warranties?status=pending_review', $h)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.review_flags.0.code', 'manual_review');

        $this->postJson("/api/v1/warranties/{$w1->id}/approve", [], $h)->assertOk()->assertJsonPath('data.status', 'active')->assertJsonPath('data.warranty_end', '2027-05-31');
        $this->assertSame('registered', SerialNumber::where('serial', 'S-0001')->value('status'));
        $this->assertSame($support->id, $w1->fresh()->reviewed_by);
        $this->postJson("/api/v1/warranties/{$w1->id}/approve", [], $h)->assertStatus(422);

        $this->postJson("/api/v1/warranties/{$w2->id}/reject", [], $h)->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/warranties/{$w2->id}/reject", ['reason' => 'El ticket no es legible'], $h)->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame(1, $this->buyer->inbox()->where('type', '!=', 'points')->count());
        $this->assertTrue(UsageEvent::where('type', 'WARRANTY_REJECTED')->exists());
    }

    public function test_void_releases_list_serial(): void
    {
        $this->register()->assertCreated();
        $w = Warranty::first();
        $this->postJson("/api/v1/warranties/{$w->id}/void", ['reason' => 'Fraude'], $this->staffHeaders($this->owner($this->brand)))->assertOk()->assertJsonPath('data.status', 'voided');
        $this->assertSame('available', SerialNumber::where('serial', 'S-0001')->value('status'));
    }

    public function test_buyer_only_sees_own_warranties_and_receipts(): void
    {
        $this->register()->assertCreated();
        $w = Warranty::first();
        $other = $this->makeBuyer($this->brand);

        $this->getJson('/api/v1/buyer/warranties', $this->buyerHeaders($this->buyer))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/buyer/warranties', $this->buyerHeaders($other))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/buyer/warranties/{$w->id}", $this->buyerHeaders($other))->assertNotFound();
        $this->get("/api/v1/buyer/warranties/{$w->id}/receipt", $this->buyerHeaders($other))->assertNotFound();
        $this->get("/api/v1/buyer/warranties/{$w->id}/receipt", $this->buyerHeaders($this->buyer))->assertOk();
        $this->getJson("/api/v1/buyer/warranties/{$w->id}/receipt")->assertStatus(401);
    }

    public function test_staff_receipt_access_and_isolation(): void
    {
        $this->register()->assertCreated();
        $w = Warranty::first();
        $otherBrand = $this->makeBrand('other');
        $center = $this->makeCenter($this->brand);

        $this->get("/api/v1/warranties/{$w->id}/receipt", $this->staffHeaders($this->owner($this->brand)))->assertOk();
        $this->getJson("/api/v1/warranties/{$w->id}/receipt", $this->staffHeaders($this->owner($otherBrand)))->assertNotFound();
        $this->getJson("/api/v1/warranties/{$w->id}", $this->staffHeaders($this->owner($otherBrand)))->assertNotFound();
        $this->getJson('/api/v1/warranties', $this->staffHeaders($this->owner($otherBrand)))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/warranties', $this->staffHeaders($this->makeStaff($this->brand, 'technician', $center)))->assertForbidden();
    }

    public function test_staff_filters(): void
    {
        $this->register()->assertCreated();
        $this->register(['product_model_id' => $this->none->id, 'serial' => 'X1', 'purchase_date' => '2026-01-01'])->assertCreated();
        $h = $this->staffHeaders($this->owner($this->brand));

        $this->getJson('/api/v1/warranties?model='.$this->none->id, $h)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/warranties?q=x1', $h)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/warranties?q='.urlencode($this->buyer->email), $h)->assertJsonCount(2, 'data');
        // None model: 6 months from 01/01 -> ends 30/06, i.e. 15 days from "today".
        $this->getJson('/api/v1/warranties?expiring_in_days=20', $h)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/warranties?province=Córdoba', $h)->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/warranties?province=Salta', $h)->assertJsonCount(0, 'data');
    }
}
