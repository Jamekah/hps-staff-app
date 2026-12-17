<?php

namespace Tests\Feature\Testing;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 7 access, at the gate and policy level (the routes and screens arrive in steps 2–5):
 *
 *   use-testing        tester (can_test), admin, super admin
 *   manage-testers     admin, super admin
 *   manage-benchmarks  the owner only: super_admin AND TESTING_OWNER_EMAIL, failing closed
 *
 * plus UserPolicy::setTester, the narrow exception that lets an admin switch can_test — and
 * nothing else — on someone who holds a login.
 */
class TestingAccessTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER = 'owner@hps.test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['testing.owner_email' => self::OWNER]);
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: bool}>
     */
    public static function roles(): array
    {
        // role => [use-testing, manage-testers, manage-benchmarks]
        return [
            'plain staff' => ['staff', false, false, false],
            'tester' => ['tester', true, false, false],
            'admin' => ['admin', true, true, false],
            'super admin (not the owner)' => ['super', true, true, false],
            'owner' => ['owner', true, true, true],
        ];
    }

    private function make(string $kind): User
    {
        return match ($kind) {
            'staff' => User::factory()->create(),
            'tester' => User::factory()->tester()->create(),
            'admin' => User::factory()->admin()->create(),
            'super' => User::factory()->superAdmin()->create(),
            'owner' => User::factory()->superAdmin()->create(['email' => self::OWNER]),
        };
    }

    #[DataProvider('roles')]
    public function test_the_capability_table(string $kind, bool $useTesting, bool $manageTesters, bool $manageBenchmarks): void
    {
        $user = $this->make($kind);

        $this->assertSame($useTesting, Gate::forUser($user)->allows('use-testing'), 'use-testing');
        $this->assertSame($manageTesters, Gate::forUser($user)->allows('manage-testers'), 'manage-testers');
        $this->assertSame($manageBenchmarks, Gate::forUser($user)->allows('manage-benchmarks'), 'manage-benchmarks');
    }

    public function test_guests_pass_no_testing_gate(): void
    {
        foreach (['use-testing', 'manage-testers', 'manage-benchmarks'] as $ability) {
            $this->assertTrue(Gate::denies($ability), $ability);
        }
    }

    public function test_can_book_and_is_clinician_do_not_grant_testing(): void
    {
        $this->assertFalse(Gate::forUser(User::factory()->booker()->clinician()->create())->allows('use-testing'));
    }

    public function test_a_second_super_admin_is_refused_the_benchmark_editor(): void
    {
        $owner = $this->make('owner');
        $second = User::factory()->superAdmin()->create(['email' => 'deputy@hps.test']);

        $this->assertTrue(Gate::forUser($owner)->allows('manage-benchmarks'));
        $this->assertFalse(Gate::forUser($second)->allows('manage-benchmarks'));
    }

    public function test_the_owner_email_alone_is_not_enough_without_the_super_admin_role(): void
    {
        $admin = User::factory()->admin()->create(['email' => self::OWNER]);

        $this->assertFalse(Gate::forUser($admin)->allows('manage-benchmarks'));

        // Promoting them grants it; demoting the owner takes it away at once.
        $admin->update(['role' => \App\Enums\Role::SuperAdmin]);
        $this->assertTrue(Gate::forUser($admin->fresh())->allows('manage-benchmarks'));

        $admin->update(['role' => \App\Enums\Role::Admin]);
        $this->assertFalse(Gate::forUser($admin->fresh())->allows('manage-benchmarks'));
    }

    public function test_the_owner_email_match_ignores_case_and_surrounding_spaces(): void
    {
        config(['testing.owner_email' => '  Owner@HPS.test ']);

        $this->assertTrue(Gate::forUser($this->make('owner'))->allows('manage-benchmarks'));
    }

    public function test_with_the_owner_email_blank_or_unset_nobody_gets_in(): void
    {
        $owner = $this->make('owner');
        $roster = User::factory()->superAdmin()->rosterOnly()->create(); // email null

        foreach ([null, '', '   '] as $value) {
            config(['testing.owner_email' => $value]);

            $this->assertFalse(Gate::forUser($owner)->allows('manage-benchmarks'), var_export($value, true));
            $this->assertFalse(Gate::forUser($roster)->allows('manage-benchmarks'), var_export($value, true));
        }
    }

    public function test_the_owner_email_is_not_committed(): void
    {
        $example = (string) file_get_contents(base_path('.env.example'));

        $this->assertMatchesRegularExpression('/^TESTING_OWNER_EMAIL=$/m', $example);
    }

    public function test_an_admin_can_switch_can_test_on_a_login_account_and_nothing_else(): void
    {
        $admin = $this->make('admin');
        $staff = User::factory()->create();

        $this->assertTrue($admin->can('setTester', $staff));

        // The broader rules are untouched: an admin still may not edit, deactivate or
        // delete someone who holds a login, nor change their role or clinic flags.
        $this->assertFalse($admin->can('update', $staff));
        $this->assertFalse($admin->can('toggleActive', $staff));
        $this->assertFalse($admin->can('delete', $staff));
        $this->assertFalse($admin->can('managePrivileges', User::class));
    }

    public function test_set_tester_is_refused_where_it_means_nothing(): void
    {
        $admin = $this->make('admin');

        $this->assertFalse($admin->can('setTester', User::factory()->rosterOnly()->create()), 'roster-only staff cannot sign in');
        $this->assertFalse($admin->can('setTester', User::factory()->inactive()->create()), 'inactive staff cannot sign in');
        $this->assertFalse($admin->can('setTester', User::factory()->admin()->create()), 'admins are always on');
        $this->assertFalse($admin->can('setTester', User::factory()->superAdmin()->create()), 'super admins are always on');
    }

    public function test_testers_and_plain_staff_cannot_switch_can_test(): void
    {
        $target = User::factory()->create();

        $this->assertFalse($this->make('tester')->can('setTester', $target));
        $this->assertFalse($this->make('staff')->can('setTester', $target));
        $this->assertTrue($this->make('super')->can('setTester', $target));
    }
}
