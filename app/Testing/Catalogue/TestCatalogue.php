<?php

namespace App\Testing\Catalogue;

use App\Grading\TestDefinitionValidator;
use App\Models\BenchmarkSet;
use App\Models\GradingScale;
use App\Models\TestDefinition;
use App\Testing\TestGuidanceImage;
use App\Testing\TestingAudit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only write path for test definitions and their guidance — the owner's alone
 * (manage-benchmarks). Ported from the Hub's SuperAdmin\TestCatalogue.
 *
 * Every method checks the owner first (anyone else: 403), validates with TestDefinitionValidator,
 * and writes a Testing log entry recording who changed what, old → new. Switching a test off only
 * removes it from NEW batteries. The 18 built-in tests can be switched off but never deleted.
 * The sample image is stored privately (TestGuidanceImage).
 */
class TestCatalogue
{
    use AuthorisesOwner;

    public function __construct(private TestDefinitionValidator $validator) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input, ?UploadedFile $sampleImage = null): TestDefinition
    {
        $actor = $this->authoriseOwner();
        $data = $this->validator->validate($input, null, $sampleImage);

        $test = new TestDefinition;
        $test->forceFill([...$data, 'is_system' => false])->save();

        if ($sampleImage !== null) {
            TestGuidanceImage::replace($test, $sampleImage);
        }

        TestingAudit::record($actor, TestingAudit::TEST_DEFINITION_CREATED, $test, [
            'key' => $test->key,
            'new' => $this->snapshot($test),
        ]);

        return $test;
    }

    /**
     * Update the structural fields and the guidance pack. The key never changes.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(TestDefinition $test, array $input, ?UploadedFile $sampleImage = null, bool $removeSampleImage = false): TestDefinition
    {
        $actor = $this->authoriseOwner();
        // A different key in the input is rejected by the validator (the key never changes).
        $data = $this->validator->validate($input + ['key' => $test->key], $test, $sampleImage);
        $before = $this->snapshot($test);

        $test->forceFill($data)->save();

        if ($sampleImage !== null) {
            TestGuidanceImage::replace($test, $sampleImage);
        } elseif ($removeSampleImage) {
            TestGuidanceImage::remove($test);
        }

        $changes = $this->changes($before, $this->snapshot($test->fresh() ?? $test));

        if ($changes !== []) {
            TestingAudit::record($actor, TestingAudit::TEST_DEFINITION_UPDATED, $test, ['key' => $test->key, 'changes' => $changes]);
        }

        return $test;
    }

    /**
     * Switch a test on or off (off = hidden from NEW batteries; kept otherwise).
     * Re-enabling re-validates, so a test cannot come back on an inactive scale.
     */
    public function setActive(TestDefinition $test, bool $active): TestDefinition
    {
        return $this->update($test, [...$this->inputFor($test), 'active' => $active]);
    }

    /**
     * Hard-delete a test the owner created and nothing uses yet. Built-in tests are refused (switch
     * them off instead).
     */
    public function delete(TestDefinition $test): void
    {
        $actor = $this->authoriseOwner();

        if ($test->is_system) {
            throw ValidationException::withMessages(['test' => __('“:key” is a built-in test: it can be switched off, but not deleted.', ['key' => $test->key])]);
        }

        if (DB::table('campaign_tests')->where('test_definition_id', $test->id)->exists()) {
            throw ValidationException::withMessages(['test' => __('“:key” is in a campaign’s battery, so it cannot be deleted. Switch it off instead.', ['key' => $test->key])]);
        }

        if (BenchmarkSet::query()->where('test_id', $test->id)->exists()) {
            throw ValidationException::withMessages(['test' => __('“:key” has benchmark history, so it cannot be deleted. Switch it off instead.', ['key' => $test->key])]);
        }

        $snapshot = $this->snapshot($test);

        $imagePath = $test->sample_image_path;
        $test->delete();

        if ($imagePath !== null) {
            TestGuidanceImage::disk()->delete($imagePath);
        }

        TestingAudit::record($actor, TestingAudit::TEST_DEFINITION_DELETED, $test, ['key' => $test->key, 'old' => $snapshot]);
    }

    /**
     * A test's current values in the validator's input shape.
     *
     * @return array<string, mixed>
     */
    public function inputFor(TestDefinition $test): array
    {
        return [
            'key' => $test->key,
            'name' => $test->name,
            'unit' => $test->unit,
            'trial_kind' => $test->trial_kind->value,
            'trial_count' => $test->trial_count,
            'trial_fields' => $test->trial_fields,
            'result_rule' => $test->result_rule->value,
            'direction' => $test->direction->value,
            'bilateral' => $test->bilateral,
            'grading_scale_id' => $test->grading_scale_id,
            'category' => $test->category,
            'active' => $test->active,
            'notes' => $test->notes,
            'description' => $test->description,
            'instructions' => $test->instructions,
            'video_tutorial_url' => $test->video_tutorial_url,
        ];
    }

    /**
     * Audit snapshot: every configurable field, with the scale by key (readable in the log).
     *
     * @return array<string, mixed>
     */
    private function snapshot(TestDefinition $test): array
    {
        $values = $this->inputFor($test);
        unset($values['key'], $values['grading_scale_id']);

        return [
            ...$values,
            'grading_scale' => GradingScale::query()->whereKey($test->grading_scale_id)->value('key'),
            'sample_image_path' => $test->sample_image_path,
        ];
    }

    /**
     * Fields that differ: ['field' => ['from' => old, 'to' => new]].
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function changes(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $value) {
            if (($before[$field] ?? null) !== $value) {
                $changes[$field] = ['from' => $before[$field] ?? null, 'to' => $value];
            }
        }

        return $changes;
    }
}
