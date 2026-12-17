<?php

namespace Tests\Feature\Testing;

use App\Enums\BenchmarkStatus;
use App\Livewire\Testing\Benchmarks\BenchmarkSetEditor;
use App\Livewire\Testing\Benchmarks\BenchmarksPage;
use App\Livewire\Testing\Benchmarks\HistoryPage;
use App\Livewire\Testing\Benchmarks\ScaleForm;
use App\Livewire\Testing\Benchmarks\ScalesPage;
use App\Livewire\Testing\Benchmarks\TestForm;
use App\Livewire\Testing\Benchmarks\TestsPage;
use App\Models\AuditLog;
use App\Models\BenchmarkSet;
use App\Models\Cohort;
use App\Models\GradingScale;
use App\Models\Team;
use App\Models\TestDefinition;
use App\Models\TestResult;
use App\Models\User;
use App\Testing\Catalogue\BenchmarkCatalogue;
use App\Testing\Catalogue\GradingCatalogue;
use App\Testing\Catalogue\TestCatalogue;
use App\Testing\TestingAudit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Step 5: the owner-only benchmark editor. Access is checked on the route (with password
 * confirmation), on every Livewire request, and inside the catalogue services; publishing is
 * copy-on-write; campaigns keep their pinned versions; everything lands in the History tab.
 */
class BenchmarkEditorTest extends TestCase
{
    use BuildsTestingData;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['testing.owner_email' => 'owner@hps.test']);
        $this->owner = User::factory()->superAdmin()->create(['email' => 'owner@hps.test']);
    }

    private function confirmed(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    }

    private function cohort(string $gender): Cohort
    {
        return Cohort::query()->where('gender', $gender)->where('age_group', Cohort::OPEN)->sole();
    }

    private function activeSet(string $testKey, string $gender = 'Male'): BenchmarkSet
    {
        return BenchmarkSet::query()->active()->where('test_id', $this->testId($testKey))->where('cohort_id', $this->cohort($gender)->id)->with('bands')->sole();
    }

    /**
     * The active set's bands with every cut moved by $by — still valid.
     *
     * @return list<array{label: string, score: int, lo: string|null, hi: string|null}>
     */
    private function shifted(BenchmarkSet $set, float $by): array
    {
        return array_map(fn (array $band) => [
            ...$band,
            'lo' => $band['lo'] === null ? null : (string) ((float) $band['lo'] + $by),
            'hi' => $band['hi'] === null ? null : (string) ((float) $band['hi'] + $by),
        ], $set->bandsArray());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function editorRoutes(): array
    {
        return [
            'grid' => ['/testing/benchmarks'],
            'a cell' => ['/testing/benchmarks/{test}/{cohort}'],
            'tests' => ['/testing/benchmarks/tests'],
            'new test' => ['/testing/benchmarks/tests/new'],
            'edit test' => ['/testing/benchmarks/tests/{test}/edit'],
            'scales' => ['/testing/benchmarks/scales'],
            'new scale' => ['/testing/benchmarks/scales/new'],
            'edit scale' => ['/testing/benchmarks/scales/{scale}/edit'],
            'history' => ['/testing/benchmarks/history'],
        ];
    }

    private function url(string $pattern): string
    {
        return strtr($pattern, [
            '{test}' => $this->testId('sit_and_reach'),
            '{cohort}' => $this->cohort('Male')->id,
            '{scale}' => GradingScale::query()->where('key', GradingScale::STANDARD)->value('id'),
        ]);
    }

    // ---- Access ---------------------------------------------------------------------------

    #[DataProvider('editorRoutes')]
    public function test_the_owner_reaches_every_screen_after_confirming_their_password(string $pattern): void
    {
        $this->actingAs($this->owner)->get($this->url($pattern))->assertRedirect(route('password.confirm'));
        $this->confirmed($this->owner)->get($this->url($pattern))->assertOk()->assertDontSee('Open');
    }

    #[DataProvider('editorRoutes')]
    public function test_everyone_else_is_refused_by_the_route(string $pattern): void
    {
        $url = $this->url($pattern);

        foreach ([
            User::factory()->superAdmin()->create(), // a second super admin
            User::factory()->admin()->create(),
            User::factory()->tester()->create(),
            User::factory()->create(),
        ] as $user) {
            $this->confirmed($user)->get($url)->assertForbidden();
        }

        auth()->logout();
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_a_second_super_admin_is_refused_by_livewire_and_by_the_services(): void
    {
        $other = User::factory()->superAdmin()->create();
        $this->actingAs($other);
        $cell = ['test' => $this->testId('sit_and_reach'), 'cohort' => $this->cohort('Male')->id];

        Livewire::test(BenchmarksPage::class)->assertForbidden();
        Livewire::test(BenchmarkSetEditor::class, $cell)->assertForbidden();
        Livewire::test(TestsPage::class)->assertForbidden();
        Livewire::test(TestForm::class)->assertForbidden();
        Livewire::test(ScalesPage::class)->assertForbidden();
        Livewire::test(ScaleForm::class)->assertForbidden();
        Livewire::test(HistoryPage::class)->assertForbidden();

        $set = $this->activeSet('sit_and_reach');
        $refused = 0;
        foreach ([
            fn () => app(BenchmarkCatalogue::class)->publish(['test_id' => $cell['test'], 'cohort_id' => $cell['cohort'], 'bands' => $this->shifted($set, 1)]),
            fn () => app(TestCatalogue::class)->setActive(TestDefinition::query()->findOrFail($cell['test']), false),
            fn () => app(GradingCatalogue::class)->setScaleActive(GradingScale::query()->where('key', GradingScale::STANDARD)->sole(), false),
        ] as $call) {
            try {
                $call();
            } catch (AuthorizationException) {
                $refused++;
            }
        }

        $this->assertSame(3, $refused);
        $this->assertTrue($set->fresh()->isActive());
        $this->assertTrue(TestDefinition::query()->findOrFail($cell['test'])->active);
    }

    public function test_an_update_on_an_open_editor_is_refused_once_the_owner_no_longer_qualifies(): void
    {
        $this->actingAs($this->owner);
        $editor = Livewire::test(BenchmarkSetEditor::class, ['test' => $this->testId('sit_and_reach'), 'cohort' => $this->cohort('Male')->id]);

        // Every later request re-checks: blanking the owner address shuts the open page too.
        config(['testing.owner_email' => '']);
        $editor->call('save')->assertForbidden();
        $this->assertSame(1, $this->activeSet('sit_and_reach')->version);
    }

    public function test_with_the_owner_email_blank_nobody_gets_in(): void
    {
        config(['testing.owner_email' => '']);

        $this->confirmed($this->owner)->get('/testing/benchmarks')->assertForbidden();
        $this->actingAs($this->owner);
        Livewire::test(BenchmarksPage::class)->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(TestCatalogue::class)->setActive(TestDefinition::query()->firstOrFail(), false);
    }

    // ---- Benchmarks -----------------------------------------------------------------------

    public function test_the_grid_shows_every_test_against_male_and_female_with_its_version(): void
    {
        $this->actingAs($this->owner);

        $page = Livewire::test(BenchmarksPage::class)->assertSee('Sit &amp; Reach', false)->assertSee('Male')->assertSee('Female');
        $this->assertSame(18, $page->viewData('tests')->count());
        $this->assertSame(36, $page->viewData('active')->count());
        $page->assertSee(route('testing.benchmarks.edit', ['test' => $this->testId('sit_and_reach'), 'cohort' => $this->cohort('Female')->id]), false)
            ->assertSee('v1');
    }

    public function test_publishing_from_the_editor_writes_a_new_version_and_keeps_the_old_one(): void
    {
        $this->actingAs($this->owner);
        $v1 = $this->activeSet('sit_and_reach');
        $cell = ['test' => $this->testId('sit_and_reach'), 'cohort' => $this->cohort('Male')->id];

        $editor = Livewire::test(BenchmarkSetEditor::class, $cell)->assertSee('Publish version 2');
        $this->assertSame($v1->bandsArray()[2]['lo'], $editor->get('rows')[2]['lo']);

        // Identical bands publish nothing.
        $editor->call('save')->assertHasNoErrors();
        $this->assertSame(1, BenchmarkSet::query()->where('test_id', $cell['test'])->where('cohort_id', $cell['cohort'])->count());

        $editor->set('rows', array_map(fn (array $band) => [...$band, 'lo' => (string) $band['lo'], 'hi' => (string) $band['hi']], $this->shifted($v1, 2)))
            ->set('note', 'Raised every cut by 2')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Publish version 3');

        $v2 = $this->activeSet('sit_and_reach');
        $this->assertSame(2, $v2->version);
        $this->assertSame('Raised every cut by 2', $v2->note);
        $this->assertSame($this->owner->id, $v2->created_by);
        $this->assertSame(BenchmarkStatus::Superseded, $v1->fresh()->status);
        $this->assertSame($v1->bandsArray(), $v1->fresh()->load('bands')->bandsArray());

        $entry = AuditLog::query()->where('action', TestingAudit::BENCHMARK_SET_UPDATED)->sole();
        $this->assertSame($this->owner->id, $entry->actor_id);
        $this->assertSame(['from' => 1, 'to' => 2], $entry->metadata['changes']['version']);
        $this->assertSame($v1->bandsArray(), $entry->metadata['changes']['bands']['from']);
    }

    public function test_a_gap_is_refused_and_shown_on_its_row(): void
    {
        $this->actingAs($this->owner);
        $rows = Livewire::test(BenchmarkSetEditor::class, ['test' => $this->testId('sit_and_reach'), 'cohort' => $this->cohort('Male')->id])->get('rows');
        $rows[3]['lo'] = (string) ((float) $rows[3]['lo'] + 1); // a gap above band 2

        Livewire::test(BenchmarkSetEditor::class, ['test' => $this->testId('sit_and_reach'), 'cohort' => $this->cohort('Male')->id])
            ->set('rows', $rows)
            ->call('save')
            ->assertHasErrors();

        $this->assertSame(1, $this->activeSet('sit_and_reach')->version);
        $this->assertSame(0, AuditLog::query()->where('action', TestingAudit::BENCHMARK_SET_UPDATED)->count());
    }

    public function test_an_earlier_version_is_restored_by_copying_it_into_a_new_version(): void
    {
        $this->actingAs($this->owner);
        $v1 = $this->activeSet('sit_and_reach');
        app(BenchmarkCatalogue::class)->publish(['test_id' => $v1->test_id, 'cohort_id' => $v1->cohort_id, 'bands' => $this->shifted($v1, 3)]);

        Livewire::test(BenchmarkSetEditor::class, ['test' => $v1->test_id, 'cohort' => $v1->cohort_id])
            ->call('copyVersion', $v1->id)
            ->assertSet('filledFrom', 1)
            ->assertSet('note', 'Restored from version 1.')
            ->call('save')
            ->assertHasNoErrors();

        $v3 = $this->activeSet('sit_and_reach');
        $this->assertSame(3, $v3->version);
        $this->assertSame($v1->bandsArray(), $v3->bandsArray());
        $this->assertSame(3, BenchmarkSet::query()->where('test_id', $v1->test_id)->where('cohort_id', $v1->cohort_id)->count());
    }

    public function test_a_benchmark_edit_reaches_new_campaigns_only(): void
    {
        $tester = User::factory()->tester()->create();
        $team = Team::factory()->create();
        $athlete = $this->teamWith($tester, $team, ['Kassman Kapi:male'])['Kassman Kapi'];
        $v1 = $this->activeSet('sit_and_reach');
        $before = $this->makeCampaign($tester, $team, ['sit_and_reach'], 'Before the edit');

        $this->actingAs($this->owner);
        $v2 = app(BenchmarkCatalogue::class)->publish(['test_id' => $v1->test_id, 'cohort_id' => $v1->cohort_id, 'bands' => $this->shifted($v1, 10)]);
        $after = $this->makeCampaign($tester, $team, ['sit_and_reach'], 'After the edit');

        $setFor = function ($campaign) use ($tester, $athlete): int {
            $session = $this->sessionWith($tester, $campaign, '2027-02-01', [[$athlete, ['sit_and_reach' => ['N' => ['35', '', '']]]]]);

            return (int) TestResult::query()->whereHas('athleteSessionResult', fn ($q) => $q->where('testing_session_id', $session->id))->value('benchmark_set_id');
        };

        $this->assertSame($v1->id, $setFor($before));
        $this->assertSame($v2->id, $setFor($after));
    }

    // ---- History --------------------------------------------------------------------------

    public function test_history_says_who_changed_what_old_to_new_and_when(): void
    {
        $this->actingAs($this->owner);
        $v1 = $this->activeSet('sit_and_reach', 'Female');
        app(BenchmarkCatalogue::class)->publish(['test_id' => $v1->test_id, 'cohort_id' => $v1->cohort_id, 'bands' => $this->shifted($v1, 1), 'note' => 'Squad data 2027']);
        app(TestCatalogue::class)->update(TestDefinition::query()->findOrFail($v1->test_id), [...app(TestCatalogue::class)->inputFor(TestDefinition::query()->findOrFail($v1->test_id)), 'instructions' => 'Sit with legs straight.']);

        $page = Livewire::test(HistoryPage::class)
            ->assertSeeInOrder(['Changed the test Sit &amp; Reach', 'How to run it', 'Sit with legs straight.'], false)
            ->assertSee('Published Sit &amp; Reach · Female, version 2 (replacing version 1)', false)
            ->assertSee('Squad data 2027')
            ->assertSee($this->owner->name)
            ->assertSee('Set up the adult benchmarks (36 versions)')
            ->assertSee('The system')
            ->assertDontSee('Open');

        // Finalising and downloads show only under "Everything".
        TestingAudit::record($this->owner, TestingAudit::SESSION_FINALISED, null, ['title' => 'Baseline']);
        $page->assertDontSee('Finalised the session')->set('show', 'all')->assertSee('Finalised the session “Baseline”');
    }
}
