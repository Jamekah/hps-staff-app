<?php

namespace App\Livewire\Testing;

use App\Actions\Testing\SetTester;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Testing → Testers (admins). Who may use Testing: every active account that can sign in, each
 * with a can_test switch. Admins are testers by role, so they show "Always on". Roster-only
 * staff are left out — they can't sign in, so the switch would mean nothing.
 */
#[Layout('layouts.app')]
class TestersPage extends Component
{
    use AuthorizesRequests;

    public string $search = '';

    public function mount(): void
    {
        $this->authorize('manage-testers');
    }

    public function setTester(int $userId, bool $canTest, SetTester $setTester): void
    {
        $this->authorize('manage-testers');

        $target = User::query()->findOrFail($userId);

        $setTester->handle($this->user(), $target, $canTest);

        session()->flash('status', $canTest
            ? "{$target->name} can now use Testing."
            : "{$target->name} can no longer use Testing.");
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function render()
    {
        $search = trim($this->search);

        $people = User::query()
            ->where('is_active', true)
            ->where('login_enabled', true)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('position', 'like', "%{$search}%")))
            ->orderBy('name')
            ->get();

        return view('livewire.testing.testers-page', [
            'people' => $people,
            'testerCount' => $people->filter(fn (User $person) => $person->canUseTesting())->count(),
        ]);
    }
}
