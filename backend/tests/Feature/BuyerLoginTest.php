<?php

namespace Tests\Feature;

use App\Mail\BrandMessageMail;
use App\Models\Buyer;
use App\Models\BuyerLoginCode;
use App\Services\BuyerOtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BuyerLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->makeBrand('acme');
    }

    private function requestCode(string $email = 'ana@example.com'): string
    {
        $this->postJson('/api/v1/buyer/auth/request-code', ['brand_slug' => 'acme', 'email' => $email])->assertOk();
        $code = null;
        Mail::assertSent(BrandMessageMail::class, function (BrandMessageMail $m) use (&$code, $email) {
            if ($m->hasTo($email)) {
                $code = $m->highlight;
            }

            return true;
        });

        return $code;
    }

    private function verify(array $data)
    {
        return $this->postJson('/api/v1/buyer/auth/verify', array_merge(['brand_slug' => 'acme', 'email' => 'ana@example.com'], $data));
    }

    public function test_new_buyer_must_complete_profile_and_consent(): void
    {
        $code = $this->requestCode();

        $this->verify(['code' => $code])->assertStatus(422)->assertJsonPath('needs_profile', true);
        $this->verify(['code' => $code, 'name' => 'Ana'])->assertStatus(422)->assertJsonValidationErrors('privacy_consent');

        $this->verify(['code' => $code, 'name' => 'Ana', 'privacy_consent' => true])
            ->assertOk()->assertJsonPath('is_new', true)->assertJsonPath('buyer.marketing_consent', false)
            ->assertJsonStructure(['token']);

        $buyer = Buyer::first();
        $this->assertNotNull($buyer->privacy_consent_at);
        $this->assertNull($buyer->marketing_consent_at);
    }

    public function test_code_is_stored_hashed(): void
    {
        $code = $this->requestCode();
        $row = BuyerLoginCode::first();
        $this->assertNotSame($code, $row->code_hash);
        $this->assertStringNotContainsString($code, $row->code_hash);
    }

    public function test_existing_buyer_logs_in_and_token_works(): void
    {
        $this->makeBuyer(\App\Models\Brand::first(), ['email' => 'ana@example.com', 'name' => 'Ana']);
        $code = $this->requestCode();
        $token = $this->verify(['code' => $code])->assertOk()->assertJsonPath('is_new', false)->json('token');

        $this->getJson('/api/v1/buyer/me', ['Authorization' => "Bearer $token"])->assertOk()->assertJsonPath('data.email', 'ana@example.com');
    }

    public function test_used_code_cannot_be_reused(): void
    {
        $code = $this->requestCode();
        $this->verify(['code' => $code, 'name' => 'Ana', 'privacy_consent' => true])->assertOk();
        $this->verify(['code' => $code])->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_expired_code_is_rejected(): void
    {
        $code = $this->requestCode();
        Carbon::setTestNow(now()->addMinutes(config('warrantyloop.otp.ttl_minutes') + 1));

        $this->verify(['code' => $code, 'name' => 'Ana', 'privacy_consent' => true])
            ->assertStatus(422)->assertJsonPath('message', 'El código venció. Pedí uno nuevo.');
        Carbon::setTestNow();
    }

    public function test_attempts_are_limited(): void
    {
        $code = $this->requestCode();
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < config('warrantyloop.otp.max_attempts'); $i++) {
            $this->verify(['code' => $wrong])->assertStatus(422);
        }
        $this->assertSame(config('warrantyloop.otp.max_attempts'), BuyerLoginCode::first()->attempts);

        // Even the right code is now refused.
        $this->verify(['code' => $code, 'name' => 'Ana', 'privacy_consent' => true])
            ->assertStatus(422)->assertJsonPath('message', 'Superaste la cantidad de intentos. Pedí un código nuevo.');
    }

    public function test_resend_wait_and_hourly_limit_per_email(): void
    {
        $this->requestCode();
        $this->postJson('/api/v1/buyer/auth/request-code', ['brand_slug' => 'acme', 'email' => 'ana@example.com'])
            ->assertStatus(429)->assertJsonStructure(['retry_after']);

        $max = config('warrantyloop.otp.max_sends_per_email_hour');
        for ($i = 1; $i < $max; $i++) {
            Carbon::setTestNow(now()->addSeconds(config('warrantyloop.otp.resend_seconds') + 1));
            $this->postJson('/api/v1/buyer/auth/request-code', ['brand_slug' => 'acme', 'email' => 'ana@example.com'])->assertOk();
        }
        Carbon::setTestNow(now()->addSeconds(config('warrantyloop.otp.resend_seconds') + 1));
        $this->postJson('/api/v1/buyer/auth/request-code', ['brand_slug' => 'acme', 'email' => 'ana@example.com'])
            ->assertStatus(429)->assertJsonPath('message', 'Pediste demasiados códigos. Probá de nuevo en una hora.');
        Carbon::setTestNow();
    }

    public function test_hourly_limit_per_ip(): void
    {
        config(['warrantyloop.otp.max_sends_per_ip_hour' => 2]);
        $this->requestCode('a@example.com');
        $this->requestCode('b@example.com');
        $this->postJson('/api/v1/buyer/auth/request-code', ['brand_slug' => 'acme', 'email' => 'c@example.com'])->assertStatus(429);
    }

    public function test_only_latest_code_is_valid(): void
    {
        $first = $this->requestCode();
        Carbon::setTestNow(now()->addSeconds(config('warrantyloop.otp.resend_seconds') + 1));
        Mail::fake();
        $second = $this->requestCode();
        if ($first !== $second) {
            $this->verify(['code' => $first, 'name' => 'Ana', 'privacy_consent' => true])->assertStatus(422);
        }
        $this->verify(['code' => $second, 'name' => 'Ana', 'privacy_consent' => true])->assertOk();
        Carbon::setTestNow();
    }

    public function test_dev_echo_never_active_outside_local(): void
    {
        config(['warrantyloop.otp.dev_echo' => true]);
        $this->assertSame('testing', app()->environment());
        $this->assertFalse(BuyerOtpService::devEchoEnabled());
        $this->postJson('/api/v1/buyer/auth/request-code', ['brand_slug' => 'acme', 'email' => 'x@example.com'])
            ->assertOk()->assertJsonMissingPath('dev_code');

        $this->app['env'] = 'production';
        $this->assertFalse(BuyerOtpService::devEchoEnabled());

        $this->app['env'] = 'local';
        $this->assertTrue(BuyerOtpService::devEchoEnabled());
        $this->app['env'] = 'testing';
    }

    public function test_dev_echo_returns_code_in_local(): void
    {
        config(['warrantyloop.otp.dev_echo' => true]);
        $this->app['env'] = 'local';
        $res = $this->postJson('/api/v1/buyer/auth/request-code', ['brand_slug' => 'acme', 'email' => 'x@example.com'])->assertOk();
        $this->app['env'] = 'testing';
        $this->assertMatchesRegularExpression('/^\d{6}$/', $res->json('dev_code'));
    }

    public function test_buyer_profile_update_and_marketing_consent_timestamp(): void
    {
        $buyer = $this->makeBuyer(\App\Models\Brand::first());
        $headers = $this->buyerHeaders($buyer);
        $this->putJson('/api/v1/buyer/me', ['marketing_consent' => true, 'city' => 'Villa María'], $headers)
            ->assertOk()->assertJsonPath('data.marketing_consent', true);
        $this->assertNotNull($buyer->fresh()->marketing_consent_at);
    }
}
