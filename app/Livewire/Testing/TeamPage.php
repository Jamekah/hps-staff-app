<?php

namespace App\Livewire\Testing;

use App\Actions\Athletes\AddMembership;
use App\Actions\Athletes\DropMembership;
use App\Actions\Athletes\SaveAthlete;
use App\Actions\Teams\ArchiveTeam;
use App\Actions\Teams\RestoreTeam;
use App\Enums\Gender;
use App\Enums\MembershipStatus;
use App\Models\Athlete;
use App\Models\Membership;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One team: its active athletes, and the way to add more. Adding is built for entering a whole
 * squad standing up: the sheet stays open after each save, keeps the gender, and asks again for
 * the 18-or-over tick (that is a statement about each person, not the team).
 */
#[Layout('layouts.app')]
class TeamPage extends Component
{
    use AuthorizesRequests;

    public const EXISTING_RESULTS = 20;

    #[Locked]
    public int $teamId;

    // ---- Add athletes sheet ----
    public bool $showAddSheet = false;

    /** 'new' | 'existing' */
    public string $addMode = 'new';

    public string $newName = '';

    public string $newGender = '';

    public bool $newAdultConfirmed = false;

    /**
     * Set once the tester has seen the same-name warning and said this is a different person.
     * Cleared whenever the name or gender changes, so it never carries over to someone else.
     */
    public bool $duplicateAcknowledged = false;

    /** Names added since the sheet opened, newest first. */
    public array $addedNames = [];

    public string $existingSearch = '';

    // ---- Edit athlete sheet ----
    public ?int $editingAthleteId = null;

    public string $editName = '';

    public string $editGender = '';

    public function mount(int $team): void
    {
        $this->teamId = $team;

        $this->authorize('view', $this->team());
    }

    public function updatedNewName(): void
    {
        $this->duplicateAcknowledged = false;
    }

    public function updatedNewGender(): void
    {
        $this->duplicateAcknowledged = false;
    }

    public function openAddSheet(string $mode = 'new'): void
    {
        $this->authorize('update', $this->team());

        $this->reset(['newName', 'newAdultConfirmed', 'duplicateAcknowledged', 'addedNames', 'existingSearch']);
        $this->addMode = in_array($mode, ['new', 'existing'], true) ? $mode : 'new';
        $this->resetValidation();
        $this->showAddSheet = true;
    }

    public function closeAddSheet(): void
    {
        $this->showAddSheet = false;
        $this->reset(['newName', 'newGender', 'newAdultConfirmed', 'duplicateAcknowledged', 'addedNames', 'existingSearch']);
    }

    public function setAddMode(string $mode): void
    {
        $this->addMode = $mode === 'existing' ? 'existing' : 'new';
        $this->resetValidation();
    }

    /**
     * Saves a new athlete onto this team. A same-name-and-gender match is warned about once;
     * saving again after the warning ("a different person") goes ahead. Never blocks.
     */
    public function addNew(SaveAthlete $saveAthlete): void
    {
        $team = $this->team();
        $this->authorize('update', $team);

        if (! $this->duplicateAcknowledged && $this->newGender !== ''
            && Athlete::sameNameAndGender($this->newName, $this->newGender)->isNotEmpty()) {
            // The warning is drawn from duplicates(); nothing is saved yet.
            $this->resetValidation();

            return;
        }

        $athlete = $saveAthlete->create($this->user(), [
            'full_name' => $this->newName,
            'gender' => $this->newGender,
            'adult_confirmed' => $this->newAdultConfirmed,
        ], $team);

        $this->afterAdding($athlete);
    }

    /** "Different person — add them anyway", from the same-name warning. */
    public function addNewAnyway(SaveAthlete $saveAthlete): void
    {
        $this->duplicateAcknowledged = true;

        $this->addNew($saveAthlete);
    }

    /** Adds an athlete who already exists — from the search, or offered by the same-name warning. */
    public function addExisting(int $athleteId, AddMembership $addMembership): void
    {
        $team = $this->team();
        $athlete = Athlete::query()->findOrFail($athleteId);

        $alreadyActive = Membership::query()
            ->where('team_id', $team->id)
            ->where('athlete_id', $athlete->id)
            ->where('status', MembershipStatus::Active)
            ->exists();

        if ($alreadyActive) {
            $this->addError('roster', "{$athlete->full_name} is already on {$team->name}.");

            return;
        }

        $addMembership->handle($this->user(), $team, $athlete);

        $this->afterAdding($athlete);
    }

    public function removeAthlete(int $athleteId, DropMembership $dropMembership): void
    {
        $team = $this->team();
        $this->authorize('update', $team);

        $membership = Membership::query()
            ->where('team_id', $team->id)
            ->where('athlete_id', $athleteId)
            ->firstOrFail();

        $dropMembership->handle($this->user(), $membership);

        $name = Athlete::withTrashed()->find($athleteId)?->full_name;
        session()->flash('status', "{$name} removed from {$team->name}. Their results are kept.");
    }

    public function openEditAthlete(int $athleteId): void
    {
        $athlete = Athlete::query()->findOrFail($athleteId);
        $this->authorize('update', $athlete);

        $this->editingAthleteId = $athlete->id;
        $this->editName = $athlete->full_name;
        $this->editGender = $athlete->gender->value;
        $this->resetValidation();
    }

    public function saveAthlete(SaveAthlete $saveAthlete): void
    {
        $athlete = Athlete::query()->findOrFail($this->editingAthleteId);

        $this->prefixErrors('edit', fn () => $saveAthlete->update($this->user(), $athlete, [
            'full_name' => $this->editName,
            'gender' => $this->editGender,
        ]));

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $this->editingAthleteId = null;
        session()->flash('status', "{$athlete->full_name} updated.");
    }

    public function archive(ArchiveTeam $archiveTeam): void
    {
        $team = $this->team();

        $archiveTeam->handle($this->user(), $team);

        session()->flash('status', "{$team->name} archived. Its athletes and results are kept; restore it any time.");

        $this->redirectRoute('testing.teams', navigate: true);
    }

    public function restore(RestoreTeam $restoreTeam): void
    {
        $team = $this->team();

        $restoreTeam->handle($this->user(), $team);

        session()->flash('status', "{$team->name} restored.");
    }

    /**
     * Same name and gender as the athlete being typed in, shown as a warning with the existing
     * athlete offered. The name field is deferred, so this appears once the name reaches the
     * server (choosing a gender, or saving) rather than flickering on every keystroke.
     *
     * @return Collection<int, Athlete>
     */
    private function duplicates(): Collection
    {
        if ($this->duplicateAcknowledged || $this->newGender === '' || ! in_array($this->newGender, array_column(Gender::cases(), 'value'), true)) {
            return new Collection;
        }

        return Athlete::sameNameAndGender($this->newName, $this->newGender);
    }

    private function afterAdding(Athlete $athlete): void
    {
        array_unshift($this->addedNames, $athlete->full_name);

        // Ready for the next person: keep the gender, ask for the 18+ tick again.
        $this->reset(['newName', 'newAdultConfirmed', 'duplicateAcknowledged', 'existingSearch']);
        $this->resetValidation();
        $this->dispatch('athlete-added');
    }

    /**
     * Runs an action whose validation errors use plain keys, filing them under "{$prefix}…" so
     * two forms on one page don't show each other's messages.
     */
    private function prefixErrors(string $prefix, callable $action): void
    {
        try {
            $action();
        } catch (\Illuminate\Validation\ValidationException $exception) {
            foreach ($exception->errors() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError($prefix.ucfirst(\Illuminate\Support\Str::camel($key)), $message);
                }
            }
        }
    }

    private function team(): Team
    {
        return Team::withTrashed()->findOrFail($this->teamId);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function render()
    {
        $team = $this->team();

        $roster = $team->athletes()
            ->wherePivot('status', MembershipStatus::Active->value)
            ->orderBy('full_name')
            ->get();

        $existing = new Collection;

        if ($this->showAddSheet && $this->addMode === 'existing') {
            $search = trim($this->existingSearch);

            $existing = Athlete::query()
                ->whereDoesntHave('memberships', fn ($m) => $m
                    ->where('team_id', $team->id)
                    ->where('status', MembershipStatus::Active))
                ->when($search !== '', fn ($q) => $q->where('full_name', 'like', "%{$search}%"))
                ->with(['teams' => fn ($teams) => $teams->wherePivot('status', MembershipStatus::Active->value)->orderBy('name')])
                ->orderBy('full_name')
                ->limit(self::EXISTING_RESULTS)
                ->get();
        }

        return view('livewire.testing.team-page', [
            'team' => $team,
            'roster' => $roster,
            'existing' => $existing,
            'duplicates' => $this->showAddSheet && $this->addMode === 'new' ? $this->duplicates() : new Collection,
            'genders' => Gender::cases(),
            'campaigns' => $team->campaigns()
                ->withCount(['tests', 'sessions'])
                ->orderByRaw("case when status = 'active' then 0 else 1 end")
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(),
        ]);
    }
}
