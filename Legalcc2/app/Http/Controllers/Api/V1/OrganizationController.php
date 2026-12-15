<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateOrganizationRequest;
use App\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Administra únicamente la organización del caller (1 usuario = 1 organización).
 * No hay listado global ni acceso por id ajeno.
 */
class OrganizationController extends Controller
{
    public function __construct(private readonly OrganizationService $organizations) {}

    public function show(Request $request): JsonResponse
    {
        $organization = $this->organizations->current($request->user());
        $this->authorize('view', $organization);

        return response()->json(['data' => $this->organizations->payload($organization)]);
    }

    public function update(UpdateOrganizationRequest $request): JsonResponse
    {
        $organization = $this->organizations->current($request->user());
        $this->authorize('update', $organization);

        return response()->json([
            'data' => $this->organizations->update($request, $organization, $request->validated()),
        ]);
    }

    public function deactivate(Request $request): JsonResponse
    {
        $organization = $this->organizations->current($request->user());
        $this->authorize('deactivate', $organization);

        return response()->json([
            'data' => $this->organizations->deactivate($request, $organization),
        ]);
    }
}
