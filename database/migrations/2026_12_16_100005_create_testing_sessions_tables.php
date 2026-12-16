<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 7: testing sessions and their participants. Squashed from the Hub's 2026_11_03
 * migration, without the organisation or the age-suggestion columns (suggested_age_group,
 * under_15): HPS stores no date of birth and tests adults only.
 *
 * session_participants.age_group stays, always 'Open', so the grading engine runs
 * unmodified. created_by RESTRICTs; added_by is incidental and is nulled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('testing_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->restrictOnDelete();
            $table->string('title', 100);
            $table->date('session_date');
            $table->string('status', 20)->default('open');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['campaign_id', 'session_date', 'id']);
        });

        Schema::create('session_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('testing_session_id')->constrained('testing_sessions')->restrictOnDelete();
            $table->foreignId('athlete_id')->constrained('athletes')->restrictOnDelete();
            $table->string('age_group', 20)->default('Open');
            $table->boolean('gender_unmapped')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['testing_session_id', 'athlete_id']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE testing_sessions ADD CONSTRAINT testing_sessions_status CHECK (status IN ('open', 'finalised'))");
            DB::statement("ALTER TABLE session_participants ADD CONSTRAINT session_participants_age_group CHECK (age_group IN ('Open'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('session_participants');
        Schema::dropIfExists('testing_sessions');
    }
};
