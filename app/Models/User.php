<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'position',
        'password',
        'role',
        'is_active',
        'login_enabled',
        'can_book',
        'is_clinician',
        'can_test',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'login_enabled' => 'boolean',
            'can_book' => 'boolean',
            'is_clinician' => 'boolean',
            'can_test' => 'boolean',
        ];
    }

    /**
     * Emails are stored trimmed and lowercased so the unique index, the login
     * lookup and duplicate detection in the roster import all agree. Roster-only
     * staff may have none at all, so blank passes through as null.
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value === null || trim($value) === ''
                ? null
                : mb_strtolower(trim($value)),
        );
    }

    public function deviceTokens(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function events(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_staff');
    }

    public function gymSchedules(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(GymSchedule::class, 'gym_schedule_staff');
    }

    public function clinicAppointments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ClinicAppointment::class, 'assigned_staff_id');
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(StaffLeave::class);
    }

    /**
     * Who may receive a notification: active staff who can actually sign in.
     *
     * Roster-only staff are excluded deliberately - they have no way to read
     * anything, and queueing it up would greet them with a stale backlog on
     * the day they're invited. Every command and broadcast goes through this.
     */
    public function scopeNotifiable(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('login_enabled', true);
    }

    /** The in-memory counterpart of scopeNotifiable(), for loaded relations. */
    public function isNotifiable(): bool
    {
        return $this->is_active && $this->login_enabled;
    }

    /** Roster staff tracked in the app who have no way into it. */
    public function isRosterOnly(): bool
    {
        return ! $this->login_enabled;
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, [Role::Admin, Role::SuperAdmin], true);
    }

    /**
     * May open the full SM Clinic module: manage bookings and the client
     * database. Admins get this by virtue of their role.
     */
    public function canUseClinic(): bool
    {
        return $this->isAdmin() || $this->can_book;
    }

    /**
     * May be assigned appointments, and so gets the scoped "My Appointments"
     * view. Also true for anyone who already holds assignments, so revoking
     * the flag never strands existing bookings.
     */
    public function hasClinicAssignments(): bool
    {
        return $this->is_clinician || $this->clinicAppointments()->exists();
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    /**
     * May open Testing: teams, athletes, campaigns, sessions, results and
     * reports. Admins and the super admin are testers automatically.
     */
    public function canUseTesting(): bool
    {
        return $this->isAdmin() || $this->can_test;
    }

    /**
     * The benchmark owner: the only account that may edit the Testing
     * catalogue. The super_admin role alone is not enough — a super admin can
     * create another — so the email must also match config('testing.owner_email'),
     * trimmed and lowercased. Unset or blank fails closed: nobody passes.
     */
    public function ownsBenchmarks(): bool
    {
        $owner = mb_strtolower(trim((string) config('testing.owner_email')));

        return $owner !== ''
            && $this->isSuperAdmin()
            && $this->email !== null
            && mb_strtolower(trim($this->email)) === $owner;
    }

    /**
     * What stands in the way of deleting this user, in plain words.
     *
     * Deletion is permanent — nothing in this app is soft-deleted. Their own
     * assignments, device tokens and leave records cascade away with them, but
     * anything they *authored* does not: those columns restrict, so the
     * database refuses the delete outright. Checking first turns a raw foreign
     * key violation into a sentence the super admin can act on, and the answer
     * is almost always "deactivate instead".
     *
     * Keep this list in step with every restricting FK that points at `users`
     * (see the create migrations for events, gym schedules, announcements,
     * documents, the clinic tables and the Phase 7 Testing tables).
     *
     * @return array<int, string> e.g. ["3 events", "1 announcement"]
     */
    public function deletionBlockers(): array
    {
        $counts = [
            'event' => DB::table('events')->where('created_by', $this->id)->count(),
            'gym schedule' => DB::table('gym_schedules')->where('created_by', $this->id)->count(),
            'announcement' => DB::table('announcements')->where('created_by', $this->id)->count(),
            'document' => DB::table('documents')->where('uploaded_by', $this->id)->count(),
            'clinic appointment' => DB::table('clinic_appointments')
                ->where('assigned_staff_id', $this->id)
                ->orWhere('booked_by', $this->id)
                ->count(),
            'clinic series' => DB::table('clinic_appointment_series')
                ->where('assigned_staff_id', $this->id)
                ->orWhere('booked_by', $this->id)
                ->count(),
            // Phase 7 Testing.
            'testing team' => DB::table('teams')->where('created_by', $this->id)->count(),
            'athlete' => DB::table('athletes')
                ->where('created_by', $this->id)
                ->orWhere('adult_confirmed_by', $this->id)
                ->count(),
            'testing campaign' => DB::table('campaigns')->where('created_by', $this->id)->count(),
            'testing session' => DB::table('testing_sessions')->where('created_by', $this->id)->count(),
            'testing log entry' => DB::table('testing_audit_logs')->where('actor_id', $this->id)->count(),
        ];

        $blockers = [];

        foreach ($counts as $noun => $count) {
            if ($count > 0) {
                $blockers[] = $count.' '.Str::plural($noun, $count);
            }
        }

        return $blockers;
    }
}
