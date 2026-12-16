<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\RecordScope;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AuditEventResource;
use App\Models\AuditEvent;
use App\Models\ProcessingJob;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function show(Request $request, RecordScope $scope)
    {
        $user = $request->user();
        $payload = ['recentActivity' => []];

        if ($user->allows('cases.read')) {
            $cases = $scope->cases($user);
            $payload['cases'] = [
                'total' => (clone $cases)->count(),
                'open' => (clone $cases)->where('status', 'open')->count(),
                'inReview' => (clone $cases)->where('status', 'in_review')->count(),
                'active' => (clone $cases)->whereNotIn('status', ['closed', 'archived'])->count(),
                'matters' => (clone $cases)
                    ->reorder()
                    ->select('matter')
                    ->selectRaw('COUNT(*) as total')
                    ->selectRaw("SUM(CASE WHEN status NOT IN ('closed', 'archived') THEN 1 ELSE 0 END) as active")
                    ->groupBy('matter')
                    ->get()
                    ->map(fn ($row) => [
                        'matter' => $row->matter,
                        'total' => (int) $row->total,
                        'active' => (int) $row->active,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        $documents = null;
        $jobs = null;
        if ($user->allows('documents.read')) {
            $documents = $scope->documents($user);
            $payload['documents'] = [
                'total' => (clone $documents)->count(),
                'indexed' => (clone $documents)->where('status', 'indexed')->count(),
                'pendingOcr' => (clone $documents)->whereIn('status', ['processing', 'uploaded', 'stored'])->count(),
            ];
        }

        if ($user->allows('documents.process')) {
            $jobs = ProcessingJob::query()->where('organization_id', $user->organization_id);
            $payload['processing'] = [
                'queued' => (clone $jobs)->where('status', 'queued')->count(),
                'failed' => (clone $jobs)->where('status', 'failed')->count(),
            ];
        }

        if ($documents instanceof Builder) {
            $payload['activity'] = $this->weekSeries($documents, $jobs);
        }

        if ($user->allows('audit.read')) {
            $payload['recentActivity'] = AuditEventResource::collection(
                AuditEvent::query()->where('organization_id', $user->organization_id)->orderByDesc('occurred_at')->limit(5)->get(),
            )->resolve();
        }

        return response()->json($payload);
    }

    /**
     * @param  Builder<\App\Models\Document>  $documents
     * @param  Builder<ProcessingJob>|null  $jobs
     * @return list<array{date: string, label: string, documents: int, processing: int}>
     */
    private function weekSeries(Builder $documents, ?Builder $jobs): array
    {
        $start = now()->startOfDay()->subDays(6);
        $labels = [0 => 'Dom', 1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb'];
        $uploaded = $this->countsByDay($documents, $start);
        $processed = $jobs instanceof Builder ? $this->countsByDay($jobs, $start) : [];
        $series = [];
        for ($offset = 0; $offset < 7; $offset++) {
            $day = $start->copy()->addDays($offset);
            $key = $day->toDateString();
            $series[] = [
                'date' => $key,
                'label' => $labels[(int) $day->dayOfWeek],
                'documents' => (int) ($uploaded[$key] ?? 0),
                'processing' => (int) ($processed[$key] ?? 0),
            ];
        }

        return $series;
    }

    /** @return array<string, int> */
    private function countsByDay(Builder $query, Carbon $start): array
    {
        $driver = $query->getConnection()->getDriverName();
        $day = $driver === 'sqlite' ? "strftime('%Y-%m-%d', created_at)" : 'DATE(created_at)';

        return (clone $query)
            ->where('created_at', '>=', $start)
            ->reorder()
            ->selectRaw($day.' as day')
            ->selectRaw('COUNT(*) as total')
            ->groupByRaw($day)
            ->pluck('total', 'day')
            ->map(fn ($total) => (int) $total)
            ->all();
    }
}
