<?php

namespace Tests\Feature;

use App\Livewire\Testing\CampaignForm;
use App\Livewire\Testing\SessionSheetsPage;
use App\Livewire\Testing\TeamPage;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Testing\BuildsTestingData;
use Tests\TestCase;

/**
 * Every form: a button press that fails validation sends its messages to the browser as the
 * "formErrors" effect, which resources/js/form-errors.js shows in a pop-up. Typing never does.
 */
class FormErrorsPopupTest extends TestCase
{
    use BuildsTestingData;
    use RefreshDatabase;

    private int $participantId;

    /** @return array{campaign: int, session: int} */
    private function sessionParams(): array
    {
        $tester = User::query()->where('can_test', true)->firstOrFail();
        $team = Team::factory()->create();
        $athletes = $this->teamWith($tester, $team, ['Holly Kila:male']);
        $session = $this->makeSession($tester, $this->makeCampaign($tester, $team), array_values($athletes));
        $this->participantId = $this->participantFor($session, $athletes['Holly Kila'])->id;

        return ['campaign' => $session->campaign_id, 'session' => $session->id];
    }

    public function test_a_failed_button_press_sends_its_messages_for_the_pop_up(): void
    {
        // Jason's case: a team chosen, the name left blank.
        $component = Livewire::actingAs(User::factory()->tester()->create())
            ->test(CampaignForm::class)
            ->set('teamId', (string) Team::factory()->create()->id)
            ->call('save')
            ->assertHasErrors('name');

        $messages = $component->effects['formErrors'] ?? [];
        $this->assertNotEmpty($messages);
        $this->assertContains($component->errors()->first('name'), $messages);
    }

    public function test_typing_sends_nothing(): void
    {
        $component = Livewire::actingAs(User::factory()->tester()->create())
            ->test(CampaignForm::class)
            ->set('name', 'x');

        $this->assertArrayNotHasKey('formErrors', $component->effects);
    }

    public function test_errors_left_from_an_earlier_press_do_not_raise_it_again(): void
    {
        $component = Livewire::actingAs(User::factory()->tester()->create())
            ->test(SessionSheetsPage::class, $this->sessionParams())
            ->call('startNewSheet')
            ->call('saveArrangement')
            ->assertHasErrors('picked');
        $this->assertArrayHasKey('formErrors', $component->effects);

        // A press that does not fail (here, tapping an athlete) leaves the bag as it was.
        $component->call('pick', $this->participantId)->assertHasErrors('picked');
        $this->assertArrayNotHasKey('formErrors', $component->effects);
    }

    public function test_the_pop_up_is_on_every_page_and_inline_errors_mark_their_field(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Please check the form');

        $this->actingAs(User::factory()->create())->get('/calendar')
            ->assertOk()
            ->assertSee('Please check the form')
            ->assertSee('x-on:hps-form-errors.window', false);

        $this->assertStringContainsString('data-input-error', file_get_contents(resource_path('views/components/input-error.blade.php')));
    }

    public function test_forms_that_add_errors_by_hand_raise_it_too_on_every_failed_press(): void
    {
        // TeamPage adds its own error (addError, no exception) for someone already on the team.
        $tester = User::factory()->tester()->create();
        $team = Team::factory()->create();
        $holly = $this->teamWith($tester, $team, ['Holly Kila:male'])['Holly Kila'];

        $component = Livewire::actingAs($tester)->test(TeamPage::class, ['team' => $team->id]);

        foreach ([1, 2] as $press) {
            $component->call('addExisting', $holly->id)->assertHasErrors('roster');
            $this->assertContains('Holly Kila is already on '.$team->name.'.', $component->effects['formErrors'] ?? [], "press {$press}");
        }
    }
}
