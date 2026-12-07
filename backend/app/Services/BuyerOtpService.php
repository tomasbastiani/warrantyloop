<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Mail\BrandMessageMail;
use App\Models\Brand;
use App\Models\Buyer;
use App\Models\BuyerLoginCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class BuyerOtpService
{
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /** The code is echoed in the API response only in local development. */
    public static function devEchoEnabled(): bool
    {
        return (bool) config('warrantyloop.otp.dev_echo') && app()->environment('local');
    }

    public function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    public function hashIp(?string $ip): string
    {
        return hash_hmac('sha256', (string) $ip, (string) config('app.key'));
    }

    /**
     * @return array{expires_in:int, resend_in:int, dev_code?:string}
     */
    public function requestCode(Brand $brand, string $email, ?string $ip): array
    {
        $email = self::normalizeEmail($email);
        $cfg = config('warrantyloop.otp');
        $ipHash = $this->hashIp($ip);
        $now = Carbon::now();

        $base = BuyerLoginCode::withoutGlobalScopes()->where('brand_id', $brand->id);

        $last = (clone $base)->where('email', $email)->latest('id')->first();
        if ($last && $last->created_at->gt($now->copy()->subSeconds($cfg['resend_seconds']))) {
            $wait = $cfg['resend_seconds'] - $last->created_at->diffInSeconds($now);
            throw new DomainException("Esperá {$wait} segundos para pedir otro código.", 429, ['retry_after' => $wait]);
        }

        $sentByEmail = (clone $base)->where('email', $email)->where('created_at', '>=', $now->copy()->subHour())->count();
        if ($sentByEmail >= $cfg['max_sends_per_email_hour']) {
            throw new DomainException('Pediste demasiados códigos. Probá de nuevo en una hora.', 429);
        }

        $sentByIp = BuyerLoginCode::withoutGlobalScopes()->where('ip_hash', $ipHash)->where('created_at', '>=', $now->copy()->subHour())->count();
        if ($sentByIp >= $cfg['max_sends_per_ip_hour']) {
            throw new DomainException('Demasiados pedidos desde esta conexión. Probá más tarde.', 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($base, $brand, $email, $code, $ipHash, $now, $cfg) {
            // Only the latest code is valid.
            (clone $base)->where('email', $email)->whereNull('used_at')->where('expires_at', '>', $now)
                ->update(['expires_at' => $now]);

            BuyerLoginCode::create([
                'brand_id' => $brand->id,
                'email' => $email,
                'code_hash' => $this->hashCode($code),
                'expires_at' => $now->copy()->addMinutes($cfg['ttl_minutes']),
                'attempts' => 0,
                'ip_hash' => $ipHash,
            ]);
        });

        Mail::to($email)->send(new BrandMessageMail(
            $brand,
            'Tu código de acceso',
            ["Usá este código para entrar a {$brand->name}. Vence en {$cfg['ttl_minutes']} minutos.", 'Si no lo pediste, ignorá este mensaje.'],
            highlight: $code,
        ));

        $result = ['expires_in' => $cfg['ttl_minutes'] * 60, 'resend_in' => $cfg['resend_seconds']];
        if (self::devEchoEnabled()) {
            $result['dev_code'] = $code;
        }

        return $result;
    }

    /**
     * Validates the code and returns the buyer plus a new token. For a new
     * buyer, $profile must contain name and privacy_consent; otherwise a 422
     * with needs_profile=true is returned and the code is NOT consumed.
     *
     * @return array{buyer:Buyer, token:string, is_new:bool}
     */
    public function verify(Brand $brand, string $email, string $code, array $profile = []): array
    {
        $email = self::normalizeEmail($email);
        $maxAttempts = (int) config('warrantyloop.otp.max_attempts');

        // Wrong-code attempts must be persisted, so failures are returned from the
        // transaction (which commits) and thrown afterwards.
        $result = DB::transaction(function () use ($brand, $email, $code, $profile, $maxAttempts) {
            $login = BuyerLoginCode::withoutGlobalScopes()
                ->where('brand_id', $brand->id)->where('email', $email)
                ->latest('id')->lockForUpdate()->first();

            if (! $login || $login->used_at) {
                throw new DomainException('El código no es válido. Pedí uno nuevo.', 422, ['errors' => ['code' => ['El código no es válido. Pedí uno nuevo.']]]);
            }
            if ($login->expires_at->isPast()) {
                throw new DomainException('El código venció. Pedí uno nuevo.', 422, ['errors' => ['code' => ['El código venció. Pedí uno nuevo.']]]);
            }
            if ($login->attempts >= $maxAttempts) {
                throw new DomainException('Superaste la cantidad de intentos. Pedí un código nuevo.', 422, ['errors' => ['code' => ['Superaste la cantidad de intentos. Pedí un código nuevo.']]]);
            }
            if (! hash_equals($login->code_hash, $this->hashCode(trim($code)))) {
                $login->increment('attempts');
                $left = max(0, $maxAttempts - $login->attempts);
                $msg = $left > 0 ? "Código incorrecto. Te quedan {$left} intentos." : 'Superaste la cantidad de intentos. Pedí un código nuevo.';

                return new DomainException($msg, 422, ['errors' => ['code' => [$msg]]]);
            }

            $buyer = Buyer::withoutGlobalScopes()->where('brand_id', $brand->id)->where('email', $email)->first();
            $isNew = ! $buyer;

            if ($isNew) {
                $errors = [];
                if (empty(trim((string) ($profile['name'] ?? '')))) {
                    $errors['name'] = ['Ingresá tu nombre.'];
                }
                if (! filter_var($profile['privacy_consent'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $errors['privacy_consent'] = ['Tenés que aceptar el uso de tus datos para crear la cuenta.'];
                }
                if ($errors) {
                    throw new DomainException('Completá tus datos para crear la cuenta.', 422, ['needs_profile' => true, 'errors' => $errors]);
                }
                $marketing = filter_var($profile['marketing_consent'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $buyer = Buyer::create([
                    'brand_id' => $brand->id,
                    'email' => $email,
                    'name' => trim($profile['name']),
                    'province' => $profile['province'] ?? null,
                    'city' => $profile['city'] ?? null,
                    'phone' => $profile['phone'] ?? null,
                    'privacy_consent_at' => now(),
                    'marketing_consent' => $marketing,
                    'marketing_consent_at' => $marketing ? now() : null,
                ]);
            }

            $login->forceFill(['used_at' => now()])->save();
            $buyer->forceFill(['last_login_at' => now()])->save();

            return [
                'buyer' => $buyer,
                'token' => $buyer->createToken('buyer')->plainTextToken,
                'is_new' => $isNew,
            ];
        });

        if ($result instanceof DomainException) {
            throw $result;
        }

        return $result;
    }
}
