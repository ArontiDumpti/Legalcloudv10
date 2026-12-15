<?php

namespace App\Domain\Identity;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Cliente del servicio de identidad. El navegador no habla con ese servicio. */
final class IamClient
{
    public function enabled(): bool
    {
        $url = config('iam.url');

        return is_string($url) && $url !== '';
    }

    /** @param  array<string, mixed>  $payload */
    public function register(array $payload): array
    {
        return $this->send('post', '/v1/auth/registrar', $payload);
    }

    /** @param  array<string, mixed>  $payload */
    public function login(array $payload): array
    {
        return $this->send('post', '/v1/auth/iniciar-sesion', $payload);
    }

    public function logout(string $token): void
    {
        $this->send('post', '/v1/auth/cerrar-sesion', [], $token);
    }

    /** @return array<string, mixed>|null */
    public function introspect(string $token): ?array
    {
        try {
            $response = $this->request()->withToken($token)->get($this->url('/v1/sesion'));
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $json = $response->json();

        return is_array($json) ? $json : null;
    }

    /**
     * @param  array<string, mixed>  $organization
     * @param  list<array<string, mixed>>  $users
     */
    public function importIdentity(array $organization, array $users): void
    {
        $this->send('post', '/v1/interno/identidad', [
            'organization' => $organization,
            'users' => $users,
        ], service: true);
    }

    /** @param  array<string, mixed>  $payload */
    private function send(string $method, string $path, array $payload = [], ?string $token = null, bool $service = false): array
    {
        try {
            $request = $this->request();
            if ($token !== null) {
                $request = $request->withToken($token);
            }
            if ($service) {
                $request = $request->withHeaders([
                    'X-Legalcloud-Service-Token' => (string) config('iam.service_token'),
                ]);
            }
            $response = $request->{$method}($this->url($path), $payload);
        } catch (ConnectionException $exception) {
            throw new IamUnavailable('El servicio de identidad no responde.', previous: $exception);
        }

        if ($response->status() === 204) {
            return [];
        }

        $json = $response->json();
        if (! is_array($json)) {
            $json = [];
        }
        if (! $response->successful()) {
            throw new IamRejected(
                $response->status(),
                (string) ($json['message'] ?? 'No se pudo completar la solicitud.'),
                (string) ($json['code'] ?? 'identity_error'),
            );
        }

        return $json;
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()->asJson()->timeout((int) config('iam.timeout', 5));
    }

    private function url(string $path): string
    {
        return rtrim((string) config('iam.url'), '/').$path;
    }
}
