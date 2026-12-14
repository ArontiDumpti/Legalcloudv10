<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paso 5/8: denormalize organization_id onto document/case child tables so
 * BelongsToTenant global scopes can fail-closed without joining parents.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = [
        'document_versions',
        'document_chunks',
        'case_participants',
        'assistant_messages',
        'citations',
    ];

    public function up(): void
    {
        Schema::table('document_versions', function (Blueprint $table): void {
            $table->foreignUuid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['organization_id', 'document_id']);
        });

        Schema::table('document_chunks', function (Blueprint $table): void {
            $table->foreignUuid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['organization_id', 'document_version_id']);
        });

        Schema::table('case_participants', function (Blueprint $table): void {
            $table->foreignUuid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['organization_id', 'case_id']);
        });

        Schema::table('assistant_messages', function (Blueprint $table): void {
            $table->foreignUuid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['organization_id', 'conversation_id']);
        });

        Schema::table('citations', function (Blueprint $table): void {
            $table->foreignUuid('organization_id')->nullable()->constrained()->cascadeOnDelete();
            $table->index(['organization_id', 'document_id']);
        });

        $this->backfill();

        // Orphans without a resolvable parent cannot be tenant-scoped safely.
        foreach ($this->tables as $table) {
            DB::table($table)->whereNull('organization_id')->delete();
        }

        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->uuid('organization_id')->nullable(false)->change();
            });
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->tables) as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropConstrainedForeignId('organization_id');
            });
        }
    }

    private function backfill(): void
    {
        // Correlated subqueries work on both MySQL and SQLite.
        DB::update('
            UPDATE document_versions
            SET organization_id = (
                SELECT documents.organization_id FROM documents WHERE documents.id = document_versions.document_id
            )
            WHERE organization_id IS NULL
        ');

        DB::update('
            UPDATE document_chunks
            SET organization_id = (
                SELECT document_versions.organization_id FROM document_versions
                WHERE document_versions.id = document_chunks.document_version_id
            )
            WHERE organization_id IS NULL
        ');

        DB::update('
            UPDATE case_participants
            SET organization_id = (
                SELECT legal_cases.organization_id FROM legal_cases WHERE legal_cases.id = case_participants.case_id
            )
            WHERE organization_id IS NULL
        ');

        DB::update('
            UPDATE assistant_messages
            SET organization_id = (
                SELECT conversations.organization_id FROM conversations
                WHERE conversations.id = assistant_messages.conversation_id
            )
            WHERE organization_id IS NULL
        ');

        DB::update('
            UPDATE citations
            SET organization_id = (
                SELECT conversations.organization_id
                FROM assistant_messages
                INNER JOIN conversations ON conversations.id = assistant_messages.conversation_id
                WHERE assistant_messages.id = citations.assistant_message_id
            )
            WHERE organization_id IS NULL
        ');
    }
};
