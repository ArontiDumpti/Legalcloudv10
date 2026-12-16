<?php

namespace App\Services;

use App\Domain\Access\RecordScope;
use App\Domain\Audit\AuditLogger;
use App\Models\AuditEvent;
use App\Models\CaseParticipant;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;

class CaseService
{
    public function __construct(
        private readonly RecordScope $scope,
        private readonly AuditLogger $audit,
    ) {}

    public function paginate(Request $request): LengthAwarePaginator
    {
        $query = $this->scope->cases($request->user())
            ->withCount('documents')
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('categoryId'), fn ($query, $id) => $query->where('category_id', $id))
            ->when($request->query('matter'), function ($query, $matter) {
                if ($matter === 'none') {
                    $query->whereNull('matter');

                    return;
                }
                $query->where('matter', $matter);
            });
        $perPage = min(max((int) $request->query('perPage', 20), 1), 100);
        $page = max((int) $request->query('page', 1), 1);
        $search = trim((string) $request->query('search', ''));
        if ($search === '') {
            return $query->orderByDesc('updated_at')->paginate($perPage);
        }

        $referenceHash = LegalCase::referenceLookupHash($search);
        $cases = $query->orderByDesc('updated_at')->limit(5000)->get()
            ->filter(fn (LegalCase $case) => mb_stripos($case->title, $search) !== false
                || (is_string($case->reference_hash) && hash_equals($case->reference_hash, $referenceHash)))->values();

        return new Paginator(
            $cases->slice(($page - 1) * $perPage, $perPage)->values(),
            $cases->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );
    }

    public function find(Request $request, string $caseId): LegalCase
    {
        return $this->scope->cases($request->user())->whereKey($caseId)->firstOrFail();
    }

    /** @param  array<string, mixed>  $data */
    public function create(Request $request, array $data): LegalCase
    {
        $case = LegalCase::query()->create([
            'organization_id' => $request->user()->organization_id,
            'category_id' => $data['categoryId'] ?? null,
            'owner_id' => $data['ownerId'] ?? $request->user()->public_id,
            'reference' => $data['reference'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => 'draft',
            'matter' => $data['matter'],
        ]);

        $this->audit->record($request, $request->user(), 'case.created', 'case', $case->id);

        return $case->loadCount('documents');
    }

    /** @param  array<string, mixed>  $data */
    public function update(Request $request, LegalCase $case, array $data): LegalCase
    {
        $changes = [];
        foreach (['title', 'description', 'status', 'matter'] as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $data[$field];
            }
        }
        if (array_key_exists('categoryId', $data)) {
            $changes['category_id'] = $data['categoryId'];
        }
        if (array_key_exists('ownerId', $data)) {
            $changes['owner_id'] = $data['ownerId'];
        }
        $case->fill($changes)->save();
        $this->audit->record($request, $request->user(), 'case.updated', 'case', $case->id, $changes);

        return $case->loadCount('documents');
    }

    /** @return EloquentCollection<int, Document> */
    public function documents(Request $request, LegalCase $case): EloquentCollection
    {
        return $this->scope->documents($request->user())
            ->where('case_id', $case->id)->with('currentVersion')->latest()->get();
    }

    /** @return EloquentCollection<int, User> */
    public function participants(Request $request, LegalCase $case): EloquentCollection
    {
        $ids = $case->participants()->pluck('user_id');

        return User::query()->where('organization_id', $request->user()->organization_id)->whereIn('public_id', $ids)->get();
    }

    public function assignParticipant(Request $request, LegalCase $case, string $userId): User
    {
        $participant = CaseParticipant::query()->firstOrCreate(
            ['case_id' => $case->id, 'user_id' => $userId],
            [
                'organization_id' => $case->organization_id,
                'assigned_by' => $request->user()->public_id,
            ],
        );
        $this->audit->record($request, $request->user(), 'case.participant_assigned', 'case', $case->id, ['usuarioId' => $userId]);

        return User::query()->where('public_id', $participant->user_id)->firstOrFail();
    }

    public function removeParticipant(Request $request, LegalCase $case, string $userId): void
    {
        $participant = CaseParticipant::query()->where('case_id', $case->id)->where('user_id', $userId)->firstOrFail();
        $participant->delete();
        $this->audit->record($request, $request->user(), 'case.participant_removed', 'case', $case->id, ['usuarioId' => $userId]);
    }

    public function delete(Request $request, LegalCase $case): void
    {
        DB::transaction(function () use ($request, $case): void {
            Document::query()->where('case_id', $case->id)->delete();
            $case->delete();
            $this->audit->record($request, $request->user(), 'case.deleted', 'case', $case->id);
        });
    }

    public function transition(Request $request, LegalCase $case, string $status): LegalCase
    {
        $from = $case->status;
        $case->forceFill(['status' => $status])->save();
        $this->audit->record($request, $request->user(), 'case.status_changed', 'case', $case->id, ['from' => $from, 'to' => $status]);

        return $case->loadCount('documents');
    }

    /** @return EloquentCollection<int, AuditEvent> */
    public function trace(Request $request, LegalCase $case): EloquentCollection
    {
        return AuditEvent::query()->where('organization_id', $request->user()->organization_id)
            ->where('resource_type', 'case')->where('resource_id', $case->id)->orderByDesc('occurred_at')->get();
    }
}
