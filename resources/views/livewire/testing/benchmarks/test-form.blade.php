{{--
    Create or edit a test (owner only): how it is measured, and its guidance for testers. Once a
    test has benchmarks, the fields that grading depends on are locked by the validator.
--}}
@php
    $field = 'mt-1 block w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-2 text-sm text-ink caret-accent placeholder:text-ink-500 focus:border-ink focus:ring-0';
    $link = 'inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0';
    $check = 'size-5 rounded border-ink-400 text-ink focus:ring-ink';
@endphp

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-3xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <a href="{{ route('testing.benchmarks.tests') }}" wire:navigate class="{{ $link }}">← All tests</a>
            <h2 class="mt-1 break-words text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $existing ? $existing->name : 'New test' }}</h2>
            @if ($isSystem)
                <p class="text-sm text-ink-600">A built-in test: it can be switched off, but not deleted.</p>
            @endif
        </div>

        <form wire:submit="save" class="space-y-4">
            <div class="hps-panel">
                <div class="hps-panel-head"><h3 class="text-sm font-bold tracking-tight text-ink">How it is measured</h3></div>
                <div class="grid gap-3 p-3.5 sm:grid-cols-2">
                    <div>
                        <x-input-label for="test-name" value="Name" />
                        <input id="test-name" type="text" wire:model="name" maxlength="100" class="{{ $field }}">
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="test-key" value="Key (never changes)" />
                        <input id="test-key" type="text" wire:model="key" maxlength="50" placeholder="e.g. sit_and_reach"
                            @disabled($existing) class="{{ $field }} disabled:bg-ink-100 disabled:text-ink-600">
                        <x-input-error :messages="$errors->get('key')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="test-unit" value="Unit" />
                        <input id="test-unit" type="text" wire:model="unit" maxlength="20" list="test-units" class="{{ $field }}">
                        <datalist id="test-units">@foreach (\App\Livewire\Testing\Benchmarks\TestForm::UNITS as $unit)<option value="{{ $unit }}">@endforeach</datalist>
                        <x-input-error :messages="$errors->get('unit')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="test-category" value="Category (optional)" />
                        <input id="test-category" type="text" wire:model="category" maxlength="50" list="test-categories" class="{{ $field }}">
                        <datalist id="test-categories">@foreach (\App\Livewire\Testing\Benchmarks\TestForm::CATEGORIES as $category)<option value="{{ $category }}">@endforeach</datalist>
                        <x-input-error :messages="$errors->get('category')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="test-kind" value="Trials" />
                        <select id="test-kind" wire:model.live="trial_kind" class="{{ $field }}">
                            @foreach ($trialKinds as $kind)
                                <option value="{{ $kind->value }}">{{ $kind->label() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('trial_kind')" class="mt-1" />
                    </div>
                    @if ($trial_kind === 'repeated')
                        <div>
                            <x-input-label for="test-count" value="Number of trials" />
                            <input id="test-count" type="number" inputmode="numeric" min="1" max="10" wire:model="trial_count" class="{{ $field }}">
                            <x-input-error :messages="$errors->get('trial_count')" class="mt-1" />
                        </div>
                    @elseif ($trial_kind === 'composite')
                        <div>
                            <x-input-label for="test-fields" value="Parts, comma-separated" />
                            <input id="test-fields" type="text" wire:model="trial_fields" placeholder="e.g. reach, jump" class="{{ $field }}">
                            <x-input-error :messages="$errors->get('trial_fields')" class="mt-1" />
                        </div>
                    @else
                        <div class="hidden sm:block"></div>
                    @endif
                    <div>
                        <x-input-label for="test-rule" value="Result" />
                        <select id="test-rule" wire:model="result_rule" class="{{ $field }}">
                            @foreach ($resultRules as $rule)
                                <option value="{{ $rule->value }}">{{ $rule->label() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('result_rule')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="test-direction" value="Better results are" />
                        <select id="test-direction" wire:model="direction" class="{{ $field }}">
                            @foreach ($directions as $direction)
                                <option value="{{ $direction->value }}">{{ $direction->label() }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('direction')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="test-scale" value="Grading scale" />
                        <select id="test-scale" wire:model="grading_scale_id" class="{{ $field }}">
                            @foreach ($scales as $scale)
                                <option value="{{ $scale->id }}">{{ $scale->name }}{{ $scale->active ? '' : ' (off)' }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('grading_scale_id')" class="mt-1" />
                    </div>
                    <div class="flex flex-col justify-end gap-2 sm:pb-1">
                        <label class="flex min-h-11 items-center gap-2 text-sm text-ink sm:min-h-0">
                            <input type="checkbox" wire:model="bilateral" class="{{ $check }}"> Left and right graded separately
                        </label>
                        <label class="flex min-h-11 items-center gap-2 text-sm text-ink sm:min-h-0">
                            <input type="checkbox" wire:model="active" class="{{ $check }}"> On (can be added to new campaigns)
                        </label>
                        <x-input-error :messages="$errors->get('bilateral')" />
                        <x-input-error :messages="$errors->get('active')" />
                    </div>
                    <div class="sm:col-span-2">
                        <x-input-label for="test-notes" value="Internal notes (optional, not shown to testers)" />
                        <textarea id="test-notes" wire:model="notes" rows="2" maxlength="2000" class="{{ $field }}"></textarea>
                        <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                    </div>
                </div>
            </div>

            <div class="hps-panel">
                <div class="hps-panel-head">
                    <h3 class="text-sm font-bold tracking-tight text-ink">Guidance for testers</h3>
                    <span class="hps-label">shown in the campaign builder</span>
                </div>
                <div class="space-y-3 p-3.5">
                    <div>
                        <x-input-label for="test-description" value="What it measures" />
                        <textarea id="test-description" wire:model="description" rows="3" maxlength="5000" class="{{ $field }}"></textarea>
                        <x-input-error :messages="$errors->get('description')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="test-instructions" value="How to run it" />
                        <textarea id="test-instructions" wire:model="instructions" rows="5" maxlength="5000" class="{{ $field }}"></textarea>
                        <x-input-error :messages="$errors->get('instructions')" class="mt-1" />
                    </div>
                    <div>
                        <x-input-label for="test-video" value="Video link (optional)" />
                        <input id="test-video" type="url" wire:model="video_tutorial_url" maxlength="2048" placeholder="https://" class="{{ $field }}">
                        <x-input-error :messages="$errors->get('video_tutorial_url')" class="mt-1" />
                    </div>
                    <div class="space-y-2">
                        <x-input-label for="test-image" value="Sample image (optional; JPG, PNG or WebP, up to 2 MB)" />
                        @if ($sample_image)
                            <img src="{{ $sample_image->temporaryUrl() }}" alt="New sample image" class="max-h-48 rounded-lg border border-ink-200">
                        @elseif ($currentImageUrl && ! $removeSampleImage)
                            <img src="{{ $currentImageUrl }}" alt="Sample image for {{ $existing->name }}" class="max-h-48 rounded-lg border border-ink-200">
                            <label class="flex min-h-11 items-center gap-2 text-sm text-ink sm:min-h-0">
                                <input type="checkbox" wire:model.live="removeSampleImage" class="{{ $check }}"> Remove this image
                            </label>
                        @endif
                        <input id="test-image" type="file" wire:model="sample_image" accept="image/jpeg,image/png,image/webp"
                            class="block w-full text-sm text-ink-700 file:me-3 file:min-h-11 file:rounded-lg file:border file:border-ink-400 file:bg-white file:px-3 file:text-xs file:font-semibold file:uppercase file:tracking-label file:text-ink-700 sm:file:min-h-0 sm:file:py-2">
                        <div wire:loading wire:target="sample_image" class="text-xs text-ink-600">Uploading…</div>
                        <x-input-error :messages="$errors->get('sample_image')" class="mt-1" />
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <x-dark-button type="submit" class="min-h-11 w-full justify-center sm:min-h-0 sm:w-auto" wire:loading.attr="disabled" wire:target="save,sample_image">
                    {{ $existing ? 'Save test' : 'Add test' }}
                </x-dark-button>
                <a href="{{ route('testing.benchmarks.tests') }}" wire:navigate class="{{ $link }}">Cancel</a>
            </div>
        </form>
    </div>
</div>
