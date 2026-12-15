<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\PushToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends alert notifications through Firebase Cloud Messaging (HTTP v1), so the
 * phone shows them while the app is closed. Signs its own OAuth token from the
 * service-account key (config fronus.fcm.credentials); without a key it does nothing.
 */
class Push
{
    /** Severities that notify; "info" (e.g. grid lost with a full battery) does not. */
    public const NOTIFY = ['warning', 'fault'];

    public function enabled(): bool
    {
        return $this->credentials() !== null;
    }

    /** $detail, when given, becomes the body and the alert's title the heading. */
    public function alertOpened(Alert $alert, ?string $detail = null): void
    {
        if (! in_array($alert->severity, self::NOTIFY, true)) {
            return;
        }
        $this->send(
            $detail !== null ? $alert->title : ($alert->severity === 'fault' ? 'Inverter fault' : 'Inverter alert'),
            $detail ?? $alert->title,
            ['type' => 'alert_open', 'code' => $alert->code, 'severity' => $alert->severity, 'started_at' => (string) $alert->started_at],
        );
    }

    /** @param array<string, string> $data */
    public function send(string $title, string $body, array $data = []): int
    {
        $key = $this->credentials();
        if ($key === null) {
            return 0;
        }
        $sent = 0;
        try {
            $token = $this->accessToken($key);
            foreach (PushToken::all() as $device) {
                $response = Http::withToken($token)->timeout(10)->post(
                    "https://fcm.googleapis.com/v1/projects/{$key['project_id']}/messages:send",
                    ['message' => [
                        'token' => $device->token,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data' => $data,
                        'android' => ['priority' => 'high', 'notification' => [
                            'channel_id' => 'alerts', 'notification_priority' => 'PRIORITY_MAX',
                            'default_sound' => true, 'default_vibrate_timings' => true,
                        ]],
                    ]],
                );
                if ($response->successful()) {
                    $sent++;
                } elseif (in_array($response->json('error.status'), ['NOT_FOUND', 'UNREGISTERED'], true)
                    || $response->status() === 404) {
                    $device->delete();   // app uninstalled or token replaced
                } else {
                    Log::warning('FCM send failed', ['status' => $response->status(), 'error' => $response->json('error.message')]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('FCM unavailable: '.$e->getMessage());
        }

        return $sent;
    }

    private function credentials(): ?array
    {
        $path = config('fronus.fcm.credentials');
        if (! $path || ! is_readable($path)) {
            return null;
        }
        $key = json_decode((string) file_get_contents($path), true);

        return isset($key['project_id'], $key['client_email'], $key['private_key']) ? $key : null;
    }

    /** OAuth access token for FCM, from a JWT signed with the service account's key. */
    private function accessToken(array $key): string
    {
        return Cache::remember('fcm-access-token', 3000, function () use ($key) {
            $now = time();
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
                'iss' => $key['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]));
            openssl_sign($unsigned, $signature, $key['private_key'], OPENSSL_ALGO_SHA256);

            return Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.$b64($signature),
            ])->throw()->json('access_token');
        });
    }
}
