{{--
    Result entry by paper sheet: athletes across in the paper's column order, every test and
    trial down the side, exactly as the sheet was filled in on the day. Enter moves down a
    column (one athlete's results); Tab moves across, or down with the "Tab key moves" switch.
    Wide sheets scroll sideways with the test names pinned. Unsaved entries are kept on the device (testing-drafts.js).
--}}
@php
    $link = 'inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0';
    $small = 'inline-flex min-h-11 items-center justify-center rounded-lg border border-ink-400 bg-white px-3 text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:bg-ink-100 hover:text-ink sm:min-h-0 sm:py-1.5';
    $byId = $everyone->keyBy('id');
    $charts = app(\App\Charts\TestingCharts::class);
    $row = 0;
@endphp

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <x-back-link :href="route('testing.sessions.show', ['campaign' => $campaign->id, 'session' => $session->id])">{{ $session->title }}</x-back-link>
            <h2 class="mt-1 text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $editable ? 'Enter results' : 'Results' }}</h2>
            <p class="text-sm text-ink-600">{{ $session->session_date->format('D j M Y') }} · {{ $campaign->team->name }}</p>
        </div>

        @include('livewire.testing.partials.results-tabs', ['current' => 'sheet'])

        @if ($session->isFinalised())
            <div class="rounded-lg border-s-4 border-ink bg-ink-100 px-4 py-3 text-sm text-ink-800">
                This session is finalised: its results are read-only. An admin can reopen it for corrections.
            </div>
        @endif

        <x-flash />
        <x-input-error :messages="$errors->get('results')" />

        @if ($everyone->isEmpty())
            <p class="hps-panel p-6 text-center text-sm text-ink-600">No athletes in this session yet. Add them on the session page first.</p>
        @else
            {{-- The sheets --}}
            <div class="hps-panel space-y-3 p-3 sm:p-4">
                <div class="flex flex-wrap items-center gap-2" role="tablist" aria-label="Sheets">
                    @foreach ($sheets as $number => $count)
                        <button type="button" role="tab" wire:click="selectSheet({{ $number }})" aria-selected="{{ $sheetNo === $number ? 'true' : 'false' }}"
                            @class([
                                'inline-flex min-h-11 items-center gap-1.5 rounded-lg border px-3 text-xs font-semibold uppercase tracking-label transition sm:min-h-9',
                                'border-ink bg-ink text-white' => $sheetNo === $number,
                                'border-ink-400 bg-white text-ink-700 hover:bg-ink-100' => $sheetNo !== $number,
                            ])>
                            Sheet {{ $number }} <span @class(['font-normal', 'text-ink-300' => $sheetNo === $number, 'text-ink-500' => $sheetNo !== $number])>{{ $count }}</span>
                        </button>
                    @endforeach
                    @if ($editable)
                        <button type="button" wire:click="startNewSheet" class="{{ $small }} border-dashed sm:min-h-9">+ New sheet</button>
                    @endif
                </div>
                <p class="text-xs text-ink-700">
                    @if ($sheets->isEmpty())
                        Make one sheet for each paper result sheet: pick its athletes in the order they appear across the top, then type the sheet in as it is written.
                    @elseif ($unsheeted > 0)
                        {{ $unsheeted }} {{ $unsheeted === 1 ? 'athlete is' : 'athletes are' }} not on a sheet yet.
                    @else
                        Every athlete is on a sheet.
                    @endif
                </p>
            </div>

            @if ($sheetNo !== null)
                <form wire:submit="save" wire:key="sheet-{{ $sheetNo }}-{{ $athletes->pluck('id')->implode('-') }}" class="space-y-3"
                    x-data="hpsResultDraft({ key: @js($draftKey), editable: @js($editable), prop: 'sheetEntries' })"
                    x-on:input="changed()"
                    x-on:results-saved.window="if ($event.detail?.sheet === {{ $sheetNo }}) saved($event.detail)"
                    x-on:beforeunload.window="if (unsaved > 0) { $event.preventDefault(); $event.returnValue = '' }">

                    {{-- A draft left on this device by an earlier visit --}}
                    <template x-if="offer">
                        <div class="space-y-2 rounded-lg border-s-4 border-accent bg-accent-100 px-4 py-3 text-sm text-accent-800" role="status">
                            @if ($editable)
                                <p class="font-semibold">
                                    This device has <span x-text="offer.count"></span> unsaved <span x-text="offer.count === 1 ? 'value' : 'values'"></span>
                                    for sheet {{ $sheetNo }} from <span x-text="savedAtLabel"></span>.
                                </p>
                                <div class="flex flex-wrap gap-2">
                                    <x-primary-button type="button" x-on:click="restore()" class="min-h-11 sm:min-h-0">Restore them</x-primary-button>
                                    <x-secondary-button type="button" x-on:click="discard()" class="min-h-11 sm:min-h-0">Discard</x-secondary-button>
                                </div>
                            @else
                                <p class="font-semibold">
                                    This device has <span x-text="offer.count"></span> unsaved <span x-text="offer.count === 1 ? 'value' : 'values'"></span>
                                    for sheet {{ $sheetNo }} from <span x-text="savedAtLabel"></span>, but the session is finalised.
                                    An admin can reopen it so they can be entered.
                                </p>
                            @endif
                        </div>
                    </template>

                    <div class="hps-panel">
                        <div class="hps-panel-head">
                            <h3 class="text-sm font-bold tracking-tight text-ink">Sheet {{ $sheetNo }}</h3>
                            @if ($editable)
                                <div class="flex items-center gap-2">
                                    <button type="button" wire:click="startEditSheet" class="{{ $small }}">Edit sheet</button>
                                    <button type="button" wire:click="removeSheet"
                                        wire:confirm="Remove sheet {{ $sheetNo }}? Its athletes stay in the session and keep their results; only the sheet goes."
                                        class="{{ $link }} px-1 hover:text-accent-700">Remove</button>
                                </div>
                            @else
                                <span class="hps-label">{{ $athletes->count() }} athletes</span>
                            @endif
                        </div>

                        @if ($athletes->isEmpty())
                            <p class="p-6 text-center text-sm text-ink-600">Nobody on this sheet now: its athletes were removed from the session. Edit or remove the sheet.</p>
                        @else
                            {{-- Enter goes down the column, like reading one athlete's results off the paper;
                                 Tab goes across, or down too with the switch (hpsSheetKeys). --}}
                            <div x-data="hpsSheetKeys()">
                            @if ($editable)
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-ink-200 px-3 py-2 sm:px-4">
                                    <span id="tab-order-label" class="hps-label">Tab key moves</span>
                                    <div class="hps-segment" role="radiogroup" aria-labelledby="tab-order-label">
                                        @foreach (['across' => 'Across', 'down' => 'Down'] as $value => $label)
                                            <button type="button" role="radio" data-tab-order="{{ $value }}"
                                                x-on:click="setOrder('{{ $value }}')"
                                                x-bind:aria-checked="order === '{{ $value }}' ? 'true' : 'false'"
                                                x-bind:class="order === '{{ $value }}' ? 'bg-ink text-white' : 'bg-white text-ink-700 hover:bg-ink-100'"
                                                class="flex items-center justify-center border-e border-ink-400 px-4 text-[11px] font-semibold uppercase tracking-label transition last:border-e-0 sm:min-h-8">{{ $label }}</button>
                                        @endforeach
                                    </div>
                                    <span class="text-xs text-ink-700" x-text="order === 'down' ? 'Down each athlete’s column, then on to the next athlete.' : 'Along each row, from athlete to athlete.'">Along each row, from athlete to athlete.</span>
                                </div>
                            @endif
                            <div class="overflow-x-auto scroll-pl-36 sm:scroll-pl-52">
                                <table class="w-full border-separate border-spacing-0 text-sm">
                                    <thead>
                                        <tr>
                                            <th scope="col" class="sticky left-0 z-10 w-36 min-w-36 border-b border-ink-400 bg-white px-3 py-2 text-start align-bottom sm:w-52 sm:min-w-52">
                                                <span class="hps-label">Test</span>
                                            </th>
                                            @foreach ($athletes as $column => $participant)
                                                <th scope="col" class="w-24 min-w-24 border-b border-s border-ink-200 border-b-ink-400 px-2 py-2 text-start align-bottom font-normal">
                                                    <span class="block text-[10px] font-semibold uppercase tracking-label text-ink-500">{{ $column + 1 }}</span>
                                                    <span class="block break-words text-[13px] font-semibold leading-tight text-ink">{{ $participant->athlete->full_name }}</span>
                                                    <span class="block text-[11px] text-ink-600">{{ ucfirst($participant->athlete->gender->value) }}</span>
                                                </th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($battery as $test)
                                            @php($layout = $layouts[$test->id])
                                            @php($lines = collect($layout->sides)->flatMap(fn ($side) => collect($layout->fields)->map(fn ($field) => [$side, $field]))->values())
                                            @foreach ($lines as $line => [$side, $field])
                                                @php($row++)
                                                @php($sub = trim(($side === 'N' ? '' : \App\Grading\TrialLayout::sideLabel($side)).' '.(count($layout->fields) > 1 ? $layout->labels[$field] : '')))
                                                <tr wire:key="row-{{ $test->id }}-{{ $side }}-{{ $field }}">
                                                    <th scope="row" @class([
                                                        'sticky left-0 z-10 bg-white px-3 py-1 text-start align-middle font-normal',
                                                        'border-t-2 border-ink-300' => $line === 0 && ! $loop->parent->first,
                                                    ])>
                                                        @if ($line === 0)
                                                            <span class="block text-[13px] font-semibold leading-tight text-ink">{{ $test->name }} <span class="font-normal text-ink-600">({{ $test->unit }})</span></span>
                                                        @endif
                                                        @if ($sub !== '')
                                                            <span class="block text-xs text-ink-700">{{ $sub }}</span>
                                                        @endif
                                                    </th>
                                                    @foreach ($athletes as $column => $participant)
                                                        @php($name = "sheetEntries.{$participant->id}.{$test->id}.{$side}.{$field}")
                                                        <td @class(['border-s border-ink-200 px-1.5 py-1', 'border-t-2 border-t-ink-300' => $line === 0 && ! $loop->parent->parent->first])>
                                                            <input type="text" inputmode="decimal" autocomplete="off" enterkeyhint="next"
                                                                wire:model="{{ $name }}"
                                                                data-col="{{ $column }}" data-row="{{ $row }}"
                                                                x-on:keydown.enter.prevent="enter($event)"
                                                                x-on:keydown.tab="tab($event)"
                                                                aria-label="{{ trim($participant->athlete->full_name.', '.$test->name.' '.$sub) }}"
                                                                @disabled(! $editable)
                                                                @class([
                                                                    'block min-h-11 w-full rounded-md border bg-surface px-2 py-1 text-base tabular-nums text-ink caret-accent focus:ring-0 disabled:opacity-60 sm:min-h-8 sm:text-sm',
                                                                    'border-accent focus:border-accent' => $errors->has($name),
                                                                    'border-ink-300 focus:border-ink' => ! $errors->has($name),
                                                                ])>
                                                            <x-input-error :messages="$errors->get($name)" class="mt-1 text-[11px] leading-tight" />
                                                        </td>
                                                    @endforeach
                                                </tr>
                                            @endforeach

                                            {{-- What the saved results graded as --}}
                                            <tr wire:key="grade-{{ $test->id }}">
                                                <th scope="row" class="sticky left-0 z-10 bg-white px-3 pb-2 pt-0.5 text-start text-[10px] font-semibold uppercase tracking-label text-ink-500">Graded</th>
                                                @foreach ($athletes as $participant)
                                                    @php($stored = $graded->get($participant->id.':'.$test->id))
                                                    <td class="border-s border-ink-200 px-1.5 pb-2 pt-0.5 align-top text-[11px] leading-tight">
                                                        @forelse ($stored?->sides ?? [] as $outcome)
                                                            <span class="flex items-center gap-1 text-ink-800">
                                                                @if ($outcome['side'] !== 'N')<span class="font-semibold">{{ $outcome['side'] }}</span>@endif
                                                                @if ($outcome['grade'] !== null)
                                                                    <span class="inline-block size-2 shrink-0 rounded-[2px]" style="background-color: {{ $charts->gradeColour($outcome['grade']) }}"></span>
                                                                    <span class="truncate">{{ $outcome['grade'] }}</span>
                                                                @elseif ($outcome['result'] === null)
                                                                    <span class="text-ink-500">not done</span>
                                                                @else
                                                                    <span class="text-ink-600">not graded</span>
                                                                @endif
                                                            </span>
                                                        @empty
                                                            <span class="text-ink-400">—</span>
                                                        @endforelse
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <p class="border-t border-ink-200 px-3 py-2 text-xs text-ink-700 sm:px-4">
                                Enter moves down to the athlete's next result, then on to the next athlete; Tab moves across, or down with the switch. Leave a trial blank if it was not done; 0 counts as a result. Up to 3 decimal places.
                            </p>
                            </div>
                        @endif
                    </div>

                    @if ($editable && $athletes->isNotEmpty())
                        {{-- Stays on screen while scrolling down the sheet --}}
                        <div data-save-bar class="sticky bottom-0 z-20 -mx-3 flex items-center justify-between gap-3 border-t border-ink-400 bg-paper/95 px-3 py-3 backdrop-blur sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
                            <div class="min-w-0 text-xs font-semibold">
                                <span wire:offline class="block text-accent-700">Offline. Your entries are kept on this device.</span>
                                <span x-show="unsaved > 0" x-cloak class="block text-accent-700">
                                    Unsaved changes (<span x-text="unsaved"></span>)
                                </span>
                                <span x-show="unsaved === 0 && ! offer" class="block text-ink-600">All saved</span>
                            </div>
                            <x-primary-button wire:loading.attr="disabled" wire:target="save" class="min-h-11 shrink-0 sm:min-h-0">
                                <span wire:loading.remove wire:target="save">Save sheet {{ $sheetNo }}</span>
                                <span wire:loading wire:target="save">Saving…</span>
                            </x-primary-button>
                        </div>
                    @endif
                </form>
            @endif
        @endif
    </div>

    {{-- Building a sheet: athletes in the paper's column order --}}
    @if ($arranging)
        <x-sheet :title="$arrangeSheet ? 'Edit sheet '.$arrangeSheet : 'New sheet'" :badge="$session->title" close="closeArrange" wide>
            <div class="space-y-4 p-4">
                <p class="text-sm text-ink-700">
                    Tap the athletes in the order they appear across the top of the paper sheet: column 1 first. Up to {{ $maxPerSheet }}.
                </p>

                <div>
                    <div class="hps-label mb-1.5">On this sheet</div>
                    <x-input-error :messages="$errors->get('picked')" class="mb-2" />
                    @if ($picked === [])
                        <p class="rounded-lg border border-dashed border-ink-400 px-3 py-4 text-center text-sm text-ink-600">Nobody yet. Tap a name below.</p>
                    @else
                        <ol class="space-y-1.5">
                            @foreach ($picked as $index => $id)
                                @php($participant = $byId->get($id))
                                <li wire:key="picked-{{ $id }}" class="flex items-center gap-2 rounded-lg border border-ink-300 bg-white px-2 py-1">
                                    <span class="w-6 shrink-0 text-center text-xs font-semibold tabular-nums text-ink-600">{{ $index + 1 }}</span>
                                    <span class="min-w-0 flex-1 truncate text-sm font-semibold text-ink">{{ $participant?->athlete->full_name ?? '—' }}</span>
                                    <button type="button" wire:click="movePicked({{ $index }}, -1)" @disabled($loop->first) class="inline-flex size-11 items-center justify-center rounded-md text-ink-700 hover:bg-ink-100 disabled:opacity-30 sm:size-8" aria-label="Move {{ $participant?->athlete->full_name }} one column left">↑</button>
                                    <button type="button" wire:click="movePicked({{ $index }}, 1)" @disabled($loop->last) class="inline-flex size-11 items-center justify-center rounded-md text-ink-700 hover:bg-ink-100 disabled:opacity-30 sm:size-8" aria-label="Move {{ $participant?->athlete->full_name }} one column right">↓</button>
                                    <button type="button" wire:click="unpick({{ $index }})" class="inline-flex size-11 items-center justify-center rounded-md text-ink-700 hover:bg-ink-100 hover:text-accent-700 sm:size-8" aria-label="Take {{ $participant?->athlete->full_name }} off this sheet">×</button>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>

                <div x-data="{ find: '' }">
                    <div class="flex items-end justify-between gap-3">
                        <div class="hps-label">Athletes</div>
                        <input type="search" x-model="find" placeholder="Find a name" aria-label="Find an athlete"
                            class="block min-h-11 w-44 rounded-lg border border-ink-400 bg-surface px-2.5 py-1 text-sm text-ink focus:border-ink focus:ring-0 sm:min-h-9">
                    </div>
                    <ul class="mt-2 grid gap-1.5 sm:grid-cols-2">
                        @foreach ($everyone->reject(fn ($participant) => in_array($participant->id, $picked, true)) as $participant)
                            @php($elsewhere = $participant->sheet !== null && $participant->sheet !== $arrangeSheet)
                            <li wire:key="choose-{{ $participant->id }}" x-show="@js(mb_strtolower($participant->athlete->full_name)).includes(find.toLowerCase())">
                                <button type="button" wire:click="pick({{ $participant->id }})" @disabled(count($picked) >= $maxPerSheet)
                                    class="flex min-h-11 w-full items-center justify-between gap-2 rounded-lg border border-ink-300 bg-white px-3 text-start text-sm text-ink transition hover:border-ink hover:bg-ink-100 disabled:opacity-40 sm:min-h-9">
                                    <span class="truncate font-semibold">{{ $participant->athlete->full_name }}</span>
                                    @if ($elsewhere)
                                        <span class="shrink-0 text-[11px] text-ink-600">on sheet {{ $participant->sheet }}</span>
                                    @endif
                                </button>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-ink-600">Picking someone who is on another sheet moves them to this one.</p>
                </div>
            </div>

            <x-slot:actions>
                <x-primary-button type="button" wire:click="saveArrangement" class="min-h-11 sm:min-h-0">{{ $arrangeSheet ? 'Save sheet' : 'Make sheet' }}</x-primary-button>
                <x-secondary-button type="button" wire:click="closeArrange" class="min-h-11 sm:min-h-0">Cancel</x-secondary-button>
            </x-slot:actions>
        </x-sheet>
    @endif
</div>
