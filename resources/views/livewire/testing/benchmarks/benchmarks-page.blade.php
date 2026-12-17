{{--
    Testing → Benchmarks (owner only): the test × gender grid. Each cell is the active version;
    tap it to edit. Publishing writes a new version; campaigns keep the versions they started with.
--}}
<div class="py-4 sm:py-6">
    <div class="mx-auto max-w-7xl space-y-4 px-3 sm:px-6 lg:px-8">

        <h2 class="text-xl font-bold tracking-tight text-ink sm:text-2xl">Testing</h2>

        <x-flash />

        @include('livewire.testing.partials.tabs', ['current' => 'benchmarks'])
        @include('livewire.testing.benchmarks.partials.tabs', ['current' => 'benchmarks'])

        <div class="hps-panel">
            <div class="hps-panel-head">
                <h3 class="text-sm font-bold tracking-tight text-ink">Benchmarks</h3>
                <span class="hps-label">{{ $tests->count() }} tests</span>
            </div>
            <p class="border-b border-ink-200 px-3.5 py-2.5 text-xs text-ink-600">
                Each cell is the version in use for new campaigns. Publishing writes a new version and keeps the old one;
                campaigns already started keep grading with the versions they began with.
            </p>

            <table class="w-full text-sm">
                <thead>
                    <tr class="text-start">
                        <th class="hps-label px-3.5 py-2 text-start">Test</th>
                        @foreach ($cohorts as $cohort)
                            <th class="hps-label w-20 px-2 py-2 text-center sm:w-28">{{ $cohort->label() }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tests as $test)
                        <tr wire:key="bench-{{ $test->id }}" class="border-t border-ink-200">
                            <td class="px-3.5 py-2">
                                <span class="block text-[13px] font-semibold text-ink">{{ $test->name }}</span>
                                <span class="block text-xs text-ink-600">
                                    {{ $test->unit }} · {{ $test->gradingScale->name }}
                                    @unless ($test->active) · <span class="font-semibold text-ink-700">switched off</span> @endunless
                                </span>
                            </td>
                            @foreach ($cohorts as $cohort)
                                @php($set = $active->get($test->id.'-'.$cohort->id))
                                <td class="px-1.5 py-1.5 text-center">
                                    <a href="{{ route('testing.benchmarks.edit', ['test' => $test->id, 'cohort' => $cohort->id]) }}" wire:navigate
                                        aria-label="{{ $test->name }}, {{ $cohort->label() }}: {{ $set ? 'version '.$set->version : 'no benchmark' }}"
                                        @class([
                                            'inline-flex min-h-11 w-full items-center justify-center rounded-lg border text-xs font-semibold tabular-nums transition sm:min-h-9',
                                            'border-ink-400 text-ink hover:bg-ink hover:text-white' => $set,
                                            'border-dashed border-ink-400 text-ink-600 hover:bg-ink-100' => ! $set,
                                        ])>{{ $set ? 'v'.$set->version : 'None' }}</a>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
