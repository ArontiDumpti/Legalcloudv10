<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCaseParticipantRequest;
use App\Http\Requests\Api\V1\StoreCaseRequest;
use App\Http\Requests\Api\V1\TransitionCaseRequest;
use App\Http\Requests\Api\V1\UpdateCaseRequest;
use App\Http\Resources\Api\V1\AuditEventResource;
use App\Http\Resources\Api\V1\CaseResource;
use App\Http\Resources\Api\V1\DocumentResource;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\LegalCase;
use App\Services\CaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CaseController extends Controller
{
    public function __construct(private readonly CaseService $cases) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', LegalCase::class);

        return CaseResource::collection($this->cases->paginate($request));
    }

    public function store(StoreCaseRequest $request): JsonResponse
    {
        $case = $this->cases->create($request, $request->validated());

        return (new CaseResource($case))->response()->setStatusCode(201);
    }

    public function show(Request $request, string $caseId): CaseResource
    {
        $case = $this->cases->find($request, $caseId);
        $this->authorize('view', $case);

        return new CaseResource($case->loadCount('documents'));
    }

    public function update(UpdateCaseRequest $request, string $caseId): CaseResource
    {
        $case = $this->cases->find($request, $caseId);
        $this->authorize('update', $case);

        return new CaseResource($this->cases->update($request, $case, $request->validated()));
    }

    public function destroy(Request $request, string $caseId): JsonResponse
    {
        $case = $this->cases->find($request, $caseId);
        $this->authorize('delete', $case);
        $this->cases->delete($request, $case);

        return response()->json(null, 204);
    }

    public function documents(Request $request, string $caseId)
    {
        $case = $this->cases->find($request, $caseId);
        $this->authorize('view', $case);

        return DocumentResource::collection($this->cases->documents($request, $case));
    }

    public function participants(Request $request, string $caseId)
    {
        $case = $this->cases->find($request, $caseId);
        $this->authorize('view', $case);

        return UserResource::collection($this->cases->participants($request, $case));
    }

    public function storeParticipant(StoreCaseParticipantRequest $request, string $caseId): JsonResponse
    {
        $case = $this->cases->find($request, $caseId);
        $this->authorize('update', $case);
        $user = $this->cases->assignParticipant($request, $case, $request->validated('usuarioId'));

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function destroyParticipant(Request $request, string $caseId, string $userId): JsonResponse
    {
        $this->ensureCanWrite($request);
        $case = $this->cases->find($request, $caseId);
        $this->authorize('update', $case);
        $this->cases->removeParticipant($request, $case, $userId);

        return response()->json(null, 204);
    }

    public function transition(TransitionCaseRequest $request, string $caseId): CaseResource
    {
        $case = $this->cases->find($request, $caseId);
        $this->authorize('update', $case);

        return new CaseResource($this->cases->transition($request, $case, $request->validated('status')));
    }

    public function trace(Request $request, string $caseId)
    {
        abort_unless($request->user()->allows('audit.read'), 403);
        $case = $this->cases->find($request, $caseId);
        $this->authorize('view', $case);

        return AuditEventResource::collection($this->cases->trace($request, $case));
    }

    private function ensureCanWrite(Request $request): void
    {
        abort_unless($request->user()->allows('cases.write'), 403);
    }
}
