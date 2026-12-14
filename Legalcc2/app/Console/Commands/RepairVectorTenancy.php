<?php

namespace App\Console\Commands;

use App\Models\Document;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Align document_vectors.organization_id with the owning document (MySQL source of truth).
 * Safe to re-run; does not change embedding values.
 */
class RepairVectorTenancy extends Command
{
    protected $signature = 'legalcloud:repair-vector-tenancy {--dry-run : Report mismatches without updating}';

    protected $description = 'Repair inconsistent organization_id values in the PostgreSQL vector store';

    public function handle(): int
    {
        if (! config('legalcloud.vector.enabled')) {
            $this->warn('VECTOR_DB_ENABLED is false; nothing to repair.');

            return self::SUCCESS;
        }

        if (! extension_loaded('pdo_pgsql')) {
            $this->error('The PHP pdo_pgsql extension is required.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $connection = DB::connection(config('legalcloud.vector.connection'));
        $fixed = 0;
        $orphans = 0;

        try {
            $rows = $connection->select('SELECT id, organization_id, document_id FROM document_vectors');
        } catch (Throwable $exception) {
            $this->error('Unable to read document_vectors: '.$exception->getMessage());

            return self::FAILURE;
        }

        foreach ($rows as $row) {
            $documentOrg = Document::queryWithoutTenant()->whereKey($row->document_id)->value('organization_id');
            if (! is_string($documentOrg) || $documentOrg === '') {
                $orphans++;
                if (! $dryRun) {
                    $connection->delete('DELETE FROM document_vectors WHERE id = ?', [$row->id]);
                }
                continue;
            }

            if ($row->organization_id === $documentOrg) {
                continue;
            }

            $fixed++;
            if (! $dryRun) {
                $connection->update(
                    'UPDATE document_vectors SET organization_id = ?, updated_at = NOW() WHERE id = ?',
                    [$documentOrg, $row->id],
                );
            }
        }

        $this->info(($dryRun ? 'Dry-run: would fix ' : 'Fixed ').$fixed.' vector row(s); orphans '.($dryRun ? 'would delete ' : 'deleted ').$orphans.'.');

        return self::SUCCESS;
    }
}
