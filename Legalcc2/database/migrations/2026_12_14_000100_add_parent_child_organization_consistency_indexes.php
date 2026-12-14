<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paso 8/8: composite lookup for org-scoped user resolution.
 * Child-table (organization_id, parent_id) indexes already exist in
 * 2026_12_14_000000; integrity remains app-enforced via EnforcesParentOrganization.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        if (Schema::hasIndex('users', 'users_organization_id_public_id_index')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->index(['organization_id', 'public_id'], 'users_organization_id_public_id_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasIndex('users', 'users_organization_id_public_id_index')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex('users_organization_id_public_id_index');
        });
    }
};
