<?php

namespace Tests;

use App\Models\Brand;
use App\Models\Buyer;
use App\Models\ServiceCenter;
use App\Models\StaffUser;
use App\Services\BrandProvisioner;
use App\Support\BrandContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); // tests never reach the network
    }

    /** Each test request starts with fresh guards and no brand context, like a real request. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->resetRequestState();
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        $this->resetRequestState();

        return $response;
    }

    protected function resetRequestState(): void
    {
        $this->app[BrandContext::class]->clear();
        $this->app['auth']->forgetGuards();
    }

    protected function makeBrand(string $slug = 'acme', array $attrs = []): Brand
    {
        $result = app(BrandProvisioner::class)->create(
            array_merge(['name' => ucfirst($slug), 'slug' => $slug], $attrs),
            ['name' => 'Owner '.$slug, 'email' => "owner@{$slug}.test", 'password' => 'password'],
        );

        return $result['brand'];
    }

    protected function owner(Brand $brand): StaffUser
    {
        return StaffUser::withoutGlobalScopes()->where('brand_id', $brand->id)->where('role', 'owner')->firstOrFail();
    }

    protected function makeStaff(Brand $brand, string $role, ?ServiceCenter $center = null, array $attrs = []): StaffUser
    {
        static $n = 0;
        $n++;

        return StaffUser::create(array_merge([
            'brand_id' => $brand->id,
            'service_center_id' => $center?->id,
            'name' => "Staff {$n}",
            'email' => "{$role}{$n}@{$brand->slug}.test",
            'password' => 'password',
            'role' => $role,
        ], $attrs));
    }

    protected function makeCenter(Brand $brand, string $province = 'Córdoba', string $name = 'Service'): ServiceCenter
    {
        return ServiceCenter::create(['brand_id' => $brand->id, 'name' => $name.' '.$province, 'province' => $province, 'city' => $province]);
    }

    protected function makeBuyer(Brand $brand, array $attrs = []): Buyer
    {
        static $n = 0;
        $n++;

        return Buyer::create(array_merge([
            'brand_id' => $brand->id,
            'email' => "buyer{$n}@example.com",
            'name' => "Comprador {$n}",
            'province' => 'Córdoba',
            'privacy_consent_at' => now(),
        ], $attrs));
    }

    /** @return array<string,string> */
    protected function staffHeaders(StaffUser $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('staff')->plainTextToken];
    }

    /** @return array<string,string> */
    protected function buyerHeaders(Buyer $buyer): array
    {
        return ['Authorization' => 'Bearer '.$buyer->createToken('buyer')->plainTextToken];
    }
}
