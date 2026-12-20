<?php

namespace App\Livewire\Hooks;

use Livewire\ComponentHook;

/**
 * Every form in the app: when a button press (a component method — Save, Create, Record…)
 * comes back with validation errors, the messages travel with the response as the
 * "formErrors" effect, and resources/js/form-errors.js shows them in a pop-up. Inline red
 * messages on their own were easy to miss; people took the form for broken.
 *
 * Read on the server because Livewire's own snapshot keeps only errors keyed to a component
 * property, and many messages (from the actions) are not.
 *
 * Only a press that itself failed raises the pop-up: errors from an earlier press stay in the
 * bag across requests, so a later Cancel or Next must not show them again. A press failed when
 * it leaves errors and either replaced the bag (a thrown validation error, or resetValidation()
 * followed by addError()) or changed what it holds (addError() alone). Typing (property updates,
 * which run before any call, including real-time #[Validate]) and Livewire's internal calls
 * ($set, $refresh, uploads…) never raise it.
 */
class ReportsFormErrors extends ComponentHook
{
    private bool $pressed = false;

    private ?int $bagBefore = null;

    /** @var array<string, list<string>> */
    private array $messagesBefore = [];

    public function call($method, $params, $returnEarly): void
    {
        if ($this->pressed || str_starts_with((string) $method, '$') || str_starts_with((string) $method, '_')) {
            return;
        }

        $this->pressed = true;
        $bag = $this->component->getErrorBag();
        $this->bagBefore = spl_object_id($bag);
        $this->messagesBefore = $bag->toArray();
    }

    public function dehydrate($context): void
    {
        if (! $this->pressed) {
            return;
        }

        $bag = $this->component->getErrorBag();
        $failed = $bag->isNotEmpty()
            && (spl_object_id($bag) !== $this->bagBefore || $bag->toArray() !== $this->messagesBefore);

        if ($failed) {
            $context->addEffect('formErrors', array_values(array_unique($bag->all())));
        }
    }
}
