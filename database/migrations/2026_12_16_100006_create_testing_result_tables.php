<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 7: graded results. Squashed from the Hub's 2026_11_04 migration, without the
 * organisation.
 *
 * test_results.benchmark_set_id is the stamp: the exact benchmark version that graded the
 * result, so a later benchmark edit never changes it. graded_by is incidental and is nulled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('athlete_session_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('testing_session_id')->constrained('testing_sessions')->restrictOnDelete();
            $table->foreignId('session_participant_id')->unique()->constrained('session_participants')->restrictOnDelete();
            $table->foreignId('athlete_id')->constrained('athletes')->restrictOnDelete();
            $table->string('gender', 30);
            $table->string('age_group', 20)->default('Open');
            $table->decimal('acquired', 6, 1);
            $table->unsignedSmallInteger('maximum');
            $table->decimal('total_percent', 7, 3)->nullable();
            $table->string('overall_grade', 30)->nullable();
            $table->string('flag', 30)->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['testing_session_id', 'athlete_id']);
        });

        Schema::create('test_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('athlete_session_result_id')->constrained('athlete_session_results')->restrictOnDelete();
            $table->foreignId('test_definition_id')->constrained('test_definitions')->restrictOnDelete();
            $table->foreignId('benchmark_set_id')->nullable()->constrained('benchmark_sets')->restrictOnDelete();
            $table->boolean('cohort_fallback')->default(false);
            $table->boolean('performed')->default(false);
            $table->decimal('contribution', 5, 1)->default(0);
            $table->unsignedTinyInteger('score_max');
            $table->string('flag', 30)->nullable();
            $table->json('sides');
            $table->timestamps();

            $table->unique(['athlete_session_result_id', 'test_definition_id'], 'test_results_unique');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE athlete_session_results ADD CONSTRAINT athlete_session_results_age_group CHECK (age_group IN ('Open'))");
            DB::statement("ALTER TABLE test_results ADD CONSTRAINT test_results_flag CHECK (flag IS NULL OR flag IN ('no_benchmark', 'out_of_range'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('test_results');
        Schema::dropIfExists('athlete_session_results');
    }
};
