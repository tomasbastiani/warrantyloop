<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Buyer;
use App\Models\BuyerInboxMessage;
use App\Models\Claim;
use App\Models\ClaimAttachment;
use App\Models\ClaimMessage;
use App\Models\DataRequest;
use App\Models\ProblemCategory;
use App\Models\ProductModel;
use App\Models\UsageEvent;
use App\Models\Warranty;
use App\Services\WarrantyDateCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->brand = $this->makeBrand('acme');
    }

    /** Buyer with a warranty (receipt), a claim with a photo, a public and an internal message. */
    private function buyerWithData(string $email, string $serial): array
    {
        $buyer = $this->makeBuyer($this->brand, ['email' => $email, 'name' => 'Ana '.$serial, 'phone' => '351555', 'city' => 'Córdoba', 'province' => 'Córdoba']);
        $model = ProductModel::firstOrCreate(['brand_id' => $this->brand->id, 'sku' => 'T1'], ['name' => 'Taladro', 'warranty_months' => 12, 'serial_validation' => 'none']);
        Storage::disk('private')->put("r/{$serial}.jpg", 'img');
        $w = new Warranty(['brand_id' => $this->brand->id, 'buyer_id' => $buyer->id, 'product_model_id' => $model->id, 'serial' => $serial,
            'purchase_date' => '2026-01-10', 'status' => 'active', 'registered_at' => now(), 'receipt_path' => "r/{$serial}.jpg", 'receipt_sha256' => str_repeat('a', 64)]);
        app(WarrantyDateCalculator::class)->apply($w);
        $w->save();
        $claim = Claim::create(['brand_id' => $this->brand->id, 'buyer_id' => $buyer->id, 'warranty_id' => $w->id, 'number' => 'R-'.$serial,
            'problem_category_id' => ProblemCategory::withoutGlobalScopes()->where('brand_id', $this->brand->id)->value('id'),
            'description' => 'No funciona desde ayer a la tarde.', 'failure_date' => '2026-05-01', 'status' => 'in_review', 'in_warranty' => true]);
        Storage::disk('private')->put("c/{$serial}.jpg", 'img');
        ClaimAttachment::create(['claim_id' => $claim->id, 'uploaded_by_type' => 'buyer', 'uploaded_by_id' => $buyer->id, 'path' => "c/{$serial}.jpg", 'mime' => 'image/jpeg', 'size' => 3]);
        ClaimMessage::create(['claim_id' => $claim->id, 'author_type' => 'staff', 'author_id' => 1, 'body' => 'Mensaje público', 'visibility' => 'public']);
        ClaimMessage::create(['claim_id' => $claim->id, 'author_type' => 'staff', 'author_id' => 1, 'body' => 'NOTA INTERNA SECRETA', 'visibility' => 'internal']);
        BuyerInboxMessage::create(['buyer_id' => $buyer->id, 'type' => 'claim_update', 'title' => 'Hola', 'body' => 'x']);

        return [$buyer, $w, $claim];
    }

    public function test_data_download_contains_only_own_data_and_no_internal_notes(): void
    {
        [$ana] = $this->buyerWithData('ana@example.com', 'S-ANA');
        $this->buyerWithData('beto@example.com', 'S-BETO');

        $r = $this->postJson('/api/v1/buyer/me/export', [], $this->buyerHeaders($ana))->assertOk();
        $this->assertStringContainsString('attachment', $r->headers->get('Content-Disposition'));
        $json = $r->json();
        $this->assertSame('ana@example.com', $json['profile']['email']);
        $this->assertSame(['S-ANA'], array_column($json['warranties'], 'serial'));
        $this->assertSame(['R-S-ANA'], array_column($json['claims'], 'number'));

        $raw = $r->getContent();
        $this->assertStringNotContainsString('beto@example.com', $raw);
        $this->assertStringNotContainsString('S-BETO', $raw);
        $this->assertStringNotContainsString('NOTA INTERNA SECRETA', $raw);
        $this->assertSame(1, DataRequest::where('buyer_id', $ana->id)->where('type', 'export')->count());
    }

    public function test_delete_anonymizes_and_removes_files(): void
    {
        [$ana, $w, $claim] = $this->buyerWithData('ana@example.com', 'S-ANA');
        [$beto] = $this->buyerWithData('beto@example.com', 'S-BETO');
        $headers = $this->buyerHeaders($ana);

        $this->deleteJson('/api/v1/buyer/me', [], $headers)->assertStatus(422); // needs explicit confirmation
        $this->deleteJson('/api/v1/buyer/me', ['confirm' => 'ELIMINAR'], $headers)->assertNoContent();

        $ana = Buyer::withoutGlobalScopes()->find($ana->id);
        $this->assertTrue($ana->isAnonymized());
        $this->assertNotSame('ana@example.com', $ana->email);
        $this->assertSame('Comprador eliminado', $ana->name);
        $this->assertNull($ana->phone);
        $this->assertNull($ana->city);
        $this->assertFalse($ana->marketing_consent);

        Storage::disk('private')->assertMissing('r/S-ANA.jpg');
        Storage::disk('private')->assertMissing('c/S-ANA.jpg');
        $this->assertNull($w->fresh()->receipt_path);
        $this->assertSame(0, ClaimAttachment::where('claim_id', $claim->id)->count());
        // Warranty and claim stay, anonymous, for statistics.
        $this->assertNotNull(Warranty::withoutGlobalScopes()->find($w->id));
        $this->assertNotNull(Claim::withoutGlobalScopes()->find($claim->id));
        // Other buyer untouched.
        Storage::disk('private')->assertExists('r/S-BETO.jpg');
        $this->assertSame('beto@example.com', $beto->fresh()->email);
        // Token revoked.
        $this->resetRequestState();
        $this->getJson('/api/v1/buyer/me', $headers)->assertUnauthorized();
        $this->assertSame(1, DataRequest::where('type', 'delete')->count());
    }

    public function test_marketing_export_only_includes_consenting_buyers_and_is_logged(): void
    {
        $owner = $this->owner($this->brand);
        $this->makeBuyer($this->brand, ['email' => 'si@example.com', 'name' => 'Si', 'marketing_consent' => true, 'marketing_consent_at' => now()]);
        $this->makeBuyer($this->brand, ['email' => 'no@example.com', 'name' => 'No', 'marketing_consent' => false]);
        $this->makeBuyer($this->makeBrand('otra'), ['email' => 'otra@example.com', 'marketing_consent' => true]);

        $r = $this->get('/api/v1/buyers/export', $this->staffHeaders($owner));
        $r->assertOk();
        $csv = $r->streamedContent();
        $this->assertStringContainsString('si@example.com', $csv);
        $this->assertStringNotContainsString('no@example.com', $csv);
        $this->assertStringNotContainsString('otra@example.com', $csv);

        $event = UsageEvent::where('type', 'BUYERS_EXPORTED')->first();
        $this->assertNotNull($event);
        $this->assertSame(1, $event->payload['rows']);
        $this->assertStringNotContainsString('@', json_encode($event->payload));
    }

    public function test_only_owner_can_export_buyers(): void
    {
        $support = $this->makeStaff($this->brand, 'support');
        $this->getJson('/api/v1/buyers/export', $this->staffHeaders($support))->assertForbidden();
        $this->getJson('/api/v1/buyers', $this->staffHeaders($support))->assertOk();
    }

    public function test_private_files_require_authorization(): void
    {
        [$ana, $w] = $this->buyerWithData('ana@example.com', 'S-ANA');
        [$beto] = $this->buyerWithData('beto@example.com', 'S-BETO');

        $this->get("/api/v1/buyer/warranties/{$w->id}/receipt", ['Accept' => 'application/json'])->assertUnauthorized();
        $this->get("/api/v1/buyer/warranties/{$w->id}/receipt", $this->buyerHeaders($beto) + ['Accept' => 'application/json'])->assertNotFound();
        $this->get("/api/v1/buyer/warranties/{$w->id}/receipt", $this->buyerHeaders($ana))->assertOk();

        $otherOwner = $this->owner($this->makeBrand('otra'));
        $this->get("/api/v1/warranties/{$w->id}/receipt", $this->staffHeaders($otherOwner) + ['Accept' => 'application/json'])->assertNotFound();
        $this->get("/api/v1/warranties/{$w->id}/receipt", $this->staffHeaders($this->owner($this->brand)))->assertOk();
        // Files are not on a public disk.
        $this->assertFalse(Storage::disk('public')->exists('r/S-ANA.jpg'));
    }

    public function test_staff_buyer_listing_is_brand_scoped_and_shows_anonymized(): void
    {
        $owner = $this->owner($this->brand);
        [$ana] = $this->buyerWithData('ana@example.com', 'S-ANA');
        $this->makeBuyer($this->makeBrand('otra'), ['email' => 'otra@example.com']);
        $this->deleteJson('/api/v1/buyer/me', ['confirm' => 'ELIMINAR'], $this->buyerHeaders($ana))->assertNoContent();

        $r = $this->getJson('/api/v1/buyers', $this->staffHeaders($owner))->assertOk();
        $this->assertSame(1, $r->json('meta.total'));
        $r->assertJsonPath('data.0.anonymized', true)->assertJsonPath('data.0.email', null);
        $this->getJson("/api/v1/buyers/{$ana->id}", $this->staffHeaders($owner))->assertOk()->assertJsonCount(1, 'data.warranties');
    }
}
