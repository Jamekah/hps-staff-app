<?php

namespace App\Actions\Campaigns;

use App\Enums\CampaignContext;
use App\Models\Campaign;
use App\Models\TestDefinition;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validation shared by the campaign actions: the details, and the battery.
 *
 * A battery has at least one test, no duplicates, and only tests available for NEW batteries
 * (active, on an active scale — E2). A test already in the campaign's battery may stay even if
 * the benchmark owner has disabled it since; it just cannot be added anew.
 */
class ValidateCampaign
{
    /**
     * @param  array<string, mixed>  $input  name, description, context, start_date
     * @return array{name: string, description: string|null, context: CampaignContext|null, start_date: string|null}
     *
     * @throws ValidationException
     */
    public function details(array $input): array
    {
        foreach (['description', 'context', 'start_date'] as $field) {
            if (is_string($input[$field] ?? null) && trim($input[$field]) === '') {
                $input[$field] = null;
            }
        }

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'context' => ['nullable', Rule::enum(CampaignContext::class)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
        ], [], [
            'start_date' => __('start date'),
        ])->validate();

        return [
            'name' => trim((string) $data['name']),
            'description' => blank($data['description'] ?? null) ? null : trim((string) $data['description']),
            'context' => isset($data['context']) ? CampaignContext::from((string) $data['context']) : null,
            'start_date' => $data['start_date'] ?? null,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $testIds  in battery order
     * @param  list<int>  $alreadyInBattery  the campaign's current battery (may keep disabled tests)
     * @return list<int>
     *
     * @throws ValidationException
     */
    public function battery(array $testIds, array $alreadyInBattery = []): array
    {
        $ids = array_values(array_map(fn ($id) => (int) $id, array_filter($testIds, fn ($id) => is_numeric($id))));

        if ($ids === []) {
            throw ValidationException::withMessages(['battery' => __('Add at least one test to the battery.')]);
        }

        if (count($ids) > Campaign::MAX_TESTS) {
            throw ValidationException::withMessages(['battery' => __('A battery holds at most :max tests.', ['max' => Campaign::MAX_TESTS])]);
        }

        if (count(array_unique($ids)) !== count($ids)) {
            throw ValidationException::withMessages(['battery' => __('A test can only be in the battery once.')]);
        }

        $available = TestDefinition::query()->availableForBatteries()->whereIn('id', $ids)->pluck('id')->all();
        $refused = array_diff($ids, $available, $alreadyInBattery);

        if ($refused !== []) {
            $names = TestDefinition::query()->whereIn('id', $refused)->orderBy('name')->pluck('name')->all();

            throw ValidationException::withMessages(['battery' => $names === []
                ? __('That test does not exist.')
                : __('Only enabled catalogue tests can be added. Not available: :tests.', ['tests' => implode(', ', $names)])]);
        }

        return $ids;
    }
}
