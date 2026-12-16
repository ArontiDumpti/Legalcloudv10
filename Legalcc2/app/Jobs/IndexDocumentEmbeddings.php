<?php

namespace App\Jobs;

use App\Domain\AI\EmbeddingProviderFailed;
use App\Domain\AI\EmbeddingProviderNotConfigured;
use App\Domain\AI\ProviderNotConfigured;
use App\Domain\AI\VectorIndexService;
use App\Domain\Tenancy\TenantContext;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\DocumentVersion;
use App\Models\ProcessingJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class IndexDocumentEmbeddings implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public readonly string $documentVersionId,
        public readonly ?string $processingJobId = null,
    ) {
        $this->onQueue('document-processing');
    }

    public function handle(VectorIndexService $vectors): void
    {
        $job = $this->processingJobId === null
            ? null
            : ProcessingJob::queryWithoutTenant()->find($this->processingJobId);

        $organizationId = $job?->organization_id;
        if ($organizationId === null) {
            $version = DocumentVersion::queryWithoutTenant()->find($this->documentVersionId);
            $organizationId = $version === null
                ? null
                : Document::queryWithoutTenant()->whereKey($version->document_id)->value('organization_id');
        }

        if (! is_string($organizationId) || $organizationId === '') {
            $job?->update([
                'status' => 'failed',
                'progress' => 0,
                'error_code' => 'tenant_unavailable',
                'completed_at' => now(),
            ]);

            return;
        }

        // Document may be loaded above without tenant; re-resolve under context.
        app(TenantContext::class)->runAs($organizationId, function () use ($vectors, $job): void {
            if (! config('legalcloud.vector.enabled')) {
                $job?->update([
                    'status' => 'failed',
                    'progress' => 0,
                    'error_code' => 'vector_store_disabled',
                    'completed_at' => now(),
                ]);

                return;
            }

            $job?->update(['status' => 'processing', 'progress' => 10, 'started_at' => now()]);

            try {
                $version = DocumentVersion::query()->with('document')->findOrFail($this->documentVersionId);
                $vectors->forgetVersion($version->id);
                DocumentChunk::query()->where('document_version_id', $version->id)
                    ->orderBy('chunk_index')
                    ->chunkById(100, function ($chunks) use ($vectors): void {
                        foreach ($chunks as $chunk) {
                            $vectors->index($chunk);
                        }
                    });
                if ($version->id === $version->document->current_version_id) {
                    $vectors->retainVersion($version->document_id, $version->id);
                }
                $job?->update(['status' => 'completed', 'progress' => 100, 'completed_at' => now()]);
            } catch (Throwable $exception) {
                $job?->update([
                    'status' => 'failed',
                    'progress' => 0,
                    'error_code' => $this->errorCode($exception),
                    'completed_at' => now(),
                ]);
            }
        });
    }

    private function errorCode(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof EmbeddingProviderNotConfigured, $exception instanceof ProviderNotConfigured => 'embedding_provider_unavailable',
            $exception instanceof EmbeddingProviderFailed => 'embedding_provider_failed',
            default => 'embedding_processing_failed',
        };
    }
}
