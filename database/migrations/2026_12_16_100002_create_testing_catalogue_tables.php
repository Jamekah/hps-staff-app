<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Phase 7: the Testing catalogue — grade vocabulary, grading scales, test definitions,
 * cohorts and versioned benchmark sets. Squashed from the Hub's catalogue migrations
 * (2026_10_26 to 2026_10_28), with HPS's adults-only cohorts.
 *
 * The fixed rows are inserted here with the query builder, not by a seeder: Laravel Cloud
 * runs `migrate` on deploy but never runs seeders. The benchmark sets themselves are
 * written by the seed migration that follows the other Testing tables, because they must
 * pass the validator.
 *
 * Check constraints and the generated column need MySQL 8.0.16+; production runs 8.0.39.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // --- The master grade vocabulary: 7 tiers, worst to best. --------------------------
        Schema::create('grade_vocabulary', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('ordinal')->unique();
            $table->string('label', 50)->unique();
            $table->char('colour', 7);
            $table->boolean('active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE grade_vocabulary ADD CONSTRAINT grade_vocabulary_ordinal_range CHECK (ordinal BETWEEN 1 AND 7)');
        }

        DB::table('grade_vocabulary')->insert(array_map(fn (array $tier) => [
            'ordinal' => $tier[0],
            'label' => $tier[1],
            'colour' => $tier[2],
            'active' => true,
            'is_system' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], [
            [1, 'Very Poor', '#922b21'],
            [2, 'Poor', '#e74c3c'],
            [3, 'Below Average', '#e67e22'],
            [4, 'Average', '#f39c12'],
            [5, 'Good', '#58d68d'],
            [6, 'Very Good', '#27ae60'],
            [7, 'Excellent', '#1a7a4a'],
        ]));

        // --- Grading scales and their bands. ------------------------------------------------
        Schema::create('grading_scales', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('name', 100);
            $table->string('type', 20);
            $table->unsignedTinyInteger('score_max')->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('grading_scale_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scale_id')->constrained('grading_scales')->cascadeOnDelete();
            $table->string('label', 50);
            $table->unsignedTinyInteger('score')->nullable();
            $table->unsignedTinyInteger('position');
            $table->timestamps();

            $table->unique(['scale_id', 'label']);
            $table->unique(['scale_id', 'position']);
        });

        $scales = [
            ['standard_7', 'Standard (7 grades)', 'master_ordinal', 7, [
                ['Very Poor', 1], ['Poor', 2], ['Below Average', 3], ['Average', 4], ['Good', 5], ['Very Good', 6], ['Excellent', 7],
            ]],
            ['sprint_3', 'Sprint (3 grades)', 'qualitative', 3, [
                ['Poor', 1], ['Acceptable', 2], ['Pass', 3],
            ]],
            ['overall_6', 'Overall (6 grades)', 'master_ordinal', null, [
                ['Poor', null], ['Below Average', null], ['Average', null], ['Good', null], ['Very Good', null], ['Excellent', null],
            ]],
        ];

        foreach ($scales as [$key, $name, $type, $scoreMax, $bands]) {
            $scaleId = DB::table('grading_scales')->insertGetId([
                'key' => $key,
                'name' => $name,
                'type' => $type,
                'score_max' => $scoreMax,
                'active' => true,
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('grading_scale_bands')->insert(array_map(fn (array $band, int $index) => [
                'scale_id' => $scaleId,
                'label' => $band[0],
                'score' => $band[1],
                'position' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ], $bands, array_keys($bands)));
        }

        // --- The 18-test HPS battery, with empty guidance. ----------------------------------
        Schema::create('test_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('name', 100);
            $table->string('unit', 20);
            $table->string('trial_kind', 20);
            $table->unsignedTinyInteger('trial_count')->nullable();
            $table->json('trial_fields')->nullable();
            $table->string('result_rule', 20);
            $table->string('direction', 20);
            $table->boolean('bilateral')->default(false);
            $table->foreignId('grading_scale_id')->constrained('grading_scales')->restrictOnDelete();
            $table->string('category', 50)->nullable();
            $table->boolean('active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->text('notes')->nullable();
            // Guidance, written by the benchmark owner over time.
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            $table->string('sample_image_path')->nullable();
            $table->string('video_tutorial_url', 2048)->nullable();
            $table->timestamps();
        });

        $scaleIds = DB::table('grading_scales')->pluck('id', 'key');

        // key, name, unit, trial_kind, trial_count, trial_fields, result_rule, direction, bilateral, scale, category
        $tests = [
            ['sit_and_reach', 'Sit & Reach', 'cm', 'repeated', 3, null, 'max', 'higherIsBetter', false, 'standard_7', 'Flexibility'],
            ['vertical_reach_jump', 'Vertical Reach Jump', 'cm', 'composite', null, ['reach', 'jump'], 'jumpReach', 'higherIsBetter', false, 'standard_7', 'Power'],
            ['situp_1min', 'Sit-up 1 Min Rep Max', 'reps', 'single', null, null, 'single', 'higherIsBetter', false, 'standard_7', 'Strength'],
            ['pushup_1min', 'Push-up 1 Min Rep Max', 'reps', 'single', null, null, 'single', 'higherIsBetter', false, 'standard_7', 'Strength'],
            ['t_test_agility', 'T-Test Agility', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'standard_7', 'Agility'],
            ['pro_agility', 'Pro-Agility', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'standard_7', 'Agility'],
            ['five_0_five_agility', '5-0-5 Agility', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'standard_7', 'Agility'],
            ['bench_barbell_hang_pull', 'Bench Barbell Hang-Pull', 'reps', 'single', null, null, 'single', 'higherIsBetter', false, 'standard_7', 'Strength'],
            ['single_leg_jump', 'Single Leg Jump', 'm', 'repeated', 3, null, 'max', 'higherIsBetter', true, 'standard_7', 'Power'],
            ['standing_broad_jump', 'Standing Broad Jump', 'm', 'repeated', 3, null, 'max', 'higherIsBetter', false, 'standard_7', 'Power'],
            ['med_ball_overhead_throw', 'Med Ball Overhead Throw', 'm', 'repeated', 3, null, 'max', 'higherIsBetter', false, 'standard_7', 'Power'],
            ['med_ball_side_throws', 'Med Ball Side Throws', 'm', 'repeated', 3, null, 'max', 'higherIsBetter', true, 'standard_7', 'Power'],
            ['sprint_5m', '5m Sprint', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'sprint_3', 'Speed'],
            ['sprint_10m', '10m Sprint', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'sprint_3', 'Speed'],
            ['sprint_20m', '20m Sprint', 'sec', 'repeated', 3, null, 'min', 'lowerIsBetter', false, 'sprint_3', 'Speed'],
            ['hand_grip_dynamometer', 'Hand Grip Dynamometer', 'kg', 'repeated', 3, null, 'max', 'higherIsBetter', true, 'standard_7', 'Strength'],
            ['yoyo_intermittent_recovery', 'Yoyo Intermittent Recovery', 'level', 'single', null, null, 'single', 'higherIsBetter', false, 'standard_7', 'Endurance'],
            ['ergo_rower_500m', '500m Ergo Rower', 'min', 'single', null, null, 'single', 'lowerIsBetter', false, 'standard_7', 'Endurance'],
        ];

        DB::table('test_definitions')->insert(array_map(fn (array $test) => [
            'key' => $test[0],
            'name' => $test[1],
            'unit' => $test[2],
            'trial_kind' => $test[3],
            'trial_count' => $test[4],
            'trial_fields' => $test[5] === null ? null : json_encode($test[5]),
            'result_rule' => $test[6],
            'direction' => $test[7],
            'bilateral' => $test[8],
            'grading_scale_id' => $scaleIds[$test[9]],
            'category' => $test[10],
            'active' => true,
            'is_system' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $tests));

        // --- Cohorts: adults only, so two. ---------------------------------------------------
        Schema::create('cohorts', function (Blueprint $table) {
            $table->id();
            $table->string('gender', 30);
            $table->string('age_group', 20);
            $table->boolean('active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['gender', 'age_group']);
        });

        foreach (['Male', 'Female'] as $gender) {
            DB::table('cohorts')->insert([
                'gender' => $gender,
                'age_group' => 'Open',
                'active' => true,
                'is_system' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // --- Versioned benchmark sets: copy-on-write, never edited in place. ----------------
        Schema::create('benchmark_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_id')->constrained('test_definitions')->restrictOnDelete();
            $table->foreignId('cohort_id')->constrained('cohorts')->restrictOnDelete();
            $table->foreignId('scale_id')->constrained('grading_scales')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('status', 20)->default('active');
            // 1 while active, null once superseded: with the unique index below, the database
            // itself allows only one active set per test × cohort.
            $table->unsignedTinyInteger('active_slot')->nullable()->storedAs("case when status = 'active' then 1 else null end");
            $table->string('source', 20)->default('manual');
            $table->foreignId('derived_from_id')->nullable()->constrained('benchmark_sets')->restrictOnDelete();
            // The Hub's derivation record. HPS derives nothing, so it stays null.
            $table->json('derivation')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('superseded_at')->nullable();

            $table->unique(['test_id', 'cohort_id', 'version']);
            $table->unique(['test_id', 'cohort_id', 'active_slot'], 'benchmark_sets_one_active');
        });

        Schema::create('benchmark_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('benchmark_set_id')->constrained('benchmark_sets')->restrictOnDelete();
            $table->string('label', 50);
            $table->unsignedTinyInteger('score');
            $table->decimal('lo', 12, 3)->nullable();
            $table->decimal('hi', 12, 3)->nullable();
            $table->unsignedTinyInteger('position');

            $table->unique(['benchmark_set_id', 'label']);
            $table->unique(['benchmark_set_id', 'position']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE benchmark_sets ADD CONSTRAINT benchmark_sets_status CHECK (status IN ('active', 'superseded'))");
            DB::statement("ALTER TABLE benchmark_sets ADD CONSTRAINT benchmark_sets_source CHECK (source IN ('manual', 'derived'))");
            DB::statement('ALTER TABLE benchmark_sets ADD CONSTRAINT benchmark_sets_version CHECK (version >= 1)');
            DB::statement('ALTER TABLE benchmark_bands ADD CONSTRAINT benchmark_bands_range CHECK (lo IS NULL OR hi IS NULL OR lo < hi)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('benchmark_bands');
        Schema::dropIfExists('benchmark_sets');
        Schema::dropIfExists('cohorts');
        Schema::dropIfExists('test_definitions');
        Schema::dropIfExists('grading_scale_bands');
        Schema::dropIfExists('grading_scales');
        Schema::dropIfExists('grade_vocabulary');
    }
};
