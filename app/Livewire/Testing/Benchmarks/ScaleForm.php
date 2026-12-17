<?php

namespace App\Livewire\Testing\Benchmarks;

use App\Enums\GradingScaleType;
use App\Grading\GradingScaleValidator;
use App\Livewire\Testing\Benchmarks\Concerns\RequiresBenchmarkOwner;
use App\Models\GradeVocabularyTier;
use App\Models\GradingScale;
use App\Testing\Catalogue\GradingCatalogue;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Create or edit a grading scale (the owner only): its name, type, maximum score and bands,
 * worst first. Validated by GradingScaleValidator and logged by GradingCatalogue. A scale's key
 * never changes; a built-in scale's type is fixed, and a scale that grades active benchmarks
 * keeps its bands. Ported from the Hub's SuperAdmin\GradingScaleForm.
 */
#[Layout('layouts.app')]
class ScaleForm extends Component
{
    use RequiresBenchmarkOwner;

    #[Locked]
    public ?int $scaleId = null;

    #[Locked]
    public bool $isSystem = false;

    public string $key = '';

    public string $name = '';

    public string $type = 'master_ordinal';

    /** Blank = label-only scale (no points). */
    public string $scoreMax = '';

    public bool $active = true;

    /** @var list<array{label: string, score: string}> */
    public array $bands = [];

    public function mount(?int $scale = null): void
    {
        if ($scale === null) {
            $this->bands = [['label' => '', 'score' => ''], ['label' => '', 'score' => '']];

            return;
        }

        $model = GradingScale::query()->with('bands')->findOrFail($scale);

        $this->scaleId = $model->id;
        $this->isSystem = $model->is_system;
        $this->key = $model->key;
        $this->name = $model->name;
        $this->type = $model->type->value;
        $this->scoreMax = $model->score_max === null ? '' : (string) $model->score_max;
        $this->active = $model->active;
        $this->bands = array_map(fn (array $band) => [
            'label' => $band['label'],
            'score' => $band['score'] === null ? '' : (string) $band['score'],
        ], $model->bandsArray());
    }

    public function addBand(): void
    {
        if (count($this->bands) < GradingScaleValidator::MAX_BANDS) {
            $this->bands[] = ['label' => '', 'score' => ''];
        }
    }

    public function removeBand(int $index): void
    {
        $bands = $this->bands;
        unset($bands[$index]);
        $this->bands = array_values($bands);
        $this->resetValidation();
    }

    /**
     * Move a band one place towards the worst (-1) or best (+1) end.
     */
    public function moveBand(int $index, int $direction): void
    {
        $target = $index + ($direction < 0 ? -1 : 1);

        if (! isset($this->bands[$index], $this->bands[$target])) {
            return;
        }

        $bands = $this->bands;
        [$bands[$index], $bands[$target]] = [$bands[$target], $bands[$index]];
        $this->bands = $bands;
        $this->resetValidation();
    }

    public function save(GradingCatalogue $catalogue): void
    {
        $scoreMax = trim($this->scoreMax) === '' ? null : trim($this->scoreMax);

        $input = [
            'key' => trim($this->key),
            'name' => $this->name,
            'type' => $this->type,
            'score_max' => $scoreMax,
            'active' => $this->active,
            // A label-only scale has no scores: hidden score boxes are not sent.
            'bands' => array_map(fn (array $band) => [
                'label' => $band['label'],
                'score' => $scoreMax === null || $band['score'] === '' ? null : $band['score'],
            ], $this->bands),
        ];

        try {
            $scale = $this->scaleId === null
                ? $catalogue->createScale($input)
                : $catalogue->updateScale(GradingScale::query()->findOrFail($this->scaleId), $input);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $field) => [$field === 'score_max' ? 'scoreMax' : $field => $messages])
                ->all());
        }

        session()->flash('status', "{$scale->name} saved.");

        $this->redirectRoute('testing.benchmarks.scales', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.testing.benchmarks.scale-form', [
            'vocabulary' => GradeVocabularyTier::query()->where('active', true)->ordered()->get(),
            'types' => GradingScaleType::cases(),
            'isMasterOrdinal' => $this->type === GradingScaleType::MasterOrdinal->value,
            'awardsPoints' => trim($this->scoreMax) !== '',
        ]);
    }
}
