<?php

namespace Tests\Feature\Testing;

use App\Livewire\Testing\Benchmarks\ScaleForm;
use App\Livewire\Testing\Benchmarks\ScalesPage;
use App\Livewire\Testing\Benchmarks\TestForm;
use App\Livewire\Testing\Benchmarks\TestsPage;
use App\Models\AuditLog;
use App\Models\GradingScale;
use App\Models\Team;
use App\Models\TestDefinition;
use App\Models\User;
use App\Testing\Catalogue\GradingCatalogue;
use App\Testing\Catalogue\TestCatalogue;
use App\Testing\TestGuidanceImage;
use App\Testing\TestingAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Step 5: tests and grading scales in the owner's editor (ported from the Hub's E1/E2 suites):
 * guidance with a privately stored image, switching tests off, what may and may not be deleted,
 * the scale guards, and the Testing log entry for every change.
 */
class CatalogueEditorTest extends TestCase
{
    use BuildsTestingData;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        config(['testing.owner_email' => 'owner@hps.test']);
        $this->owner = User::factory()->superAdmin()->create(['email' => 'owner@hps.test']);
        $this->actingAs($this->owner);
        Storage::fake('local');
        config(['filesystems.default' => 'local']);
    }

    private function seeded(string $key): TestDefinition
    {
        return TestDefinition::query()->where('key', $key)->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function newTestInput(array $overrides = []): array
    {
        return [
            'key' => 'beep_test', 'name' => 'Beep Test', 'unit' => 'level',
            'trial_kind' => 'repeated', 'trial_count' => 2, 'trial_fields' => null, 'result_rule' => 'max',
            'direction' => 'higherIsBetter', 'bilateral' => false,
            'grading_scale_id' => GradingScale::query()->where('key', GradingScale::STANDARD)->value('id'),
            'category' => 'Endurance', 'active' => true,
            ...$overrides,
        ];
    }

    public function test_guidance_and_its_image_are_saved_privately_and_shown_to_testers_only(): void
    {
        $catalogue = app(TestCatalogue::class);
        $disk = Storage::disk('local');
        $sit = $this->seeded('sit_and_reach');

        $catalogue->update($sit, [
            ...$catalogue->inputFor($sit),
            'description' => 'Hamstring and lower-back flexibility.',
            'instructions' => "Sit with legs straight.\nReach forward slowly; hold for 2 seconds.",
            'video_tutorial_url' => 'https://www.youtube.com/watch?v=abc123',
        ], UploadedFile::fake()->image('sit-and-reach.jpg', 800, 600));

        $sit->refresh();
        $this->assertSame('Hamstring and lower-back flexibility.', $sit->description);
        $this->assertStringStartsWith(TestGuidanceImage::DIRECTORY."/{$sit->id}/", $sit->sample_image_path);
        $disk->assertExists($sit->sample_image_path);

        // Testers get the image through the app; staff never do.
        $url = TestGuidanceImage::url($sit);
        $this->actingAs(User::factory()->tester()->create())->get($url)->assertOk()->assertHeader('content-type', 'image/jpeg');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        // The campaign builder shows the guidance and the image.
        $this->actingAs(User::factory()->tester()->create())->get(route('testing.campaigns.create', ['team' => Team::factory()->create()->id]))
            ->assertSee('Hamstring and lower-back flexibility.')
            ->assertSee($url, false);

        // On S3 the image is a short-lived signed link.
        config(['filesystems.default' => 's3', 'filesystems.disks.s3.driver' => 's3']);
        Storage::fake('s3');
        Storage::disk('s3')->put($sit->sample_image_path, 'jpeg-bytes');
        $redirect = $this->get($url)->assertRedirect()->headers->get('location');
        $this->assertStringContainsString('expiration=', $redirect);
        config(['filesystems.default' => 'local']);

        // Replacing removes the old file; removing clears the path and the file.
        $this->actingAs($this->owner);
        $first = $sit->sample_image_path;
        $catalogue->update($sit, $catalogue->inputFor($sit), UploadedFile::fake()->image('second.png'));
        $disk->assertMissing($first);
        $second = $sit->fresh()->sample_image_path;
        $catalogue->update($sit->fresh(), $catalogue->inputFor($sit->fresh()), null, removeSampleImage: true);
        $this->assertNull($sit->fresh()->sample_image_path);
        $disk->assertMissing($second);
        $this->get($url)->assertNotFound();

        // Bad links and files are refused.
        foreach (['not a url', 'javascript:alert(1)', 'ftp://example.com/video.mp4'] as $badUrl) {
            try {
                $catalogue->update($sit->fresh(), [...$catalogue->inputFor($sit->fresh()), 'video_tutorial_url' => $badUrl]);
                $this->fail("{$badUrl} was accepted.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('video_tutorial_url', $exception->errors());
            }
        }
        $this->expectException(ValidationException::class);
        $catalogue->update($sit->fresh(), $catalogue->inputFor($sit->fresh()), UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf'));
    }

    public function test_switching_a_test_off_hides_it_from_new_batteries_and_built_in_tests_are_never_deleted(): void
    {
        $catalogue = app(TestCatalogue::class);
        $broad = $this->seeded('standing_broad_jump');

        Livewire::test(TestsPage::class)->call('setActive', $broad->id, false)->assertSee('Standing Broad Jump is off');
        $this->assertFalse($broad->fresh()->active);
        $this->assertSame(17, TestDefinition::query()->availableForBatteries()->count());

        Livewire::test(TestsPage::class)->call('setActive', $broad->id, true);
        $this->assertSame(18, TestDefinition::query()->availableForBatteries()->count());

        Livewire::test(TestsPage::class)->call('delete', $this->seeded('sit_and_reach')->id)->assertSee('built-in test');
        $this->assertSame(18, TestDefinition::query()->count());

        // A test the owner made can go — unless a campaign uses it.
        $custom = $catalogue->create($this->newTestInput(['key' => 'used_test', 'name' => 'Used Test']));
        $tester = User::factory()->tester()->create();
        $this->makeCampaign($tester, Team::factory()->create(), ['used_test']);
        $this->actingAs($this->owner);
        Livewire::test(TestsPage::class)->call('delete', $custom->id)->assertSee('in a campaign’s battery');
        $this->assertNotNull($custom->fresh());

        $spare = $catalogue->create($this->newTestInput(), UploadedFile::fake()->image('beep.png'));
        $path = $spare->fresh()->sample_image_path;
        Livewire::test(TestsPage::class)->call('delete', $spare->id)->assertSee('Beep Test was deleted.');
        $this->assertNull(TestDefinition::query()->find($spare->id));
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(1, AuditLog::query()->where('action', TestingAudit::TEST_DEFINITION_DELETED)->count());
    }

    public function test_the_test_form_creates_and_edits_through_the_logged_catalogue(): void
    {
        Livewire::test(TestForm::class)
            ->set('key', 'beep_test')->set('name', 'Beep Test')->set('unit', 'level')->set('category', 'Endurance')
            ->set('trial_kind', 'repeated')->set('trial_count', '2')->set('result_rule', 'max')
            ->set('description', 'Aerobic fitness.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('testing.benchmarks.tests'));

        $beep = TestDefinition::query()->where('key', 'beep_test')->sole();
        $this->assertFalse($beep->is_system);
        $this->assertSame(2, $beep->trial_count);

        Livewire::test(TestForm::class, ['test' => $beep->id])
            ->assertSet('name', 'Beep Test')
            ->set('instructions', 'Run between the lines on the beep.')
            ->call('save')
            ->assertHasNoErrors();

        $entry = AuditLog::query()->where('action', TestingAudit::TEST_DEFINITION_UPDATED)->sole();
        $this->assertSame(['instructions' => ['from' => null, 'to' => 'Run between the lines on the beep.']], $entry->metadata['changes']);

        // A save that changes nothing writes nothing; a composite part error shows on its field.
        Livewire::test(TestForm::class, ['test' => $beep->id])->call('save');
        $this->assertSame(1, AuditLog::query()->where('action', TestingAudit::TEST_DEFINITION_UPDATED)->count());
        Livewire::test(TestForm::class)->set('key', 'jumpy')->set('name', 'Jumpy')->set('unit', 'cm')
            ->set('trial_kind', 'composite')->set('trial_fields', 'reach, Jump!')->set('result_rule', 'jumpReach')
            ->call('save')->assertHasErrors('trial_fields');
    }

    public function test_a_test_with_benchmarks_keeps_what_grading_depends_on(): void
    {
        $catalogue = app(TestCatalogue::class);
        $sit = $this->seeded('sit_and_reach');

        $this->expectException(ValidationException::class);
        $catalogue->update($sit, [...$catalogue->inputFor($sit), 'direction' => 'lowerIsBetter']);
    }

    public function test_scales_are_created_edited_and_guarded(): void
    {
        $grading = app(GradingCatalogue::class);
        $sprint = GradingScale::query()->where('key', GradingScale::SPRINT)->sole();
        $standard = GradingScale::query()->where('key', GradingScale::STANDARD)->sole();

        // A scale that grades active tests can't be switched off; active benchmarks fix its bands.
        Livewire::test(ScalesPage::class)->call('setActive', $sprint->id, false)->assertSee('sprint_10m');
        $this->assertTrue($sprint->fresh()->active);
        try {
            // A valid six-grade scale — but active benchmarks copy the seven bands.
            $grading->updateScale($standard, ['name' => $standard->name, 'type' => $standard->type->value, 'score_max' => 6, 'active' => true,
                'bands' => array_slice($standard->bandsArray(), 0, 6)]);
            $this->fail('A scale grading active benchmarks changed its bands.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Create a new scale instead.', collect($exception->errors())->flatten()->implode(' '));
        }
        // Renaming is fine.
        $grading->updateScale($standard, ['name' => 'Standard seven', 'type' => $standard->type->value, 'score_max' => 7, 'active' => true, 'bands' => $standard->bandsArray()]);
        $this->assertSame('Standard seven', $standard->fresh()->name);

        // The form creates a qualitative scale; built-in scales can't be deleted.
        Livewire::test(ScaleForm::class)
            ->set('key', 'pass_fail')->set('name', 'Pass / fail')->set('type', 'qualitative')->set('scoreMax', '2')
            ->set('bands', [['label' => 'Fail', 'score' => '1'], ['label' => 'Pass', 'score' => '2']])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('testing.benchmarks.scales'));
        $passFail = GradingScale::query()->where('key', 'pass_fail')->sole();

        Livewire::test(ScalesPage::class)->call('delete', $standard->id)->assertSee('built-in scale');
        $this->assertNotNull($standard->fresh());

        // A scale that grades a test can't be deleted; an unused one can.
        $test = app(TestCatalogue::class)->create($this->newTestInput(['grading_scale_id' => $passFail->id]));
        Livewire::test(ScalesPage::class)->call('delete', $passFail->id)->assertSee('grades the test(s) beep_test');
        app(TestCatalogue::class)->delete($test);
        Livewire::test(ScalesPage::class)->call('delete', $passFail->id)->assertSee('Pass / fail was deleted.');
        $this->assertNull(GradingScale::query()->find($passFail->id));

        $this->assertSame(
            ['grading_scale.created', 'grading_scale.deleted', 'grading_scale.updated'],
            AuditLog::query()->where('action', 'like', 'grading_scale.%')->distinct()->orderBy('action')->pluck('action')->all(),
        );
    }

    public function test_the_scales_page_shows_the_grades_read_only_with_their_names(): void
    {
        Livewire::test(ScalesPage::class)
            ->assertSeeInOrder(['Very Poor', 'Poor', 'Below Average', 'Average', 'Good', 'Very Good', 'Excellent'])
            ->assertSee('Grade names and colours are fixed')
            ->assertDontSee('Open');
    }
}
