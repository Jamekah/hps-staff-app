<?php

namespace Tests\Feature\Testing;

use App\Actions\Athletes\AddMembership;
use App\Actions\Campaigns\CreateCampaign;
use App\Actions\Sessions\CreateSession;
use App\Actions\Sessions\ManageParticipants;
use App\Enums\Gender;
use App\Models\Athlete;
use App\Models\Campaign;
use App\Models\SessionParticipant;
use App\Models\Team;
use App\Models\TestDefinition;
use App\Models\TestingSession;
use App\Models\User;

/**
 * A team, a campaign and a session built through the real actions, as a tester would.
 */
trait BuildsTestingData
{
    protected function testId(string $key): int
    {
        return TestDefinition::query()->where('key', $key)->valueOrFail('id');
    }

    /**
     * @param  list<string>  $names  "Name:male" / "Name:female"
     * @return array<string, Athlete> keyed by name
     */
    protected function teamWith(User $tester, Team $team, array $names): array
    {
        $athletes = [];

        foreach ($names as $entry) {
            [$name, $gender] = explode(':', $entry);
            $athlete = Athlete::factory()->create(['full_name' => $name, 'gender' => Gender::from($gender)]);
            app(AddMembership::class)->handle($tester, $team, $athlete);
            $athletes[$name] = $athlete;
        }

        return $athletes;
    }

    /**
     * @param  list<string>  $testKeys
     */
    protected function makeCampaign(User $tester, Team $team, array $testKeys = ['sit_and_reach', 'vertical_reach_jump'], string $name = 'Pre-season'): Campaign
    {
        return app(CreateCampaign::class)->handle($tester, $team, ['name' => $name], array_map(fn (string $key) => $this->testId($key), $testKeys));
    }

    /**
     * @param  list<Athlete>  $athletes
     */
    protected function makeSession(User $tester, Campaign $campaign, array $athletes = [], string $title = 'Baseline'): TestingSession
    {
        $session = app(CreateSession::class)->handle($tester, $campaign, ['title' => $title, 'session_date' => '2027-01-11']);

        if ($athletes !== []) {
            app(ManageParticipants::class)->add($tester, $session, array_map(fn (Athlete $athlete) => $athlete->id, $athletes));
        }

        return $session;
    }

    protected function participantFor(TestingSession $session, Athlete $athlete): SessionParticipant
    {
        return SessionParticipant::query()->where('testing_session_id', $session->id)->where('athlete_id', $athlete->id)->sole();
    }
}
