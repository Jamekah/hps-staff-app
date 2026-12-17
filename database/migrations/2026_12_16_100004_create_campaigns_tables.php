<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 7: testing campaigns, their ordered battery and the benchmark versions pinned for
 * them. Squashed from the Hub's 2026_11_02 and 2026_11_07 migrations, without the
 * organisation or the sharing columns.
 *
 * created_by RESTRICTs (anyone who authored testing data cannot be deleted).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->restrictOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('context', 20)->nullable();
            $table->date('start_date')->nullable();
            $table->string('status', 20)->default('active');
            $table->boolean('battery_locked')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('campaign_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->restrictOnDelete();
            $table->foreignId('test_definition_id')->constrained('test_definitions')->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['campaign_id', 'test_definition_id']);
            $table->index(['campaign_id', 'position']);
        });

        Schema::create('campaign_benchmark_pins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->restrictOnDelete();
            $table->foreignId('test_definition_id')->constrained('test_definitions')->restrictOnDelete();
            $table->foreignId('cohort_id')->constrained('cohorts')->restrictOnDelete();
            $table->foreignId('benchmark_set_id')->nullable()->constrained('benchmark_sets')->restrictOnDelete();
            $table->boolean('cohort_fallback')->default(false);
            $table->string('flag', 30)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['campaign_id', 'test_definition_id', 'cohort_id'], 'campaign_pins_unique');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE campaigns ADD CONSTRAINT campaigns_status CHECK (status IN ('active', 'closed'))");
            DB::statement("ALTER TABLE campaigns ADD CONSTRAINT campaigns_context CHECK (context IS NULL OR context IN ('season', 'event', 'other'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_benchmark_pins');
        Schema::dropIfExists('campaign_tests');
        Schema::dropIfExists('campaigns');
    }
};
