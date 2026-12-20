<?php

use App\Http\Controllers\DeviceTokenController;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\TestGuidanceImageController;
use App\Http\Controllers\TestingReportController;
use App\Livewire\Announcements\AnnouncementsPage;
use App\Livewire\Availability\StaffAvailabilityPage;
use App\Livewire\Calendar\EventsCalendar;
use App\Livewire\Clinic\ClinicSchedule;
use App\Livewire\Clinic\MyAppointments;
use App\Livewire\Documents\SharedFolder;
use App\Livewire\Gym\GymSchedulePage;
use App\Livewire\Notifications\NotificationsPage;
use App\Livewire\Testing\AthleteProgressionPage;
use App\Livewire\Testing\Benchmarks\BenchmarkSetEditor;
use App\Livewire\Testing\Benchmarks\BenchmarksPage;
use App\Livewire\Testing\Benchmarks\HistoryPage;
use App\Livewire\Testing\Benchmarks\ScaleForm;
use App\Livewire\Testing\Benchmarks\ScalesPage;
use App\Livewire\Testing\Benchmarks\TestForm;
use App\Livewire\Testing\Benchmarks\TestsPage;
use App\Livewire\Testing\CampaignForm;
use App\Livewire\Testing\CampaignPage;
use App\Livewire\Testing\CampaignsPage;
use App\Livewire\Testing\ProgressionPage;
use App\Livewire\Testing\SessionPage;
use App\Livewire\Testing\SessionResultsPage;
use App\Livewire\Testing\SessionSheetsPage;
use App\Livewire\Testing\TeamPage;
use App\Livewire\Testing\TeamsPage;
use App\Livewire\Testing\TestersPage;
use App\Livewire\Users\ManageUsers;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/calendar');

// Firebase messaging service worker — served from the web root (required for
// push scope) with its config injected from env, so nothing is hardcoded.
Route::get('firebase-messaging-sw.js', fn () => response()
    ->view('firebase-messaging-sw')
    ->header('Content-Type', 'application/javascript'))
    ->name('firebase.sw');

Route::middleware('auth')->group(function () {
    Route::get('calendar', EventsCalendar::class)->name('calendar');

    // Legacy Breeze route name; the calendar is the real landing page.
    Route::redirect('dashboard', 'calendar')->name('dashboard');

    Route::get('gym', GymSchedulePage::class)->name('gym');

    Route::get('announcements', AnnouncementsPage::class)->name('announcements');

    Route::get('files', SharedFolder::class)->name('documents.index');

    Route::get('documents/{document}/download', DocumentDownloadController::class)
        ->name('documents.download');

    // SM Clinic — full module for admins and staff granted can_book.
    Route::get('clinic', ClinicSchedule::class)
        ->middleware('can:use-clinic')
        ->name('clinic');

    // Scoped view for clinicians: their own appointments only.
    Route::get('clinic/my-appointments', MyAppointments::class)
        ->middleware('can:view-own-appointments')
        ->name('clinic.mine');

    // Staff Availability — leave records and the staff roster behind them.
    Route::get('availability', StaffAvailabilityPage::class)
        ->middleware('can:manage-availability')
        ->name('availability');

    // Testing (Phase 7) — athletes and teams outside HPS. Testers (can_test), admins and the
    // super admin; staff without can_test get a 403 on every route, PDFs included.
    Route::middleware('can:use-testing')->prefix('testing')->name('testing.')->group(function () {
        Route::redirect('/', '/testing/campaigns')->name('index');
        Route::get('campaigns', CampaignsPage::class)->name('campaigns');
        Route::get('campaigns/new', CampaignForm::class)->name('campaigns.create');
        Route::get('campaigns/{campaign}', CampaignPage::class)->whereNumber('campaign')->name('campaigns.show');
        Route::get('campaigns/{campaign}/edit', CampaignForm::class)->whereNumber('campaign')->name('campaigns.edit');
        Route::get('campaigns/{campaign}/sessions/{session}', SessionPage::class)->whereNumber(['campaign', 'session'])->name('sessions.show');
        Route::get('campaigns/{campaign}/sessions/{session}/results', SessionResultsPage::class)->whereNumber(['campaign', 'session'])->name('sessions.results');
        Route::get('campaigns/{campaign}/sessions/{session}/sheets', SessionSheetsPage::class)->whereNumber(['campaign', 'session'])->name('sessions.sheets');

        // Analysis over finalised sessions (Release B, step 4).
        Route::get('campaigns/{campaign}/progression', ProgressionPage::class)->whereNumber('campaign')->name('campaigns.progression');
        Route::get('campaigns/{campaign}/progression/{athlete}', AthleteProgressionPage::class)->whereNumber(['campaign', 'athlete'])->name('campaigns.progression.athlete');
        Route::get('campaigns/{campaign}/sessions/{session}/report.pdf', [TestingReportController::class, 'session'])->whereNumber(['campaign', 'session'])->name('sessions.report');
        Route::get('campaigns/{campaign}/sessions/{session}/graphs.pdf', [TestingReportController::class, 'sessionGraphs'])->whereNumber(['campaign', 'session'])->name('sessions.graphs');
        Route::get('campaigns/{campaign}/progression/{athlete}/report.pdf', [TestingReportController::class, 'athlete'])->whereNumber(['campaign', 'athlete'])->name('campaigns.progression.athlete.report');

        Route::get('teams', TeamsPage::class)->name('teams');
        Route::get('teams/{team}', TeamPage::class)->whereNumber('team')->name('teams.show');

        // Who may test: admins only.
        Route::get('testers', TestersPage::class)
            ->middleware('can:manage-testers')
            ->name('testers');

        // A test's guidance image, from the private disk (anyone who can use Testing).
        Route::get('tests/{test}/image', TestGuidanceImageController::class)->whereNumber('test')->name('tests.image');

        // The test catalogue: the owner alone (manage-benchmarks), after confirming their password.
        // Every component re-checks on each request, and the catalogue services check before writing.
        Route::middleware(['can:manage-benchmarks', 'password.confirm'])->prefix('benchmarks')->name('benchmarks')->group(function () {
            Route::get('/', BenchmarksPage::class);
            Route::get('{test}/{cohort}', BenchmarkSetEditor::class)->whereNumber(['test', 'cohort'])->name('.edit');
            Route::get('tests', TestsPage::class)->name('.tests');
            Route::get('tests/new', TestForm::class)->name('.tests.create');
            Route::get('tests/{test}/edit', TestForm::class)->whereNumber('test')->name('.tests.edit');
            Route::get('scales', ScalesPage::class)->name('.scales');
            Route::get('scales/new', ScaleForm::class)->name('.scales.create');
            Route::get('scales/{scale}/edit', ScaleForm::class)->whereNumber('scale')->name('.scales.edit');
            Route::get('history', HistoryPage::class)->name('.history');
        });
    });

    Route::get('notifications', NotificationsPage::class)->name('notifications');

    Route::post('api/device-tokens', [DeviceTokenController::class, 'store'])
        ->name('device-tokens.store');
    Route::delete('api/device-tokens', [DeviceTokenController::class, 'destroy'])
        ->name('device-tokens.destroy');

    Route::view('profile', 'profile')->name('profile');

    Route::get('users', ManageUsers::class)
        ->middleware('can:manage-users')
        ->name('users.index');
});

require __DIR__.'/auth.php';
