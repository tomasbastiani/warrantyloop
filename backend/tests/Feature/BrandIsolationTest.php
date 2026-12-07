<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_only_sees_own_brand_resources(): void
    {
        $a = $this->makeBrand('marca-a');
        $b = $this->makeBrand('marca-b');
        $centerB = $this->makeCenter($b);
        $staffB = $this->makeStaff($b, 'support');
        $headersA = $this->staffHeaders($this->owner($a));

        $this->getJson('/api/v1/service-centers', $headersA)->assertOk()->assertJsonCount(0);
        $this->getJson("/api/v1/service-centers/{$centerB->id}", $headersA)->assertNotFound();
        $this->putJson("/api/v1/service-centers/{$centerB->id}", ['name' => 'hack'], $headersA)->assertNotFound();
        $this->getJson("/api/v1/staff-users/{$staffB->id}", $headersA)->assertNotFound();
        $this->getJson('/api/v1/staff-users', $headersA)->assertOk()->assertJsonCount(1);
        $this->getJson('/api/v1/brand', $headersA)->assertJsonPath('slug', 'marca-a');
    }

    public function test_cannot_assign_technician_to_other_brand_center(): void
    {
        $a = $this->makeBrand('marca-a');
        $b = $this->makeBrand('marca-b');
        $centerB = $this->makeCenter($b);

        $this->postJson('/api/v1/staff-users', ['name' => 'T', 'email' => 't@a.test', 'password' => 'password1', 'role' => 'technician', 'service_center_id' => $centerB->id], $this->staffHeaders($this->owner($a)))
            ->assertStatus(422);
    }

    public function test_guards_do_not_accept_each_others_tokens(): void
    {
        $brand = $this->makeBrand();
        $buyer = $this->makeBuyer($brand);

        $this->getJson('/api/v1/auth/me', $this->buyerHeaders($buyer))->assertStatus(401);
        $this->getJson('/api/v1/buyer/me', $this->staffHeaders($this->owner($brand)))->assertStatus(401);
    }

    public function test_same_email_in_two_brands_are_independent_buyers(): void
    {
        $a = $this->makeBrand('marca-a');
        $b = $this->makeBrand('marca-b');
        $buyerA = $this->makeBuyer($a, ['email' => 'same@example.com', 'name' => 'En A']);
        $this->makeBuyer($b, ['email' => 'same@example.com', 'name' => 'En B']);

        $this->getJson('/api/v1/buyer/me', $this->buyerHeaders($buyerA))->assertOk()->assertJsonPath('data.name', 'En A');
    }
}
