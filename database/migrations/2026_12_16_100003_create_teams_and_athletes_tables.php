<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 7: the teams and athletes HPS staff test. Squashed from the Hub's
 * 2026_10_07 and 2026_10_13 migrations, without the organisation, contact details,
 * date of birth, guardians or photo.
 *
 * Teams and athletes are soft-deleted — a deliberate deviation, since nothing else in this
 * app is — so past results always keep their names.
 *
 * created_by and adult_confirmed_by RESTRICT: anyone who authored testing data cannot be
 * deleted (User::deletionBlockers() names it). Deactivating is the answer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sport', 100);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('athletes', function (Blueprint $table) {
            $table->id();
            $table->string('full_name');
            $table->string('gender', 20);
            // Adults only: who confirmed this athlete is 18 or over, and when. No date of birth.
            $table->timestamp('adult_confirmed_at');
            $table->foreignId('adult_confirmed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // The same name and gender is warned about (no date of birth to tell people apart).
            $table->index(['full_name', 'gender']);
        });

        Schema::create('athlete_team', function (Blueprint $table) {
            $table->id();
            // Restrict: memberships are history and must never vanish with a hard delete upstream.
            $table->foreignId('athlete_id')->constrained('athletes')->restrictOnDelete();
            $table->foreignId('team_id')->constrained('teams')->restrictOnDelete();
            $table->enum('status', ['active', 'archived'])->default('active');
            $table->date('joined_at');
            $table->date('archived_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['athlete_id', 'team_id']);
            $table->index(['team_id', 'status']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE athletes ADD CONSTRAINT athletes_gender CHECK (gender IN ('male', 'female'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('athlete_team');
        Schema::dropIfExists('athletes');
        Schema::dropIfExists('teams');
    }
};
