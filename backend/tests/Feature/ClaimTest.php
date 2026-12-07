<?php

namespace Tests\Feature;

use App\Mail\BrandMessageMail;
use App\Models\Brand;
use App\Models\Buyer;
use App\Models\Claim;
use App\Models\ProblemCategory;
use App\Models\ProductModel;
use App\Models\ServiceCenter;
use App\Models\StaffUser;
use App\Models\Warranty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClaimTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    private Buyer $buyer;

    private Warranty $warranty;

    private ServiceCenter $cordoba;

    private ServiceCenter $caba;

    private StaffUser $support;

    private StaffUser $techCordoba;

    private StaffUser $techCaba;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Mail::fake();
        Carbon::setTestNow('2026-06-15 10:00:00');
        $this->brand = $this->makeBrand('acme');
        $this->cordoba = $this->makeCenter($this->brand, 'Córdoba');
        $this->caba = $this->makeCenter($this->brand, 'Ciudad Autónoma de Buenos Aires');
        $this->support = $this->makeStaff($this->brand, 'support');
        $this->techCordoba = $this->makeStaff($this->brand, 'technician', $this->cordoba);
        $this->techCaba = $this->makeStaff($this->brand, 'technician', $this->caba);
        $this->buyer = $this->makeBuyer($this->brand, ['province' => 'Córdoba']);
        $this->warranty = $this->makeWarranty($this->buyer, '2026-01-10', 'active');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeWarranty(Buyer $buyer, string $purchase, string $status, int $months = 12): Warranty
    {
        static $n = 0;
        $model = ProductModel::firstOrCreate(['brand_id' => $buyer->brand_id, 'sku' => 'M'.$months], ['name' => 'Taladro', 'warranty_months' => $months, 'serial_validation' => 'none']);
        $w = new Warranty(['brand_id' => $buyer->brand_id, 'buyer_id' => $buyer->id, 'product_model_id' => $model->id, 'serial' => 'SER-'.(++$n),
            'purchase_date' => $purchase, 'status' => $status, 'registered_at' => now()]);
        app(\App\Services\WarrantyDateCalculator::class)->apply($w);
        $w->save();

        return $w;
    }

    private function category(): int
    {
        return ProblemCategory::withoutGlobalScopes()->where('brand_id', $this->brand->id)->value('id');
    }

    private function createClaim(array $data = [], ?Buyer $buyer = null, ?array $photos = null)
    {
        return $this->post('/api/v1/buyer/claims', array_merge([
            'warranty_id' => $this->warranty->id,
            'problem_category_id' => $this->category(),
            'description' => 'El taladro no enciende desde ayer a la tarde.',
            'failure_date' => '2026-06-10',
            'photos' => $photos ?? [UploadedFile::fake()->image('a.jpg', 200, 200)],
        ], $data), $this->buyerHeaders($buyer ?? $this->buyer) + ['Accept' => 'application/json']);
    }

    private function h(StaffUser $u): array
    {
        return $this->staffHeaders($u);
    }

    public function test_buyer_creates_claim_with_photos(): void
    {
        $res = $this->createClaim()->assertCreated()
            ->assertJsonPath('data.number', 'R-2026-00001')
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonPath('data.in_warranty', true)
            ->assertJsonCount(1, 'data.attachments');

        $claim = Claim::first();
        $this->assertSame(1, $claim->history()->count());
        Storage::disk('private')->assertExists($claim->attachments()->first()->path);
        $this->assertStringStartsWith("{$this->brand->id}/claims/{$claim->id}/", $claim->attachments()->first()->path);
        Mail::assertQueued(BrandMessageMail::class, fn ($m) => $m->hasTo($this->buyer->email) && str_contains($m->title, 'R-2026-00001'));
        Mail::assertQueued(BrandMessageMail::class, fn ($m) => $m->hasTo($this->support->email));

        $this->createClaim()->assertJsonPath('data.number', 'R-2026-00002');
        $this->assertNotNull($res->json('data.id'));
    }

    public function test_claim_validation(): void
    {
        $this->createClaim(['description' => 'corto'])->assertStatus(422)->assertJsonValidationErrors('description');
        $this->createClaim([], null, [])->assertStatus(422)->assertJsonValidationErrors('photos');
        $seven = array_map(fn ($i) => UploadedFile::fake()->image("p$i.jpg", 50 + $i, 50), range(1, 7));
        $this->createClaim([], null, $seven)->assertStatus(422)->assertJsonValidationErrors('photos');
        $this->createClaim(['failure_date' => '2026-06-20'])->assertStatus(422)->assertJsonValidationErrors('failure_date');
        $this->createClaim(['photos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])->assertStatus(422);
        $this->assertSame(0, Claim::count());
    }

    public function test_only_own_active_or_expired_warranties(): void
    {
        $other = $this->makeBuyer($this->brand);
        $this->createClaim([], $other)->assertStatus(422)->assertJsonValidationErrors('warranty_id');

        $pending = $this->makeWarranty($this->buyer, '2026-05-01', 'pending_review');
        $this->createClaim(['warranty_id' => $pending->id])->assertStatus(422);
    }

    public function test_in_warranty_depends_on_failure_date(): void
    {
        $expired = $this->makeWarranty($this->buyer, '2025-01-01', 'expired'); // ends 2025-12-31
        $this->createClaim(['warranty_id' => $expired->id, 'failure_date' => '2026-02-01'])->assertCreated()->assertJsonPath('data.in_warranty', false);
        $this->createClaim(['warranty_id' => $expired->id, 'failure_date' => '2025-12-31'])->assertCreated()->assertJsonPath('data.in_warranty', true);
        $this->createClaim(['failure_date' => '2026-06-15'])->assertCreated()->assertJsonPath('data.in_warranty', true);
    }

    public function test_full_flow_with_roles_and_notifications(): void
    {
        $id = $this->createClaim()->json('data.id');
        $inbox = fn () => $this->buyer->inbox()->count();
        $start = $inbox();

        // Technician cannot see an unassigned claim.
        $this->getJson("/api/v1/claims/{$id}", $this->h($this->techCordoba))->assertNotFound();
        // Technician cannot do support transitions.
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'in_review'], $this->h($this->techCordoba))->assertNotFound();

        $this->getJson("/api/v1/claims/{$id}", $this->h($this->support))->assertOk()
            ->assertJsonPath('data.suggested_service_center_id', $this->cordoba->id)
            ->assertJsonPath('data.allowed_transitions', ['in_review']);

        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'in_review'], $this->h($this->support))->assertOk()->assertJsonPath('data.status', 'in_review');
        $this->assertNotNull(Claim::find($id)->first_response_at);
        $this->patchJson("/api/v1/claims/{$id}/assign", ['service_center_id' => $this->cordoba->id, 'assigned_user_id' => $this->techCaba->id], $this->h($this->support))->assertStatus(422);
        $this->patchJson("/api/v1/claims/{$id}/assign", ['service_center_id' => $this->cordoba->id, 'assigned_user_id' => $this->techCordoba->id], $this->h($this->support))->assertOk();
        $this->patchJson("/api/v1/claims/{$id}/assign", ['service_center_id' => $this->cordoba->id], $this->h($this->techCordoba))->assertForbidden();
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'approved'], $this->h($this->support))->assertOk();

        // Support cannot do technician transitions; other center's technician cannot see it.
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'in_repair'], $this->h($this->support))->assertForbidden();
        $this->getJson("/api/v1/claims/{$id}", $this->h($this->techCaba))->assertNotFound();
        $this->getJson('/api/v1/claims', $this->h($this->techCaba))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/claims', $this->h($this->techCordoba))->assertOk()->assertJsonCount(1, 'data');

        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'in_repair'], $this->h($this->techCordoba))->assertOk();
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'ready'], $this->h($this->techCordoba))->assertOk();
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'closed'], $this->h($this->techCordoba))->assertForbidden();

        // Closing requires resolution + public message.
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'closed'], $this->h($this->support))->assertStatus(422)->assertJsonValidationErrors(['resolution', 'message']);
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'closed', 'resolution' => 'repair', 'message' => 'Retiraste el equipo reparado.'], $this->h($this->support))
            ->assertOk()->assertJsonPath('data.status', 'closed');
        $claim = Claim::find($id);
        $this->assertNotNull($claim->closed_at);
        $this->assertSame('repair', $claim->resolution);

        // Reopen: only owner.
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'in_review'], $this->h($this->support))->assertForbidden();
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'in_review'], $this->h($this->owner($this->brand)))->assertOk();
        $this->assertNull(Claim::find($id)->closed_at);

        // Every state change notified the buyer (in_review, assign, approved, in_repair, ready, closed, reopen).
        $this->assertSame($start + 7, $inbox());
        $this->assertTrue($this->buyer->inbox()->where('body', 'like', '%en reparación en Service Córdoba%')->exists());
        $this->assertSame(8, Claim::find($id)->history()->count());
    }

    public function test_reject_requires_resolution_and_message(): void
    {
        $id = $this->createClaim()->json('data.id');
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'in_review'], $this->h($this->support))->assertOk();
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'rejected', 'resolution' => 'rejected'], $this->h($this->support))->assertStatus(422)->assertJsonValidationErrors('message');
        $this->patchJson("/api/v1/claims/{$id}/status", ['status' => 'rejected', 'resolution' => 'rejected', 'message' => 'Daño por mal uso.'], $this->h($this->support))->assertOk();
        // Not allowed from submitted directly / invalid jumps.
        $id2 = $this->createClaim()->json('data.id');
        $this->patchJson("/api/v1/claims/{$id2}/status", ['status' => 'approved'], $this->h($this->support))->assertForbidden();
    }

    public function test_internal_messages_never_reach_the_buyer(): void
    {
        $id = $this->createClaim()->json('data.id');
        $start = $this->buyer->inbox()->count();
        $this->postJson("/api/v1/claims/{$id}/messages", ['body' => 'NOTA INTERNA: posible fraude', 'visibility' => 'internal'], $this->h($this->support))->assertCreated();
        $this->assertNull(Claim::find($id)->first_response_at);
        $this->assertSame($start, $this->buyer->inbox()->count());
        $this->post("/api/v1/claims/{$id}/messages", ['body' => 'Foto interna', 'visibility' => 'internal', 'photo' => UploadedFile::fake()->image('i.jpg', 120, 80)], $this->h($this->support) + ['Accept' => 'application/json'])->assertCreated();
        $this->postJson("/api/v1/claims/{$id}/messages", ['body' => 'Hola, ¿podés mandar otra foto?', 'visibility' => 'public'], $this->h($this->support))->assertCreated();
        $this->assertNotNull(Claim::find($id)->first_response_at);
        $this->assertSame($start + 1, $this->buyer->inbox()->count());

        $res = $this->getJson("/api/v1/buyer/claims/{$id}", $this->buyerHeaders($this->buyer))->assertOk();
        $json = json_encode($res->json());
        $this->assertStringNotContainsString('NOTA INTERNA', $json);
        $this->assertStringNotContainsString('Foto interna', $json);
        $this->assertStringContainsString('otra foto', $json);
        $this->assertCount(1, $res->json('data.attachments'), 'internal message photo hidden');
        $internalAttachment = Claim::find($id)->attachments()->whereNotNull('claim_message_id')->first();
        $this->get("/api/v1/buyer/claims/{$id}/attachments/{$internalAttachment->id}", $this->buyerHeaders($this->buyer))->assertNotFound();

        $this->getJson('/api/v1/buyer/claims', $this->buyerHeaders($this->buyer))->assertOk();
        $this->assertStringNotContainsString('NOTA INTERNA', json_encode(Buyer::find($this->buyer->id)->inbox()->get()->toArray()));

        // Staff sees both.
        $this->getJson("/api/v1/claims/{$id}", $this->h($this->support))->assertJsonCount(3, 'data.messages');
    }

    public function test_buyer_reply_and_isolation(): void
    {
        $id = $this->createClaim()->json('data.id');
        $this->post("/api/v1/buyer/claims/{$id}/messages", ['body' => 'Agrego otra foto', 'photo' => UploadedFile::fake()->image('b.jpg', 90, 90)], $this->buyerHeaders($this->buyer) + ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonCount(1, 'data.messages')->assertJsonCount(2, 'data.attachments');

        $other = $this->makeBuyer($this->brand);
        $this->getJson("/api/v1/buyer/claims/{$id}", $this->buyerHeaders($other))->assertNotFound();
        $this->postJson("/api/v1/buyer/claims/{$id}/messages", ['body' => 'x'], $this->buyerHeaders($other))->assertNotFound();
        $att = Claim::find($id)->attachments()->first();
        $this->get("/api/v1/buyer/claims/{$id}/attachments/{$att->id}", $this->buyerHeaders($other))->assertNotFound();
        $this->get("/api/v1/buyer/claims/{$id}/attachments/{$att->id}", $this->buyerHeaders($this->buyer))->assertOk();

        $otherBrand = $this->makeBrand('other');
        $this->getJson("/api/v1/claims/{$id}", $this->h($this->owner($otherBrand)))->assertNotFound();
        $this->get("/api/v1/claims/{$id}/attachments/{$att->id}", $this->h($this->owner($otherBrand)))->assertNotFound();
        $this->get("/api/v1/claims/{$id}/attachments/{$att->id}", $this->h($this->techCordoba))->assertNotFound();
    }

    public function test_staff_filters(): void
    {
        $this->createClaim();
        $expired = $this->makeWarranty($this->buyer, '2025-01-01', 'expired');
        $this->createClaim(['warranty_id' => $expired->id, 'failure_date' => '2026-02-01']);
        $h = $this->h($this->support);
        $this->getJson('/api/v1/claims?in_warranty=0', $h)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/claims?status=submitted', $h)->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/claims?status=closed', $h)->assertJsonCount(0, 'data');
    }
}
