<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ProductModel;
use App\Models\SerialImport;
use App\Models\SerialNumber;
use App\Services\SerialValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private Brand $brand;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        Storage::fake('public');
        $this->brand = $this->makeBrand('acme');
        $this->headers = $this->staffHeaders($this->owner($this->brand));
    }

    private function createModel(array $attrs = []): ProductModel
    {
        return ProductModel::create(array_merge([
            'brand_id' => $this->brand->id, 'sku' => 'TP650', 'name' => 'Taladro', 'warranty_months' => 12, 'serial_validation' => 'list',
        ], $attrs));
    }

    private function csv(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('series.csv', $content);
    }

    public function test_owner_creates_model_with_random_token_and_image(): void
    {
        $res = $this->post('/api/v1/models', [
            'sku' => 'at12', 'name' => 'Atornillador', 'warranty_months' => 18, 'serial_validation' => 'pattern',
            'serial_pattern' => 'FA-AT12-\d{6}', 'image' => UploadedFile::fake()->image('a.jpg', 2400, 1200),
        ], $this->headers)->assertCreated()->assertJsonPath('sku', 'AT12');

        $this->assertSame(32, strlen($res->json('public_token')));
        $model = ProductModel::first();
        Storage::disk('public')->assertExists($model->image_path);
        [$w] = getimagesizefromstring(Storage::disk('public')->get($model->image_path));
        $this->assertSame(config('warrantyloop.photos.max_side'), $w);
    }

    public function test_invalid_regex_and_duplicate_sku_are_rejected(): void
    {
        $this->postJson('/api/v1/models', ['sku' => 'X', 'name' => 'X', 'warranty_months' => 12, 'serial_validation' => 'pattern', 'serial_pattern' => '(abc'], $this->headers)
            ->assertStatus(422)->assertJsonValidationErrors('serial_pattern');
        $this->createModel();
        $this->postJson('/api/v1/models', ['sku' => 'tp650', 'name' => 'X', 'warranty_months' => 12, 'serial_validation' => 'none'], $this->headers)
            ->assertStatus(422)->assertJsonValidationErrors('sku');
    }

    public function test_support_cannot_manage_models(): void
    {
        $support = $this->makeStaff($this->brand, 'support');
        $this->postJson('/api/v1/models', ['sku' => 'X', 'name' => 'X', 'warranty_months' => 12, 'serial_validation' => 'none'], $this->staffHeaders($support))->assertForbidden();
    }

    public function test_qr_png_and_svg_and_token_regeneration(): void
    {
        $model = $this->createModel();
        $png = $this->get("/api/v1/models/{$model->id}/qr?format=png", $this->headers)->assertOk();
        $this->assertSame('image/png', $png->headers->get('Content-Type'));
        $this->assertStringStartsWith("\x89PNG", $png->getContent());

        $svg = $this->get("/api/v1/models/{$model->id}/qr?format=svg", $this->headers)->assertOk();
        $this->assertStringContainsString('<svg', $svg->getContent());

        $old = $model->public_token;
        $this->postJson("/api/v1/models/{$model->id}/regenerate-token", [], $this->headers)->assertOk();
        $this->assertNotSame($old, $model->fresh()->public_token);
        $this->getJson("/api/v1/public/qr/model/{$old}")->assertNotFound();
        $this->getJson("/api/v1/public/qr/model/{$model->fresh()->public_token}")->assertOk()->assertJsonPath('model.sku', 'TP650')->assertJsonPath('brand.slug', 'acme');
    }

    public function test_import_preview_apply_and_rollback(): void
    {
        $this->createModel();
        $this->createModel(['sku' => 'AT12', 'serial_validation' => 'pattern', 'serial_pattern' => 'AT-\d{3}']);
        SerialNumber::create(['brand_id' => $this->brand->id, 'product_model_id' => 1, 'serial' => 'EXISTING-1']);

        $csv = "sku;serial;batch;manufactured_at\n".
            "TP650;fa-0001;2601;15/01/2026\n".
            "TP650;FA-0002;2601;2026-01-16\n".
            "TP650;FA-0001;2601;15/01/2026\n".  // repeated in file
            "NOPE;FA-0003;2601;15/01/2026\n".   // unknown sku
            "TP650;existing-1;2601;\n".          // already loaded
            "TP650;FA-0004;2601;31/02/2026\n".   // bad date
            "AT12;AT-12;;\n".                    // pattern mismatch
            "AT12;AT-123;;\n";

        $import = $this->post('/api/v1/serial-imports', ['file' => $this->csv($csv)], $this->headers)
            ->assertCreated()->assertJsonPath('status', 'preview')
            ->assertJsonPath('rows_total', 8)->assertJsonPath('rows_ok', 3)->assertJsonPath('rows_error', 5)->json();

        $this->assertSame(1, SerialNumber::count(), 'preview writes nothing');

        $this->postJson("/api/v1/serial-imports/{$import['id']}/apply", [], $this->headers)->assertOk()->assertJsonPath('status', 'applied');
        $this->assertSame(4, SerialNumber::count());
        $unit = SerialNumber::where('serial', 'FA-0001')->first();
        $this->assertSame('2601', $unit->batch);
        $this->assertSame('2026-01-15', $unit->manufactured_at->toDateString());
        $this->assertSame(32, strlen($unit->unit_token));

        // Cannot apply twice.
        $this->postJson("/api/v1/serial-imports/{$import['id']}/apply", [], $this->headers)->assertStatus(422);

        // A registered serial survives the rollback.
        SerialNumber::where('serial', 'FA-0002')->update(['status' => 'registered']);
        $this->postJson("/api/v1/serial-imports/{$import['id']}/rollback", [], $this->headers)
            ->assertOk()->assertJsonPath('removed', 2)->assertJsonPath('kept', 1);
        $this->assertSame(['EXISTING-1', 'FA-0002'], SerialNumber::orderBy('serial')->pluck('serial')->all());
        $this->assertSame('rolled_back', SerialImport::find($import['id'])->status);
    }

    public function test_import_without_required_columns_fails(): void
    {
        $this->post('/api/v1/serial-imports', ['file' => $this->csv("foo,bar\n1,2\n")], $this->headers)
            ->assertCreated()->assertJsonPath('status', 'failed');
    }

    public function test_template_download(): void
    {
        $res = $this->get('/api/v1/serial-imports/template', $this->headers)->assertOk();
        $this->assertStringStartsWith('sku,serial,batch,manufactured_at', $res->getContent());
    }

    public function test_block_and_unblock_serial_and_unit_qr(): void
    {
        $model = $this->createModel();
        $unit = SerialNumber::create(['brand_id' => $this->brand->id, 'product_model_id' => $model->id, 'serial' => 'S-1', 'unit_token' => str_repeat('a', 32)]);

        $this->patchJson("/api/v1/serials/{$unit->id}", ['status' => 'blocked'], $this->headers)->assertOk()->assertJsonPath('status', 'blocked');
        $this->patchJson("/api/v1/serials/{$unit->id}", ['status' => 'available'], $this->headers)->assertOk();

        $this->getJson('/api/v1/public/qr/unit/'.str_repeat('a', 32))->assertOk()->assertJsonPath('serial', 'S-1')->assertJsonPath('model.id', $model->id);

        $unit->update(['status' => 'registered']);
        $this->patchJson("/api/v1/serials/{$unit->id}", ['status' => 'blocked'], $this->headers)->assertStatus(422);
    }

    public function test_unit_qr_export_csv(): void
    {
        $model = $this->createModel();
        SerialNumber::create(['brand_id' => $this->brand->id, 'product_model_id' => $model->id, 'serial' => 'S-1', 'batch' => 'L1']);
        SerialNumber::create(['brand_id' => $this->brand->id, 'product_model_id' => $model->id, 'serial' => 'S-2', 'batch' => 'L2']);

        $res = $this->post("/api/v1/models/{$model->id}/unit-qr-export", ['batch' => 'L1'], $this->headers)->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString('S-1,L1', $csv);
        $this->assertStringNotContainsString('S-2', $csv);
        $this->assertMatchesRegularExpression('#/u/[A-Za-z0-9]{32}#', $csv);
        $this->assertNotNull(SerialNumber::where('serial', 'S-2')->value('unit_token'));
    }

    public function test_serial_validation_modes(): void
    {
        $validator = app(SerialValidator::class);
        $list = $this->createModel();
        $pattern = $this->createModel(['sku' => 'P', 'serial_validation' => 'pattern', 'serial_pattern' => 'FA-AT12-\d{6}']);
        $none = $this->createModel(['sku' => 'N', 'serial_validation' => 'none']);
        SerialNumber::create(['brand_id' => $this->brand->id, 'product_model_id' => $list->id, 'serial' => 'OK-1']);
        SerialNumber::create(['brand_id' => $this->brand->id, 'product_model_id' => $list->id, 'serial' => 'BLOCKED-1', 'status' => 'blocked']);

        $this->assertTrue($validator->validate($list, 'OK-1')['ok']);
        $this->assertFalse($validator->validate($list, 'MISSING')['ok']);
        $this->assertFalse($validator->validate($list, 'BLOCKED-1')['ok']);
        $this->assertFalse($validator->validate($pattern, 'OK-1')['ok'], 'list serial of another model');
        $this->assertTrue($validator->validate($pattern, 'FA-AT12-123456')['ok']);
        $this->assertFalse($validator->validate($pattern, 'FA-AT12-12345')['ok']);
        $this->assertTrue($validator->validate($none, 'ANYTHING')['ok']);
    }

    public function test_catalog_is_isolated_between_brands(): void
    {
        $other = $this->makeBrand('other');
        $model = ProductModel::create(['brand_id' => $other->id, 'sku' => 'X', 'name' => 'X', 'serial_validation' => 'none']);
        $unit = SerialNumber::create(['brand_id' => $other->id, 'product_model_id' => $model->id, 'serial' => 'S']);
        $import = SerialImport::create(['brand_id' => $other->id, 'status' => 'preview']);

        $this->getJson("/api/v1/models/{$model->id}", $this->headers)->assertNotFound();
        $this->get("/api/v1/models/{$model->id}/qr", $this->headers)->assertNotFound();
        $this->patchJson("/api/v1/serials/{$unit->id}", ['status' => 'blocked'], $this->headers)->assertNotFound();
        $this->postJson("/api/v1/serial-imports/{$import->id}/apply", [], $this->headers)->assertNotFound();
        $this->getJson('/api/v1/models', $this->headers)->assertOk()->assertJsonCount(0);
    }

    public function test_public_models_list_only_registrable(): void
    {
        $this->createModel();
        $this->createModel(['sku' => 'OLD', 'is_registrable' => false]);
        $this->getJson('/api/v1/public/brands/acme/models')->assertOk()->assertJsonCount(1);
    }
}
