# HPS Staff App — Build Progress

Internal staff app for High-Performance Sports (Port Moresby, PNG).
Spec: `../CLAUDE.md` (build specification). Repo: https://github.com/Jamekah/hps-staff-app

## Status Overview

| Phase | Scope | Status |
|---|---|---|
| 1. Foundation | Scaffold, auth + password reset, roles/policies, super admin seeder, user management | ✅ Live in production |
| 2. Core pages | Events calendar, gym schedule, announcements, shared folder | ✅ Live in production |
| 3. Notifications | In-app feed, FCM, device tokens, scheduled jobs | ✅ Live in production |
| 4. Android | Capacitor wrapper, FCM native, APK build | ✅ Installed & verified on a physical phone |
| 5. SM Clinic | Sports medicine bookings, clash engine, clinician views | ✅ Live in production |
| Laravel 13 upgrade | Framework 12 → 13 (PHP 8.3+), no behaviour change | ✅ Merged to main and deployed |
| 6. Staff Availability | Leave records, roster-only staff, leave in the conflict engine | ✅ Live in production |
| 6.1 Leave stats & allowances | Annual/sick allowances, stats panel, clinic services on deploy | ✅ Live in production |
| Continuous integration | GitHub Actions runs the suite on PHP 8.4 and 8.5 for every PR | ✅ Live on `main` |
| 7. Testing — Release A (steps 1–3) | Engine, adult benchmarks, schema, gates; testers, teams, athletes; campaigns, sessions, result entry | ✅ Live in production (PR #9, 2026-12-17) |
| 7. Testing — Release B (steps 4–5) | Progression, graphs, PDF reports; the owner's benchmark editor | ✅ Live in production (PR #10, 2026-12-17) |
| Testing feedback | By sheet entry, form-error pop-up, graphs PDF, Tab direction switch | ✅ Live in production (PRs #12, #14) |
| 7.1 By test fix | By test saves only changed values; conflicts kept and flagged; "Using By test" guide | ✅ Live in production (PR #15) |
| Testing UI touches | Bold back links, green/orange progression badges, Tab scrolls past the Save bar | ✅ Live in production (PR #16) |

**Everything below is verified working in production as of 2026-07-18.** Cloud
infrastructure configured by Jason: MySQL, object-storage bucket, queue worker,
scheduler, Gmail SMTP mail, Firebase env secrets.

---

## Phase 1 — Foundation ✅ (2026-07-16)

### Built
- **Laravel 12** project scaffolded at `hps-staff-app/` (Livewire 3 + Volt, Tailwind, Breeze auth).
  - ⚠️ Spec said Laravel 11, but Composer blocks all Laravel 11 releases due to open
    security advisories. Laravel 12 has an identical structure and supports everything
    in the spec — recorded here as an approved deviation.
- **Timezone**: `APP_TIMEZONE=Pacific/Port_Moresby` in `.env` / `.env.example`.
  DB stores UTC; conversion happens at the display/scheduling boundary (per spec).
- **Auth (Breeze, Livewire stack)**: login, logout, password reset via email,
  profile page. **Public registration removed** — accounts are created only by the
  super admin.
- **Roles**: `role` enum column (`staff` / `admin` / `super_admin`) + `is_active`
  boolean on `users`. `App\Enums\Role` enum; `User::isAdmin()` / `isSuperAdmin()` helpers.
- **Gates** (in `AppServiceProvider`):
  - `admin` — admin + super_admin (will guard content CRUD in Phase 2)
  - `manage-users` — super_admin only
- **Inactive-user enforcement**:
  - Login blocked with a clear "account deactivated" message (`LoginForm`)
  - Existing sessions killed by `EnsureUserIsActive` middleware (global web middleware)
- **Super admin seeder**: reads `SUPER_ADMIN_NAME/EMAIL/PASSWORD` via `config/superadmin.php`
  (config-cache safe for Laravel Cloud). Credentials live only in `.env` — never committed.
- **User Management page** (`/users`, super admin only): list + search + pagination,
  create/edit (name, email, role), activate/deactivate, delete, "send reset link".
  New users get a random password and an **account-setup email** (24-hour
  `invites` token — see "Account setup replaces the reset email", 18 Nov 2026;
  originally the stock reset-link flow).
  Self-protection: super admin cannot deactivate, delete, or demote themselves.
- **Database**: local MySQL `hps_staff_app` (XAMPP MariaDB).

### Verified
- **40 feature tests passing** (106 assertions): Breeze auth suite + inactive-user
  login/session tests + full user-management authorization and CRUD coverage
  (staff/admin forbidden, guest redirected, create sends reset link, self-protection).
- **Manual browser check**: login → dashboard, Users page renders, "+ New User" modal
  creates a user, flash message shown, reset email generated (log mailer locally).

### Deployed
Live on Laravel Cloud (2026-07-16): MySQL attached, migrations on deploy,
super admin seeded. Mail is still `log` — connect a mail provider (Resend
recommended) before onboarding real staff.

---

## Phase 2 — Core pages ✅ (2026-07-16)

Built per `../PHASE-2-BRIEF.md` (supersedes CLAUDE.md where they differ).

### Built
- **Data model**: `events` + `event_staff`, `gym_schedules` + `gym_schedule_staff`,
  `announcements`, `documents` tables with models, factories, and policies
  (view: everyone; create/update/delete: admin+; announcements editable by their
  author or super admin).
- **Events Calendar** (`/calendar`, default landing page after login):
  custom Livewire month grid (no calendar JS lib), weeks start Monday,
  internal = sky blue / external = amber with legend, multi-day events span days,
  "+N more" expansion on busy days, event detail modal (PNG-time display, staff
  list), upcoming-events sidebar beyond current month, admin create/edit/delete
  with multi-select staff assignment (active users only).
- **Gym Schedule** (`/gym`): **unified day timeline** (revised from two-column
  design per Phase 2 brief — CLAUDE.md updated accordingly), 07:00–19:00 axis,
  date picker/prev/next/today, blocks show name/client/time/staff + studio badge
  (Studio 1 violet, Studio 2 teal, distinct from event colors), overlapping
  sessions render side by side (never blocked — greedy column layout),
  recurrence (none/daily/weekly + weekday picker) computed at render time from
  a single series row, series-level edit/delete, end_date required with no
  maximum length. `GymSchedule::occurrencesOn($date)` is the reusable query
  Phase 3 notifications will target.
- **Announcements** (`/announcements`): newest-first, paginated 15/page,
  author + timestamp; admins create/edit/delete own, super admin any.
  Creation goes through a single `publish()` code path for Phase 3 to hook.
- **Shared Folder** (`/files`): type icons (PDF/Word/Excel), human-readable size,
  upload date, download for all users; admin upload/delete. Server-side MIME
  validation (not extension), 20MB cap (Livewire temp-upload limit raised to
  match), random non-guessable storage names, downloads keep the original
  filename. On S3 (Laravel Cloud) downloads redirect to 5-minute signed URLs;
  local dev streams the file.
- **Navigation**: Calendar / Gym Schedule / Announcements / Files (+ Users for
  super admin) in desktop and mobile menus, placeholder notification bell
  (wired in Phase 3). Login now lands on the calendar.

### Fixed along the way
- **Timezone bug**: Laravel 12's skeleton hardcodes `'timezone' => 'UTC'` and
  ignores `APP_TIMEZONE` — timestamps were silently stored/displayed in UTC.
  `config/app.php` now reads `APP_TIMEZONE` (default `Pacific/Port_Moresby`).
- **Timezone decision (deviation from original CLAUDE.md note)**: datetimes are
  stored as PNG wall-clock time, not UTC. PNG has no daylight saving (fixed
  UTC+10), Laravel natively stores in the app timezone, and Phase 3's scheduled
  jobs ("08:00 daily", "60 min before session") compare naturally with zero
  conversion. CLAUDE.md updated.
- Livewire `storeAs` defaults to its temporary-upload disk — uploads now pass
  the application disk explicitly.

### Verified
- **75 tests passing (210 assertions)**: all Phase 1 suites + policy enforcement
  per page, event CRUD/staff assignment/multi-day rendering, recurrence expansion
  (daily + weekly incl. boundary dates, e.g. Mon/Wed/Fri over 2 months),
  overlap column layout, file validation rejections (zip, >20MB), download
  authorization.
- **Browser-checked** (admin + staff roles): calendar grid/modal/"+2 more",
  weekly session absent Thu / present Fri, announcements, file download with
  original filename; staff sees zero admin controls; all four pages usable at
  380px with no horizontal overflow.

### To do on deploy
- Attach an **object storage bucket** to the Laravel Cloud environment
  (Documents need S3; `FILESYSTEM_DISK=s3` + bucket vars are auto-injected).

## Phase 3 — Notifications ✅ (2026-07-17)

Built per `../PHASE-3-BRIEF.md`. Firebase project provisioned by Jason;
credentials live only in `.env` / Laravel Cloud secrets (verified: none in repo).

### Built
- **In-app feed**: bell in the nav (desktop + mobile) with unread badge,
  60s Livewire polling, dropdown of recent 10, mark-all-read; `/notifications`
  page with pagination, per-item + mark-all read; clicking a notification marks
  it read and follows its link. Notifications are scoped per-user.
- **FCM channel** (`App\Notifications\Channels\FcmChannel`): kreait/laravel-firebase
  (6.x — 7.x needs PHP 8.3; local XAMPP is 8.2, sodium extension enabled for it),
  multicast to all of a user's `device_tokens`, https click-through link via
  WebPush config, **stale-token pruning** from unknown/invalid FCM responses,
  lazily resolved so credential-less environments (tests) never boot Firebase.
- **Device tokens**: `device_tokens` table; `POST/DELETE /api/device-tokens`
  (session-authenticated). Upsert re-associates a token to the current user;
  the frontend deletes the token on logout (keepalive fetch).
- **Web push**: Firebase JS SDK in the Vite bundle; service worker served at
  `/firebase-messaging-sw.js` **via a Laravel route** so its config comes from
  env (config-cache safe, nothing hardcoded); dismissible "Enable notifications"
  banner (no auto-prompt; hidden when denied/unsupported/dismissed); foreground
  messages show an in-page toast; token re-registered on load when permission
  is already granted.
- **Triggers** (all queued via `ShouldQueue`, database queue):
  - `events:notify-today` — daily 08:00 PGT, assigned active staff only.
  - `gym:notify-upcoming` — every 5 min; half-open window `[now+60m, now+65m)`
    over recurrence-expanded occurrences; `Cache::add` dedupe key per
    occurrence/day (24h) against scheduler overlap.
  - Announcement publish → all active users, chunked (100/batch), single
    `publish()` code path; **editing does not re-broadcast**.

### Verified
- **98 tests passing (262 assertions)**: targeting (assigned-only, active-only,
  all-active for announcements), window boundaries (62' caught, 30'/70' not),
  weekly recurrence day matching, dedupe, token endpoint auth/upsert/delete,
  feed counts + read state + cross-user isolation.
- **Live end-to-end locally**: published an announcement as admin → queue worker
  delivered in-app rows to all active users → staff bell showed 1 → dropdown
  content correct → mark-all-read cleared it. `events:notify-today` run manually
  notified the assigned staff only, with location in the message body.
- **Real FCM round-trip**: notification sent through the actual FCM API with the
  service-account credentials against a fake device token — FCM authenticated,
  reported it invalid, and the channel **pruned it** (tokens 1 → 0, no errors).
- Service worker route returns valid JS with the public web config only
  (no private key material); repo scanned — no secrets staged.

### To do on deploy (Laravel Cloud)
- **Add a queue worker** to the production environment (notifications are queued;
  without a worker nothing sends).
- **Enable the scheduler** so `events:notify-today` / `gym:notify-upcoming` run.
- Confirm the `FIREBASE_CREDENTIALS` + `VITE_FIREBASE_*` env vars are set
  (VITE_ ones must be present at **build** time for the JS bundle).

## Phase 4 — Android ✅ (2026-07-18)

Built per `../PHASE-4-BRIEF.md`. **Capacitor 8** (brief said 6; 8 is current,
same APIs, matches the installed Java 21 toolchain).

### Built
- **Branding**: HPS logo (phoenix "P") now replaces the Breeze placeholder in
  the web app header and login page (`public/images/logo.png`, source kept at
  `branding/logo.png`). Android app icon (adaptive), round icon, and light/dark
  splash screens generated from it via @capacitor/assets. ⚠️ Source logo is
  177×153px — icons are upscaled; swap in a ≥1024px version later for crisper
  results (regenerate with `npx @capacitor/assets generate --android`).
- **Capacitor Android project** (`android/`, package `com.hps.staffapp`,
  "HPS Staff") in **remote-URL mode**: the shell loads the production site over
  https and injects the native bridge, so web deploys reach the app instantly —
  no reinstall. Offline fallback retry page (`capacitor-shell/offline.html`)
  via `server.errorPath`. minSdk 26, portrait-locked, cleartext traffic off,
  white status bar matching the header.
- **Native push**: `push.js` branches at runtime — on Android it uses the
  Capacitor PushNotifications bridge (runtime permission incl. Android 13+,
  registers token as `platform: android` on every app open, foreground toasts,
  notification-tap navigates to the payload link); browsers keep the Phase 3
  web flow. High-importance `hps_default` notification channel (heads-up +
  sound) created in MainActivity and referenced from the manifest for FCM.
- **Back button**: navigates history; minimizes (not exits) from the landing page.
- **Signing**: release keystore `android/app/hps-release.jks` (30-year validity,
  CN=HPS Staff App / O=High Performance Sports / L=Port Moresby / C=PG) with
  credentials in `android/keystore.properties` — both **git-ignored**, along
  with `google-services.json` and `local.properties` (verified none staged).
- **APK**: `android/app/build/outputs/apk/release/app-release.apk` (5.5 MB,
  APK Signature Scheme v2/v3 verified) — copied to `../HPS-Staff-v1.0.apk`.

### ⚠️ CRITICAL — keystore backup (owner action)
Back up `android/app/hps-release.jks` **and** `android/keystore.properties`
somewhere safe outside this machine (e.g. a private cloud drive). They are not
in git. **If the keystore is lost, future app updates cannot install over the
old APK** — staff would have to uninstall/reinstall.

### Phone verification ✅ (2026-07-18)
APK sideloaded on a physical Android phone by Jason: login, all pages, and
push notifications confirmed working — including tray notifications with the
app closed. Web changes deployed to Laravel Cloud appear in the app without
reinstalling (remote-URL mode).

---

## 🎉 All four build phases complete
Web app live on Laravel Cloud; Android APK ready for sideload distribution.
Future roadmap (per CLAUDE.md): sports clinic booking module, possible iOS wrapper.

---

## Environment / Ops Notes
- Local: XAMPP (PHP 8.2.12, MariaDB 10.4), Composer 2.9.5. Start MySQL before working.
- Run app: `php artisan serve` · Run tests: `php artisan test`
- Mail: `log` driver locally (reset links land in `storage/logs/laravel.log`);
  **Gmail SMTP in production** (app password stored as a Cloud secret). New-user
  account-setup emails verified delivering to real inboxes.
- **Secrets never in git** (verified): `.env`, `android/app/google-services.json`,
  `android/keystore.properties`, `android/app/hps-release.jks`.
- ⚠️ **Keystore backup**: `android/app/hps-release.jks` + its passwords exist ONLY
  on this machine. Losing them means future APKs cannot update-install over the
  installed one. Back them up somewhere safe.
- **Action for Jason**: change the super admin password after first production login —
  it was shared in a plaintext note.

---

## Post-launch tweaks (2026-07-18)
- App heading **"HPS Operations"** added beside the logo in the nav bar and on the
  login screen.
- Footer with **"Information and support"** link on every page (app + login
  layouts); opens a popup crediting JMK IT Solutions with a link to
  https://jmkits.net/. Footer pinned to the bottom via flex layout.

---

## UI Redesign — "Modernist" ✅ (2026-08-18)

Implemented from the Claude Design project *Website redesign with calendar*
(`Calendar Redesign.dc.html`, `Gym Schedule Redesign.dc.html`, and the
`modernist` design-system bundle). Built on the `redesign` branch, reviewed
locally by Jason, and **merged to main / deployed to production**.

### Design decisions taken
- **Desktop calendar: variant 1A "Ledger"** — the design doc itself carried this
  direction forward (Turn 2 titled "Ledger on mobile", Turn 3 "Ledger treatment"),
  so 1B/1C were not built.
- **Phone calendar: variant 2A "dots + day agenda"** (Jason's pick). The grid
  carries markers only; the tapped day lists its events in full below it.
  2B was rejected in the design doc's own notes (titles truncate at 51px columns).
- **Gym extras: session counts + NOW line + studio filter only** (Jason's pick).
  "Busiest stretch", "free blocks", tomorrow's count and the overlap note in the
  detail sheet were left out — fuzzier definitions, more logic, less value.

### Theme layer
- `tailwind.config.js` now carries the Modernist tokens: warm off-white grounds
  (`paper` #f3f2f2 / `surface` #eae9e9), an ink ramp off #201e1d, brand red
  `accent` #ec3013 with a 100–900 ramp, and **border radius 0 everywhere**
  (`full` kept for genuine circles). Type is **Archivo** (400–800) via bunny.net,
  matching the existing self-imposed no-CDN-runtime-JS constraint.
- Studio colours moved to **blue #2f5e89 / green #216b52** (from violet/teal) with
  tint/dark/mid/muted steps, keeping them clearly apart from the calendar's
  ink/red event vocabulary. oklch from the design was converted to hex so older
  Android WebViews render it.
- `resources/css/app.css` adds four component classes used throughout:
  `.hps-label`, `.hps-panel`, `.hps-panel-head`, `.hps-row`, `.hps-chip`.
- New Blade components: `x-sheet` (the detail/form sheet shell), `x-flash`
  (session status/error), `x-dark-button`. Every existing button/input/nav
  component was restyled in place, so pages inherit the system automatically.

### Pages rebuilt
- **Calendar** — Ledger month grid (solid ink/red pills, weekday rules, "+N more"),
  upcoming-events sidebar with date stack, phone dots grid + day agenda,
  event detail sheet, create/edit form as a sheet with a segmented type picker.
- **Gym Schedule** — desktop day timeline (hour gutter, tinted studio blocks with
  S1/S2 badges, side-by-side overlaps unchanged), red **NOW** marker, "Day at a
  glance" per-studio counts, phone time-gutter list with an ALL/S1/S2 filter,
  and a new **session detail sheet** (tapping a block) that carries the admin
  edit/delete actions — replacing the tiny inline icons, which were poor on phones.
- **Announcements, Files, Users, Notifications, Profile, and all auth pages**
  extrapolated into the same vocabulary (the brief only designed two pages).

### New component state
- `EventsCalendar::$selectedDate` + `selectDay()` — drives the phone agenda;
  month navigation parks it on today or the 1st.
- `GymSchedulePage::$studioFilter`, `$selectedScheduleId`, `nowOffsetPercent()`,
  and grouped `mobileRows`. The filter is **phone-only by design**: the desktop
  timeline always shows both studios so admins never lose sight of overlaps.

### Verified
- **114 tests passing** (288 assertions) — the 98 existing ones plus 16 new
  covering the day agenda (multi-day spans, month navigation, empty days) and
  the gym filter/counts/NOW marker/detail-sheet permissions.
- **Browser-checked** at 1280px and 380px: calendar grid + agenda, gym timeline
  with NOW line and overlapping blocks, phone list and filter — **no horizontal
  overflow at 380px on either page**.
- **Authorization re-checked after the rewrite**: a staff user sees none of
  "New Event / New Session / New Announcement / Upload File / Edit Event /
  Edit Session" on any page, while an admin sees all of them. No `@can` gate was
  lost in the restyle.

### Status bar fix (2026-08-18)
On the Android app the header sat underneath the phone's status bar, making the
menu and notification bell hard to tap. Cause: the app targets **SDK 36**, and
**Android 15+ forces edge-to-edge** — the WebView renders behind the status bar
and the `android:statusBarColor` in `styles.xml` is ignored on those versions.

Fixed in CSS rather than natively, so it deploys through Laravel Cloud and reaches
installed phones **without an APK rebuild or reinstall**:
- `viewport-fit=cover` added to both layouts' viewport meta (required for `env()`
  to report real inset values).
- `.safe-top` / `.safe-bottom` utilities in `app.css` pad content clear of the
  status bar and the on-screen navigation bar.
- Applied to the nav (its white background extends up behind the status bar, so
  the band reads as part of the app) and to the page wrappers.

`env()` resolves to 0 in desktop and mobile browsers, so the change is inert
outside the native app — verified: nav padding 0px and unchanged height in-browser.

---

## Phase 5 — SM Clinic ✅ (2026-08-21)

Reviewed locally by Jason and **merged to main / deployed to production**.

Sports Medicine booking module, built per `../PHASE-5-BRIEF.md`. Additive: no
existing events / gym / announcements / files / notifications behaviour changed,
apart from the two new user columns and reuse of the notification pipeline and
the gym occurrence query.

### Built

**New user attributes** — `can_book` and `is_clinician` booleans on `users`,
both defaulting false and orthogonal to the `role` enum. Granted on the existing
super-admin Users page (two checkboxes, plus at-a-glance badges in the table).
A user may hold either, both, or neither.

**Access model** (gates + policies, enforced on routes, nav, and every action):
- Full module (`use-clinic`) — super_admin, admin, or staff with `can_book`
- Scoped "My Appointments" (`view-own-appointments`) — anyone with
  `is_clinician`, **or still holding assignments**, so revoking the flag never
  strands existing bookings
- Plain staff — no clinic nav links at all, 403 on direct access

**Data model** — `clinic_services` (six seeded; only Rehabilitation recurs),
`clinic_clients`, `clinic_appointment_series` (parent for recurring rehab), and
`clinic_appointments` (one materialised row per occurrence). Models, factories,
and policies for each.

**`App\Services\StaffAvailability` — the conflict engine.** Deliberately
module-agnostic (takes a user id + window), so future features reuse it directly.
A clinician is unavailable if the window overlaps any of:
1. events they're assigned to,
2. gym occurrences they're allocated to (reusing `GymSchedule::occurrencesOn()`),
3. their own `scheduled` clinic appointments.
Overlap is half-open, so back-to-back bookings are legal. Cancelled / completed /
no-show appointments never block. `ignoreAppointmentId` lets an edit avoid
clashing with itself.

**Booking rules** (`App\Services\ClinicBooking`):
- **Single bookings hard-block on a clash** — deliberately unlike the gym, which
  permits overlaps by design.
- **Recurring rehab never blocks** — each occurrence is checked, clashing ones
  are flagged `has_clash`, and a summary is surfaced at confirmation
  ("3 of 12 sessions clash for X: dates"). The booker proceeds or adjusts.
- Recurrence controls appear **only** for services with `allows_recurrence`, and
  are re-checked server-side so a non-recurring service can never be booked as a
  series.
- End time pre-fills from the service's default duration and is editable per
  booking; explicit `starts_at`/`ends_at` are persisted.

**Views** — daily timeline (08:00–16:00, blocks positioned by time, overlaps
split into side-by-side columns, clashes flagged, cancelled shown struck-through
as history), monthly day-card overview, day/month toggle remembered per session,
and a "Next today" side panel. Clinic gets its own **plum** accent, distinct from
the calendar's ink/red and the gym's blue/green.

**Status lifecycle** — scheduled → cancelled / completed / no_show. Cancel by a
booker/admin or the assigned clinician; whole-series cancel available. Outcomes
set by the assigned clinician (or a booker/admin) once the appointment has ended.

**Notifications** (reusing the Phase 3 database + FCM pipeline):
- New-assignment notice on booking (one summary per series, not per occurrence)
- `clinic:notify-upcoming` — 60-minute reminder, 5-minute cadence, half-open
  `[now+60m, now+65m)` window, dedupe key `clinic-reminder:{id}`
- `clinic:prompt-status` — every 15 min, finds elapsed `scheduled` appointments,
  prompts the clinician for an outcome, stamps `status_prompt_sent_at` so it
  never re-prompts. Deep-links into the clinician's scoped view.
- Both registered with the scheduler in Pacific/Port_Moresby.
- Clients receive nothing automated (they aren't users) — noted as possible future work.

### Verified
- **179 tests passing (407 assertions)** — 81 new, no regressions in any existing suite.
  Clash engine (13), booking service (12), access control (12), notifications (10),
  lifecycle + UI (18), user privileges (4), plus the existing suites.
- **Browser-checked**: daily timeline renders all appointments positioned correctly;
  monthly view shows day cards with "+N more"; recurrence UI appears for
  Rehabilitation and is absent for Sports massage; the clinician picker greyed out
  a clinician **because of a genuine gym-session clash** (verified against the
  conflict engine — Studio 1 Strength 08:30–10:00 and Studio 2 Netball 09:00–10:30);
  the scoped view listed only the signed-in clinician's appointments and recording
  an outcome persisted to exactly that row.

### Notes for later
- Service durations are all seeded at 30 minutes as a placeholder — supply real
  per-service values when known (duration stays editable per booking regardless).
- Editing an appointment acts on the single occurrence; series-level edits are
  create-time only (cancel-series is available).

---

## UI refresh — softer type and corners ✅ (2026-09-09)

Reviewed locally by Jason and **merged to main / deployed to production**.

Applied the 4C style spec (`../HPS APP UI Tweak_09Sep26.txt`). A refinement of
the Modernist system, not a new design: **layout and palette are unchanged**,
only type and corners move. No functional change — 182 tests still passing.

### Changed
- **Type**: Archivo → **Source Sans 3** (400/500/600/700, via the bunny.net CDN
  already in use). Weights are now **capped at 700** — the spec forbids heavier,
  and the old 800s were what made the UI feel blocky. Headings stay 700; row
  titles, labels and button text drop to 600 for a quieter read.
- **Corners**: the flat 0-radius scale becomes **12px / 8px / 3px**:
  - `rounded-xl` (12px) — panels, the right rail, dialogs and sheets
  - `rounded-lg` (8px) — buttons, inputs, event pills, timeline blocks, chips
  - `rounded-sm` (3px) — legend swatches, S1/S2 and status badges, the NOW chip
  - `rounded-full` — notification count, unread dots, the now-marker dot
- `.hps-panel` gained `overflow-hidden` so table headers and first/last rows clip
  to the new corners instead of poking past them.
- New `.hps-segment` component: segmented controls (day/month toggle, studio
  filter, My Appointments tabs) and arrow pairs round only their **outer** edge,
  so shared inner borders stay flush with no double curve.
- Detail sheets now float as a rounded card (padding on the backdrop) rather
  than sitting flush to the screen edge, which the 12px corners need to read.

### Mobile
Audited every page at 380px: no horizontal overflow anywhere, and **every tap
target now meets the spec's 44px minimum** (was 10 short on the gym page and 23
on Users — dense table action links, a pre-existing issue). Desktop keeps its
tighter 34–36px metrics via `sm:` overrides.

### Note
The clinic's plum accent is kept as-is. It post-dates this spec, which lists
colours only for events and studios; plum keeps the "no colour means two
things" rule intact.

---

## Laravel 13 upgrade ✅ (2026-11-17)

Reviewed locally by Jason and **merged to main / deployed to production**.

Framework upgrade only, per `../LARAVEL-13-UPGRADE-BRIEF.md`. **No feature, UI or
behaviour change.** Laravel 12 bug fixes ended 13 Aug 2026 and security fixes end
24 Feb 2027; Laravel 13 needs PHP 8.3+.

**Laravel Cloud runs PHP 8.3+** — Laravel 13 will not boot on 8.2.

### Package versions (before → after)

| Package | Before | After |
|---|---|---|
| php (constraint) | ^8.2 | **^8.3** |
| laravel/framework | 12.64.0 | **13.42.0** |
| laravel/tinker | 2.11.1 | **3.1.0** |
| livewire/livewire | 3.8.2 | **3.8.11** (stayed on Livewire 3) |
| livewire/volt | 1.10.5 | **1.11.2** |
| kreait/laravel-firebase | 6.2.0 | **7.2.1** |
| league/flysystem-aws-s3-v3 | 3.35.2 | 3.35.3 |
| laravel/breeze (dev) | 2.4.2 | 2.4.2 (kept — resolves fine on 13) |
| phpunit/phpunit (dev) | 11.5.56 | **12.5.44** |
| laravel/pint (dev) | 1.29.3 | 1.32.3 |
| laravel/pail (dev) | 1.2.7 | 1.3.0 |
| laravel/sail (dev) | 1.63.0 | 1.70.0 |
| nunomaduro/collision (dev) | 8.9.5 | 8.9.6 |
| mockery/mockery (dev) | 1.6.12 | 1.6.15 |
| fakerphp/faker (dev) | 1.24.1 | 1.24.1 |

Transitively: Symfony 7.4 → **8.1**, Carbon 3.13.1 → 3.15.1, aws-sdk-php 3.388.7
→ 3.404.0. `composer audit`: **no advisories**.

**Livewire 3 was kept.** Composer resolves Laravel 13 with Livewire 3.8.11, so the
brief's stop condition (a forced Livewire 4 migration) never triggered.

**Nothing was removed.** Breeze resolves against Laravel 13, so it stayed as a dev
dependency.

### Application code changed: none
`composer.json` and `composer.lock` are the only modified files. The 12 → 13
upgrade guide was worked through item by item and **none of its breaking changes
touch this app**: no `VerifyCsrfToken`/`PreventRequestForgery` references, no
`upsert()`, no `JobAttempted`/`QueueBusy` listeners, no manager `extend()`
callbacks, no `pagination::default` overrides, no `Str` factory overrides, no
custom `array_first`/`array_last`, no custom cache/queue/dispatcher drivers.

Two new Laravel 13 config keys were **deliberately left unset**, because the
framework defaults match the old Laravel 12 behaviour and the brief forbids
behaviour changes:
- `session.serialization` — framework default is `php` (the L13 *skeleton* sets
  `json`). Leaving it unset **keeps existing sessions valid**, so nobody is
  logged out by the deploy. Switching to `json` is more secure but invalidates
  every active session; left as an optional follow-up.
- `cache.serializable_classes` — framework default is `null` (unrestricted, as
  before). Moot here regardless: the app only ever caches booleans (the
  notification dedupe keys).

The L13 "cache prefix / session cookie name" rename is also a no-op here —
`config/cache.php`, `config/database.php` and `config/session.php` have used the
hyphenated form since Phase 1, so no prefix or cookie name changes on deploy.

### Customisations confirmed intact
No config file was touched, so all of these survive verbatim: the
`APP_TIMEZONE` / `Pacific/Port_Moresby` default in `config/app.php` (the stock
skeleton still hardcodes UTC), PNG wall-clock datetime storage,
`config/superadmin.php`, the S3 disk, the database queue, Livewire's 20MB
temporary-upload rule, the `/firebase-messaging-sw.js` route, the
`EnsureUserIsActive` global web middleware, and all four Port-Moresby scheduler
entries.

`bootstrap/app.php` needed no change. The only L13 skeleton delta is an
exception JSON-rendering default for `api/*` routes, which this web-only app
has no use for.

### One user-visible change (framework default, unavoidable)
The password-reset email subject is now **"Reset your password"** (was "Reset
Password Notification"). This is Laravel 13's new default wording. Confirmed in
the log mailer.

### Verified
- **182/182 tests pass** — the same 182 as on main, with no test changes.
  Also run as a baseline on PHP 8.4 *before* touching dependencies (182 passed),
  which rules out PHP-version-only failures.
- `php artisan --version` → **Laravel Framework 13.42.0** on **PHP 8.4.26**.
- `npm run build` succeeds (vite 7.3.6); `laravel-vite-plugin` needed no change.
- Migrations and both seeders run clean.
- All four scheduled commands run manually, exit 0: `events:notify-today`,
  `gym:notify-upcoming`, `clinic:notify-upcoming`, `clinic:prompt-status`.
- **Real FCM round-trip**: a deliberately invalid token was pushed through the
  live FCM API; FCM reported it unregistered and `FcmChannel` pruned the row.
  No errors logged, and the matching in-app (database) notification was stored.
- Manual UI pass, all on Laravel 13: login → calendar, logout, full password
  reset round-trip via the log mailer (link → new password → "Your password has
  been reset"); event create + edit (14:00 entered displays as 2:00pm — no
  timezone drift); weekly recurring gym session create + whole-series edit, with
  occurrences correctly present Tue/Thu and absent Wed; SM Clinic booking with a
  clinician **greyed out and `disabled`** by a genuine cross-module clash (the
  computed gym occurrence, via `StaffAvailability`); file upload through the real
  Livewire path and download returning
  `Content-Disposition: attachment; filename="HPS Training Plan 2027.pdf"`;
  announcement publish → queue worker → bell count 1.
- Capacitor Android app needs no change (remote-URL mode).

### Also verified on MariaDB (2026-11-17, second pass)
The first pass ran on SQLite because XAMPP's MariaDB was unreachable. That was
resolved and **every runtime check was re-run against real MariaDB 10.4.32**:

- **182/182 tests pass against MariaDB** (not just SQLite), run on a dedicated
  throwaway database.
- `migrate:status` against the **real** `hps_staff_app`: all 13 migrations show
  `Ran`, nothing pending — the upgrade needs no schema change.
- Migrations + both seeders run clean on MariaDB.
- All four scheduled commands exit 0; FCM round-trip prunes an invalid token and
  stores the in-app notification.
- UI pass repeated: weekly gym recurrence (present Tue/Thu, absent Wed), SM
  Clinic clinician `disabled` by the cross-module gym clash, announcement →
  queue worker → bell count 1 (no failed jobs), upload + download returning
  `filename="MariaDB Check Document.pdf"`.
- `days_of_week` round-trips correctly as `[2,4]`. On MariaDB 10.4 the JSON
  column is stored as `longtext`, and occurrence expansion happens in PHP (per
  spec, computed at display time) — there is **no** dependency on MySQL JSON
  functions, which is why SQLite and MariaDB behave identically here.
- The L13 joined-`DELETE` change is not reachable: the app issues no `DELETE`
  with `JOIN`/`ORDER BY`/`LIMIT`.

All write tests ran on temporary databases (`hps_staff_app_l13check`,
`hps_staff_app_l13test`), both dropped afterwards. The real `hps_staff_app` was
only ever read.

### Local environment note (not an app issue)
XAMPP's MariaDB cannot bind port 3306 because the **MySQL 8.4 Windows service
(`MYSQL84`, auto-start) owns it**. For this verification MariaDB was started
manually on **port 3307**; that is temporary and will not survive a reboot.
A permanent fix is an environment decision — either stop/disable `MYSQL84` so
XAMPP gets 3306 back as designed, or move XAMPP to 3307 permanently and update
`DB_PORT` in this project *and* the other local projects that use MariaDB
(`nhc_portal`, `periodization_planner`, `renttrack_png`). Nothing was changed
permanently: `.env`, `my.ini` and the MySQL services were all left as found.

### Not verified
- The Android APK was not rebuilt or re-tested (not required — remote-URL mode).
- Nothing was deployed; Laravel Cloud still runs Laravel 12 on its own MySQL.

### PHP floor corrected (2026-11-18)
`composer.json` declared `"php": "^8.3"` after the upgrade, and that was wrong
in practice. **Laravel 13 itself does require only PHP 8.3+** — `laravel/framework`
v13.42.0 declares `php ^8.3` — but the resolved dependency set does not:
`symfony/*` 8.1.x, which Laravel 13 pulls in, requires **`php >=8.4.1`**, and
around eighteen of those components are in the lock.

So `composer install` could never have succeeded on 8.3. Nothing noticed because
every machine that has touched this repo runs 8.5, and Laravel Cloud builds on
8.5 too. The **first run of the new CI workflow** caught it within a minute of
being switched on.

The constraint is now `^8.4.1` — the exact floor the lock imposes, rather than a
rounded `^8.4` that would still fail on 8.4.0. Refreshed with
`composer update --lock`, which changed **only** the lock's content hash and
platform entry: no package version moved.

### Optional follow-ups (not required by Laravel 13)
- `livewire/livewire` 3.8.11 → 4.x — a major migration touching every page.
- `phpunit/phpunit` 12.5.44 → 13.x — Laravel 13's skeleton targets `^12.5`.
- `session.serialization` → `json` for gadget-chain hardening (logs everyone out once).
- The L13 skeleton drops `laravel/sail` and adds `laravel/pao`; our `dev` composer
  script also still uses the explicit `concurrently` form rather than `artisan dev`.
  All left alone deliberately — none affects runtime.

---

## Phase 6 — Staff Availability ✅ (2026-11-18)

Merged to main (PR #3, merge commit `e700da7`) and **deployed to production**.

Leave tracking and the staff roster behind it, built per `../PHASE-6-BRIEF.md`.
Additive: no existing events / gym / clinic / announcements / files behaviour
changed except where the brief required it (the three user columns, the fourth
conflict source, staff pickers, and notification targeting).

### Built

**Roster-only staff** — staff who don't use the app are now real `users` rows
with no way in, so every module keeps pointing at one staff table. Three new
columns: `position` (nullable), `login_enabled` (boolean, default true) and
`email` made **nullable** while keeping its unique index (MySQL and SQLite both
allow many NULLs). `password` stays NOT NULL; roster entries get a random hash
they can never use.

**The security boundary** (the main risk in this phase, and tested hardest):
- `login_enabled` is part of the credential set in `Auth::attempt()`, so a
  roster entry and a wrong password fail **identically** — same generic
  `auth.failed` message, nothing revealing the account exists.
- The same constraint is passed to `Password::sendResetLink()` everywhere it is
  called, so **no reset token is ever issued** for a roster entry. The broker's
  "we can't find that user" response is byte-identical to an unknown email.
- `EnsureUserIsActive` also drops a live session if a login is switched off.
- Six tests pin this down, including one that compares the roster-entry response
  against the unknown-email response directly.

**Access model** — two new gates, both admin + super_admin:
- `manage-availability` — the page, and every leave action
- `manage-roster` — adding and maintaining staff who have no login

Plus a real `UserPolicy`, so the split is enforced in policy rather than UI:
admins may add, edit and (de)activate **roster entries only** and may never
touch a user who holds a login; roles, clinic flags, invites and deletion stay
the super admin's. Plain staff and `can_book` staff get 403 and no nav link.

**Users page (super admin)** — "No login" badge, position column and field, and
a **Send invite** action that flips `login_enabled` and emails the standard
account-setup link, keeping the same row and all its history. "Reset link" is
refused for a roster entry and points at Send invite instead.

**Import list** — paste (`Name, Position, Email`, the last two optional) or CSV
upload (≤1MB, ≤300 rows, header skipped, template downloadable). Every row is
previewed as **New / Duplicate / Invalid** before anything is written; only New
rows are created, all as roster entries. Duplicates match on name
(case-insensitive, trimmed) or email, against both existing users **and rows
already accepted in the same batch**, so pasting someone twice creates them once.

**`staff_leaves`** — one row per absence: user, type (annual / sick / training /
duty_travel / other), `first_day`, `return_date` ("back at work on",
**exclusive**), note, recorded_by, cancelled_at / cancelled_by, indexed on
(user_id, first_day, return_date). Whole days only. Cancelling keeps the row as
history and stops it blocking anything. Validation: return > first (so one day is
the minimum), the person must be active, and no overlap with their own
non-cancelled leave — refused with a message naming the record in the way.

**Conflict engine — a fourth source.** `StaffAvailability::conflicts()` now
includes leave, as `[first_day 00:00, return_date 00:00)`, which drops straight
into the existing half-open overlap rule: "back Wednesday" means free from
Wednesday 00:00, with no special casing anywhere. The label is
`On leave (back 9 Dec)` and **never names the type** — clinic bookers read these
strings. New leave-only helpers (`leaveFor`, `onLeaveMap`, `leaveMap`) answer
"are they away?" while ignoring every other kind of clash, and
`assignmentConflicts()` is the inverse, for the conflict report. The engine stays
module-agnostic.

**Enforcement, which differs by module on purpose:**

| | On leave |
|---|---|
| Event | **Blocks** a newly assigned person |
| Gym, one-off (`none`) | **Blocks** a newly allocated person |
| Gym, recurring series | **Flags** the affected occurrence dates |
| Clinic, single booking | **Blocks** (through the engine) |
| Clinic, recurring rehab | **Flags** (`has_clash`) |

- Only *newly added* staff are blocked. Someone assigned **before** the leave was
  recorded keeps their assignment, gets a warning chip, and never blocks an
  unrelated edit — reassignment is a deliberate act.
- Pickers grey out and disable people on leave, with "On leave · back {D M}",
  re-evaluated live as the dates change.
- Recurring gym series show a live summary before saving and keep it after:
  "Kila is on leave for 3 of 24 sessions: 9, 11, 16 Dec."
- "Away" badges (no reason) on the event and gym detail sheets.

**Stored clinic flags are recomputed.** `has_clash` is set at booking time, so
leave recorded afterwards makes it wrong in both directions. A `StaffLeave`
observer calls `ClinicBooking::recomputeClashesFor()` on create, update and
delete, covering **both the old and the new date range** on an edit — so the
invariant holds wherever leave is written from, including seeders.

**Reminders skip staff on leave** — `events:notify-today`,
`gym:notify-upcoming` and `clinic:notify-upcoming` all check leave at the moment
the event / session / appointment starts. `clinic:prompt-status` is deliberately
unchanged: the outcome still has to be recorded.

**Nothing is ever sent to roster-only staff.** `User::scopeNotifiable()`
(= active + login_enabled) and `isNotifiable()` now sit behind every command and
broadcast, announcements included — otherwise a stale backlog would greet them
on the day they're invited. General announcements still reach staff who are on
leave: leave suppresses reminders about work, not news.

**The page** (`/availability`, Livewire, Modernist + 9 Sep refresh) — a
segmented control over three tabs, remembered per session:
- **Overview** — Away today (with working days left), Returning in the next 7
  days, Upcoming leave (next 30 days), and Assignment warnings: upcoming work
  whose assigned person is away, each linking to the day. Every panel has its
  own empty state ("Everyone's in today").
- **Month** — desktop team grid, staff rows × day columns, Monday weeks,
  weekends shaded, leave drawn as bars with type + back date on hover, prev /
  next / today, a position filter and a "show everyone" toggle (only staff with
  leave that month are listed by default). At ≤640px the grid is replaced by a
  7-day strip: tap a day, see who's away.
- **Staff** — the roster: name, position, Login / No login badge, status,
  working days of leave this year, next leave, search and position filter, plus
  Add staff, Import list, edit and (de)activate. A detail sheet carries the
  profile, leave history (this year, with an all-years toggle), totals by type
  and "Record leave for {name}".

**Record leave sheet** — five fields and nothing else: staff (searchable), type
(text chips), first day away, back at work on (with +1 day / +1 week / +2 weeks
chips), note. Under them, live: "8 working days (10 calendar) · back Wed 2 Dec",
then the conflict report — everything that person is already assigned to in the
window, each row linking to its day. **Nothing is ever auto-removed**, and the
report never blocks saving.

**New hue** — availability is **amber/ochre** (`leave` in `tailwind.config.js`),
the fifth and last colour in the system, clear of the calendar's ink/red, the
gym's blue/green and the clinic's plum. Leave types are told apart by text
chips, never by more colours.

**Working days** — `App\Services\WorkingDays`, Mon–Fri over the half-open
window. PNG public holidays are out of scope, and `config('app.public_holidays')`
is the single empty place they would plug in: fill it and every count in the app
follows.

**Demo seeder** (local-only, as before) — 10 roster-only staff with positions, a
clinic client with three appointments, and 9 leave records spanning past,
current and upcoming of every type, deliberately overlapping existing events,
gym series and clinic appointments so every warning state has something real
behind it. One cancelled record, to show history is kept.

### Verified
- **307 tests passing (723 assertions)** — 125 new, no regressions in any
  existing suite. Engine (13), working days (7), security (6), roster
  management (17), import (15), leave recording (16), enforcement (20),
  notifications (11), page and access (20).
- **Migrations run clean on real MySQL**, not just the SQLite test database:
  first locally on MySQL 8.4 (throwaway `hps_staff_app_p6check`, created and
  dropped; the real local `hps_staff_app` was never written to), then on
  **production's own MySQL 8.0.39** (see below). `email` ends up
  `varchar(255) NULL` with `users_email_unique` **still present**, `position`
  `varchar(100) NULL`, `login_enabled` `tinyint(1)` default 1, and
  `staff_leaves` with the compound index and the right FK behaviours (user
  cascade, recorded_by/cancelled_by set null).

### Verified against production's MySQL 8.0.39 (2026-11-18)

Laravel Cloud's production database is MySQL **8.0.39**, not the 8.4 running
locally, and the `email` ALTER was the one change worth proving on the real
engine. Method, so it can be repeated:

1. Created a throwaway schema `hps_p6_check` on the same cluster
   (`db-a1472ed5…`, which also hosts `main` and `renttrack_png`).
2. Cloned the **live** table structure with
   `CREATE TABLE hps_p6_check.users LIKE hps_staff_app.users` — a real copy of
   the production definition, indexes included.
3. Inserted **50 synthetic rows** (`p6check{n}@example.test`). No production
   user data was copied at any point; production was only ever read, and only
   for a row count.
4. Shipped both Phase 6 migration files into the app container and ran them
   against that schema with Laravel 13 / PHP 8.5, exactly as a deploy would.

Results on 8.0.39:
- Both migrations applied cleanly (136ms and 363ms).
- `email` → `varchar(255)`, nullable; `position` → `varchar(100)`, nullable;
  `login_enabled` → `tinyint(1)`, NOT NULL.
- **`users_email_unique` survived the ALTER**, alongside `primary`.
- All 50 rows intact, none altered.
- Three roster-only rows with `email = NULL` then inserted happily side by side
  under the unique index — the behaviour the whole design depends on.
- `staff_leaves` created with all 11 columns, the compound
  (user_id, first_day, return_date) index, and FKs: user_id cascade,
  recorded_by / cancelled_by set null.

**⚠️ Rollback is one-way once roster staff exist.** `migrate:rollback` on the
Phase 6 batch was tested on 8.0.39 with three roster-only rows present and
**failed**: `SQLSTATE[22004] … 1138 Invalid use of NULL value` on
`alter table users modify email varchar(255) not null`. Worse, Laravel rolls
back in reverse order, so it had already **dropped `staff_leaves`** before
reaching the failure, leaving `email` nullable, the columns in place, one
migration still recorded as ran, and every leave record gone.

The `down()` now checks for users without an email and throws an explicit
message instead of letting MySQL raise SQLSTATE[22004] — but that only makes
the failure legible, it cannot save the leave records dropped by the other
migration first. **After this is live, recover with a database snapshot, not a
rollback.** The cluster takes scheduled snapshots with 1-day retention.
- **Browser-checked** against the seeded demo data: the Overview panels, the
  desktop month grid (bars, shaded weekends, position filter, show-everyone),
  the Staff roster with Login / No login badges and policy-correct actions (a
  login account offers only "Leave" to an admin), and the Record leave sheet
  with its live summary and conflict report ("Anna Temu is assigned to 60 items
  during this leave").
- **380px**: `document.scrollWidth === clientWidth === 380` on every tab — no
  horizontal overflow — and the smallest visible tap target measured **44px**.
  The month grid is replaced by the day strip, as designed.
- `npm run build` compiles the new `leave` hue into the production CSS.

### Deployed (2026-11-18)

Deployment **#32** (`e700da7`) succeeded in **1m34s** via push-to-deploy. The
deploy command ran `php artisan migrate --force`, applying both Phase 6
migrations to the live database.

Post-deploy checks against production:
- `migrations` = 15 (13 + the two Phase 6)
- `users` = 3, **all three `login_enabled`** and active — nobody was locked out
  by the new column, which defaults to true
- `users_email_unique` still present; `email` now nullable; no NULL emails yet
- `staff_leaves` present, 0 rows
- Route `GET availability` registered and resolving to the Livewire page
- `manage-availability` gate registered; `User::notifiable()` returns 3
- All four scheduled commands still listed and due normally

`https://hps-staff-app-production-nq8tav.laravel.cloud/login` returns 200.

**Nothing has been created in the module yet** — no roster staff, no leave. The
first real use will be an admin adding roster staff from the Staff tab.

### Notes for later
- The Assignment warnings panel lists the first 20 and then says "and N more in
  the next 30 days". With the demo data a week of leave against daily gym series
  produces ~90 warnings, which is correct but unreadable in full; the count in
  the panel header stays exact.
- Allocation is per gym series, so leave cannot remove one person from one
  occurrence — flagged instead, per the brief. Per-occurrence exceptions remain
  out of scope.
- Duplicate detection treats a repeat **within one import batch** as a duplicate
  as well. The brief only specified matching against existing users; this seemed
  plainly right, and is tested.
- Still out of scope and not designed around: staff requesting their own leave
  with approval, entitlements / balances, part-day leave, and exporting leave
  reports.

---

## Phase 6.1 — Leave stats & allowances ✅ (2026-11-18)

Merged to main (PR #4, merge commit `1058e90`) and **deployed to production**.

Two small additive parts, built to `../PHASE-6.1-BRIEF.md` on top of Phase 6.

### Part A — clinic services after every deploy

**The incident.** On 18 Nov 2026, shortly after Phase 6 went live, production's
SM Clinic booking form showed an **empty service dropdown**. Nothing in Phase 6
caused it: Laravel Cloud runs `migrate` on deploy but **never runs seeders**, and
`ClinicServiceSeeder` had simply never been run against production since the
clinic shipped. Jason fixed the live site by hand with
`php artisan db:seed --class=ClinicServiceSeeder --force`.

**The fix.** `2026_11_18_200001_ensure_clinic_services_exist` is a data migration
that inserts the six services, so a rebuild, a new environment or a staging copy
can never start without them.

- **Insert-only, matched on `name`.** Existing rows are never updated, so
  durations Jason tunes in production survive — and on production the migration
  is a **no-op**, which was verified against the live data before it was written
  (all six present, 30 minutes, Rehabilitation recurring).
- Uses the **query builder**, not the Eloquent model, so a later change to
  `ClinicService` cannot break a migration that has already run elsewhere.
- `down()` deliberately does nothing: appointments reference these rows.
- `ClinicServiceSeeder` stays for tests and local setup.

**⚠️ Never run a plain `db:seed` in production.** `SuperAdminSeeder` uses
`updateOrCreate`, so it would reset the super admin's password to whatever
`SUPER_ADMIN_PASSWORD` currently holds. `DatabaseSeeder` now carries that
warning in a comment, and nothing in the deploy pipeline runs seeders.

### Part B — leave stats & allowances

**The rules**, all locked in scoping and now enforced in one place:

| | |
|---|---|
| Allowance year | Calendar year; leave spanning New Year counts its own days in each |
| Annual | **15 working days** per year |
| Sick | **10 working days** per year |
| Training / Duty travel / Other | No limit — counted and shown only |
| Counting | Working days (Mon–Fri) in `[first_day, return_date)`; **future booked leave counts as used**; cancelled never counts |
| Carry-over | None |
| Over the limit | **Warn, then allow** — never block |
| Applies to | Every staff member, roster-only included; no pro-rata |

**`App\Services\LeaveAllowance` is the single source of truth.** The year-clipping
that used to sit in `StaffAvailabilityPage::workingDaysThisYear()` and again in
the detail sheet now lives here, once, so the Staff tab column, the detail sheet
and the stats panel cannot disagree — there is a test asserting exactly that.
It offers `usedDays` / `takenDays` / `bookedDays`, `remaining` (null when
unlimited, negative when over), `summaryForYear()` for the whole table in a
**fixed number of queries**, and `projectionFor()` / `projectedOverage()` for the
warning, with `ignoreLeaveId` so an edit never counts a leave against itself.

**Limits live in `config/leave.php`**, with `LEAVE_ANNUAL_DAYS` /
`LEAVE_SICK_DAYS` env overrides, read through a new `LeaveType::allowance()`.
A type absent from the config has no limit, so adding or removing one is a
config change rather than a code change.

**The Leave stats panel** sits full width under the Overview's four panels:
- a **year selector** that stops at the earliest year with any leave, plus a
  "This year" shortcut;
- a **team summary** strip of per-type totals and "N staff over a limit";
- a **per-staff table**: Annual and Sick as "used / limit" with a slim bar,
  "N left", and "N taken · N booked" underneath; the unlimited types as plain
  days or a muted "—"; and a combined total;
- caution styling at **≥80%** of a limit, and a deeper red with **"+N over"**
  past it — the text differs in all three states, so colour is never the only
  signal and the over-limit red can't be mistaken for a brand-red button;
- search, position filter, a "Show deactivated" toggle (active-only by default,
  so everyone with their full allowance intact is visible), and sorting by name,
  annual, sick or total;
- **phone cards** below 640px: name and total, two allowance bars, then one line
  for the other types.

**Warnings when recording leave.** Once staff, type and both dates are set, the
sheet shows a live allowance line ("Annual: 9 of 15 used in 2026 · this leave
uses 4 → 2 left"). If it would exceed the limit in any affected year it warns
instead ("This takes Kila Vagi to 18 of 15 annual days in 2026 (3 over).") and
requires a **"Record anyway"** tick. The check is **repeated server-side** and
the acknowledgement is cleared whenever the staff member, type or either date
changes, so a stale form cannot skip it. Unlimited types show nothing.

**The staff detail sheet** gained the same used / limit / remaining display and
now follows the stats panel's selected year, as does the Staff tab's column.

### Verified
- **366 tests passing (888 assertions)** — 52 new, no regressions.
  Allowance service (27), stats panel and over-limit flow (25), plus Part A (7).
- The N+1 guard is a real assertion: `summaryForYear()` runs the **same single
  query** for 2 staff and for 25.
- Time is **frozen** in the allowance tests (`2026-06-15`), since the
  taken/booked split is defined against today.
- The New Year split is checked both ways: 22 Dec 2026 → 6 Jan 2027 counts 8
  days in 2026 and 3 in 2027, and the two always sum to the 11-day whole.
- **Browser-checked** against the extended demo seeder: the panel shows Grace
  Oala at 12/15 (caution, "3 left", 12 taken) and Ruth Kaupa at 13/10 (red,
  "+3 over"), with Kia Loca showing 0 taken · 5 booked.
- **380px**: no horizontal overflow, and every tap target ≥44px (the only
  element below it is the raw checkbox input, whose clickable label is 44px).

### Notes for later
- The stats panel has its **own** search and position filter rather than sharing
  the Staff tab's. The brief suggested reusing them, but those controls only
  render on the Staff tab, so a shared binding would mean a filter set there
  silently narrowing the Overview.
- The stats panel is **active-only by default** while the Staff tab still lists
  everyone; the toggle covers the difference deliberately.
- `summaryForYear()` was kept shape-agnostic because CSV export is the likely
  next step — it already returns everything such an export would need.
- `clinic_services.name` has no unique index, so Part A is a select-then-insert
  and races in theory. One deploy process makes that moot; adding a unique index
  to a live table seemed the larger risk.

### Deployed (2026-11-18)

Deployment **#36** (`1058e90`) succeeded in **1m31s**. It was the first change
to reach production through CI: GitHub Actions ran the full suite on PHP 8.4
and 8.5 (**366 tests, 888 assertions**, green on both) before the merge.

Post-deploy checks against production:
- `migrations` = 16 — the one new migration being Part A's clinic services.
- **Part A was a true no-op**, as designed: still exactly 6 services, all
  durations still 30 minutes, nothing overwritten.
- 14 users and the single real leave record untouched.
- `config('leave.allowances')` resolves to annual 15 / sick 10 on the server.
- `LeaveAllowance::summaryForYear()` run against the live data returns 14 staff,
  10 working days team-wide and **0 over a limit** — the one record being
  Jayyson's annual leave, 23 Nov → 7 Dec, 10 working days. He will read as
  10 / 15 with 5 left, below the 80% caution threshold.

### Continuous integration (2026-11-18)

`.github/workflows/tests.yml` runs the suite on every pull request and on
pushes to `main`, against **PHP 8.4 and 8.5**. Until it existed, every deploy
— including both Phase 6 deploys — went to production on local test runs
alone.

It earned its place on the first run. The matrix originally tested **8.3**, the
floor `composer.json` declared, and that job failed at `composer install`:
`symfony/http-foundation v8.1.11 requires php >=8.4.1`. The lock had never been
installable on 8.3. See "PHP floor corrected" in the Laravel 13 section.

## Account setup replaces the reset email (2026-11-18)

### Why

Adding a user from the Users page emailed them Laravel's stock password-reset
notification: subject "Reset your password", body "we received a password reset
request for your account", and the line "If you did not request a password
reset, no further action is required." Nobody had requested anything — the
account had just been created for them — so the first thing a new staff member
read was an email telling them they could ignore it. The link also expired in
60 minutes, which is right for a reset and far too short for onboarding
someone who may open their inbox that evening.

That was the spec's own choice ("prefer the reset-link flow"), not a defect,
and it had worked since Phase 1. It is now replaced.

### What a new account gets

`App\Notifications\AccountSetupInvitation` — subject **"Set up your HPS Staff
account"**, a **"Set up your account"** button, and copy that says an account
has been created and choosing a password activates it. No reset wording
anywhere. It states the 24-hour window and who to ask for a fresh link.

Setting the password **is** the activation: no email-confirmation step, no
second factor. The invitee lands on `/set-password/{token}`
(`pages.auth.setup-account`), a guest page of its own with its own heading and
an **Activate account** button, and is redirected to the login screen with
"Your account is ready. Sign in with your new password."

Both routes into an account use it:
- **Create user** (super admin) — the row still gets a random 32-character
  password nobody knows; the email is the only way in.
- **Send invite** on a roster entry — flips `login_enabled` and sends the same
  email, as before keeping the row and everything assigned to it.

**Password reset is untouched.** `/forgot-password` → stock Laravel email →
`/reset-password/{token}`, 60 minutes, exactly as it was.

### The 24 hours, and why a second token table

The window is a property of the **broker**, not the token, so the two flows
needed two brokers: `users` (60 min) and the new `invites`
(`AUTH_INVITE_EXPIRE_MINUTES`, default 1440). They also get **separate tables**
— `password_invite_tokens`, added by
`2026_11_18_300001_create_password_invite_tokens_table`.

Sharing one table would have been simpler and wrong: a genuine reset token,
dead at 61 minutes on its own page, could have been redeemed through the setup
page for a further 23 hours. Separate stores make each token meaningless to the
other page, and an invite now survives the staff member trying "forgot
password" first. Two tests pin both directions.

An expired or reused setup link does not say "invalid token" — it says the link
has expired or was already used, and to ask an administrator for a new one,
which is what has actually happened.

`login_enabled => true` stays in the credentials on the `invites` broker, so a
roster entry still cannot be handed a token by any path.

### Verified

**376 tests, 926 assertions** — green. Ten new ones in
`tests/Feature/Auth/AccountSetupTest.php`: the email's subject, button, URL and
24-hour line; the token landing in its own table; activation at 23 hours;
refusal at 25; a reset token rejected by the setup page and a setup token
rejected by the reset page; and no token for a roster entry. Existing
expectations of `ResetPassword` on create and invite were switched to
`AccountSetupInvitation`.

### Deployed (2026-11-18)

Merged to main (PR #7, merge commit `5e2e747`). Deployment **#38** succeeded in
**1m25s** via push-to-deploy, after CI ran the suite green on PHP 8.4 and 8.5.

Post-deploy checks against production:
- `migrations` = 17, the newest being
  `2026_11_18_300001_create_password_invite_tokens_table`.
- `password_invite_tokens` exists.
- `config('auth.passwords.invites.expire')` = **1440** on the server.
- `route('password.setup', ...)` resolves to
  `/set-password/{token}?email=...` on the production domain.
- 16 users, untouched.

Not verified: no real setup email has been sent from production yet. The next
user added — or a Send invite — is the first live test of the new copy. Mail
still goes out over Gmail SMTP, unchanged by this work.

## User deletion: a readable refusal, and no self-delete (2026-11-18)

### What deletion actually did

Asked to confirm whether deleting a user is soft or hard, the answer turned out
to be neither clean nor safe:

**Nothing in this app is soft-deleted.** No `SoftDeletes` trait, no
`deleted_at` column, no restore. A deleted user is gone.

For a plain staff member that works as intended — device tokens, event and gym
assignments and their own leave records all cascade away. Leave they *recorded
for someone else* survives with `recorded_by` nulled, which is right. Their
in-app notifications are left orphaned: `notifications` is polymorphic and has
no foreign key, so nothing sweeps them.

**But anyone who had authored anything could not be deleted at all.**
`created_by` on events, gym schedules and announcements, `uploaded_by` on
documents, and `assigned_staff_id` / `booked_by` on both clinic tables are all
`constrained('users')` with no `onDelete` rule — RESTRICT. A probe confirmed
it: deleting an admin who had posted one announcement threw
`QueryException: FOREIGN KEY constraint failed`, the row stayed, and
`ManageUsers::delete()` had no try/catch, so it surfaced as a raw 500. With
`APP_DEBUG` off in production that is a blank error page and no explanation.

In practice every admin and super admin was undeletable, and the failure looked
like a bug rather than a rule.

### The refusal, in words

`User::deletionBlockers()` counts the content that restricts, and
`ManageUsers::delete()` checks it before trying:

> Kila Morea cannot be deleted: they created 3 events and 1 announcement that
> would be lost. Deactivate them instead — that blocks their login and
> notifications, and keeps the record.

A `QueryException` catch sits behind it as a backstop, in case a restricting FK
is added later and the list is not updated. **Keep `deletionBlockers()` in step
with every restricting FK pointing at `users`.**

Deactivating was already the right answer for almost every real case: it stops
the login, stops notifications, and keeps the history intact. The message now
says so.

### Self-deletion removed

`resources/views/profile.blade.php` still carried Breeze's stock **Delete
account** form, so any staff member could permanently erase themselves with
nothing but their password — past the rule that only the super admin deletes
accounts, and past the rule that an admin may never delete someone who holds a
login. It called the same raw `->delete()`, so it had the same two outcomes:
silent erasure, or a 500.

The form and its component are gone, with a comment in the Blade saying why. A
test asserts the profile page offers no way to delete your own account.

### Not changed

Hard deletion is still hard deletion, and the orphaned notification rows are
still orphaned. Whether "delete" should become "deactivate forever" across the
board is a larger question, left alone: `is_active` + `login_enabled` already
cover the real need, and hard-deleting someone who booked clinic appointments
would destroy clinical records.

### Verified

**386 tests, 943 assertions** — green. Eleven new ones in
`tests/Feature/Users/DeleteUserTest.php` cover the clean cascade, the surviving
`recorded_by` record, a refusal for each kind of authored content (data
provider), a clinician holding appointments, the counted wording, the content
being left intact, and deactivation still being available when deletion is not.
`ProfileTest` lost its two self-delete tests and gained the guard.

---

## Phase 7 — Testing, Release A ✅ (deployed 2026-12-17, PR #9)

Athlete physical testing, ported from the PNG Sporting Hub (read-only source,
commit `08c71fe`) and cut down to what HPS needs: **adults only**, no
organisations, no sharing, no two-factor checks. See `../PHASE-7-BRIEF.md`.
Step 1 is the foundation (below); step 2 adds the Testers, Teams and Athletes
screens; step 3 adds campaigns, sessions and result entry, which completes
Release A. Not merged: merging `main` deploys.

### Built

- **Grading engine, copied unchanged** — `app/Grading/Engine/*` and the
  catalogue services around it (`BenchmarkResolver`, `BenchmarkSetValidator`,
  `BenchmarkSetWriter`, `CampaignPinResolver`, `GradingScaleValidator`,
  `TestDefinitionValidator`, `TrialLayout`, `Hps/*`), the catalogue models and
  their enums, and `docs/hps-performance-engine-schema.md`. Byte-identical to the
  Hub, checked with `cmp`. `ResolvesBenchmarks` is bound to `BenchmarkResolver`.
- **Adapted ports** — `Athlete`, `Team`, `Membership`, `Campaign`,
  `TestingSession`, `SessionParticipant`, `AthleteSessionResult`, `AuditLog`
  (table `testing_audit_logs`), `Cohort` (label is the gender alone). Organisation
  scoping, dates of birth, consents, publishing and the 25-member cap are gone.
  `AgeGroup` has a single case, `Open`.
- **`App\Testing\TestingAudit`** — the one writer for the append-only Testing log
  (actions, plus `recordSeedRun()` for a benchmark seed).
- **`HpsBenchmarkSeeder`** — the 36 adult sets (18 tests × Male/Female · Open),
  all validated before any is written; idempotent; keeps a set that has been
  edited; refills one that was retired.
- **Migrations** `2026_12_16_100001`–`100008`: `users.can_test`; the catalogue
  (grade vocabulary, scales, 18 tests, 2 cohorts, versioned benchmark sets with a
  generated `active_slot` + unique index = one active set per test × cohort);
  teams, athletes and memberships; campaigns, battery and pins; sessions and
  participants; results; the audit log; and a **data migration that seeds the
  adult benchmarks on deploy** (Cloud never runs seeders) with one audit entry.
  MySQL-only CHECKs guard every enum-ish column (12 in all).
- **Gates** — `use-testing` (admin, super admin, or `can_test`),
  `manage-testers` (admin, super admin) and `manage-benchmarks` (the **owner
  only**: super admin *and* email = `TESTING_OWNER_EMAIL`, trimmed and
  lowercased; blank config lets nobody in). `config/testing.php`;
  `.env.example` keeps `TESTING_OWNER_EMAIL=` blank — never commit the address.
- **`UserPolicy::setTester`** — the narrow exception that lets an admin switch
  `can_test` on an active login account that is not an admin. `update()` is
  unchanged: admins still cannot edit anyone who holds a login.
- **Deletion blockers** — teams, athletes (`created_by` or
  `adult_confirmed_by`), campaigns, sessions and testing log entries all restrict
  a user delete and are named in `deletionBlockers()`. `added_by`, `graded_by`
  and `benchmark_sets.created_by` null on delete instead.

### Deliberate deviations

- **Teams and athletes are soft-deleted** (archived). Nothing else in the app is;
  past results must keep the athlete's name.
- **Adults only.** No 15–18 cohort, no age derivation. An unknown age group
  falls back to the gender's adult set, flagged; never across gender.
- **HPS and Hub benchmarks are separate catalogues.** Nothing syncs.
- Hub actions, progression/charts and the catalogue editor services arrive in
  steps 3, 4 and 5.

### Verified

- **455 tests, 3080 assertions** — green (69 new). New files under
  `tests/Feature/Testing/`: `GradingEngineTest` (Holly regression 11/14 = 78.6%
  → Very Good, result rules, bilateral, aggregation, Yo-Yo adult bands),
  `HpsBenchmarkSeedTest`, `BenchmarkBoundaryTest` (every cut of all 36 sets,
  both sides, in thousandths), `BenchmarkSetsTest`, `CatalogueSeedTest`,
  `TestingModelGuardsTest` (finalised results, locked battery, no deletes, pins,
  append-only log, archived names) and `TestingAccessTest`. `DeleteUserTest`
  gained a refusal per Testing blocker and a passing-mention case.
- **MySQL 8.4.11** — all migrations run, the Phase 7 set rolls back and
  re-applies, and the seed lands 36 sets / 228 bands / 1 audit entry. The
  one-active index and the CHECKs refuse bad rows; all 12 CHECKs are enforced.
  Run on a throwaway server and schema, then dropped; the real local database was
  not touched.

### Step 2 — Testers, Teams and Athletes (2026-12-16)

**Built**
- **Routes** under `/testing` (`testing.*`), all behind `can:use-testing`:
  `/testing` (redirects to Teams until Campaigns arrives in step 3),
  `/testing/teams`, `/testing/teams/{team}`, and `/testing/testers`
  (also `can:manage-testers`). Every component authorises in `mount` and in
  each action, and every action class authorises again through a policy.
- **Tabs:** Teams · Testers (admins). Campaigns and Benchmarks are not shown
  until they exist. Neutral ink throughout — no new module colour.
- **Teams** (`App\Livewire\Testing\TeamsPage`): list with search and athlete
  counts, add, rename, archived list with Restore. Sport is the Hub's
  `App\Support\Sports` list (copied unchanged) plus "Other". No cap on teams.
- **Team page** (`TeamPage`): active athletes; add new or existing; edit
  name/gender; remove (archives the membership — re-adding reuses the same row
  and keeps the join date); archive / restore the team. An archived team is
  read-only. No cap on team size.
- **Adding athletes** takes name, gender and **"This athlete is 18 or over"**,
  nothing else. `SaveAthlete` validates all three on the server and stores
  `adult_confirmed_at` / `adult_confirmed_by`. The sheet **stays open** after
  each save, keeps the gender, clears the name and tick, and refocuses the name
  field. A **same name + gender** match (case and spacing ignored) warns, lists
  the existing athlete(s) with their teams, and offers "Same person — add them"
  or "No, a different person — add as new". **Never blocks.** The
  acknowledgement is cleared when the name or gender changes.
- **Testers** (`TestersPage`, admins): active accounts that can sign in, each
  with a `can_test` switch; admins show "Always on"; roster-only and inactive
  staff are not listed. The switch goes through `App\Actions\Testing\SetTester`
  → `UserPolicy::setTester`, writing `can_test` and nothing else.
- **Users page:** a "Tester" chip beside Books / Clinician, and an "Is a
  tester" checkbox in the super admin's edit form.
- **Actions** (Hub names kept): `Teams\{CreateTeam, UpdateTeam, ArchiveTeam,
  RestoreTeam, EnsureUniqueTeamName}`, `Athletes\{SaveAthlete, AddMembership,
  DropMembership}`. Policies: `TeamPolicy`, `AthletePolicy`, `MembershipPolicy`
  (any tester; nothing in Testing is ever force-deleted).

**Navigation fix.** Measured in the browser: the nine possible links need
563px plus gaps; with the logo, bell and name, they only fit from 1280px, and
even staff's four links overflowed at 640–767px. The desktop bar now appears
only where the user's own links fit — **up to five links from 1024px, six or
more from 1280px** — with the menu button below that, and the name in the bar
truncated at 9rem. Checked at 640 / 768 / 1024 / 1280 for staff (4 links),
tester (5), admin (7) and super admin + clinician (9): no wrapping, no
horizontal overflow. **Visible change:** staff on a 768–1023px screen now get
the menu button rather than a cramped bar.

**Deviation from the Hub:** archived teams keep their name reserved (one name
per team across HPS), so a clash with an archived team says to restore it.
The Hub let an archived team's name be reused.

**Verified**
- **496 tests, 3289 assertions** — green (41 new): `TestingRoutesTest`
  (guests, staff and clinic staff refused on every route and component; tester
  vs admin; nav link and breakpoint), `TeamsTest`, `AthletesTest` (tick and
  gender enforced in the UI and the action; sheet stays open; duplicate warn →
  same person / different person; already-on-team; remove and re-add; no age
  group or contact fields on any page) and `TestersTest`.
- In a browser on a throwaway SQLite copy: new team → athletes on a phone at
  380px (no horizontal overflow, 44px targets), the duplicate warning, the
  Testers switch, and 403s for a tester on Testers and for staff on Testing.

### Step 3 — Campaigns, sessions and result entry (2026-12-16)

**Built**
- **Routes** (all behind `can:use-testing`): `/testing` now opens Campaigns;
  `/testing/campaigns`, `…/new` (`?team=` preselects), `…/{campaign}`,
  `…/{campaign}/edit`, `…/{campaign}/sessions/{session}` and
  `…/sessions/{session}/results`. Tabs: Campaigns · Teams · Testers.
- **Actions ported from the Hub**, organisation removed, row locks and
  validation kept: `Campaigns\{CreateCampaign, UpdateCampaign,
  UpdateCampaignBattery, ValidateCampaign, WriteBattery,
  SnapshotBenchmarkPins}`, `Sessions\{CreateSession, ManageParticipants,
  SetSessionStatus}`, `Results\{GradeParticipant, RecordResults}`.
  `ManageParticipants` has no `setAgeGroup()`: every participant is Open.
- **Policies:** `CampaignPolicy`, `TestingSessionPolicy`. Any tester works on
  any team's campaigns. `reopen` is **admins only**. A campaign or session of an
  archived team stays readable but cannot change.
- **Campaigns** (`CampaignsPage`, `CampaignForm`, `CampaignPage`): active
  first, closed behind a toggle; the builder picks up to 30 tests from the
  catalogue (category filter, reorder, remove) and shows each test's guidance
  where it has some. Pins are taken on create and re-taken on any battery change
  until the first session locks it. Close / reopen a campaign. The team page
  lists its campaigns with "+ New campaign".
- **Sessions** (`SessionPage`): athletes with "x of N tests" and their overall
  grade and %, per-test progress ("3 / 12") linking straight to that station,
  add athletes (tick list with "Select all"), remove (archives; "Add back"),
  finalise (any tester), reopen with an optional reason (admins). Both are
  written to the Testing log.
- **Result entry** (`SessionResultsPage`): one station at a time, ‹ › to step
  through the battery, `inputmode="decimal"`, 44px fields, left/right rows for
  bilateral tests, the graded outcome under each athlete after saving, and a
  save bar that stays on screen. Read-only once finalised.
- **Unsaved entries survive a lost connection** (`resources/js/testing-drafts.js`):
  each keystroke stores the station's changed values in `localStorage` under
  `hps.testing.draft:{user}:{session}:{test}` (in try/catch). The bar shows
  "Unsaved changes (n)" and "Offline…" when the browser is offline. After a
  reload the page offers "Restore them" / "Discard"; restoring never overwrites
  anything typed since. A successful save (the server's `results-saved` event)
  clears it, and so does logging out. A draft for a finalised session is shown
  with a note that an admin must reopen it.

**HPS additions to the Hub's behaviour**
- "Add all N athletes on {team}" (ticked by default) when creating a session.
- Session status "Open" is labelled **"In progress"**: "Open" is the Hub's
  adult age group, which HPS never shows.
- The save message counts athletes with a value, not every row sent.

**Fixed from step 2:** the Testing tabs worked out the current tab from the
route, which is Livewire's own on every follow-up request, so the highlight
dropped after any search or action. Each page now passes its tab.

**Not in Release A (as the brief says):** charts, progression and PDFs
(step 4), and the benchmark editor where test guidance is written (step 5). No
test has guidance yet — the Hub seeds none either — so the builder says "No
guidance yet" until the owner writes some.

**Verified**
- **534 tests, 3500 assertions** — green (38 new): `CampaignsTest`,
  `SessionsTest`, `ResultEntryTest`, plus every new route in
  `TestingRoutesTest` (guests to login, staff and clinic staff 403).
  - Holly through the entry screen: sit & reach 35 + jump 55 → **11 / 14 →
    78.571% → Very Good**, stamped with the campaign's pinned sets.
  - Blank is not done (never 0%); 0 is a result; 20.1234 and "abc" are refused,
    nothing in that save is stored, and the typed values stay on screen.
  - The first session locks the battery; pins survive a later benchmark edit.
  - Finalised results can't change; a tester can't reopen (screen and action);
    an admin reopens with a reason, the tester corrects and finalises again.
  - No "Open" anywhere on the results page.
- In a browser on the throwaway SQLite copy, as the tester at 380px: built a
  4-test campaign, created a session with the whole team, entered results,
  **reloaded without saving and restored the draft**, saw a 4-decimal value
  refused and the draft kept, saved (draft cleared), stepped through stations
  including the composite jump and a left/right test, finalised. Logging out
  cleared a planted draft. No horizontal overflow; fields 44px high.
  Desktop layout checked at 1280px.

### Verified on the production cluster (2026-12-16)

With Jason's go-ahead, the eight Phase 7 migrations were run against a
throwaway schema `hps_p7_check` on the production cluster (`db-a1472ed5…`),
then the schema was dropped. Production's own `hps_staff_app` was only read
(counts and versions), never written to.

**The cluster now runs MySQL 8.4.7**, not the 8.0.39 recorded in Phase 6 — it
has been upgraded since. The check ran on the engine production uses today.

Method (Phase 6's, extended because the seed migration needs application code
production doesn't have yet):
1. `cloud database:create` the scratch schema. A direct connection from here
   is refused (Phase 6 found the same), so everything runs in the production
   container through `cloud tinker`.
2. Shipped the 8 migrations, the 86 new `app/` classes and `config/testing.php`
   as a base64 tarball (sha1 checked at both ends) to `/tmp`, with a runner that
   autoloads them, **points the default connection at the scratch schema and
   stops if `database()` is anything else**.
3. Built production's current schema there from the container's own 17
   migrations, added 15 synthetic users (3 roster-only, null email), then ran
   the Phase 7 batch exactly as a deploy would.

Results on 8.4.7:
- All 8 migrations ran clean (the seed in about 1s); 41 tables.
- `users.can_test` is `tinyint(1)`, NOT NULL, default 0; all 15 rows kept, none
  switched on.
- 3 scales, 16 scale bands, 2 cohorts, 18 tests, **36 active sets**, 228 bands,
  one `benchmark_seed.run` in the Testing log. A second seed run created
  nothing (all 36 "unchanged").
- `active_slot` is a STORED generated column under the unique
  `benchmark_sets_one_active`; a second active set for one test × cohort is
  refused (errno 1062).
- Every foreign key into `users` has the intended rule: teams, athletes
  (`created_by`, `adult_confirmed_by`), campaigns, testing sessions and the
  Testing log actor RESTRICT; `graded_by`, `added_by` and benchmark
  `created_by` SET NULL. Deleting a team's author or a log actor is refused by
  MySQL (errno 1451).
- Holly graded on MySQL: 11 / 14 = **78.6% Very Good**; a 1.520 s male 10 m
  sprint is Acceptable.
- `migrate:rollback` of the batch ran clean (back to 23 tables, 17 migrations,
  `can_test` gone, users intact) and the batch re-applied clean.
  **Once real results exist, recover with a snapshot, not a rollback** — the
  rollback drops every Testing table.

Cleaned up: the container files removed, the schema dropped, and the cluster
back to `main`, `renttrack_png` and `hps_staff_app`.

### Before the Release A merge

- ~~Check the migrations on the production cluster~~ — done, above.
- ~~Take a database snapshot before merging~~ — taken at merge time, below.
- ~~Set `TESTING_OWNER_EMAIL` in Laravel Cloud's environment~~ — set by Jason;
  the key is present on production (2026-12-17).

### Deployed (2026-12-17)

- **Snapshot first:** `before-phase-7a-merge`
  (`db-snapshot-a37a9160-bf45-429e-864c-001183b3d597`, 91 MB) on the production
  cluster, status *available* at 00:43 UTC, before anything reached main.
  **Recover with this snapshot, not a rollback** — the rollback drops every
  Testing table.
- **CI blocker, fixed in the PR:** upstream deleted every 0.7.x release of
  `laravel/cloud-cli` (tags and commits gone; the locked v0.7.8 download 404s)
  and Packagist doesn't list 0.8 yet. CI installs dev packages, so it failed
  before running a test. `laravel/cloud-cli` is dropped from `require-dev`
  (`087aa1e`); production builds with `--no-dev` and was never affected. The CLI
  is still installed locally in `vendor/` (removed with `--no-install`), but a
  fresh `composer install` will remove it. **Re-add it** (`^0.8`) once
  Packagist carries 0.8.
- Merged to main as PR #9 (merge commit `ea256a7`) after CI went green on
  PHP 8.4 and 8.5. Deployment `depl-a37a95ea…` succeeded in **1m20s** via
  push-to-deploy.
- The deploy ran all 8 Testing migrations, the adult benchmark seed in 3 s.
- Live: `/login` 200; `/testing` redirects a signed-out visitor to login;
  `/testing/benchmarks` is 404 (Release B, not deployed).
- **Not checked on production:** row counts (36 active sets etc.) and the
  screens signed in — the data matched exactly in the throwaway-schema check
  above, on the same MySQL 8.4.7.

## Phase 7 — Testing, Release B ✅ (deployed 2026-12-17, PR #10)

### Step 4 — Progression, graphs and PDF reports (2026-12-17)

**Branch.** Cut from `phase-7a-testing`, not `main`, because step 4 reads Release A's
results. Release A is now merged and main has been merged back in, so this branch
carries only step 4 onwards.

**Built**
- **Progression** (`App\Testing\Progression`, copied from the Hub): finalised
  sessions only; an athlete's first graded result is their baseline (a late
  entrant gets their own); each test compares with its own last graded result;
  points changes in halves; raw changes are direction-aware (a faster sprint is
  "improved"). "Ideal" = every test ≥ 5/7 of its maximum, overall Good–Excellent,
  and progressing or baseline. Nothing crosses campaigns.
- **Pages:** `/testing/campaigns/{c}/progression` (athletes × finalised
  sessions: Total %, grade, change or Baseline; latest session's grade chart)
  and `…/progression/{athlete}` (trend chart, per-test chart of the last 4
  sessions with series toggles, sessions list with ★ Ideal, per-test detail,
  Download PDF). The campaign page links to Progression once a session is
  finalised.
- **Finalised session page:** an "Overall grades" panel — tapping a bar (or
  Enter/Space on it) opens that grade's athletes, best first, each linking to
  their progression — a **Graph** button per recorded test (a sheet with the
  gender's grade bands behind the results, best first, Male / Female tabs, the
  larger group first), and Download PDF. Sessions in progress show none of it;
  the Livewire actions refuse it server-side (403) and refuse tests outside the
  battery (404).
- **Charts** (`App\Charts\{SvgCharts, TestingCharts, ChartTheme}`): pure SVG,
  PDF-safe, 360-wide viewBox. **Light only** (no dark theme in HPS). Everything
  is neutral ink; grade colours appear only on grades and bands, and always
  with the grade's name beside them.
- **PDFs** (`App\Reports\{ReportPdf, TestingReports, ReportFormat}`,
  `resources/views/reports/*`): A4, DejaVu, remote and PHP off, the HPS logo
  from `public/images/logo.png` (a missing or unreadable logo is skipped, never
  fatal). Cohort labels are the gender only; "Open" is never printed.
- **Delivery** (`TestingReportController`): on S3 (Cloud's private bucket) the
  PDF is stored under `testing-reports/{40 random chars}.pdf` and the browser is
  redirected to a **5-minute** signed URL — the Android app cannot save a
  download from the app's own address. Elsewhere it streams with
  `Cache-Control: no-store, private`. A session in progress is refused (403); an
  athlete with no finalised result in the campaign is 404. Each download writes
  `testing_report.downloaded` to the Testing log **after** the render.
- **`testing:prune-reports`**, hourly: deletes stored reports older than an hour.
- **Package:** `barryvdh/laravel-dompdf` ~3.1.2 (3.1.2 installed, dompdf 3.1.6).
  `composer audit` reports the same 73 advisories across 15 packages as before
  it was added; none is in dompdf or its dependencies.

**Performance** (40 athletes × all 18 tests, one session, local PHP 8.4):
data 0.12 s, render **5.1–5.2 s**, 41 pages, 205 KB. dompdf holds the whole
document in memory: about **140 MB above the request's own** — past PHP's
default 128 MB, where it failed. `ReportPdf` therefore raises `memory_limit` to
512M for the request that renders (never lowers it). 5 s is acceptable for an
on-demand download, so there is **no queue**; revisit if squads grow well past 40.

**Deliberate deviations**
- No organisation anywhere (single-tenant); `TestingAudit::record()` has no
  organisation argument.
- No dark theme, no `BrandPalette`: a fixed ink palette in `ReportPdf::PALETTE`.
- Report content is tested on the HTML dompdf renders from
  (`ReportPdf::html()`), since dompdf compresses its text; the PDF itself is
  checked for `%PDF-` and size. (The Hub used a PDF parser package; HPS does not
  add one.)

**Verified**
- `php artisan test`: **576 passed (3780 assertions)**, up from 534 — 42 new:
  progression (10), charts (7, a plain unit test with no app booted), session
  graphs (6), reports (11) and the four new routes in the access test (8:
  guest → login; plain staff and clinic-only staff → 403).
- Holly's Release A result appears in progression (78.6% Very Good, Baseline)
  and in her PDF with no re-entry.
- Browser, at 1280 and 380 px, on a local copy with two finalised sessions:
  progression table and changes, late-entrant baseline, athlete page charts and
  detail, grade-bar sheet, graph sheet with gender tabs, Download PDF. Both PDFs
  rendered and inspected page by page.
- **Not checked:** the PDF download inside the Android app — it needs a deploy
  (the signed-URL path only exists on Cloud's bucket).


### Step 5 — The owner's benchmark editor (2026-12-17)

**Built**
- **Where:** a **Benchmarks** tab in Testing, shown to the owner alone, with four
  sections: Benchmarks · Tests · Scales · History (`/testing/benchmarks/…`). No
  change to the main navigation.
- **Owner check in three places.** The route group is
  `can:manage-benchmarks` + `password.confirm`; every component re-checks on
  every Livewire request (`RequiresBenchmarkOwner`, a `boot` hook); and the
  catalogue services (`App\Testing\Catalogue\{BenchmarkCatalogue,
  TestCatalogue, GradingCatalogue}`) call `Gate::authorize('manage-benchmarks')`
  before any write. A second super admin is refused at all three; with
  `TESTING_OWNER_EMAIL` blank nobody gets in, and an editor already open stops
  working on its next request.
- **Benchmarks:** a test × Female/Male grid of the version in use. A cell opens
  the editor: each grade's From/To (lowest results first, half-open bands),
  a note, and **Publish version N**. Publishing goes through
  `BenchmarkSetValidator` and the copy-on-write writer — a new version, the old
  one superseded and kept. Identical bands write nothing. Errors (gaps,
  overlaps, decimals) show on the row. Every earlier version is listed with
  **Copy this version into the form**, which is how one is restored (as a new
  version). **No retire button.** Campaigns keep the versions they pinned;
  campaigns created afterwards use the new one (tested end to end).
- **Tests:** list, add, edit, switch on/off. Built-in tests are never deleted;
  nor is any test in a campaign battery or with benchmark history ("switch it
  off instead"). While a test has active benchmarks, what grading depends on
  (scale, direction and unit) is locked. Guidance — what it measures, how
  to run it, a sample image, a video link — shows in the campaign builder.
- **Guidance image** (`App\Testing\TestGuidanceImage`): JPG/PNG/WebP up to
  2 MB, stored on the **private default disk** under `testing-guidance/{test}/`.
  The browser loads it from `/testing/tests/{test}/image` (anyone with
  `use-testing`): a **5-minute signed URL** on S3, streamed locally. Replacing or
  removing it deletes the old file.
- **Scales:** add and edit grading scales (name, labels-only or points, bands
  worst first). A scale grading active tests can't be switched off; one grading
  active benchmarks keeps its type, maximum and bands ("create a new scale
  instead"); built-in scales and scales in use are never deleted. The seven
  grade names and colours are shown **read-only**.
- **History** (`App\Testing\AuditHistory` turns log entries into words): newest
  first — who, what, old → new, when (PNG time), with the note. Catalogue changes
  by default; **Everything** adds finalising, reopening and report downloads.
  Cohorts are named by gender only, never "Open".
- **No new migrations.** No cohort management (there are two cohorts).

**Deliberate deviations from the Hub**
- No public bucket: the Hub's sample images were public; HPS keeps them private
  and serves them through the app.
- No vocabulary-tier editing, cohort editing, retire, derivation or seed-run
  screens: HPS has one fixed vocabulary, two cohorts and one owner.
- No two-factor check (the Hub's super-admin writes needed 2FA); HPS uses
  password confirmation instead.
- Messages say "built-in" and "switch off" rather than "system" and
  "deactivate", matching the rest of HPS.

**Verified**
- `php artisan test`: **609 passed (3993 assertions)**, up from 576 — 33 new:
  `BenchmarkEditorTest` (27, including every route for owner, second super
  admin, admin, tester, staff and guest) and `CatalogueEditorTest` (6, ported
  from the Hub's test-definition, grading-config and audit-sweep tests); the old
  "Benchmarks tab not offered yet" test became "shown to the owner alone".
- Browser, at 1280 and 380 px, on the local copy with
  `TESTING_OWNER_EMAIL` set to the preview super admin: password confirmation,
  grid, editor (an overlap refused on its row, then version 2 published),
  History showing old → new bands, Tests, a test edit with an image upload,
  Scales, and the image in the campaign builder. Two layout fixes came out of
  it: the Testing tab bar now fits four tabs at 380 px, and the sections row no
  longer shows a stray scrollbar.
- **Not checked:** the signed-URL image path on Cloud's bucket (needs a deploy).

### Release B deployed (2026-12-17)

- **Snapshot first:** `before-phase-7b-merge`
  (`db-snapshot-a37a9fe2-d5a3-4516-af5f-914e5f1850bd`, 94 MB), *available* at
  01:24 UTC, before the merge. Release B has no migrations, so the snapshot is
  only a precaution.
- Merged as PR #10 (merge commit `2c68fef`) after CI went green on PHP 8.4 and
  8.5. Deployment `depl-a37aa0e9…` succeeded in **1m21s**; the build installed
  `barryvdh/laravel-dompdf` v3.1.2 (dompdf v3.1.6); "Nothing to migrate".
- Live: `/testing/benchmarks`, `/testing/benchmarks/history` and
  `/testing/tests/{test}/image` exist (signed-out visitors go to login).
  `schedule:list` on production shows `testing:prune-reports` hourly beside
  the four existing reminders.
- **Not checked yet:** a PDF download and a guidance image through Cloud's
  bucket, the PDF inside the Android app, and the editor signed in as the owner.

### The Cloud CLI moved to npm (2026-12-17)

`laravel/cloud-cli` on Packagist is now marked **abandoned** in favour of the
npm package **`@laravel/cloud-cli`** (published by Laravel, Node 22+), so it is
not coming back to `composer.json`.

- Installed `@laravel/cloud-cli` **^0.8.16** as an npm dev dependency. Checked
  first: no install scripts, signed with npm provenance. It adds 131 packages
  and **no audit advisories** (37 before and after, all pre-existing); no
  existing package changed version.
- It reuses the existing sign-in and `.cloud/config.json`: deployments and
  both Phase 7 snapshots list correctly.
- Run it as **`npx cloud …`** (or `node_modules\.bin\cloud.cmd` on Windows).
  `./vendor/bin/cloud` no longer exists — `composer install` removed the old
  0.7.8 copy (its only change).
- Cloud's build runs `npm ci`, which installs dev dependencies (Vite and
  Tailwind are dev dependencies), so the CLI is now also installed during the
  build. It is never run there; a clean `npm ci` + `npm run build` was checked
  locally.

## Testing feedback: paper sheets, error pop-up, session touches (2026-12-21)

Jason's feedback after the first live use (branch `testing-sheets-and-feedback`).
His choices: the pop-up on **every form**; **build sheets**; **keep both** entry
layouts; and check the migration on the production cluster **at merge time**.

### "Please check the form" pop-up (every form)
- Creating a campaign without a name showed only a red underline, which was
  easy to miss. Now any button press that fails validation opens a pop-up
  listing what to fix; **OK, show me** closes it and puts the cursor in the
  first field with an error.
- Server side: `App\Livewire\Hooks\ReportsFormErrors`, a Livewire component
  hook registered in `AppServiceProvider::register()` (in `boot()` it is never
  attached, because Livewire boots its hook list first). It sends the messages
  as the `formErrors` effect. Client side: `resources/js/form-errors.js` turns
  that into a `hps-form-errors` window event, and `x-form-errors-popup` (in both
  layouts, above sheets at z-60) shows it.
- Raised only by a press that itself failed. The bag was replaced (a thrown
  validation error, or `resetValidation()` then `addError()`) or changed
  (`addError()` alone), so errors left from an earlier press never come back
  on Cancel or Next. Typing and Livewire's own `$set`/`$refresh` never raise it.
- Read from the error bag on the server because Livewire's snapshot keeps only
  errors keyed to a component property (`team_id`, `results`, `picked`…
  aren't).
- `x-input-error` lists carry `data-input-error`; the pop-up finds the field
  just before the first one. Page-level summaries have no field before them
  and are skipped.

### Paper sheets: "By sheet" entry
- On the day, results go on paper: about five athletes across each sheet, in
  line-up order, every test and trial down the side. Entry was alphabetical
  and one test at a time, so Jason had to hunt across papers.
- `session_participants` gains nullable `sheet` and `sheet_position` (unique
  per session × sheet × slot), migration
  `2026_12_21_100001_add_sheet_order_to_session_participants`. Only the order
  is stored; results are the same rows "By test" writes.
- `App\Actions\Sessions\ArrangeSheets`: save a sheet (athletes in column
  order, at most 10, no repeats, this session's active athletes only) or
  remove one. Sheets number 1, 2, 3… with no gaps. Picking someone from
  another sheet moves them, and an emptied sheet goes, with later sheets
  renumbered. Any tester who may enter results arranges sheets, while the
  session is in progress.
- `/testing/campaigns/{c}/sessions/{s}/sheets` (`SessionSheetsPage`):
  - sheet chips, "+ New sheet", and a builder: tap names in paper order,
    move a column up or down, find a name; it says who is not on a sheet yet;
  - the grid: athletes across with their column number, each test's sides
    and trials down, the graded outcome (grade square and name) under each
    test;
  - **Enter moves down a column** (one athlete's results), Tab moves across;
    test names stay pinned while the columns scroll sideways on a phone.
- `RecordResults::saveSheet()` takes participant → test → side → field, checks
  every cell (errors keyed `sheetEntries.{p}.{t}.{side}.{field}`) and grades
  each athlete once. The page sends only the athlete × test pairs that changed
  since it loaded, so it never overwrites a result saved by test meanwhile. A
  first error line names every bad cell ("Fix 1 value on this sheet: Peter
  Morea (Sit & Reach, Trial 1).").
- Drafts: `hpsResultDraft` now walks entries of any depth and takes a `prop`.
  The sheet page uses `sheetEntries` under
  `hps.testing.draft:{user}:{session}:sheet:{n}`; the by-test key is unchanged.
- **By sheet · By test** tabs on both pages. The session page's
  Enter/View results button goes to By sheet; a test row still opens that
  station By test. The new-session form mentions sheets.

### Session page
- A grade-coloured square beside each athlete's overall grade.
- The Tests list's **Graph** button is bigger and bold.
- **Download graphs (PDF)** beside the full report
  (`/…/sessions/{s}/graphs.pdf`, `TestingReportController::sessionGraphs`,
  `TestingReports::sessionGraphs`, `reports/session-graphs`). It has the
  overall-grade chart, then each recorded test's graph per gender, two to a
  page. It is delivered and logged like the session report (`report:
  session_graphs`), finalised sessions only.

### Verified
- 634 tests pass (609 before): `SessionSheetsTest` (17), `FormErrorsPopupTest`
  (5), and new cases in `ReportsTest` and `SessionGraphsTest`.
- On the preview, at 380 and 1280px:
  - pop-up on the sign-in page (wrong password) and the new-session form (no
    title), each landing in the right field;
  - a sheet built in John → Peter → Holly order, typed down a column, a
    4-decimal value refused with the pop-up naming the cell, the draft
    restored after a reload, then saved and graded, drafts cleared;
  - only the grid scrolls on a phone;
  - the graphs PDF read page by page.

### Deployed (2026-12-21, PR #12)

- **Snapshot first:** `before-testing-sheets-merge`
  (`db-snapshot-a3827f33-fad3-44ae-8186-b42c431713b8`, 94 MB), available at
  23:19 UTC on 20 Dec, before the merge.
- **Checked on the production cluster first**, with Jason's go-ahead and
  Release A's method. In a throwaway schema `hps_sheets_check`, the
  container's own 25 migrations rebuilt production's schema on
  **MySQL 8.4.7**. The run was guarded to stop unless the default connection
  pointed at the scratch schema. Then:
  - Three synthetic participant rows were added, and the new migration was
    shipped (sha1 checked) and run: 0.1 s.
  - `sheet` is `smallint unsigned` and `sheet_position` `tinyint unsigned`,
    both nullable. The rows were kept, with no sheet set.
  - The unique index `session_participants_sheet_slot` (session, sheet,
    position) lets another session reuse sheet 1, column 1, and refuses a
    duplicate slot in the same session (errno 1062).
  - Rollback dropped the columns and kept the rows, and the migration
    re-applied clean.
  - Cleaned up: the `/tmp` file removed and the schema dropped; the cluster
    is back to `main`, `renttrack_png` and `hps_staff_app`. Production's own
    schema was never written to.
- Merged as PR #12 (merge commit `8fe28f0`) after CI went green on PHP 8.4
  and 8.5. Deployment `depl-a382809c…` succeeded in **1m20s**.
- Live:
  - `session_participants` has both columns; the migration is recorded once
    and the 10 existing participants are kept, none on a sheet;
  - `/…/sessions/{s}/sheets` and `/…/graphs.pdf` exist (signed-out visitors
    go to login).
- **Not checked yet:** building a sheet and the graphs PDF signed in on
  production, and both inside the Android app.

### Tab key direction on sheets (2026-12-22)

Jason asked for a way to make Tab go down the paper's columns, not across.

- A **"Tab key moves: Across · Down"** switch sits above each sheet's grid
  (testers who can enter results only; not on a finalised session).
- **Across** (the default) keeps the browser's own order, along each row.
  **Down** makes Tab follow each athlete's column to the bottom, then the top
  of the next athlete's. Shift+Tab goes back. Past the last cell, Tab leaves
  the grid as usual (to Save).
- Enter always moves in column order. It now also carries on to the next
  athlete's column; before, it stopped at the bottom.
- The choice is a per-device preference in `localStorage`
  (`hps.testing.tabOrder`). It is not a draft, so logging out keeps it.
  Logic: `window.hpsSheetKeys` in `resources/js/testing-drafts.js`.
- Checked on the preview with real key presses:
  - Down: Tab and Shift+Tab, the jump to the next column, and leaving the
    grid to Save;
  - Across: native order again;
  - the choice is kept after a reload and a save;
  - the switch fits at 380px.

  `SessionSheetsTest` asserts the switch and the key bindings, and that a
  finalised sheet has no switch.

---

## Phase 7.1 — By test fix and guide (2026-12-27)

Brief: `../PHASE-7.1-BRIEF.md`. The code came ready as `../PHASE-7.1-FIX.patch`
and applied cleanly to `main` at `323b87e`. The only change made here was Pint
tidying the imports in the new tests.

### The bug (live since 17 Dec 2026)
**By test** sent every athlete on the page to `RecordResults::saveTest()`,
blanks included. Two testers with the same test open: A saves five athletes,
then B, whose page still shows them blank, saves five others, and **A's five
are erased** with no warning. By sheet already sent only what changed.

### What changed
- `RecordResults::saveTestChanges()` compares, per trial and per side, the
  values on screen with what the page loaded, and both with what is stored now
  (under the session row lock). Only changed boxes are written, through the
  unchanged `saveTest()`, which still validates everything and refuses a
  finalised session, an unknown test and removed athletes.
- If another tester has since saved a **different** value in the same box,
  theirs is kept and the rest of the save goes through. The form pop-up names
  the athlete and trial, "Already saved: 35" shows under the box, and the typed
  value stays on screen, counted as unsaved and kept in the draft. **A second
  Save replaces it**; typing their value keeps theirs. The same value typed by
  both is not a conflict.
- Saving with nothing changed writes nothing: "Nothing new to save for this
  test."
- `SessionResultsPage` keeps `#[Locked] $loaded`. The `results-saved` event
  now carries `current` (what is on screen) as well as `entries` (what is
  stored), so `saved()` keeps conflicting values in the draft. By sheet sends
  no `current`, so its draft is still cleared.
- **"Using By test" guide** (`x-testing.by-test-guide`, `hpsByTestGuide`):
  - It opens by itself the first time each tester uses By test on a device,
    and after that from "How to use By test" beside the tabs.
  - It closes with Got it, Escape or a tap outside, and links to By sheet.
  - It is hidden on a finalised session.
  - `localStorage` key: `hps.testing.byTestGuide:{user}`.

No migration, no new package, no APK rebuild.

### Verified
- Full suite: **640 passed** (634 + 6 new in `ResultEntryTest`).
- Preview, with two signed-in testers in two tabs (one on `127.0.0.1`, one on
  `localhost`, so each has its own cookies). Both pages were open before either
  saved:
  - **Different athletes:** A saved Kila Morea, then B saved the other Peter
    Morea. Both were kept, and B's page then showed A's value.
  - **Same box, different values:** A saved Holly's Trial 2 as 30, then B saved
    33. The pop-up named Holly (Trial 2), "Already saved: 30" showed under the
    box, 30 stayed stored and graded, and B's 33 stayed as "Unsaved changes (1)".
  - **Reload with the conflict unsaved:** the draft was offered back. B restored
    it and saved again, which replaced the value with 33 and cleared the draft.
  - **Typing the other tester's value:** this kept it, with no conflict, and
    saving again said "Nothing new to save for this test."
  - **In the database:** Holly's trials were 28 · 33 · 25, entered by both
    testers. Kila's 40 and Peter's 22 were also kept.
  - **By sheet:** it still saves and clears its draft.
  - **Guide:** it opened once for each tester, stayed closed after a reload,
    reopened from its button with focus on Got it, and closed with Escape and
    with a tap outside. At 380px it fits, with no sideways scroll. It is absent
    on a finalised session.
- **Not checked:** MySQL (no schema change; the queries are the same kinds
  `saveTest()` already runs there) and the Android app.

### After deploying
- Two people repeat the different-athletes check on real phones, in a clearly
  named **practice campaign**. Campaigns and sessions can't be deleted.
- This fix can't bring back results that were already erased. If two people
  have shared a test on By test since 17 Dec 2026, compare that session with
  the paper sheets.

### Still open (out of scope)
- The full PDF report's memory use. Jason's decision on 27 Dec 2026: sessions
  will be at most about 100 athletes × 8 tests. That size took about 5 s and
  190 MB of the 512 MB limit. Revisit at 150 × 18.
- Two smaller overlaps remain. Both need two people entering the same
  athlete's same test:
  - two testers changing the same athlete and test on By sheet;
  - restoring an old draft over a value someone has saved since.

---

## Testing UI touches (2026-12-28)

Three changes Jason asked for after using the app.

- **Back links are easy to spot.** All 11 back links on Testing pages ("←
  Campaigns", "← Week 6 sheets" …) now use one component,
  `resources/views/components/back-link.blade.php`. It has bold ink text and an
  18px drawn arrow with a 3px stroke that nudges left on hover; before, it was
  grey 11px text with a "←" character. It is still a 44px tap target on phones,
  and long names are cut off rather than wrapping. `TestingUiTest` fails if a
  Testing view types the arrow by hand again.
- **Progression badges are coloured.** Light green means better than the
  athlete's previous result (▲) and light orange means worse (▼): the new
  `gain` / `loss` colours in `tailwind.config.js`. ▲ always means an
  improvement, because the change is measured in score or Total %, so for
  tests where lower is better a faster time still shows green. The arrow, sign
  and word stay, so the colour is never the only signal. No change and
  Baseline stay neutral. This is a deliberate exception to "Testing has no
  module colour"; the orange is kept clearly apart from Availability's amber.
  The PDFs are unchanged.
- **Tab scrolls the page on result entry.** The sticky Save bar covered the
  bottom of the screen, so a box reached by Tab counted as "on screen" behind
  the bar and the page never scrolled. Both save bars are now marked
  `data-save-bar`, and `html:has([data-save-bar])` gets 6rem of bottom scroll
  padding. The browser's own focus scrolling then stops above the bar, for
  Tab, Enter, Shift+Tab and both Tab directions. On a sheet, the scroller also
  has left scroll padding the width of the pinned test column.

### Verified
- Full suite: 638 passed (634 + 4 in the new `TestingUiTest`), before #15 was
  merged in; 644 with it (634 + 6 + 4).
- Preview, in a 600px-tall window, with real Tab presses:
  - By sheet (Down) through John's whole column, and By test from the first to
    the last athlete: each box ended up above the bar.
  - With the padding switched off, the same keys left the box under the bar
    (Jason's problem); with it back on, the box stayed in view.
- Badges: green on the progression page. The preview has no drop, so the
  orange was checked by giving one badge the "worse" classes in the browser.
- Back link: checked at desktop and at 380px, with no sideways scroll.

