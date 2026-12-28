<?php

namespace Tests\Feature\Testing;

use App\Testing\Progression;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Shared Testing UI pieces: the back link above every page title and the progression badge.
 */
class TestingUiTest extends TestCase
{
    public function test_the_back_link_is_a_bold_link_with_a_drawn_arrow(): void
    {
        $html = Blade::render('<x-back-link href="/testing/campaigns">Campaigns</x-back-link>');

        $this->assertStringContainsString('href="/testing/campaigns"', $html);
        $this->assertStringContainsString('wire:navigate', $html);
        $this->assertStringContainsString('font-bold', $html);
        $this->assertStringContainsString('stroke-width="3"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('>Campaigns</span>', $html);
        // The arrow is drawn, so the link text is just the destination.
        $this->assertStringNotContainsString('←', $html);
    }

    public function test_no_testing_page_still_writes_its_back_link_by_hand(): void
    {
        foreach (glob(resource_path('views/livewire/testing/{,*/}*.blade.php'), GLOB_BRACE) as $view) {
            $this->assertStringNotContainsString('←', file_get_contents($view), basename($view).' should use <x-back-link>');
        }
    }

    public function test_a_progression_is_light_green_and_a_regression_light_orange_with_arrow_and_words(): void
    {
        $up = Blade::render('<x-testing.delta :delta="1.2" :status="$status" />', ['status' => Progression::PROGRESSION]);
        $down = Blade::render('<x-testing.delta :delta="-2.9" :status="$status" />', ['status' => Progression::REGRESSION]);
        $same = Blade::render('<x-testing.delta :delta="0" :status="$status" />', ['status' => Progression::UNCHANGED]);

        $this->assertStringContainsString('bg-gain-tint text-gain-ink', $up);
        $this->assertStringContainsString('▲', $up);
        $this->assertStringContainsString('+1.2%', $up);
        $this->assertStringContainsString(', Progression', $up);

        $this->assertStringContainsString('bg-loss-tint text-loss-ink', $down);
        $this->assertStringContainsString('▼', $down);
        $this->assertStringContainsString('−2.9%', $down);
        $this->assertStringContainsString(', Regression', $down);

        foreach (['gain-', 'loss-'] as $colour) {
            $this->assertStringNotContainsString($colour, $same);
        }
        $this->assertStringContainsString('±0.0%', $same);
    }

    public function test_a_baseline_stays_neutral(): void
    {
        $html = Blade::render('<x-testing.delta :delta="null" :status="$status" :baseline="true" />', ['status' => Progression::PROGRESSION]);

        $this->assertStringContainsString('Baseline', $html);
        $this->assertStringNotContainsString('gain-', $html);
        $this->assertStringNotContainsString('loss-', $html);
    }
}
