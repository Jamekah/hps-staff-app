<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 7: the append-only Testing audit log — the Hub's audit_logs without the
 * organisation. Rows are never updated or deleted by the app.
 *
 * actor_id RESTRICTs, so a user with entries cannot be deleted; User::deletionBlockers()
 * counts them and the super admin is told to deactivate instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('testing_audit_logs', function (Blueprint $table) {
            $table->id();
            // Null only for entries written by a migration or the console.
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 64)->index();
            $table->string('target_type', 32)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['target_type', 'target_id']);
            $table->index(['actor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('testing_audit_logs');
    }
};
