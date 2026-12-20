<?php

namespace App\Providers;

use App\Grading\BenchmarkResolver;
use App\Grading\ResolvesBenchmarks;
use App\Livewire\Hooks\ReportsFormErrors;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // A button press that fails validation shows its messages in a pop-up (every form).
        // Here, not in boot(): Livewire boots its hook list before the app's boot() runs, so a
        // hook added there is never attached to a component.
        Livewire::componentHook(ReportsFormErrors::class);

        // Testing: outside a campaign, grading resolves the ACTIVE benchmark versions.
        // Campaigns grade through their pins instead (CampaignPinResolver).
        $this->app->bind(ResolvesBenchmarks::class, BenchmarkResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Admin and super admin can manage content (events, schedules, announcements, documents).
        Gate::define('admin', fn (User $user) => $user->isAdmin());

        // Only the super admin can manage user accounts.
        Gate::define('manage-users', fn (User $user) => $user->isSuperAdmin());

        // Full SM Clinic module: schedule, bookings, and the client database.
        Gate::define('use-clinic', fn (User $user) => $user->canUseClinic());

        // Scoped "My Appointments" — clinicians, and anyone still holding
        // assignments after the flag was revoked.
        Gate::define('view-own-appointments', fn (User $user) => $user->hasClinicAssignments());

        // Staff Availability: recording leave and reading who is away. Admins
        // and the super admin only — can_book does not grant it.
        Gate::define('manage-availability', fn (User $user) => $user->isAdmin());

        // Adding and maintaining roster-only staff. Same holders as
        // manage-availability, kept separate so the two can diverge later
        // without hunting down call sites.
        Gate::define('manage-roster', fn (User $user) => $user->isAdmin());

        // Testing (Phase 7): teams, athletes, campaigns, sessions, results and
        // reports. Staff with can_test, plus every admin and the super admin.
        Gate::define('use-testing', fn (User $user) => $user->canUseTesting());

        // Switching can_test on or off, from the Testers list. Any admin.
        Gate::define('manage-testers', fn (User $user) => $user->isAdmin());

        // The Testing catalogue (benchmarks, tests, guidance, scales,
        // vocabulary): the owner alone — super_admin AND the configured
        // TESTING_OWNER_EMAIL. Fails closed when that is blank.
        Gate::define('manage-benchmarks', fn (User $user) => $user->ownsBenchmarks());
    }
}
