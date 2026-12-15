<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreUserRequest;
use App\Http\Requests\Api\V1\SyncUserRolesRequest;
use App\Http\Requests\Api\V1\UpdateUserRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', User::class);

        return UserResource::collection($this->users->paginate($request));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $this->authorize('create', User::class);

        return (new UserResource($this->users->create($request, $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $userId): UserResource
    {
        $user = $this->users->find($request, $userId);
        $this->authorize('view', $user);

        return new UserResource($user);
    }

    public function update(UpdateUserRequest $request, string $userId): UserResource
    {
        $user = $this->users->find($request, $userId);
        $this->authorize('update', $user);
        $changes = $request->validated();
        abort_if($user->is($request->user()) && ($changes['status'] ?? null) === 'suspended', 422, 'You cannot suspend your own account.');

        return new UserResource($this->users->update($request, $user, $changes));
    }

    public function destroy(Request $request, string $userId): JsonResponse
    {
        $user = $this->users->find($request, $userId);
        if ($user->is($request->user())) {
            return response()->json([
                'code' => 'cannot_delete_self',
                'message' => 'No puedes eliminar tu propia cuenta.',
            ], 422);
        }
        $this->authorize('delete', $user);
        $this->users->delete($request, $user);

        return response()->json(null, 204);
    }

    public function suspend(Request $request, string $userId): UserResource
    {
        return $this->changeStatus($request, $userId, 'suspended', 'user.suspended');
    }

    public function reactivate(Request $request, string $userId): UserResource
    {
        return $this->changeStatus($request, $userId, 'active', 'user.reactivated');
    }

    public function syncRoles(SyncUserRolesRequest $request, string $userId): UserResource
    {
        $roleId = $request->validated('roles')[0];
        $this->users->assertRole($request, $roleId);
        $user = $this->users->find($request, $userId);
        $this->authorize('update', $user);
        abort_if($user->is($request->user()) && $roleId !== 'administrator' && $user->role === 'administrator', 422, 'No puedes quitarte el rol de administrador.');

        return new UserResource($this->users->replaceRole($request, $user, $roleId));
    }

    private function changeStatus(Request $request, string $userId, string $status, string $action): UserResource
    {
        $user = $this->users->find($request, $userId);
        $this->authorize('update', $user);
        abort_if($user->is($request->user()) && $status === 'suspended', 422, 'No puedes suspender tu propia cuenta.');

        return new UserResource($this->users->changeStatus($request, $user, $status, $action));
    }
}
