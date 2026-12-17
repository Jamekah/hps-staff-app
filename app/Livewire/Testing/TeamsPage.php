<?php

namespace App\Livewire\Testing;

use App\Actions\Teams\CreateTeam;
use App\Actions\Teams\RestoreTeam;
use App\Actions\Teams\UpdateTeam;
use App\Enums\MembershipStatus;
use App\Models\Team;
use App\Models\User;
use App\Support\Sports;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Testing → Teams: every team HPS tests, with archived ones kept to one side. Any tester may
 * add, rename, archive and restore; there is no cap on the number of teams.
 */
#[Layout('layouts.app')]
class TeamsPage extends Component
{
    use AuthorizesRequests;

    public string $search = '';

    public bool $showArchived = false;

    // ---- New / edit team sheet ----
    public bool $showTeamForm = false;

    public ?int $editingTeamId = null;

    public string $name = '';

    public string $sport = '';

    public string $customSport = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Team::class);
    }

    public function openCreate(): void
    {
        $this->authorize('create', Team::class);

        $this->reset(['editingTeamId', 'name', 'sport', 'customSport']);
        $this->resetValidation();
        $this->showTeamForm = true;
    }

    public function openEdit(int $teamId): void
    {
        $team = Team::query()->findOrFail($teamId);
        $this->authorize('update', $team);

        $this->editingTeamId = $team->id;
        $this->name = $team->name;
        [$this->sport, $this->customSport] = Sports::split($team->sport);
        $this->resetValidation();
        $this->showTeamForm = true;
    }

    public function saveTeam(CreateTeam $createTeam, UpdateTeam $updateTeam): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'sport' => ['required', Rule::in([...Sports::COMMON, Sports::OTHER])],
            'customSport' => ['exclude_unless:sport,'.Sports::OTHER, 'required', 'string', 'max:100'],
        ], [
            'name.required' => 'Enter the team name.',
            'sport.required' => 'Choose the sport.',
            'customSport.required' => 'Enter the sport.',
        ]);

        $sport = Sports::resolve($this->sport, $this->customSport);

        if ($this->editingTeamId !== null) {
            $team = $updateTeam->handle($this->user(), Team::query()->findOrFail($this->editingTeamId), $this->name, $sport);
            session()->flash('status', "{$team->name} updated.");
            $this->showTeamForm = false;

            return;
        }

        $team = $createTeam->handle($this->user(), $this->name, $sport);
        session()->flash('status', "{$team->name} created. Add its athletes next.");

        $this->redirectRoute('testing.teams.show', ['team' => $team->id], navigate: true);
    }

    public function restore(int $teamId, RestoreTeam $restoreTeam): void
    {
        $team = Team::onlyTrashed()->findOrFail($teamId);

        $restoreTeam->handle($this->user(), $team);

        session()->flash('status', "{$team->name} restored.");
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function render()
    {
        $search = trim($this->search);

        $query = fn ($builder) => $builder
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sport', 'like', "%{$search}%")))
            ->withCount(['memberships as active_athletes_count' => fn ($m) => $m->where('status', MembershipStatus::Active)])
            ->orderBy('name');

        return view('livewire.testing.teams-page', [
            'teams' => $query(Team::query())->get(),
            'archivedTeams' => $this->showArchived ? $query(Team::onlyTrashed())->get() : collect(),
            'archivedCount' => Team::onlyTrashed()->count(),
            'sports' => Sports::COMMON,
        ]);
    }
}
