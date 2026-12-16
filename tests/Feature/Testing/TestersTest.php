<?php

namespace Tests\Feature\Testing;

use App\Actions\Testing\SetTester;
use App\Livewire\Testing\TestersPage;
use App\Livewire\Users\ManageUsers;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Testing → Testers: admins switch can_test — and only can_test — on accounts that can sign
 * in. The Users page shows and sets the same flag for the super admin.
 */
class TestersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_list_holds_active_login_accounts_with_admins_always_on(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Ana Admin']);
        User::factory()->create(['name' => 'Sam Staff']);
        User::factory()->tester()->create(['name' => 'Tess Tester']);
        User::factory()->rosterOnly()->create(['name' => 'Rory Roster']);
        User::factory()->inactive()->create(['name' => 'Ivy Inactive']);

        Livewire::actingAs($admin)->test(TestersPage::class)
            ->assertSee(['Ana Admin', 'Sam Staff', 'Tess Tester'])
            ->assertDontSee('Rory Roster')
            ->assertDontSee('Ivy Inactive')
            ->assertSee('Always on')
            ->assertSee('2 with access');
    }

    public function test_an_admin_switches_can_test_and_nothing_else(): void
    {
        $admin = User::factory()->admin()->create();
        $staff = User::factory()->booker()->create(['name' => 'Sam Staff', 'position' => 'Physio']);
        $before = $staff->only(['name', 'email', 'position', 'role', 'is_active', 'login_enabled', 'can_book', 'is_clinician', 'password']);

        Livewire::actingAs($admin)->test(TestersPage::class)
            ->call('setTester', $staff->id, true)
            ->assertSee('Sam Staff can now use Testing.');

        $staff->refresh();
        $this->assertTrue($staff->can_test);
        $this->assertSame($before, $staff->only(array_keys($before)));
        $this->assertTrue($staff->can('use-testing'));

        Livewire::actingAs($admin)->test(TestersPage::class)->call('setTester', $staff->id, false);
        $this->assertFalse($staff->fresh()->can_test);
    }

    public function test_the_switch_is_refused_for_admins_roster_entries_and_inactive_accounts(): void
    {
        $admin = User::factory()->admin()->create();

        foreach ([
            User::factory()->admin()->create(),
            User::factory()->superAdmin()->create(),
            User::factory()->rosterOnly()->create(),
            User::factory()->inactive()->create(),
        ] as $target) {
            Livewire::actingAs($admin)->test(TestersPage::class)
                ->call('setTester', $target->id, true)
                ->assertForbidden();

            $this->assertFalse($target->fresh()->can_test);
        }
    }

    public function test_a_tester_cannot_switch_anyone(): void
    {
        $tester = User::factory()->tester()->create();
        $staff = User::factory()->create();

        try {
            app(SetTester::class)->handle($tester, $staff, true);
            $this->fail('A tester switched can_test.');
        } catch (AuthorizationException) {
            $this->assertFalse($staff->fresh()->can_test);
        }
    }

    public function test_the_users_page_shows_and_sets_the_tester_flag(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $staff = User::factory()->create(['name' => 'Sam Staff']);

        Livewire::actingAs($superAdmin)->test(ManageUsers::class)
            ->assertDontSee('>Tester<', false)
            ->call('openEdit', $staff->id)
            ->assertSet('can_test', false)
            ->set('can_test', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('>Tester<', false);

        $this->assertTrue($staff->fresh()->can_test);
    }
}
