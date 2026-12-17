<?php

namespace App\Livewire\Users;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\AccountSetupInvitation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class ManageUsers extends Component
{
    use AuthorizesRequests, WithPagination;

    public string $search = '';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $position = '';

    public string $role = 'staff';

    /** Roster entries have no login; the form adapts rather than hiding them. */
    public bool $editingRosterOnly = false;

    /** SM Clinic privileges — orthogonal to the role enum. */
    public bool $can_book = false;

    public bool $is_clinician = false;

    /** Testing access (Phase 7) — also orthogonal to the role enum. */
    public bool $can_test = false;

    public ?string $statusMessage = null;

    public function mount(): void
    {
        $this->authorize('manage-users');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorize('manage-users');

        $this->reset(['editingId', 'name', 'email', 'position', 'statusMessage', 'can_book', 'is_clinician', 'can_test']);
        $this->role = 'staff';
        $this->editingRosterOnly = false;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function openEdit(int $userId): void
    {
        $this->authorize('manage-users');

        $user = User::findOrFail($userId);

        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email ?? '';
        $this->position = $user->position ?? '';
        $this->editingRosterOnly = $user->isRosterOnly();
        $this->role = $user->role->value;
        $this->can_book = $user->can_book;
        $this->is_clinician = $user->is_clinician;
        $this->can_test = $user->can_test;
        $this->statusMessage = null;
        $this->resetValidation();
        $this->showModal = true;
    }

    public function save(): void
    {
        $this->authorize('manage-users');

        // A roster entry may legitimately have no email; anyone with a login
        // must have one, since that is how they get in.
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                $this->editingRosterOnly ? 'nullable' : 'required',
                'string', 'lowercase', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($this->editingId),
            ],
            'position' => ['nullable', 'string', 'max:100'],
            'role' => ['required', Rule::in(Role::values())],
            'can_book' => ['boolean'],
            'is_clinician' => ['boolean'],
            'can_test' => ['boolean'],
        ]);

        $validated['email'] = $validated['email'] ?: null;
        $validated['position'] = $validated['position'] ?: null;

        if ($this->editingId) {
            $user = User::findOrFail($this->editingId);

            // Guard: the super admin cannot demote themselves and lock everyone out.
            if ($user->id === auth()->id() && $validated['role'] !== Role::SuperAdmin->value) {
                $this->addError('role', 'You cannot change your own role.');

                return;
            }

            $user->update($validated);
            session()->flash('status', 'User updated.');
        } else {
            $user = User::create([
                ...$validated,
                'password' => Str::password(32),
            ]);

            // A brand new account is activated by its owner setting a password:
            // an account-setup email, not a password reset.
            $this->sendAccountSetupLink($user);
            session()->flash('status', 'User created. An account-setup link has been emailed to them.');
        }

        $this->showModal = false;
    }

    public function toggleActive(int $userId): void
    {
        $this->authorize('manage-users');

        if ($userId === auth()->id()) {
            session()->flash('error', 'You cannot deactivate your own account.');

            return;
        }

        $user = User::findOrFail($userId);
        $user->update(['is_active' => ! $user->is_active]);

        session()->flash('status', $user->is_active ? "{$user->name} activated." : "{$user->name} deactivated.");
    }

    public function delete(int $userId): void
    {
        $this->authorize('manage-users');

        if ($userId === auth()->id()) {
            session()->flash('error', 'You cannot delete your own account.');

            return;
        }

        $user = User::findOrFail($userId);

        // Deletion is permanent and the database restricts it for anyone who
        // has authored anything. Say so in words, rather than letting a
        // foreign key violation surface as a 500.
        if ($blockers = $user->deletionBlockers()) {
            session()->flash('error', "{$user->name} cannot be deleted: they created ".
                $this->readableList($blockers).
                ' that would be lost. Deactivate them instead — that blocks their login and notifications, and keeps the record.');

            return;
        }

        try {
            $user->delete();
        } catch (QueryException $e) {
            // Backstop for a restricting foreign key added after the list in
            // User::deletionBlockers() was written.
            report($e);
            session()->flash('error', "{$user->name} could not be deleted: other records still refer to them. Deactivate them instead.");

            return;
        }

        session()->flash('status', "{$user->name} deleted.");
    }

    /**
     * ["3 events", "1 announcement"] becomes "3 events and 1 announcement".
     *
     * @param  array<int, string>  $items
     */
    protected function readableList(array $items): string
    {
        if (count($items) === 1) {
            return $items[0];
        }

        $last = array_pop($items);

        return implode(', ', $items).' and '.$last;
    }

    public function sendResetLink(int $userId): void
    {
        $this->authorize('manage-users');

        $user = User::findOrFail($userId);

        if ($user->isRosterOnly()) {
            session()->flash('error', "{$user->name} has no login. Use \"Send invite\" to create one.");

            return;
        }

        // login_enabled is part of the credentials everywhere a reset link is
        // issued, so a roster entry can never be handed a token.
        Password::sendResetLink(['email' => $user->email, 'login_enabled' => true]);

        session()->flash('status', "Password reset link sent to {$user->email}.");
    }

    /**
     * Turn a roster entry into a working login account, keeping its history:
     * the row, and everything assigned to it, stays exactly as it is.
     */
    public function sendInvite(int $userId): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('sendInvite', $user);

        if (! $user->email) {
            session()->flash('error', "Add an email address for {$user->name} first, then send the invite.");

            $this->openEdit($userId);

            return;
        }

        $user->update(['login_enabled' => true]);

        $this->sendAccountSetupLink($user);

        session()->flash('status', "Invite sent to {$user->email}. They can now set a password and sign in.");
    }

    /**
     * The one way an account is activated: a 24-hour setup link on the
     * `invites` broker, carrying the account-setup email rather than the
     * password-reset one. `login_enabled` stays in the credentials so a roster
     * entry can never be handed a token.
     */
    protected function sendAccountSetupLink(User $user): void
    {
        Password::broker('invites')->sendResetLink(
            ['email' => $user->email, 'login_enabled' => true],
            fn (User $invitee, string $token) => $invitee->notify(new AccountSetupInvitation($token)),
        );
    }

    public function render()
    {
        $users = User::query()
            ->when($this->search, function ($query) {
                $query->where(fn ($q) => $q
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%")
                    ->orWhere('position', 'like', "%{$this->search}%"));
            })
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.users.manage-users', [
            'users' => $users,
            'roles' => Role::cases(),
        ]);
    }
}
