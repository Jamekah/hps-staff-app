{{--
    One testing session: who is taking part, how far each test has got, and finalise / reopen.
    Once finalised: the grade spread (a bar opens its athletes), a graph per test and the PDF.
    Grade colours appear only in the charts, always with the grade's name.
--}}
@php
    $field = 'mt-1 block w-full rounded-lg border border-ink-400 bg-surface px-2.5 py-1.5 text-sm text-ink caret-accent placeholder:text-ink-500 focus:border-ink focus:ring-0';
    $link = 'inline-flex min-h-11 items-center text-[11px] font-semibold uppercase tracking-label text-ink-700 transition hover:text-ink sm:min-h-0';
    // One test → that station "By test"; otherwise the paper-sheet layout, the usual way in.
    $resultsUrl = fn ($test = null) => $test
        ? route('testing.sessions.results', ['campaign' => $campaign->id, 'session' => $session->id, 'test' => $test->id])
        : route('testing.sessions.sheets', ['campaign' => $campaign->id, 'session' => $session->id]);
    $btn = 'inline-flex items-center justify-center gap-1.5 rounded-lg bg-accent px-4 py-2.5 text-xs font-semibold uppercase tracking-label text-white transition hover:bg-accent-600 active:bg-accent-700 focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent';
    $testCount = $campaign->tests->count();
@endphp

<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <div>
            <a href="{{ route('testing.campaigns.show', $campaign) }}" wire:navigate class="{{ $link }}">← {{ $campaign->name }}</a>
            <div class="mt-1 flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="break-words text-xl font-bold tracking-tight text-ink sm:text-2xl">{{ $session->title }}</h2>
                    <p class="text-sm text-ink-600">
                        {{ $session->session_date->format('D j M Y') }} · {{ $campaign->team->name }}
                        <span @class([
                            'ms-1 inline-block rounded-sm px-1.5 py-0.5 align-middle text-[10px] font-semibold uppercase tracking-label',
                            'bg-ink text-white' => $session->isFinalised(),
                            'border border-ink-400 text-ink-700' => ! $session->isFinalised(),
                        ])>{{ $session->status->label() }}</span>
                    </p>
                </div>
                <div class="hidden gap-2 sm:flex">
                    @if ($editable)
                        <x-secondary-button wire:click="openAddSheet" type="button">+ Add athletes</x-secondary-button>
                    @endif
                    @if ($active->isNotEmpty())
                        <a href="{{ $resultsUrl() }}" wire:navigate class="{{ $btn }}">{{ $editable ? 'Enter results' : 'View results' }}</a>
                    @endif
                </div>
            </div>
        </div>

        <x-flash />

        @if ($session->isFinalised())
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border-s-4 border-ink bg-ink-100 px-4 py-3 text-sm text-ink-800">
                <span>This session is finalised: its results are read-only. {{ $canReopen ? '' : 'Only an admin can reopen it.' }}</span>
                @if ($canReopen)
                    <x-secondary-button wire:click="openReopenSheet" type="button">Reopen for corrections</x-secondary-button>
                @endif
            </div>
        @endif

        @if ($active->isNotEmpty())
            <a href="{{ $resultsUrl() }}" wire:navigate class="flex w-full !justify-start py-4 sm:hidden {{ $btn }}">{{ $editable ? 'Enter results' : 'View results' }}</a>
        @endif

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]">

            {{-- Athletes --}}
            <div class="space-y-4">
                <div class="hps-panel">
                    <div class="hps-panel-head">
                        <h3 class="text-sm font-bold tracking-tight text-ink">Athletes</h3>
                        <span class="hps-label">{{ $active->count() }}</span>
                    </div>

                    @forelse ($active as $participant)
                        @php($result = $results->get($participant->id))
                        <div wire:key="participant-{{ $participant->id }}" class="hps-row flex items-center justify-between gap-3 px-3.5 py-2 first:border-t-0">
                            <span class="min-w-0 py-1.5">
                                <span class="block truncate text-[13px] font-semibold text-ink">{{ $participant->athlete->full_name }}</span>
                                <span class="block truncate text-xs text-ink-600">
                                    {{ ucfirst($participant->athlete->gender->value) }}
                                    · {{ $result?->tests_recorded ?? 0 }} of {{ $testCount }} {{ Str::plural('test', $testCount) }}
                                    @if ($participant->gender_unmapped) · <span class="font-semibold text-accent-700">no benchmarks for this gender</span> @endif
                                </span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2">
                                @if ($result?->overall_grade)
                                    <span class="text-end text-xs">
                                        <span class="flex items-center justify-end gap-1.5 font-semibold text-ink">
                                            <span class="inline-block size-2.5 shrink-0 rounded-[2px]" style="background-color: {{ app(\App\Charts\TestingCharts::class)->gradeColour($result->overall_grade) }}" aria-hidden="true"></span>
                                            {{ $result->overall_grade }}
                                        </span>
                                        <span class="block tabular-nums text-ink-600">{{ number_format((float) $result->total_percent, 1) }}%</span>
                                    </span>
                                @elseif ($result)
                                    <span class="text-xs text-ink-600">Not graded</span>
                                @endif
                                @if ($editable)
                                    <button type="button" wire:click="archive({{ $participant->id }})"
                                        wire:confirm="Remove {{ $participant->athlete->full_name }} from this session? Anything recorded is kept, and they can be added back."
                                        class="inline-flex min-h-11 items-center px-2 text-[11px] font-semibold uppercase tracking-label text-accent-700 transition hover:text-accent sm:min-h-0 sm:py-2">
                                        Remove
                                    </button>
                                @endif
                            </span>
                        </div>
                    @empty
                        <p class="p-6 text-center text-sm text-ink-600">
                            No athletes in this session yet.
                            @if ($editable) Add them from {{ $campaign->team->name }}. @endif
                        </p>
                    @endforelse
                </div>

                @if ($editable)
                    <x-secondary-button wire:click="openAddSheet" type="button" class="w-full justify-start py-4 sm:hidden">+ Add athletes</x-secondary-button>
                @endif

                @if ($archived->isNotEmpty())
                    <details class="hps-panel">
                        <summary class="hps-panel-head min-h-11 cursor-pointer list-none">
                            <span class="text-sm font-bold tracking-tight text-ink">Removed from this session</span>
                            <span class="hps-label">{{ $archived->count() }}</span>
                        </summary>
                        @foreach ($archived as $participant)
                            <div wire:key="archived-{{ $participant->id }}" class="hps-row flex items-center justify-between gap-3 px-3.5 py-2 first:border-t-0">
                                <span class="min-w-0 truncate py-1.5 text-[13px] font-semibold text-ink-700">{{ $participant->athlete->full_name }}</span>
                                @if ($editable)
                                    <button type="button" wire:click="restore({{ $participant->id }})" class="{{ $link }} px-2">Add back</button>
                                @endif
                            </div>
                        @endforeach
                    </details>
                @endif
            </div>

            {{-- Analysis (finalised) and tests --}}
            <div class="space-y-4">
                @if ($chartsAvailable)
                    <div class="hps-panel">
                        <div class="hps-panel-head">
                            <h3 class="text-sm font-bold tracking-tight text-ink">Overall grades</h3>
                            <a href="{{ route('testing.campaigns.progression', $campaign) }}" wire:navigate class="{{ $link }}">Progression →</a>
                        </div>
                        <div class="space-y-3 p-3.5">
                            <div x-on:click="const bar = $event.target.closest('[data-grade]'); if (bar) $wire.openGrade(bar.dataset.grade)"
                                x-on:keydown.enter="const bar = $event.target.closest('[data-grade]'); if (bar) $wire.openGrade(bar.dataset.grade)"
                                x-on:keydown.space.prevent="const bar = $event.target.closest('[data-grade]'); if (bar) $wire.openGrade(bar.dataset.grade)">
                                <x-testing.chart :svg="$distributionChart">Tap a bar to see its athletes.</x-testing.chart>
                            </div>
                            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                                <a href="{{ route('testing.sessions.report', ['campaign' => $campaign->id, 'session' => $session->id]) }}"
                                    class="inline-flex min-h-11 w-full items-center justify-center rounded-lg border border-ink px-4 text-xs font-semibold uppercase tracking-label text-ink transition hover:bg-ink hover:text-white sm:min-h-0 sm:w-auto sm:py-2">Download PDF report</a>
                                <a href="{{ route('testing.sessions.graphs', ['campaign' => $campaign->id, 'session' => $session->id]) }}"
                                    class="inline-flex min-h-11 w-full items-center justify-center rounded-lg border border-ink px-4 text-xs font-semibold uppercase tracking-label text-ink transition hover:bg-ink hover:text-white sm:min-h-0 sm:w-auto sm:py-2">Download graphs (PDF)</a>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="hps-panel">
                    <div class="hps-panel-head">
                        <h3 class="text-sm font-bold tracking-tight text-ink">Tests</h3>
                        <span class="hps-label">Recorded</span>
                    </div>
                    <ol>
                        @foreach ($campaign->tests as $index => $test)
                            @php($done = (int) ($progress[$test->id] ?? 0))
                            <li wire:key="test-{{ $test->id }}" class="hps-row first:border-t-0">
                                @if ($active->isNotEmpty())
                                    <div class="flex items-stretch">
                                    <a href="{{ $resultsUrl($test) }}" wire:navigate class="flex min-h-11 min-w-0 flex-1 items-center gap-3 px-3.5 py-2.5 transition hover:bg-ink-100">
                                        <span class="w-5 shrink-0 text-end text-xs font-semibold tabular-nums text-ink-600">{{ $index + 1 }}</span>
                                        <span class="min-w-0 flex-1 truncate text-[13px] font-semibold text-ink">{{ $test->name }}</span>
                                        <span @class(['shrink-0 text-xs font-semibold tabular-nums', 'text-ink' => $done === $active->count(), 'text-ink-600' => $done < $active->count()])>
                                            {{ $done }} / {{ $active->count() }}
                                        </span>
                                    </a>
                                    @if ($chartsAvailable && $done > 0)
                                        <button type="button" wire:click="openTestChart({{ $test->id }})"
                                            class="min-h-11 shrink-0 border-s border-ink-200 px-4 text-xs font-bold uppercase tracking-label text-ink transition hover:bg-ink hover:text-white"
                                            aria-label="Graph of {{ $test->name }}">Graph</button>
                                    @endif
                                    </div>
                                @else
                                    <div class="flex items-center gap-3 px-3.5 py-2.5">
                                        <span class="w-5 shrink-0 text-end text-xs font-semibold tabular-nums text-ink-600">{{ $index + 1 }}</span>
                                        <span class="min-w-0 flex-1 truncate text-[13px] font-semibold text-ink">{{ $test->name }}</span>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </div>

                @if ($editable && $active->isNotEmpty())
                    <div class="hps-panel space-y-3 p-4">
                        <p class="text-xs text-ink-700">
                            Finalise when every result is in. The results become read-only, and only an admin can reopen the session.
                        </p>
                        <x-dark-button type="button" wire:click="finalise"
                            wire:confirm="Finalise {{ $session->title }}? Its results become read-only. Only an admin can reopen it."
                            class="min-h-11 w-full justify-center sm:min-h-0 sm:w-auto">
                            Finalise session
                        </x-dark-button>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- ================= Add athletes ================= --}}
    @if ($showAddSheet)
        <x-sheet title="Add athletes" :badge="$session->title" close="$set('showAddSheet', false)">
            <form wire:submit="addSelected" class="space-y-3 p-4">
                <x-input-error :messages="$errors->get('selected')" />

                @if ($addable->isEmpty())
                    <p class="text-sm text-ink-700">
                        Everyone on {{ $campaign->team->name }} is already in this session.
                        <a href="{{ route('testing.teams.show', $campaign->team) }}" wire:navigate class="font-semibold underline underline-offset-2">Add athletes to the team</a> first.
                    </p>
                @else
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs text-ink-600">Active athletes on {{ $campaign->team->name }}</span>
                        <button type="button" wire:click="selectAll" class="{{ $link }}">Select all {{ $addable->count() }}</button>
                    </div>
                    <div class="max-h-[50vh] overflow-y-auto rounded-lg border border-ink-400">
                        @foreach ($addable as $athlete)
                            <label wire:key="addable-{{ $athlete->id }}" class="hps-row flex min-h-11 cursor-pointer items-center gap-3 px-3 py-2 first:border-t-0 hover:bg-ink-100">
                                <input type="checkbox" wire:model="selected" value="{{ $athlete->id }}" class="h-5 w-5 rounded border-ink-500 text-ink focus:ring-ink">
                                <span class="min-w-0">
                                    <span class="block truncate text-[13px] font-semibold text-ink">{{ $athlete->full_name }}</span>
                                    <span class="block text-xs text-ink-600">{{ ucfirst($athlete->gender->value) }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif

                <div class="flex justify-end gap-2 pt-1">
                    <x-secondary-button wire:click="$set('showAddSheet', false)" type="button" class="min-h-11 sm:min-h-0">Cancel</x-secondary-button>
                    @if ($addable->isNotEmpty())
                        <x-primary-button wire:loading.attr="disabled" wire:target="addSelected" class="min-h-11 sm:min-h-0">Add to session</x-primary-button>
                    @endif
                </div>
            </form>
        </x-sheet>
    @endif

    {{-- ================= Athletes in one grade (finalised) ================= --}}
    @if ($gradeGroup)
        <x-sheet :title="$gradeGroup['grade']" badge="Overall grade" close="$set('gradeKey', null)">
            <ul>
                @foreach ($gradeGroup['results'] as $result)
                    <li wire:key="grade-athlete-{{ $result->id }}" class="hps-row first:border-t-0">
                        <a href="{{ route('testing.campaigns.progression.athlete', ['campaign' => $campaign->id, 'athlete' => $result->athlete_id]) }}" wire:navigate
                            class="flex min-h-11 items-center justify-between gap-3 px-4 py-2.5 transition hover:bg-ink-100">
                            <span class="min-w-0 truncate text-[13px] font-semibold text-ink">{{ $result->athlete->full_name }}</span>
                            <span class="shrink-0 text-xs tabular-nums text-ink-700">
                                {{ $result->total_percent === null ? 'ungraded' : \App\Reports\ReportFormat::percent($result->total_percent) }} · progression →
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </x-sheet>
    @endif

    {{-- ================= One test's graph (finalised) ================= --}}
    @if ($testChart)
        <x-sheet :title="$testChart['test']->name" badge="Graph" close="closeChart" wide>
            <div class="space-y-3 p-4">
                @if (count($testChart['genders']) > 1)
                    <div class="hps-segment w-fit" role="tablist">
                        @foreach ($testChart['genders'] as $option)
                            <button type="button" role="tab" wire:click="showChartGender('{{ $option['key'] }}')"
                                aria-selected="{{ $option['key'] === $testChart['gender'] ? 'true' : 'false' }}"
                                @class([
                                    'border-s border-ink-400 px-3.5 py-1.5 text-xs font-semibold first:border-s-0',
                                    'bg-ink text-white' => $option['key'] === $testChart['gender'],
                                    'text-ink-800 hover:bg-ink-100' => $option['key'] !== $testChart['gender'],
                                ])>{{ $option['key'] }} · {{ $option['count'] }}</button>
                        @endforeach
                    </div>
                @endif
                <x-testing.chart :svg="$testChart['svg']" natural class="!max-w-none">
                    {{ $testChart['gender'] }} athletes, best first. The background shows the grade bands, each named in the legend.
                </x-testing.chart>
                @if ($testChart['note'])
                    <p class="text-xs italic text-ink-700">{{ $testChart['note'] }}</p>
                @endif
            </div>
        </x-sheet>
    @endif

    {{-- ================= Reopen (admins) ================= --}}
    @if ($showReopenSheet)
        <x-sheet title="Reopen session" :badge="$session->title" close="$set('showReopenSheet', false)">
            <form wire:submit="reopen" class="space-y-4 p-4">
                <p class="text-sm text-ink-800">
                    Reopening lets testers correct results. Finalise it again when you are done. The benchmarks it is graded against do not change.
                </p>
                <div>
                    <x-input-label for="reopen-reason" value="Reason (optional, kept in the Testing log)" />
                    <textarea wire:model="reopenReason" id="reopen-reason" rows="2" maxlength="500" class="{{ $field }}"></textarea>
                    <x-input-error :messages="$errors->get('reopenReason')" class="mt-1" />
                </div>
                <div class="flex justify-end gap-2">
                    <x-secondary-button wire:click="$set('showReopenSheet', false)" type="button" class="min-h-11 sm:min-h-0">Cancel</x-secondary-button>
                    <x-primary-button class="min-h-11 sm:min-h-0">Reopen</x-primary-button>
                </div>
            </form>
        </x-sheet>
    @endif
</div>
