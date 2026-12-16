<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\ApiTokenService;
use App\Domain\Identity\IamClient;
use App\Domain\Identity\IamRejected;
use App\Domain\Identity\IamUnavailable;
use App\Domain\Identity\IdentityProjector;
use App\Domain\Identity\RoleCatalog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\Organization;
use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(LoginRequest $request, ApiTokenService $tokens, AuditLogger $audit, RoleCatalog $roles): JsonResponse
    {
        if ($platform = $this->platformLogin($request)) {
            return $platform;
        }

        if (app(IamClient::class)->enabled()) {
            return $this->loginThroughIam($request);
        }

        $user = User::queryWithoutTenant()->where('email_hash', User::emailLookupHash($request->validated('email')))->first();

        if (! $user
            || ! Hash::check($request->validated('password'), $user->password)
            || $user->status !== 'active'
            || ! $user->organization
            || $user->organization->status !== 'active') {
            return response()->json(['code' => 'unauthenticated', 'message' => 'The supplied credentials are invalid.'], 401);
        }

        $token = $tokens->issue($user);
        $audit->record($request, $user, 'auth.login', 'user', $user->public_id);

        return response()->json([
            'accessToken' => $token['plainTextToken'],
            'tokenType' => 'Bearer',
            'expiresAt' => $token['expiresAt']->toISOString(),
            'home' => $roles->homePath($user),
            'user' => (new UserResource($user))->resolve(),
            'organization' => [
                'id' => $user->organization->id,
                'name' => $user->organization->name,
                'plan' => $user->organization->planKey(),
                'icon' => $user->organization->iconKey(),
            ],
        ]);
    }

    public function register(Request $request, AuditLogger $audit): JsonResponse
    {
        if (app(IamClient::class)->enabled()) {
            return $this->registerThroughIam($request);
        }

        $data = $request->validate([
            'organization' => ['required', 'string', 'min:2', 'max:180'],
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            // Public signup always creates a new Free organization. Plan cannot be chosen here.
            'plan' => ['prohibited'],
            'organization_id' => ['prohibited'],
            'organizationId' => ['prohibited'],
            'slug' => ['prohibited'],
        ]);

        if (User::queryWithoutTenant()->where('email_hash', User::emailLookupHash($data['email']))->exists()) {
            return response()->json(['code' => 'email_taken', 'message' => 'Ya existe una cuenta con ese correo.'], 422);
        }

        $baseSlug = Str::slug($data['organization']);
        if ($baseSlug === '') {
            return response()->json(['code' => 'invalid_organization', 'message' => 'El nombre de la organización debe incluir letras o números.'], 422);
        }

        $slug = $baseSlug;
        for ($suffix = 2; Organization::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$baseSlug}-{$suffix}";
        }

        $user = DB::transaction(function () use ($data, $slug): User {
            $organization = Organization::query()->create([
                'name' => $data['organization'],
                'slug' => $slug,
                'plan' => 'free',
            ]);

            return User::queryWithoutTenant()->create([
                'organization_id' => $organization->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => 'administrator',
                'status' => 'active',
            ]);
        });

        $audit->record($request, $user, 'auth.registered', 'user', $user->public_id);

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function me(Request $request, RoleCatalog $roles): JsonResponse
    {
        $user = $request->user();
        $user->loadMissing('organization');

        return response()->json([
            'home' => $roles->homePath($user),
            'user' => (new UserResource($user))->resolve(),
            'organization' => [
                'id' => $user->organization?->id,
                'name' => $user->organization?->name,
                'plan' => $user->organization?->planKey() ?? 'free',
                'icon' => $user->organization?->iconKey() ?? 'building',
            ],
        ]);
    }

    public function logout(Request $request, ApiTokenService $tokens, AuditLogger $audit): JsonResponse
    {
        if (app(IamClient::class)->enabled() && is_string($request->bearerToken())) {
            try {
                app(IamClient::class)->logout($request->bearerToken());
            } catch (IamRejected|IamUnavailable) {
                // Un token emitido todavía por la aplicación se revoca abajo.
            }
        }

        $user = $request->user();
        $accessToken = $request->attributes->get('api_access_token');

        if ($accessToken) {
            $tokens->revoke($accessToken);
        }

        $audit->record($request, $user, 'auth.logout', 'user', $user->public_id);

        return response()->json(null, 204);
    }

    private function platformLogin(LoginRequest $request): ?JsonResponse
    {
        $email = strtolower(trim($request->validated('email')));
        $admin = SuperAdmin::query()->where('email', $email)->first();

        if ($admin === null) {
            return null;
        }

        $authenticated = $admin->isActive() && Auth::guard('superadmin')->attempt([
            'email' => $admin->email,
            'password' => $request->validated('password'),
        ]);

        if (! $authenticated) {
            return response()->json(['code' => 'unauthenticated', 'message' => 'The supplied credentials are invalid.'], 401);
        }

        $request->session()->regenerate();

        return response()->json([
            'platform' => true,
            'redirect' => '/superadmin',
        ]);
    }

    private function loginThroughIam(LoginRequest $request): JsonResponse
    {
        try {
            $session = app(IamClient::class)->login($request->only(['email', 'password']));
        } catch (IamRejected $exception) {
            return response()->json(['code' => $exception->errorCode, 'message' => $exception->getMessage()], $exception->status);
        } catch (IamUnavailable) {
            return response()->json(['code' => 'identity_unavailable', 'message' => 'El servicio de identidad no responde.'], 503);
        }

        $user = app(IdentityProjector::class)->fromSession($session);

        return response()->json([
            'accessToken' => $session['accessToken'] ?? null,
            'tokenType' => 'Bearer',
            'expiresAt' => $session['expiresAt'] ?? null,
            'home' => $session['home'] ?? '/dashboard',
            'user' => (new UserResource($user))->resolve(),
            'organization' => [
                'id' => $user->organization->id,
                'name' => $user->organization->name,
                'plan' => $user->organization->planKey(),
                'icon' => $user->organization->iconKey(),
            ],
        ]);
    }

    private function registerThroughIam(Request $request): JsonResponse
    {
        $data = $request->validate([
            'organization' => ['required', 'string', 'min:2', 'max:180'],
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:12', 'max:255'],
            'plan' => ['prohibited'],
            'organization_id' => ['prohibited'],
            'organizationId' => ['prohibited'],
            'slug' => ['prohibited'],
        ]);

        try {
            $session = app(IamClient::class)->register($data);
        } catch (IamRejected $exception) {
            return response()->json(['code' => $exception->errorCode, 'message' => $exception->getMessage()], $exception->status);
        } catch (IamUnavailable) {
            return response()->json(['code' => 'identity_unavailable', 'message' => 'El servicio de identidad no responde.'], 503);
        }

        $user = app(IdentityProjector::class)->fromSession($session);

        return (new UserResource($user))->response()->setStatusCode(201);
    }
}
