<?php

namespace Tests\Feature;

use App\Models\ProblemCategory;
use App\Models\StaffUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_login_and_get_profile(): void
    {
        $brand = $this->makeBrand();

        $res = $this->postJson('/api/v1/auth/login', ['email' => 'owner@acme.test', 'password' => 'password'])
            ->assertOk()->assertJsonPath('user.role', 'owner')->assertJsonPath('brand.id', $brand->id);

        $this->getJson('/api/v1/auth/me', ['Authorization' => 'Bearer '.$res->json('token')])
            ->assertOk()->assertJsonPath('user.email', 'owner@acme.test');
    }

    public function test_wrong_password_and_inactive_users_are_rejected(): void
    {
        $brand = $this->makeBrand();
        $this->postJson('/api/v1/auth/login', ['email' => 'owner@acme.test', 'password' => 'nope'])->assertStatus(422);

        $support = $this->makeStaff($brand, 'support', null, ['is_active' => false]);
        $this->postJson('/api/v1/auth/login', ['email' => $support->email, 'password' => 'password'])->assertStatus(422);
    }

    public function test_deactivated_user_token_stops_working(): void
    {
        $brand = $this->makeBrand();
        $support = $this->makeStaff($brand, 'support');
        $headers = $this->staffHeaders($support);
        $support->update(['is_active' => false]);

        $this->getJson('/api/v1/auth/me', $headers)->assertStatus(401);
    }

    public function test_register_creates_brand_owner_and_default_categories(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'brand_name' => 'Nueva Marca', 'name' => 'Ana', 'email' => 'ana@nueva.test', 'password' => 'secret123',
        ])->assertCreated()->assertJsonPath('user.role', 'owner')->assertJsonPath('brand.slug', 'nueva-marca');

        $this->assertSame(count(ProblemCategory::DEFAULTS), ProblemCategory::count());
    }

    public function test_logout_revokes_token(): void
    {
        $brand = $this->makeBrand();
        $token = $this->owner($brand)->createToken('staff')->plainTextToken;

        $this->postJson('/api/v1/auth/logout', [], ['Authorization' => "Bearer $token"])->assertOk();
        $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer $token"])->assertStatus(401);
    }

    public function test_roles_restrict_configuration(): void
    {
        $brand = $this->makeBrand();
        $center = $this->makeCenter($brand);
        $support = $this->makeStaff($brand, 'support');
        $tech = $this->makeStaff($brand, 'technician', $center);

        $this->getJson('/api/v1/brand', $this->staffHeaders($this->owner($brand)))->assertOk();
        $this->getJson('/api/v1/brand', $this->staffHeaders($support))->assertForbidden();
        $this->getJson('/api/v1/staff-users', $this->staffHeaders($tech))->assertForbidden();
        $this->postJson('/api/v1/service-centers', ['name' => 'X'], $this->staffHeaders($support))->assertForbidden();
        // Read-only lists are available to every role.
        $this->getJson('/api/v1/service-centers', $this->staffHeaders($tech))->assertOk();
    }

    public function test_owner_manages_staff_users_and_technician_needs_center(): void
    {
        $brand = $this->makeBrand();
        $headers = $this->staffHeaders($this->owner($brand));

        $this->postJson('/api/v1/staff-users', ['name' => 'T', 'email' => 't@acme.test', 'password' => 'password1', 'role' => 'technician'], $headers)
            ->assertStatus(422)->assertJsonValidationErrors('service_center_id');

        $center = $this->makeCenter($brand);
        $this->postJson('/api/v1/staff-users', ['name' => 'T', 'email' => 't@acme.test', 'password' => 'password1', 'role' => 'technician', 'service_center_id' => $center->id], $headers)
            ->assertCreated();

        $this->assertTrue(StaffUser::where('email', 't@acme.test')->exists());
    }

    public function test_brand_settings_update_alert_days(): void
    {
        $brand = $this->makeBrand();
        $this->putJson('/api/v1/brand', ['expiry_days' => [15, 90, 15], 'auto_approve' => false], $this->staffHeaders($this->owner($brand)))
            ->assertOk()->assertJsonPath('alert_settings.expiry_days', [90, 15])->assertJsonPath('auto_approve', false);
    }
}
