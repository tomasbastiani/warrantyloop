<?php

namespace Tests\Feature;

use App\Jobs\SendRecallNotices;
use App\Mail\BrandMessageMail;
use App\Models\Brand;
use App\Models\Buyer;
use App\Models\BuyerInboxMessage;
use App\Models\ProductModel;
use App\Models\Recall;
use App\Models\RecallNotice;
use App\Models\SerialNumber;
use App\Models\StaffUser;
use App\Models\Warranty;
use App\Services\WarrantyDateCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecallTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    private StaffUser $owner;

    private ProductModel $amoladora;

    private ProductModel $taladro;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->brand = $this->makeBrand('acme');
        $this->owner = $this->owner($this->brand);
        $this->amoladora = ProductModel::create(['brand_id' => $this->brand->id, 'sku' => 'AM1', 'name' => 'Amoladora', 'warranty_months' => 12, 'serial_validation' => 'list']);
        $this->taladro = ProductModel::create(['brand_id' => $this->brand->id, 'sku' => 'TA1', 'name' => 'Taladro', 'warranty_months' => 12, 'serial_validation' => 'list']);
    }

    private function unit(ProductModel $model, string $serial, string $batch, string $manufactured, string $status = 'active', ?Buyer $buyer = null): Warranty
    {
        $sn = SerialNumber::create(['brand_id' => $this->brand->id, 'product_model_id' => $model->id, 'serial' => $serial, 'batch' => $batch,
            'manufactured_at' => $manufactured, 'status' => 'registered', 'unit_token' => SerialNumber::query()->count().'tok'.$serial]);
        $buyer ??= $this->makeBuyer($this->brand);
        $w = new Warranty(['brand_id' => $this->brand->id, 'buyer_id' => $buyer->id, 'product_model_id' => $model->id, 'serial_number_id' => $sn->id,
            'serial' => $serial, 'purchase_date' => '2026-03-01', 'status' => $status, 'registered_at' => now()]);
        app(WarrantyDateCalculator::class)->apply($w);
        $w->save();

        return $w;
    }

    private function createRecall(array $criteria, string $severity = 'safety'): int
    {
        return $this->postJson('/api/v1/recalls', [
            'title' => 'Revisión de protector', 'description' => 'El protector puede aflojarse.',
            'instructions' => 'Dejá de usarla y llevala al service.', 'severity' => $severity, 'criteria' => $criteria,
        ], $this->staffHeaders($this->owner))->assertCreated()->json('data.id');
    }

    private function previewIds(int $id): array
    {
        $r = $this->getJson("/api/v1/recalls/{$id}/preview?per_page=100", $this->staffHeaders($this->owner))->assertOk();

        return collect($r->json('data'))->pluck('warranty_id')->sort()->values()->all();
    }

    private function publishedIds(int $id): array
    {
        $this->postJson("/api/v1/recalls/{$id}/publish", [], $this->staffHeaders($this->owner))->assertOk();

        return RecallNotice::where('recall_id', $id)->pluck('warranty_id')->sort()->values()->all();
    }

    public function test_preview_matches_published_by_model_and_batch(): void
    {
        $shared = $this->makeBuyer($this->brand);
        $a = $this->unit($this->amoladora, 'AM-0001', '2603', '2026-01-10', 'active', $shared);
        $b = $this->unit($this->amoladora, 'AM-0002', '2603', '2026-01-11', 'expired', $shared);
        $this->unit($this->amoladora, 'AM-0003', '2604', '2026-02-01');
        $this->unit($this->amoladora, 'AM-0004', '2603', '2026-01-12', 'voided');
        $this->unit($this->taladro, 'TA-0001', '2603', '2026-01-10');

        $id = $this->createRecall(['product_model_ids' => [$this->amoladora->id], 'batches' => ['2603']]);
        $r = $this->getJson("/api/v1/recalls/{$id}/preview", $this->staffHeaders($this->owner))->assertOk();
        $r->assertJsonPath('counts.warranties', 2)->assertJsonPath('counts.buyers', 1);

        $preview = $this->previewIds($id);
        $this->assertSame([$a->id, $b->id], $preview);
        $this->assertSame($preview, $this->publishedIds($id));
    }

    public function test_preview_matches_published_by_serial_range_and_manufacture_dates(): void
    {
        $this->unit($this->taladro, 'TA-0001', 'L1', '2026-01-01');
        $in1 = $this->unit($this->taladro, 'TA-0005', 'L1', '2026-01-15');
        $in2 = $this->unit($this->taladro, 'TA-0009', 'L2', '2026-02-10');
        $this->unit($this->taladro, 'TA-0010', 'L2', '2026-03-20');

        $id = $this->createRecall(['serial_from' => 'ta-0002', 'serial_to' => 'TA-0010', 'manufactured_from' => '2026-01-10', 'manufactured_to' => '2026-02-28']);
        $preview = $this->previewIds($id);
        $this->assertSame([$in1->id, $in2->id], $preview);
        $this->assertSame($preview, $this->publishedIds($id));
    }

    public function test_publish_queues_batches_and_sends_mail_and_inbox(): void
    {
        config(['warrantyloop.recalls.mail_batch_size' => 2]);
        for ($i = 1; $i <= 5; $i++) {
            $this->unit($this->amoladora, sprintf('AM-%04d', $i), '2603', '2026-01-10');
        }
        $id = $this->createRecall(['product_model_ids' => [$this->amoladora->id]]);

        Bus::fake([SendRecallNotices::class]);
        $this->postJson("/api/v1/recalls/{$id}/publish", [], $this->staffHeaders($this->owner))->assertOk()->assertJsonPath('notices', 5);
        Bus::assertDispatchedTimes(SendRecallNotices::class, 3);
    }

    public function test_batch_job_sends_notices(): void
    {
        $w = $this->unit($this->amoladora, 'AM-0001', '2603', '2026-01-10');
        $id = $this->createRecall(['product_model_ids' => [$this->amoladora->id]]);
        $this->postJson("/api/v1/recalls/{$id}/publish", [], $this->staffHeaders($this->owner))->assertOk(); // sync queue in tests

        $notice = RecallNotice::where('recall_id', $id)->first();
        $this->assertNotNull($notice->sent_at);
        Mail::assertSent(BrandMessageMail::class, fn ($m) => $m->hasTo(Buyer::withoutGlobalScopes()->find($w->buyer_id)->email));
        $this->assertSame(1, BuyerInboxMessage::where('buyer_id', $w->buyer_id)->where('type', 'recall')->count());
        $this->getJson("/api/v1/recalls/{$id}", $this->staffHeaders($this->owner))->assertJsonPath('data.stats.sent', 1);
    }

    public function test_published_recall_criteria_cannot_be_edited_but_can_be_closed(): void
    {
        $this->unit($this->amoladora, 'AM-0001', '2603', '2026-01-10');
        $id = $this->createRecall(['product_model_ids' => [$this->amoladora->id]]);
        $this->putJson("/api/v1/recalls/{$id}", ['criteria' => ['batches' => ['X']]], $this->staffHeaders($this->owner))->assertOk();
        $this->postJson("/api/v1/recalls/{$id}/publish", [], $this->staffHeaders($this->owner))->assertOk();

        $this->putJson("/api/v1/recalls/{$id}", ['criteria' => ['batches' => ['2603']]], $this->staffHeaders($this->owner))->assertStatus(409);
        $this->postJson("/api/v1/recalls/{$id}/publish", [], $this->staffHeaders($this->owner))->assertStatus(409);
        $this->deleteJson("/api/v1/recalls/{$id}", [], $this->staffHeaders($this->owner))->assertStatus(409);
        $this->assertSame(['batches' => ['X']], Recall::find($id)->criteria);

        $this->postJson("/api/v1/recalls/{$id}/close", [], $this->staffHeaders($this->owner))->assertOk()->assertJsonPath('data.status', 'closed');
    }

    public function test_requires_at_least_one_criterion_and_own_models(): void
    {
        $this->postJson('/api/v1/recalls', ['title' => 'X', 'description' => 'Y', 'instructions' => 'Z', 'severity' => 'info', 'criteria' => []],
            $this->staffHeaders($this->owner))->assertStatus(422);

        $other = $this->makeBrand('otra');
        $foreign = ProductModel::create(['brand_id' => $other->id, 'sku' => 'F', 'name' => 'F', 'warranty_months' => 12, 'serial_validation' => 'none']);
        $this->postJson('/api/v1/recalls', ['title' => 'X', 'description' => 'Y', 'instructions' => 'Z', 'severity' => 'info', 'criteria' => ['product_model_ids' => [$foreign->id]]],
            $this->staffHeaders($this->owner))->assertStatus(422);
    }

    public function test_support_can_view_but_not_publish(): void
    {
        $support = $this->makeStaff($this->brand, 'support');
        $this->unit($this->amoladora, 'AM-0001', '2603', '2026-01-10');
        $id = $this->createRecall(['product_model_ids' => [$this->amoladora->id]]);
        $this->getJson("/api/v1/recalls/{$id}", $this->staffHeaders($support))->assertOk();
        $this->postJson("/api/v1/recalls/{$id}/publish", [], $this->staffHeaders($support))->assertForbidden();
    }

    public function test_buyer_safety_banner_acknowledge_and_tracking(): void
    {
        $buyer = $this->makeBuyer($this->brand);
        $w = $this->unit($this->amoladora, 'AM-0001', '2603', '2026-01-10', 'active', $buyer);
        $intruder = $this->makeBuyer($this->brand);
        $id = $this->createRecall(['product_model_ids' => [$this->amoladora->id]]);
        $this->postJson("/api/v1/recalls/{$id}/publish", [], $this->staffHeaders($this->owner))->assertOk();
        $notice = RecallNotice::where('recall_id', $id)->first();

        $this->getJson('/api/v1/buyer/recall-notices/pending-safety', $this->buyerHeaders($buyer))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/buyer/recall-notices/pending-safety', $this->buyerHeaders($intruder))->assertOk()->assertJsonCount(0, 'data');

        // Opening the warranty counts as seen.
        $this->getJson("/api/v1/buyer/warranties/{$w->id}", $this->buyerHeaders($buyer))->assertOk();
        $this->assertNotNull($notice->fresh()->seen_at);

        $this->postJson("/api/v1/buyer/recall-notices/{$notice->id}/acknowledge", [], $this->buyerHeaders($intruder))->assertNotFound();
        $this->postJson("/api/v1/buyer/recall-notices/{$notice->id}/acknowledge", [], $this->buyerHeaders($buyer))->assertOk();
        $this->assertNotNull($notice->fresh()->acknowledged_at);
        $this->getJson('/api/v1/buyer/recall-notices/pending-safety', $this->buyerHeaders($buyer))->assertJsonCount(0, 'data');

        $this->patchJson("/api/v1/recall-notices/{$notice->id}", ['resolved' => true], $this->staffHeaders($this->owner))->assertOk();
        $this->getJson("/api/v1/recalls/{$id}", $this->staffHeaders($this->owner))
            ->assertJsonPath('data.stats.seen', 1)->assertJsonPath('data.stats.acknowledged', 1)->assertJsonPath('data.stats.resolved', 1);

        // Another brand cannot touch the notice.
        $otherOwner = $this->owner($this->makeBrand('otra'));
        $this->patchJson("/api/v1/recall-notices/{$notice->id}", ['resolved' => false], $this->staffHeaders($otherOwner))->assertNotFound();
    }

    public function test_inbox_lists_and_marks_read(): void
    {
        $buyer = $this->makeBuyer($this->brand);
        $other = $this->makeBuyer($this->brand);
        $m = BuyerInboxMessage::create(['buyer_id' => $buyer->id, 'type' => 'recall', 'title' => 'Hola', 'body' => 'Texto']);

        $this->getJson('/api/v1/buyer/inbox', $this->buyerHeaders($buyer))->assertOk()->assertJsonPath('unread', 1)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/buyer/inbox', $this->buyerHeaders($other))->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/buyer/inbox/{$m->id}/read", [], $this->buyerHeaders($other))->assertNotFound();
        $this->postJson("/api/v1/buyer/inbox/{$m->id}/read", [], $this->buyerHeaders($buyer))->assertNoContent();
        $this->getJson('/api/v1/buyer/inbox', $this->buyerHeaders($buyer))->assertJsonPath('unread', 0);
    }
}
