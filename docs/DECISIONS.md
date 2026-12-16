# Decisions

Non-obvious choices made during the build, newest last. Each entry: date, decision, reason,
alternatives considered. The "Fixed decisions" in `CLAUDE.md` are not repeated here.

---

## 2026-10-29 — Laravel 13 on PHP 8.4

- **Decision:** Build on Laravel 13 (the latest major) with PHP 8.4, locally, in CI and on the server.
- **Reason:** Laravel 13 supports PHP 8.3–8.5 and gets security fixes until Q1 2028. Laravel 12's
  security fixes end in February 2027, a month after the first school goes live. PHP 8.4 is
  mature enough that the SPEC packages support it.
- **Alternatives:** Laravel 12 on the existing local PHP 8.2.12 (rejected because it reaches end
  of life right after launch). PHP 8.5 (rejected for now because some packages may lag behind).
- **To confirm:** that Stellar Plus's cPanel "Select PHP Version" offers 8.4.

## 2026-10-29 — MySQL 8.0 everywhere

- **Decision:** Use MySQL 8.0 for local development, the `orange_sms_test` database and the CI
  service, to match the server.
- **Reason:** The XAMPP install has MariaDB 10.4. It behaves differently from MySQL 8.0 in places
  that matter here: JSON columns, default collations, and `SELECT ... FOR UPDATE` locking
  (which admission and receipt numbers depend on). Tests should run on the same engine as production.
- **Alternatives:** XAMPP's MariaDB 10.4 (wrong engine, and end of life since 2024).
- **Note:** MySQL 8.0 itself reached end of life in April 2026. Ask Namecheap whether 8.4 LTS
  is available. Moving from 8.0 to 8.4 needs no code changes for this app.

## 2026-10-29 — PHP 8.5 locally, guarded to 8.4

- **Decision:** Local PHP is 8.5.12 (XAMPP). `composer.json` sets `config.platform.php` to
  `8.4.1`, so Composer only installs package versions that run on the server's 8.4. CI will run
  on PHP 8.4, so 8.5-only syntax (for example the pipe operator `|>`) fails there.
- **Reason:** Obed's choice. It keeps the existing XAMPP install and still protects the server.
- **Alternatives:** Install PHP 8.4 locally for an exact match.

## 2026-10-29 — Livewire class components

- **Decision:** Starter kit installed with `--livewire-class-components`. Each component is a PHP
  class in `app/Livewire` plus a Blade view, not a single-file component.
- **Reason:** It matches the `app/Livewire/<Module>/` layout in SPEC section 15, and it separates
  logic from markup the way a Razor code-behind does, which keeps Actions easy to call and test.
- **Alternatives:** The default single-file components, which put PHP and Blade in one file.

## 2026-10-29 — Project created without the installer's MySQL flag

- **Decision:** Ran `laravel new` without `--database=mysql`, then switched `.env` and
  `.env.example` to `mysql` / `orange_sms` by hand. Deleted the generated `database/database.sqlite`.
- **Reason:** With `--database=mysql`, the installer runs migrations straight away. Here those
  would have gone into XAMPP's MariaDB 10.4, the wrong engine. MySQL 8.0 setup is step 4.
- **Alternatives:** None worth the side effects.

## 2026-10-29 — Starter kit extras kept

- **Decision:** Kept what the Livewire starter kit ships: `livewire/flux`, `livewire/blaze`,
  `larastan/larastan` with a `phpstan.neon` at **level 7**, and `.github/workflows/tests.yml`.
- **Reason:** They are part of the official starter kit, not packages we chose. Larastan is
  listed in SPEC section 2 anyway.
- **Note:** The workflow (PHP 8.5, SQLite) is replaced in step 5 by the SPEC section 16 CI
  (PHP 8.4, MySQL 8.0).

## 2026-10-29 — Larastan at level 7, not 5

- **Decision:** Keep the starter kit's `phpstan.neon` at level 7 (Obed's choice).
- **Reason:** The code passes at level 7 already. Staying strict from the start is cheaper than
  raising the level later and fixing a backlog. Level 7 also catches union-type mistakes (it
  found the `env()` bool/string issue in `config/sanctum.php`).
- **Alternatives:** Level 5 as SPEC section 2 suggests.

## 2026-10-29 — Permission teams enabled before the first migration

- **Decision:** `config/permission.php` sets `teams => true` and `team_foreign_key => school_id`
  now (Sprint 0), although the roles work is Sprint 1 step 6.
- **Reason:** The published permission migration reads these settings when it runs, so it adds
  `school_id` to `roles`, `model_has_roles` and `model_has_permissions` from the very first
  `migrate`. Turning teams on later would need an extra migration that alters those tables.
- **Alternatives:** Wait for Sprint 1 and write an alter migration.

## 2026-10-29 — Dedicated local MySQL user

- **Decision:** The app connects as `orange_sms`, which has full rights on `orange_sms` and
  `orange_sms_test` only, not as `root`. The password is random and lives only in `.env`.
  `.env.example` keeps `DB_PASSWORD` empty, and a test checks that it stays empty.
- **Reason:** Least privilege, and the root password never has to be shared or stored in the
  project. It also matches the server, where cPanel gives each app its own user.
- **Alternatives:** Use `root` locally (simpler, but a test or migration bug could touch other
  databases).

## 2026-10-29 — Tests override queue, session, cache and mail

- **Decision:** `phpunit.xml` keeps the starter kit's test overrides: `QUEUE_CONNECTION=sync`,
  `SESSION_DRIVER=array`, `CACHE_STORE=array`, `MAIL_MAILER=array`. Only the database moves
  to MySQL (`orange_sms_test`).
- **Reason:** Tests stay fast and isolated, and `Queue::fake()` / `Mail::fake()` still work. The
  `database` drivers used in production are checked through `.env.example` by
  `tests/Feature/EnvironmentTest.php`.
- **Alternatives:** Run tests on the database drivers too (slower, with no real gain).

## 2026-10-29 — CI shape

- **Decision:** One `tests` job on every push and pull request, with a `mysql:8.0` service and
  PHP 8.4, and Pint, PHPStan and Pest as separate steps. Database credentials come from
  job-level environment variables, which override `.env` (copied from `.env.example`). Action
  versions stay pinned to commit SHAs (from the starter kit), and the kit's
  `.github/dependabot.yml` keeps them up to date weekly.
- **Reason:** Matches SPEC section 16 and the server. Separate steps show at a glance which
  check failed. SHA pinning protects against a tampered action tag.
- **Alternatives:** The starter kit's `composer ci:check` single step (less clear failures).

## 2026-10-29 — Arch tests in their own suite

- **Decision:** `tests/Arch` is a separate `Arch` suite in `phpunit.xml`, so it is not covered by
  `RefreshDatabase` and runs in under a second (`php artisan test --testsuite=Arch`). It starts
  with "no debug calls" and Pest's PHP preset. The `BelongsToSchool` and backed-enum rules
  arrive in Sprint 1 with the code they check.
- **Note:** Pest arch rules only inspect namespaced classes (checked with a probe class).
- **Note:** The starter kit's Fortify classes in `app/Actions/Fortify` use `create()`/`reset()`
  as Fortify requires, not `handle()`. The Sprint 1 Actions rule must exempt them.

## 2026-10-30 — `schools` table shape

- **Decision:** `status` is a `string(20)` column (default `trial`, indexed) cast to
  `SchoolStatus`, not a MySQL `ENUM`. `levels_offered` is JSON cast with
  `AsEnumCollection::of(SchoolLevel::class)`. Colours are two `string(7)` hex columns. `plan` is a
  nullable string until the `plans` table exists (Sprint 4). `paystack_subaccount_code` is nullable
  and unique. `sms_sender_id` is `string(11)` (the SMS sender ID limit). `subdomain` is
  `string(63)` (the DNS label limit) and unique.
- **Reason:** New statuses need no `ALTER TABLE`, and the PHP enum stays the single source of
  truth. Typed casts mean code never compares raw strings.
- **Alternatives:** MySQL `ENUM` columns; colours and plan inside `settings` JSON (harder to
  validate and query).

## 2026-10-30 — All enums are string-backed

- **Decision:** Every enum in `App\Enums` is string-backed, enforced by an arch test.
- **Reason:** Readable values in the database, logs and API responses. A unit test pins each
  enum's stored values, because renaming one would orphan existing rows.
- **Alternatives:** Int-backed enums (smaller, but opaque in data and the API).

## 2026-10-30 — `CurrentSchool` is scoped, and `require()` throws

- **Decision:** `CurrentSchool` is registered with `$this->app->scoped(...)`. Code that must have a
  tenant calls `require()`, which throws `NoCurrentSchool`. `get()` and `id()` return null for
  code that may legitimately run without one (platform/console code).
- **Reason:** The queue worker on the server is one process handling many jobs. A scoped
  binding is reset before each job, so one school's context can never leak into another
  school's job. A test proves this (it fails if the binding is changed to `singleton`).
  Failing loudly is safer than silently running a query without a tenant.
- **Alternatives:** `singleton` (leaks across jobs); a static/global helper (hidden state, hard to
  test); a tenancy package (ruled out in CLAUDE.md).
- **Open:** Queued jobs must carry the school id and restore it when they run. This is added with
  the first tenant-aware job (Sprint 3 import / Sprint 4 billing).

## 2026-10-30 — How the school is resolved (IdentifySchool)

- **Decision:** School routes (web, API and Fortify's auth routes) live in a
  `Route::domain('{school}.'.base_domain)` group with the `school` middleware alias.
  `IdentifySchool` reads the `{school}` route parameter, removes it from the route (so
  controllers and Livewire components never receive it), looks up the school, and:
  - 404 for an unknown subdomain
  - 403 suspended page for a suspended school (JSON on the API)
  - otherwise fills `CurrentSchool`, shares `$currentSchool` with views, and sets
    `URL::defaults(['school' => ...])`
  It is placed before authentication in the middleware priority list. The bare domain only
  serves the landing page.
- **Reason:** Using the route's own domain parameter avoids hand-parsing the Host header, and
  Laravel only matches it for hosts ending in the base domain. `URL::defaults` keeps every
  `route()` call on the right subdomain without passing the school around.
- **Alternatives:** Parsing `$request->getHost()` in a global middleware (runs on every route,
  including the bare domain and Livewire assets).

## 2026-10-30 — Livewire updates re-resolve the school

- **Decision:** `IdentifySchool` is registered with `Livewire::addPersistentMiddleware()`.
- **Reason:** Livewire posts component updates to its own `/livewire-…/update` endpoint, which
  has no domain, so route middleware does not run there. Persistent middleware makes Livewire
  rebuild the original page's request (on the current host) and re-run `IdentifySchool`.
  Checked in the browser: the profile form's update request on Greenhill succeeded.
- **Open:** Livewire's `upload-file` and `preview-file` endpoints are also domain-less. Review
  them when the logo upload is built (Sprint 2).

## 2026-10-30 — Test URLs

- **Decision:** `phpunit.xml` sets `APP_URL=http://localhost`. `TestCase::onSchool()` and the
  `OnSchoolSubdomain` trait send test requests to a school's subdomain. The starter kit's tests
  use the trait. The logout test now expects a redirect to the school's own `/`.
- **Reason:** With `APP_URL=http://localhost:8000` from `.env`, some generated URLs carried
  `:8000` and others did not, so tests depended on the dev server's port.

## Open items noted in Sprint 1 step 3

- Public registration is still open on every school (starter kit). Step 5 decides who may
  create accounts (staff are invited).
- `admin` is not yet a reserved subdomain. Step 7 reserves it for the console (and `www`, `api`).
- Emails use `APP_URL` for the header link, not the school's subdomain. Fix with school-branded
  emails.

## 2026-10-30 — `BelongsToSchool` rules

- **Decision:** The trait adds `SchoolScope` (filters by the current school when one is set) and
  model events:
  - **creating:** fill `school_id` from `CurrentSchool`. No current school and no `school_id` →
    `NoCurrentSchool`. A `school_id` for a different school than the current one →
    `CrossSchoolWrite`. With no current school, an explicit `school_id` is allowed (seeders,
    platform code).
  - **updating:** changing `school_id` → `CrossSchoolWrite`.
  `SchoolScope` lives in `App\Support\Tenancy`, outside `App\Models`, so the arch test only sees
  real models. Platform models are listed in `tests/Arch/TenancyTest.php` (`School`, and `User`
  until step 5).
- **Reason:** SPEC section 4, plus failing loudly on the two ways a tenant leak usually happens
  (writing with the wrong id, moving a row).
- **Known limit:** bulk `query()->update([...])` skips model events, so it could change `school_id`
  on the current school's own rows. The scope still stops it touching other schools' rows (tested).
  Never bulk-update `school_id`.
- **Alternatives:** Throw when querying with no current school (stricter, but breaks console
  commands, seeders and the platform console, which SPEC says see all schools).

## 2026-10-30 — Testing the trait with a temporary-table fixture

- **Decision:** `Tests\Fixtures\Models\TenantNote` uses the trait on a MySQL TEMPORARY table
  created per test, with no secondary indexes. `phpstan.neon` analyses `tests/Fixtures` so the
  trait is type-checked through it.
- **Reason:** No real school-owned model exists yet. `CREATE TEMPORARY TABLE` does not commit
  the test transaction, but Laravel adds indexes with a separate `ALTER TABLE`, which does. That
  made RefreshDatabase re-run `migrate:fresh` before every test (34 s for 13 tests, now 3.6 s).
- **Lesson for later:** anything that commits inside a test (DDL, some locking tests) silently
  turns on per-test re-migration. The Sprint 3 concurrency test for admission numbers will need
  real commits; give it its own approach (DatabaseTruncation or a separate connection).

## 2026-10-30 — Users per school: scoped user provider + membership check

- **Decision:** `users.school_id` is nullable (null = Orange Tree platform user) with a foreign key
  and a unique index on `(school_id, email)`. `school_id` is not mass-assignable.
  `config/auth.php` uses the `school_eloquent` driver (`App\Support\Tenancy\SchoolUserProvider`),
  which overrides `newModelQuery()` so every auth lookup (login, session, remember-me, password
  reset) only finds users of the current school, or only platform users when no school is set.
  `EnsureUserBelongsToSchool` (`school.member`) runs after authentication on every school route
  group (web, API, Fortify) and as Livewire persistent middleware: a session from another school
  is logged out, an API token from another school gets 403.
- **Reason:** One override covers every lookup, instead of patching login, reset and session
  separately. The middleware is needed for Sanctum tokens, which load their user from the token
  without going through the provider. A probe confirmed the tests fail (5 of 15) if the provider
  is switched back to plain `eloquent`.
- **Alternatives:** Fortify `authenticateUsing()` (covers login only, not session or reset);
  `BelongsToSchool` on `User` (cannot express platform users with a null school).

## 2026-10-30 — Public registration and passkeys turned off

- **Decision:** `Features::registration()` and `Features::passkeys()` are commented out in
  `config/fortify.php`. The login page hides "Sign up" and the passkey button; the
  `.well-known/passkey-endpoints` route only exists when passkeys are on. `CreateNewUser` still
  assigns the current school in case registration is ever re-enabled.
- **Reason:** Staff are invited and parents activate by phone (SPEC section 5), so open
  self-registration would let anyone create an account at any school. Passkey login finds the
  user by credential, bypassing the scoped provider.
- **Revisit:** Passkeys can return once their login lookup is school-scoped.

## Known limits recorded in Sprint 1 step 5

- `password_reset_tokens` is keyed by email only. If the same email exists in two schools, a reset
  requested on one replaces the other's pending link. Both still reset the correct account (the
  lookup is scoped). A nuisance, not a leak.
- Platform users' emails are not unique at database level (MySQL allows repeated NULLs in a unique
  index). Step 7 must validate uniqueness among platform users.

## 2026-10-30 — Permission team = current school, via a team resolver

- **Decision:** `config/permission.php` uses `App\Support\Tenancy\CurrentSchoolTeamResolver`,
  which returns `CurrentSchool::id()` (an explicit `setPermissionsTeamId()` overrides it, which
  Spatie's own artisan commands use). `IdentifySchool` does not call `setPermissionsTeamId()`:
  setting `CurrentSchool` is enough. This is how the roadmap's "team id set in IdentifySchool" is met.
- **Reason:** One source of truth. Spatie's registrar is a long-lived singleton, so a team id set
  in middleware would carry into the next queued job, whereas `CurrentSchool` is scoped and reset.
  A probe confirmed 11 tests fail with Spatie's default resolver.
- **Alternatives:** `setPermissionsTeamId()` in `IdentifySchool` (plus remembering to reset it in
  every job and console command).

## 2026-10-30 — Default roles and permissions

- **Decision:** Nine school roles (`RoleKey`) and twenty shared permissions (`PermissionKey`);
  the default table lives in `RoleKey::defaultPermissions()` and was agreed with Obed
  (Sprint 1 step 6 plan). Notable choices: headteacher sees finance but cannot change fees or
  record payments; gate staff only release children; parents only get `portal.children` (which
  children they see comes from guardian links). Proprietor, headteacher, administrator and bursar
  `requiresTwoFactor()`. The two platform roles come with the console guard in step 7.
  `SeedDefaultRoles` adds missing permissions and roles but never changes an existing role's
  permissions, because schools may have edited them.
- **Reason:** SPEC section 5. Re-running the Action must be safe after a school customises roles.
- **Note:** Adding a new default permission later needs a separate, deliberate step to grant it
  to existing schools' roles (re-running SeedDefaultRoles will not).

## 2026-10-30 — Platform users and the console

- **Decision:** Orange Tree staff are `users` rows with `school_id` null and a `platform_role`
  column (`PlatformRoleKey`: `super_admin`, `support`). They sign in on `admin.APP_BASE_DOMAIN`
  with a separate `platform` session guard that reuses the scoped user provider (no current
  school there, so it only finds platform users). Only `super_admin` may create schools
  (`create-schools` gate). The first super admin is created with `php artisan
  platform:create-admin`, which prompts in the terminal so no password passes through chat.
- **Reason:** Spatie role assignments include the team id in their primary key, so a platform
  user (no school) cannot hold a Spatie role. Two fixed roles do not need a role system.
- **Deferred:** support's time-limited, logged "view as" (SPEC section 5) is not in the roadmap
  yet; raise it when the console grows.

## 2026-10-30 — `{school}` never matches a reserved subdomain

- **Decision:** A global route pattern for `{school}` excludes `ReservedSubdomains::ALL`
  (`admin`, `www`, `api`, `mail`, `app`, `staging`, `test`), set in `AppServiceProvider::register()`.
  `CreateSchool` also rejects them.
- **Reason:** Fortify registers its `{school}.domain/login` route before `routes/web.php` loads, so
  `admin.localhost/login` was caught by the school group and returned 404. The pattern must be in
  `register()`: route patterns apply when a route is created, and Fortify creates its routes
  while booting.

## 2026-10-30 — Invitations: signed URL + password fingerprint

- **Decision:** `SchoolInvitation` emails a `URL::temporarySignedRoute` link (7 days) to
  `{school}.domain/invitation/{user}/{fingerprint}`. The fingerprint is an HMAC (app key) of the
  user's current password hash, so the link stops working once a password is set; no table is
  needed. The page checks the user belongs to the current school (route model binding is not
  school-scoped). Accepting sets the password, marks the email verified and signs the user in.
  `CreateSchool` sends the invitation only after its transaction commits.
- **Reason:** Laravel password-reset tokens expire in 60 minutes and share the email-keyed table
  (step 5 limit). Signed URLs also bind the host, so a link cannot be used on another school.
- **Alternatives:** An `invitations` table with tokens (more moving parts for the same result).

## 2026-10-30 — Spatie roles always use the "web" guard

- **Decision:** `User::$guard_name = 'web'`.
- **Reason:** Spatie otherwise uses the active guard. When a console super admin (platform guard)
  created a school, assigning the "administrator" role looked for it on the platform guard and failed.

## 2026-10-30 — Model date types are CarbonImmutable

- **Decision:** `User` and `School` docblocks type dates as `CarbonImmutable`.
- **Reason:** The starter kit calls `Date::use(CarbonImmutable::class)`, so Eloquent returns
  immutable dates; its docblocks said `Illuminate\Support\Carbon`. PHPStan caught the mismatch.

## 2026-10-30 — Activity log: school-aware model, users and roles

- **Decision:** `activity_log.school_id` (nullable, indexed, no foreign key so the trail outlives
  what it describes). `App\Models\Activity` extends Spatie's model: it applies `SchoolScope` and,
  on create, takes the current school or else the subject's `school_id` (so a console change to a
  school's user shows up in that school's log); platform-only events keep null. It is exempt from
  the `BelongsToSchool` arch rule for that reason.
  - **Users** (`LogsActivity`, log "users"): only `name`, `email`, `platform_role`,
    `two_factor_confirmed_at`, dirty values only. A password change is a separate
    `password_changed` entry with no value. Secrets are never logged (tested).
  - **Roles** (log "roles"): `config/permission.php` `events_enabled = true`;
    `App\Listeners\LogRoleChanges` records role assigned/removed and permission granted/revoked,
    with names in `properties`.
  The causer is whoever is signed in on the active guard (school user or platform user).
- **Reason:** CLAUDE.md requires logging permission changes; SPEC section 14 lists the activity log.
- **Note:** Creating a school logs its default permission grants (one entry per role). That is an
  accurate record of who set the school up, so it is kept.
- **Note:** `school_id` and `platform_role` are not mass-assignable on `User`; `update([...])`
  silently ignores them. Set them explicitly (a test tripped over this).

## 2026-10-30 — Required two-factor for money and approval roles

- **Decision:** The starter kit's Fortify two-factor is kept. `EnsureTwoFactorEnabled`
  (`two-factor.required`) sits on the signed-in staff route group (dashboard now, staff screens
  later) and on Livewire's persistent list. If any of the user's roles *in the current school*
  `requiresTwoFactor()` (proprietor, headteacher, administrator, bursar) and two-factor is not
  confirmed, the user is sent to Settings → Security, which shows a permanent "required" notice
  until it is done. Settings, Fortify's two-factor routes and logout are in other route groups,
  so they are never blocked; no allow-list is needed.
- **Reason:** SPEC section 5. Roles are per school, so a bursar elsewhere who teaches here is not
  forced to set it up here (tested).
- **Known gap:** the flash message is used up by the password-confirmation redirect, so the
  "Confirm password" screen does not say why it appeared. The security page notice explains it
  right after. Revisit with the Sprint 2 app shell.
- **Deferred:** two-factor for Orange Tree console users. The console has its own login and would
  need its own challenge. Recommended for super admins before go-live.
- Sprint 4 step 10 ("Staff 2FA if not done in Sprint 1") is therefore already covered.

## 2026-10-30 — Demo seeder

- **Decision:** `DemoSchoolsSeeder` creates Greenhill (Creche, KG, Primary, JHS) and Hillview
  (Primary, JHS, SHS), both active, each with an administrator and a class teacher, plus an
  Orange Tree console super admin. All use the password `password`; credentials are in
  `docs/DEVELOPMENT.md`. It refuses to run in production and can run twice without duplicates.
  It skips the invitation email (sets a known password instead). The starter kit's
  `WithoutModelEvents` was removed from `DatabaseSeeder`.
- **Reason:** Roadmap Sprint 1 step 10. Model events must stay on while seeding:
  `BelongsToSchool` fills `school_id` and the activity log records changes through them.
  The class teachers give a quick sign-in without setting up two-factor.

## 2026-10-30 — Staff shell: theme and navigation

- **Decision:** `App\Support\Branding\SchoolTheme` turns `primary_colour` into Flux's accent CSS
  variables, written as an inline `style` on `<html>` (it beats both the light and `.dark` theme
  rules). Only a strict `#RRGGBB` value is used; anything else keeps the default theme. Text on the
  accent is black or white by WCAG contrast. `App\Support\Navigation\StaffNavigation` is the single
  list of sidebar items (label, icon, route, optional `PermissionKey`, group); an item shows only if
  its route exists and the user `can()` its permission in the current school, so items can be listed
  before their screen is built. The sidebar calls it directly.
- **Reason:** One place to maintain the menu; a page never shows a link the user cannot open.
- **Not a view composer:** planned as one, but `<x-layouts::app.sidebar>` renders under a hashed
  anonymous-component namespace (e.g. `e60dd9d2…::app.sidebar`), so a composer keyed on
  `layouts.app.sidebar` silently never ran (the menu test caught it). Calling the class from the
  layout is simpler and cannot silently break.
- **Reminder:** Tailwind only emits classes it saw at the last build. Run `npm run build` after
  adding classes (noted in docs/DEVELOPMENT.md); the badge was blank until the rebuild.

## 2026-10-30 — School profile, contacts and logos

- **Decision:** `schools` gets `phone` (`+233XXXXXXXXX`), `email` and `address` columns (Obed's
  choice over keeping them in the settings JSON). `App\Support\Phone::normalise()` accepts common
  Ghanaian formats and rejects anything else. `UpdateSchoolProfile` tidies input (trim, lowercase
  email) before validating. `App\Support\Settings\SchoolSettings` wraps `settings` JSON with
  defaults; features add their keys when built. `School` logs profile changes ("schools" log),
  and activity entries about a `School` take that school's id.
- **Logos:** PNG/JPG/WebP up to 1 MB (no SVG: it can carry scripts), stored on the private
  `local` disk at `schools/{id}/branding/logo.{ext}`; the previous file is deleted on replace.
  Served only by `{school}.domain/branding/logo`, which reads the *current* school's logo and
  takes no id or path, so one school cannot request another's file. Public, because the login
  page shows it. Laravel's own `/storage/...` route for the private disk refuses unsigned
  requests (403), and this app never signs logo URLs.
- **Livewire uploads (open item from Sprint 1 closed):** the temporary upload cap is 2 MB.
  I first added `auth:web,platform` to the upload route; a real upload in the browser then
  failed with 401. That route has no school domain, so `IdentifySchool` does not run and the
  school-scoped user provider cannot see school staff. `auth` was removed again. Protection
  rests on Livewire's signed, expiring upload URL (issued only on pages the user could open),
  private temporary storage, and the save Action's permission check and file validation.
- **Lesson:** any domain-less route cannot rely on `auth` for school staff. Keep school
  features inside the `{school}` route group.
- **Test speed:** tests that seed roles for two schools take ~0.9 s each (permission grants are
  activity-logged). Not re-migration (checked). Revisit if the suite becomes a burden.

## 2026-10-30 — Academic years and terms

- **Decision:** `academic_years` and `terms` are school-owned (`BelongsToSchool`). "Exactly one
  current year and term per school" is enforced by the database: `is_current` is stored as
  `true` or NULL (a model mutator turns `false` into NULL) with a unique `(school_id, is_current)`
  index, which allows many NULLs but one `true`. `SetCurrentTerm` clears the old rows, then sets
  the new term and its year, in one transaction with `lockForUpdate()`. A school chooses terms (3)
  or semesters (2) in `SchoolSettings` (`academic_period`, default terms); fixed once it has a year.
  A new year comes with all its terms; dates must sit inside the year, be in order without
  overlap, and each census date must fall inside its term. The first year's first term becomes
  current automatically. The form is prefilled from `App\Support\Academic\DefaultCalendar`
  (Ghanaian calendar, census = term start + 14 days, Obed approved). Year names: "2026/2027".
- **Reason:** SPEC section 6. A database guarantee beats an application check under concurrency.
- **Bugs caught by tests:** `SetCurrentTerm` first used `update(['is_current' => false])`, which
  is silently ignored because `is_current` is not mass-assignable (third time this trap appeared;
  use `forceFill`). `DeleteAcademicYear` trusted a stale model's `is_current`; it now asks the
  database.
- **Isolation tests:** `tests/Feature/Tenancy/IsolationTest.php` holds a dataset of school-owned
  models. Each new model must be added there (invisible, not updatable/deletable from another
  school, stamped with its school).

## 2026-10-30 — Classes and streams; no levels table

- **Decision:** No `levels` table (SPEC section 13 lists one). Levels are the fixed `SchoolLevel`
  enum; a school's offered levels are on `schools.levels_offered`; each class stores its `level`.
  `school_classes` (model `SchoolClass`; `class` is reserved in PHP) and `streams` are school-owned.
  Class names are unique per school (case-insensitive check in the Action, unique index on
  `(school_id, name)`); stream names unique per class and stored upper-case. Every class keeps at
  least one stream, because students are enrolled into a stream. `GenerateDefaultClasses` creates
  the usual Ghanaian classes for the offered levels (Creche; Nursery 1–2; KG 1–2; Primary 1–6;
  JHS 1–3; SHS 1–3), each with stream "A"; re-running only adds missing names. Sequence is
  level × 100 + position, so later classes still sort within their level.
- **Reason:** One source of truth for levels instead of a table that duplicates an enum. Obed
  approved the "Primary 1–6" naming.
- **Later:** from Sprint 3, enrolments will block deleting classes and streams that are in use.

## 2026-10-30 — Subjects and SHS programmes

- **Decision:** One `subjects` row per name per school, with a `levels` list (Obed approved), so
  "English Language" is one subject taught at Primary, JHS and SHS. Codes optional, unique per
  school. `programmes` (SHS only) link subjects through `programme_subject` as core or elective;
  that pivot carries `school_id` and is a `BelongsToSchool` pivot model. Preset GES subjects and
  six SHS programmes (approved lists in `App\Support\Academic\DefaultSubjects`) are safe to re-run.
  Programmes have no sidebar item; the Subjects screen links to them for SHS schools, and the
  page returns 404 otherwise.
- **Not verified in the browser** (usage limit): the Subjects and Programmes screens are covered
  by Livewire tests only so far.

## 2026-10-30 — Class–subject mapping

- **Decision:** `class_subject` (pivot model `ClassSubject`, `BelongsToSchool`) links a class to
  the subjects it takes. A subject may only be linked to a class at a level the subject is taught
  at. `ApplyDefaultClassSubjects` gives every class all its level's subjects (only adds).
  `SetClassSubjects` replaces one class's list and logs what was added and removed. SHS classes
  list every subject offered there (core and electives); which electives a *student* takes comes
  with their programme (Sprint 3 enrolment).
- **Later:** recorded scores (Sprint 5) must block removing a subject from a class.
- **Not checked in the browser:** covered by Livewire tests (the browser pane was not drawing
  reliably this session).

## 2026-10-30 — Setup wizard and "ready for students"

- **Decision:** `App\Support\Setup\SetupProgress` computes each `SetupStep` (profile: levels and a
  phone; academic year: a current term; classes; subjects; class subjects: every class has one).
  A step is open once all earlier steps are done. The wizard (`/setup`, "Setup checklist" in the
  sidebar) links each step to the screen already built for it and offers the same quick Actions
  (only for open steps). Completion is recorded once in `SchoolSettings` (`setup_completed_at`).
  Administrators see a dashboard banner until setup is complete; nobody is force-redirected.
  `EnsureSchoolReadyForStudents` (`school.ready`) needs a current term and a class; it redirects
  to the wizard (JSON 409 for APIs) and is applied to student routes from Sprint 3.
- **Reason:** Roadmap Sprint 2 step 7. One class decides "done" for the wizard, the banner and the
  middleware, so they cannot disagree.
- **Verified:** a test takes a brand-new school (created via the console Action) to complete
  setup using only the Actions; the browser showed the banner and correct step states on Hillview.

## 2026-10-30 — Permission checks enforced by tests

- **Decision:** `tests/Feature/Security/RouteGuardsTest.php` reads the route table: every signed-in
  school route must have a `can:` check unless it is on a short allow-list of things every staff
  member may use (dashboard, own account settings, two-factor setup, password confirmation,
  logout, `api/user`). Every school route must run `IdentifySchool` and `EnsureUserBelongsToSchool`;
  every console route except its login needs the platform guard. `SettingsAccessTest` builds the
  list of `can:settings.manage` screens from the routes and checks each one per role (six roles
  and a member without roles refused; proprietor, headteacher, administrator allowed; another
  school's administrator sent to login). Livewire keeps re-running `Authorize` on updates.
- **Reason:** Sprint 2 "teacher refused on settings (tested)", and future screens are covered
  without anyone remembering to add a test. A probe (removing the group's `can:`) made the guard
  test fail and list all eight settings routes.
- **Found:** no unguarded routes; nothing needed fixing.
- **Open:** whether parents may open the staff dashboard at all is decided with the parent app
  (Sprint 4).

## 2026-10-30 — Staging and the scheduled queue worker

- **Decision:** `routes/console.php` schedules `queue:work --stop-when-empty --max-time=50` every
  minute with `withoutOverlapping()` (SPEC section 3), driven by one cron `schedule:run` entry.
  `docs/DEPLOYMENT.md` is a hand-run staging checklist (Cloudflare wildcard + Origin cert + Full
  strict, cPanel PHP 8.4 and MySQL 8, deploy key and `git clone` into `~/app`, staging `.env`
  with test services only, first run, cron, smoke test, manual update steps).
- **Open:** front-end assets are built locally and uploaded (`public/build` is not in Git and the
  server has no Node). Automating this from CI is a follow-up (with the release script in Pilot
  preparation).

## 2026-10-30 — Staff, role granting and assignments

- **Decision:** `staff` (soft deletes) with optional `user_id`: staff with an email get a login,
  roles and the Sprint 1 invitation; without one they are records only (Obed's choice). Adding an
  email later gives them a login. `users.deactivated_at`: the school-scoped user provider skips
  deactivated users, so leavers cannot sign in and an open session ends on the next request.
  `MarkStaffLeft` deactivates the login and removes their assignments (record kept).
  `teaching_assignments` (one teacher per subject per stream per year, Obed's choice) and
  `class_teacher_assignments` (one per stream per year); a teacher can only be assigned to a
  subject the stream's class takes, and only active staff. Index names are given explicitly
  because MySQL limits them to 64 characters.
- **Role granting (changed with Obed during the step):** the strict "only roles whose permissions
  you hold" rule meant administrators could not give teacher roles (they lack attendance.take,
  grades.enter, pickup.release). Now only **sensitive** permissions must be held by the granter
  (`PermissionKey::isSensitive()`: settings, roles, staff, locked-attendance edits, grades
  approval, fees, payments, finance view, pickup restrictions, audit). So administrators can set
  up teachers, but cannot make anyone bursar. Never the Parent role; you cannot remove your own
  proprietor/administrator role.
- **Gotchas found:** `stream()` is a method on Livewire's base component (renamed to
  `selectedStream`); a new `Staff` model did not know its DB default status until
  `$attributes = ['status' => 'active']` was added.

## 2026-10-30 — Students and admission numbers

- **Decision:** `students` (soft deletes, unique `(school_id, admission_number)`) and
  `admission_sequences` (one counter per school and scope). Format per school in SchoolSettings:
  `admission_prefix` (default: initials of the school name) and `admission_number_format`
  (default `{PREFIX}/{YYYY}/{SEQ:4}`; tokens {PREFIX}, {YYYY}, {YY}, {SEQ:n}). With the year in the
  format, numbering restarts each year (scope = year), otherwise one sequence ("all").
  A typed-in number is kept if unique (also against deleted students); the generator skips numbers
  already in use. `GenerateAdmissionNumber` locks the counter row (`SELECT … FOR UPDATE`) inside
  the transaction that saves the student; the unique index is the safety net.
- **Concurrency bug found by the test:** two first-ever admissions in a scope both ran
  `INSERT IGNORE` on the counter and then `FOR UPDATE`, and MySQL killed one with a deadlock.
  Fix: select-for-update first, insert only when missing, and `DB::transaction(..., attempts: 5)`
  in `AdmitStudent` and the generator so MySQL deadlocks are retried. The worker script now exits
  non-zero on failure (it first printed the error and exited 0, which hid the crash).
- **Test design:** `tests/Concurrency` is its own suite outside `tests/Feature` (no rolled-back
  transaction): 5 real PHP processes admit 20 students each with real commits, expecting exactly
  0001–0100. Without the lock the test fails with a duplicate (verified). It cleans up its rows.
- **Screen:** Students (`students.view`; admit/edit with `students.manage`) behind `school.ready`.
  The add/edit modal is only rendered for users who can manage students.

## 2026-10-30 — Enrolments

- **Decision:** `enrolments` (school-owned): student, academic year, stream, optional programme
  (required for SHS streams, refused for others), `starts_on`/`ends_on`, `status`
  (`EnrolmentStatus`), reason, and `is_current` (true/NULL with a unique `(student_id, is_current)`
  index, as for terms). History is never overwritten: `App\Actions\Students\Enrolments::end()`
  closes the current enrolment, then `start()` opens the next. Admission now needs a stream and
  enrols into the current year (the admission date must fall inside it). `MoveStudent` (same
  year), `PromoteStudents` (promote / repeat same class / graduate, into a year that starts after
  the current one ends, new enrolment on that year's first day), `WithdrawStudent` (withdrawn,
  transferred to another school, graduated). Foreign keys restrict deletes; `DeleteClass`,
  `DeleteStream` and `DeleteAcademicYear` refuse anything with enrolments (promised in Sprint 2).
- **Screens:** the Students list shows the current class; the student page shows the history and
  (with `students.manage`) move / leaving; Promotion defaults each student to the first stream of
  the next class, or graduation from the last class.
- **Note:** tests that admit students must now set up a current year and classes; the concurrency
  test creates them with real commits and cleans them up.

## 2026-10-30 — Parent accounts are per school (Obed's decision)

- **Decision:** A guardian record (and later their parent-app login) belongs to one school. A
  parent with children at two Orange Tree schools has two separate accounts, possibly with the
  same phone number, and signs in on each school's subdomain.
- **Reason:** It fits the fixed decisions (parent PWA at `/parent` on each school's subdomain,
  sessions and tokens bound to one school, `EnsureUserBelongsToSchool`) and keeps each school in
  control of its own data under Act 843 (no school can change a parent's details at another).
- **Rejected:** one platform-level parent account across schools (would need a central parent
  domain, cross-school token rules and shared ownership of the parent's details).
- **Possible later:** a "switch school" convenience that links accounts with the same phone.

## 2026-10-30 — Guardian rules (Sprint 3 step 4)

- **One guardian per phone per school.** `unique (school_id, phone)`; the check also counts
  soft-deleted guardians, so an archived record is never duplicated (it will be restored instead
  when deleting guardians is built). Siblings share one guardian record. *Rejected:* matching on
  name too (names vary in spelling far more than phone numbers do).
- **Relationship, access level, primary contact and pickup belong to the link, not the guardian.**
  A father can have full access for one child and limited for another (e.g. a step-child).
  Access levels: full, limited (attendance and notices only), none (contact only). They are
  enforced in the parent API from Sprint 4.
- **`can_pick_up` defaults to yes** for guardians. Spec section 11 adds separately registered
  pickup persons later; this flag lets a school mark a guardian who must not collect a child
  (logged, like all pickup changes).
- **A child always keeps one guardian and exactly one primary contact.** The first guardian
  becomes primary; removing the primary passes it to the next oldest link. The is_primary
  column uses the true-or-NULL unique-index pattern, like `is_current`.
- **Links are saved as models, never `attach()`/`detach()`**, so BelongsToSchool fills school_id
  and the activity log records every change.
- **Deferred:** guardian ID numbers with encrypted casts (SPEC §9) until a screen needs them;
  deleting/archiving a guardian record.

## 2026-10-30 — Student import (Sprint 3 step 5)

- **A file with any error is refused whole (Obed's choice).** The dry run lists every problem
  by row and column; nothing is imported until the file is clean, so a school never ends up
  with half a class. *Rejected:* importing good rows and skipping bad ones.
- **The file is checked again when Import is clicked**, not trusted from the preview, and the
  upload is deleted once its rows are stored (`student_import_rows`), so pupils' data does not
  sit in a file on the server.
- **Rows are stored, then queued 100 per job without `Bus::batch`.** Each row is imported in
  its own transaction and only while `pending`, so a retried job never admits twice; the last
  job to find no pending rows marks the import finished. Progress is counted from the rows.
  *Rejected:* batches (extra moving parts; progress from rows is enough and survives retries).
- **A row that breaks between preview and import fails alone** (e.g. its admission number was
  typed in by hand meanwhile); the reason is shown and the rest continue.
- **Jobs carry the school id and run through `RunInSchool` job middleware**, which wraps the
  job in `CurrentSchool::runFor()`. Every school job implements `SchoolJob`; BelongsToSchool then
  scopes and guards everything inside the job, as in a request.
- **Guardians in the file:** at least one per student; a phone already on file (or earlier in
  the file) is linked, not an error; the same new phone with two different names is an error.
- **Accepted spellings:** Excel date cells, `YYYY-MM-DD` and `DD/MM/YYYY`; phone numbers Excel
  turned into numbers (`244123456`); `JHS 1A`/`jhs1a`, and a single-stream class without its
  letter; gender `F`/`M`; relationships by value or label.
- **Speed:** 600 rows import in about 20 s locally (≈3.5 s per 100-row job); the job timeout is
  45 s inside the worker's 50 s run. Re-measure on the server before the pilot.
- **Only `.xlsx`.** One format to support and test; CSV loses leading zeros and dates.
- **`AdmitStudent::prepare()`** holds every admission check without saving, so the dry run
  cannot drift from real admission rules.

## 2026-10-30 — Attendance register (Sprint 3 step 6)

- **One register a day, in the morning (Obed's choice).** Latecomers are marked Late.
  `attendance_sessions` is unique per (school, stream, date). *Rejected:* morning and afternoon
  registers (twice the teacher's work; can be added later as a session "period" column).
- **Statuses:** present, late, absent, excused. Late counts as in school.
- **Who takes it:** the stream's class teacher for the current year (`class_teacher_assignments`
  via their staff record), or anyone with `attendance.edit_locked` (heads, administrators). Other
  teachers are refused even though their role has `attendance.take`.
- **Which days:** today or earlier, Monday to Friday, within the current term. *Deferred:*
  holidays calendar and Saturday schools (a school setting later).
- **Who is on it:** students enrolled in the stream that day. A student moved on day D is on the
  new stream's register from D; a leaver is still on the register on their last day.
- **Lock time** is a school setting (default 10:00, `schools.settings.attendance_lock_time`).
  Ghana is on UTC all year, the same as `APP_TIMEZONE`, so no conversion. Before it the class
  teacher may correct freely; after it only `attendance.edit_locked` may change marks, with a
  reason.
- **Logging:** only changes after the lock are logged, one activity entry per changed mark (old,
  new, reason, who). Logging every morning's marks (≈600 rows a day per school) would flood the
  activity log with nothing worth auditing.
- **Concurrent saves** of the same register lock the stream row first, so they run one after
  the other; the unique index is the safety net.

## 2026-10-30 — Absence notification (Sprint 3 step 7)

- **Notices go out at the lock time, not on save.** A command (`attendance:notify-absences`,
  every weekday minute from the scheduler) notifies each school once its registers lock, so a
  teacher's corrections before then never reach parents. An absence an administrator marks
  after the lock is notified when they save. *Rejected:* notifying on save (false alarms from
  mistakes fixed minutes later).
- **Once per student per day**, recorded in `attendance_records.absence_notified_at`. A student
  with no guardian to tell stays unstamped, so a guardian added later that day still hears.
  Only Absent notifies; Late and Excused do not. Earlier days are never notified.
- **Recipients:** every linked guardian except access level "none" (contact only).
- **Notifications are stored against the guardian** (Guardian is Notifiable), not a user, so
  the parent app can show them from activation even though most guardians have no login yet.
  The `notifications` table has `school_id`; `App\Models\Notification` extends Laravel's
  `DatabaseNotification` with `BelongsToSchool`.
- **"Log for now":** `LogChannel` writes the message SMS would carry, with the phone, to
  `storage/logs/notifications.log`. Sprint 4 step 5 replaces it with the SMS channel.
- **Deferred:** a correction notice when an absence is reversed after notifying; a school
  setting to switch notices off; web push and SMS (Sprint 4).

## 2026-10-30 — Search, class lists and class-list PDF (Sprint 3 step 8)

- **Student search matches each word**, so "ama mensah" finds Ama Mensah. Phone-shaped input
  (3+ digits and nothing else) also finds students through any guardian's phone or alternative
  phone, so the front desk can find a child from a parent's number. Digits inside admission
  numbers do not count as a phone.
- **The student list shows Active students by default**; "All" shows every status. Filters
  (class, status, gender) live in the URL so a filtered list can be bookmarked.
- **Class lists use the register's rule** (`AttendanceRules::enrolmentsOn`) for who is in a
  stream on a day, so the list and the register never disagree. Anyone with `students.view`
  may open any stream's list; a class teacher starts on their own.
- **PDF:** dompdf with a plain Blade template and inline CSS 2.1 (dompdf has no flexbox or
  Tailwind). The private logo is embedded as a data URI because `enable_remote` stays off.
  **Font subsetting turned on** in `config/dompdf.php`: without it, every PDF embeds the whole
  DejaVu font (~1.1 MB for a one-page list).
- **Guardian phones are shown as stored** (+233…). *Deferred:* a local display format (024…).

## 2026-10-30 — Demo seeder and list-page speed (Sprint 3 step 9)

- **Demo data goes through the Actions** (AdmitStudent, AddGuardian, LinkGuardian, setup
  Actions), so it obeys the real rules: admission numbers, enrolments, one primary contact,
  activity log. Cost: about 80 s for 1,200 students locally. *Rejected:* bulk inserts (fast but
  could drift from the rules and skip the log).
- **Deterministic:** each school has its own seeded `Random\Randomizer` (Mt19937 seeded with the
  subdomain), separate from PHP's global random state, so names and phones are the same on
  every run. Ghanaian first names (including day names), surnames and mobile prefixes.
- **Families:** about one in three families have two or three children in the school and share
  guardian records. About 60% of children have both parents listed; some aunts/uncles are
  "contact only".
- **Size from config** (`app.demo_students_per_school`, env `DEMO_STUDENTS_PER_SCHOOL`, default
  600; phpunit.xml uses 24). Student seeding is skipped for a school that already has students.
- **Speed check, 600 students per school (EXPLAIN):** the student list walks the existing
  (school, status, last name, first name) index in order; class lists use the stream index and
  sort about 50 rows; guardian phone lookup uses the unique index. Word searches (`%word%`) scan
  the school's rows, which is fine at this size. **No new indexes were needed.** *Revisit:*
  full-text search if a school passes a few thousand students.
- **N+1 guard:** `tests/Feature/Performance/ListPagesTest.php` requires every list page to run
  the same number of queries for 10 and 20 students (after a warm-up request that fills the
  permission cache).

## 2026-10-30 — Fee setup, part A (Sprint 4 step 1)

- **`Money` value object now, not in step 3.** Fee structures store amounts, so the minimal
  version (`App\Support\Money\Money` + `App\Casts\MoneyCast`) came forward from step 3. Whole
  pesewas in `unsignedBigInteger` columns; typed input like "1,250.50" or "GH₵80" is parsed with
  a regex, never through floats. JSON and the activity log see the pesewa integer.
- **Residence lives on the student** (`students.residence`, day by default, logged). A student
  can change between terms without a new enrolment; bills (step 2) will record the residence they
  were billed at. *Rejected:* on the enrolment (a mid-year change would need a new enrolment).
- **Boarding is a school setting** (`offers_boarding`, School profile, default off). Off hides the
  Boarding column and the residence switch; it cannot be turned off while anyone is a boarder.
- **Fee structures are per term** × class × residence (unique), because first term usually
  carries extras. "Copy from <previous term>" fills a new term in one click, leaving classes that
  already have a structure untouched and skipping archived items.
- **Fee items are archived, never deleted**, so structures and future bills keep their names. An
  archived item may stay on a structure it is already on but cannot be added to another.
- **Optional items are opt-in per student** and stay on until removed. The amount comes from the
  student's fee structure. An item cannot be made compulsory while students take it.
- **Permissions:** fee screens need `finance.view` (route); changes need `fees.manage` (checked
  in each component), so the headteacher sees fees read-only. Every change is in the activity
  log under `fees` (items, structures, lines, student options) or `students` (residence).
- **Amounts:** more than GH₵0 and at most GH₵1,000,000 per line, at most two decimal places.

## 2026-10-30 — Fee setup, part B: discounts, scholarships, instalment plans (Sprint 4 step 1)

- **Stored now, applied in step 2.** This part only records who gets what; `GenerateTermBills`
  turns it into bill lines and due dates.
- **Percentages are basis points** (`App\Support\Money\Percent`: 1250 = 12.5%), parsed from text
  like money, so no floats anywhere in fees. Discounts and scholarships take a percentage
  (0.01–100%) or a fixed amount, off the whole bill or off chosen fee items.
- **Discount kinds:** sibling (automatic: billing gives it to the 2nd and later children who share
  a guardian, ordered by admission date; never given by hand; only one in use), staff child and
  custom (given on the student's page). A discount given by hand cannot become the sibling kind.
- **Scholarships share `student_discounts`** with hand-given discounts: `discount_id` NULL means a
  scholarship with its own name, optional sponsor, size, items and optional last term. One table
  keeps billing simple (every reduction for a student is one query). The unique index
  (school, student, discount_id) still stops a discount being given twice, while NULLs let a
  student hold several scholarships.
- **Instalment plans are per term:** 1–6 steps, due dates inside the term and strictly in order,
  shares adding up to exactly 100%. One default plan per term (true-or-NULL unique index, as with
  `is_current`); a term's first plan starts as the default. Students follow the default unless
  given another; **with no plans, the whole bill is due on the first day of term.** A plan with
  students on it cannot be deleted.
- **Stacking** (how a sibling discount, a staff-child discount and a scholarship combine on one
  bill) is decided in step 2, where it can be tested against real bills.
- Every change is logged under `fees`.

## 2026-10-30 — Term billing (Sprint 4 step 2)

- **Reductions stack, each on the full price** (Obed's choice). Order: sibling discount,
  hand-given discounts (by name), scholarships (by name). A percentage is worked out on each
  covered line's full price; a fixed amount is taken line by line. Nothing takes a line below
  zero, so a bill can reach GH₵0 but never go negative; later reductions get only what is left.
  Each reduction is its own negative bill line. *Rejected:* only the largest reduction.
- **Rounding:** percentages round to the nearest pesewa, half up (`BillStudent::percentOf`).
  Instalments round the same way and the last one takes the remainder, so they always add up
  to the net exactly.
- **A bill holds this term's charges only.** `arrears` is the ledger balance just before the bill,
  printed for information; "total payable" is arrears + net. Arrears are never charged twice
  because the balance always comes from the ledger.
- **`ledger_entries` came forward from step 3** (one change of order, agreed): issuing a bill
  writes one debit (none for a GH₵0 bill). The table has no `updated_at`; `LedgerEntry` throws on
  any update or delete. Payments, adjustments and reversals arrive in step 3.
- **One bill per student per term** (unique index), issued under a lock on the student row; a
  second attempt gets the existing bill back. Running billing again bills only students without
  a bill, so late admissions are billed by simply running it again.
- **Sibling order:** children sharing any guardian, by admission date then id. Only active,
  currently enrolled siblings count, so when the eldest leaves the next child pays full price.
- **Students who cannot be billed are skipped with a reason** (no structure for their class and
  residence, not enrolled this year, nothing to charge, already billed by someone else) and
  listed on the run. A run is finished when billed + skipped = students in it; the student list
  is taken once, inside the transaction that creates the run.
- **Only the current academic year's terms** can be billed. Bills are never edited; mistakes
  are corrected with ledger adjustments (step 3).
- **Logging:** the run is logged (started, finished with counts and total), not each bill: the
  bill, its lines and its ledger entry are the record. Same reasoning as attendance.
- **Preview is an estimate** (compulsory items × students per class, before discounts and optional
  items), so it stays fast for 600 students on shared hosting.
- The generic isolation test now touches `created_at` for models without `updated_at`.

## 2026-10-30 — Payments and receipts (Sprint 4 step 3)

- **Receipt numbers:** `{PREFIX}/R/{year}/{00001}`, the prefix admission numbers use, counted per
  school and per **year of issue** in `receipt_sequences` under a row lock (as admission numbers).
  Never reused: a reversed payment keeps its number.
- **Payments go to the student's account** (ledger balance), not to one bill. Overpaying is
  allowed (the screen warns); the credit shows as negative arrears on the next bill.
- **Methods:** cash, bank deposit, mobile money (Paystack is step 4). Bank and MoMo need a
  reference (spaces removed, upper-cased), unique per school and method, and proof (JPG, PNG or
  PDF up to 5 MB, private disk). Cash needs neither. If saving fails, the uploaded proof is
  deleted again.
- **Payment date:** today or up to 30 days back, never in the future (late-reported deposits).
- **Never edit, never delete.** `Payment` throws on any change other than the reversal columns
  and on delete. A mistake is reversed: a `reversal` ledger entry for the amount, the payment
  marked with who, when and why; the receipt reprints with a REVERSED stamp.
- **Adjustments:** a manual charge or credit with a reason (`adjustment` ledger entry), for
  things like a uniform added or fees waived. Logged under `payments`.
- **Permissions:** recording needs `payments.record`; reversing and adjusting need `fees.manage`,
  so a clerk can record without being able to undo. Payments and receipts are visible with
  `finance.view` or `payments.record` (Gate `view-payments`). `NavItem` now accepts a Gate
  ability name as well as a permission.
- **Guardians are told** (`PaymentReceived`: in-app plus the log stand-in for SMS) with the new
  balance; "contact only" guardians are skipped, as with absences.
- **Amount in words** on receipts is our own small class (`AmountInWords`, British "and"), no
  package.

## 2026-10-30 — Paystack (Sprint 4 step 4)

- **Test keys only.** `.env.example` has empty `PAYSTACK_*` lines. Every test fakes HTTP and calls
  `Http::preventStrayRequests()`, so nothing reaches Paystack from the suite. Live keys go only on
  production, set by Obed.
- **Webhook stores, then queues.** `POST /webhooks/paystack` (main domain, CSRF off for
  `webhooks/*`) checks `x-paystack-signature` (HMAC-SHA512 of the raw body), stores the event
  under a unique key (`event:data.id`) and answers 200 at once; `ProcessPaystackEvent` (cron
  queue) does the rest within a minute. A repeated delivery is stored and queued once.
  *Rejected:* doing the verify call inside the webhook request (timeouts on shared hosting).
- **Never trust the webhook alone.** `SettlePaystackTransaction` always calls Paystack's verify
  endpoint and records the payment only when it says success, in GHS, for exactly the expected
  total. Otherwise: failed (no money taken) or flagged "needs attention" (nothing recorded).
  It is the only way a Paystack payment is recorded; staff cannot record one by hand.
- **The school comes from our reference** (`OT{school id}-{ULID}`, unique across schools), never
  from metadata in the event. `ProcessPaystackEvent` is platform code: it finds the transaction
  without the school scope (commented), then works inside that school.
- **Paystack payments reuse `RecordPayment`** with method `paystack`, no user (recorded_by null),
  the Paystack reference, and a note when the parent paid the charge. Receipt numbers, ledger,
  guardian notice and logging are therefore identical to cash payments.
- **Charge:** schools absorb it by default; "parents pay it" grosses the amount up so the school
  receives the full fee: total = amount / (1 − rate), rounded up to the pesewa. Rate in config
  (`PAYSTACK_CHARGE_BASIS_POINTS`, default 195 = 1.95%). The subaccount bears the charge in
  both cases (`bearer: subaccount`).
- **Email for Paystack:** the payer's or primary guardian's email if valid, else
  `{phone digits}@{subdomain}.{base domain}` (Paystack only needs a valid-looking address).
- **Subaccounts from the console** (super admin): bank or MoMo provider from Paystack's list
  (cached a day), account checked with `/bank/resolve`, `percentage_charge` 0 (Orange Tree never
  holds school money). Changing a connected account is deferred (done in Paystack's dashboard
  for now).
- **Nightly `paystack:reconcile`** (02:00): re-verifies pending and paid transactions from the last
  3 days per connected school; records missed successes, flags anything that no longer matches.
  Flags show on Fees → Payments; nothing is reversed automatically.
- **Return page** `/pay/return` on the school's subdomain verifies immediately (the webhook may be
  later) and tells the parent the outcome. Staff can create a payment link on the student page
  (useful before the parent app exists).
- `PaystackEvent` is a platform model (no `school_id`), listed in the architecture test.

## 2026-10-30 — SMS through Arkesel (Sprint 4 step 5)

- **Provider: Arkesel** (Obed's choice), API v2 `POST /api/v2/sms/send` with the `api-key` header;
  numbers sent as `233…` without the plus. Behind our `SmsGateway` interface, so another provider
  is one class. **The `log` driver is the default** (local, tests, staging); `SMS_DRIVER=arkesel`
  only on production, set by Obed. Tests fake HTTP and block stray requests.
- **Credit in SMS units** (one unit = one segment), sold by Orange Tree outside the app; the console
  records top-ups with a note. `message_credit_ledger` is append-only (top_up +, message −,
  refund +). The SPEC lists it as a platform table; it has `school_id` and the school scope so a
  school sees only its own balance, and Orange Tree reads it through `runFor`.
- **Never send on credit.** `QueueSms` locks the school row, checks the balance and takes the
  units in one transaction, so concurrent messages cannot overdraw. Too few units: the SMS is
  kept as "not sent" (nothing taken); the in-app notice still goes.
- **Each SMS is a queued job** (`SendSms`, 3 tries at 0, 1 and 5 minutes). After the last try
  the units are returned once (`FailSms`). A sent message is never sent again.
- **Segments:** GSM-7 160/153 (extension characters count twice), otherwise UCS-2 70/67. The
  payment SMS writes "GHS" instead of "₵", because one "₵" makes the whole SMS Unicode and
  roughly doubles the cost.
- **Each notice is opt-in per school** (School profile → SMS: absence, payment); none by default.
  In-app notices always go. `SmsChannel` replaced the temporary `LogChannel`.
- **Low-credit warning:** finance staff (`fees.manage`) get one in-app warning when credit falls
  below the school's threshold (default 100 units); it re-arms once credit is back above it.
  `User::notifications()` now uses the school-owned `Notification` model, like guardians.
- **Sender ID per school**, set in the console once Arkesel approves it (3–11 letters, digits or
  spaces); until then `SMS_DEFAULT_SENDER` (OrangeTree).
- **Deferred:** delivery reports from Arkesel (we record "sent" when Arkesel accepts the message),
  and sending to a guardian's alternative phone.

## 2026-10-30 — Parent app sign-in (Sprint 4 step 6, part A)

- **Parent logins are rows in `users`** (Obed's choice), with the Parent role and
  `guardians.user_id` pointing to them. `users.phone` is new (unique per school, like the email)
  and `users.email` is now nullable: parents have a phone and no email.
- **One code flow for activation and forgotten passwords.** `POST /api/v1/auth/otp` texts a code;
  `POST /api/v1/auth/set-password` (phone, code, password twice) creates the login on first use,
  or sets a new password later. This replaced separate "activate" and "reset" endpoints from the
  plan: with one flow the API never says whether a number is already activated.
- **The API never reveals who is registered.** "Send code" gives the same answer for any number.
  The no-credit message and the 60-second wait apply to every number; a number with no guardian
  (or only contact-only links) simply gets no text. "No access to the parent app" is only said
  after a right code or password.
- **Codes:** 6 digits, only a hash stored (`parent_otps`, school-owned), 10 minutes, 5 wrong tries,
  only the newest works, each works once.
- **Codes are paid from the school's SMS credit** (Obed's choice) and always sent, whatever the
  school chose under School profile → SMS. They go through the same queued `SendSms`, so a code
  can take up to a minute on shared hosting (cron). **Staff never see a code:** Fees → Messages
  shows it as `******`, and the stored message has the code removed once sent or failed.
- **Tokens:** one Sanctum token per device with the `parent` ability, ending 90 days after it was
  issued (Obed's choice). Signing out ends that device's token; setting a new password ends all.
  Expired rows are pruned nightly (`sanctum:prune-expired`). Parent routes need a bearer token
  with the `parent` ability and a linked guardian (`parent` middleware), plus `portal.children`
  (the Parent role's permission), so a school can switch the app off by editing the role.
- **Rate limits** (per school host): codes 3 per phone per 10 minutes and 10 per IP an hour;
  code checks 5 per phone a minute; logins 5 per phone and IP a minute. Phones are normalised
  first, so "024…" and "+233 24…" count as one number.
- **Parent-only users are refused on the staff login** (settles the open item from Sprint 2).
  Staff who are also parents still sign in.
- **Switched-off users lose their tokens too:** `EnsureUserBelongsToSchool` now refuses a token
  whose user is deactivated (401), since Sanctum loads token users without the scoped provider.
- **Moved to step 8 (Obed's OK):** `GET /api/v1/announcements`, built with its table.

## 2026-10-31 — Parent API data (Sprint 4 step 6, part B)

- **Endpoints** (all need a parent token): `GET children`, `GET children/{id}`,
  `GET children/{id}/attendance?month=YYYY-MM`, `GET children/{id}/bills`,
  `GET children/{id}/statement`, `POST children/{id}/payments` (amount),
  `GET notifications`, `POST notifications/{id}/read`, `POST notifications/read-all`.
  Money is sent as `{pesewas, display}`.
- **A child is only reached through the guardian's own link** (`FindParentChild`). Another
  family's child, a contact-only child, or a deleted child answers **404, not 403**, so the API
  never confirms that a child exists. Bills, statement and payments need full access: limited
  gets **403** (the parent can see the child, just not the fees).
- **What limited access means, now applied everywhere:** attendance and notices, but no amounts.
  The children list sends `balance: null` for them, the notifications list leaves out payment
  notices for them, and **`RecordPayment` now sends payment notices (in-app and SMS) only to
  full-access guardians.** Before this, limited guardians got the payment notice with the balance
  (Sprint 4 step 3); that contradicted the access level's meaning.
- **Teachers' attendance notes are not sent to parents**: they are written for staff.
- **Notifications are filtered at the database**: the guardian's own, about a child they can
  still see. Marking read works on the same filter, so another guardian's notice is a 404.
- **Paying:** `StartParentPayment` calls the existing `InitialisePaystackPayment` with the
  guardian as payer and the parent's login as `initiated_by`; Paystack returns them to the
  school's `/pay/return` page. Limited to 10 starts a minute per parent.
- **The statement moved into an Action** (`BuildStatement`) so the staff fees panel and the API
  show the same lines.
- **Children list is a fixed number of queries** (9) however many children the parent has.

## 2026-10-31 — Parent PWA (Sprint 4 step 7)

- **npm packages (Obed's OK):** `vue` 3.5, `@vitejs/plugin-vue` 6 and `vue-router` 5. No Pinia,
  Axios or PWA plugin: Vue's `reactive()` holds the little shared state, and `api.js` wraps
  `fetch`. **No JS test runner yet** (Obed's choice); Pest covers the Laravel side and the screens
  were clicked through at phone size.
- **One page, hash URLs** (`/parent#/children/5`): Laravel serves only `/parent`, so every screen
  works from the one cached page, offline too, with no catch-all route.
- **Hand-written service worker** (`resources/js/parent/sw.js`, served by Laravel with a
  `VERSION` from the build manifest). It caches the app page and the built files only. **API
  answers are never cached** (Obed's choice), so a shared or lost phone holds no children, fees or
  notices; offline shows "You're offline" over the cached app. Signing out clears the token and
  the cache.
- **Scope is `/parent`, not `/parent/`.** The browser check found that a `/parent/` scope leaves
  out the app page itself (`/parent`), so the worker never controlled it and the manifest's start
  page was outside its own scope. The worker is served with `Service-Worker-Allowed: /parent`.
- **Per-school manifest and icons:** the school's name and colour; icons are its initials drawn
  with GD (DejaVu Sans Bold from dompdf), because logos are private files. 192 and 512 px,
  "any maskable".
- **The token lives in `localStorage`.** Simple and survives app restarts. The risk is script
  injection on the page, so the app shows only text from our own API through Vue's escaping
  (no `v-html`).
- **Unread badge:** polled every 60 seconds while the app is on screen, and on returning to it.
  Web push comes with chat (Sprint 7).
- **Paying:** the app starts the payment, shows fees, Paystack charge and total, then opens
  Paystack. The return page now has "Back to the parent app" (to that child).
- **Own small CSS bundle:** the parent app's Tailwind scans only its own files (3.6 kB gzipped,
  44 kB JS gzipped), so it loads quickly on mobile data.
- **Not checked in the browser:** the install prompt (Chrome only offers it on a real
  installable visit, not in the preview pane), offline mode, and fee screens with real bills
  (local demo data has none). The API behind the fee screens is covered by tests.

## 2026-10-31 — Announcements (Sprint 4 step 8)

- **Who sends to whom (Obed's choice):** the whole school or any class needs
  `announcements.send` **and** `students.manage` (heads, administrators, proprietor). A class
  teacher sends only to the streams they are class teacher of this year (the register's rule).
  No new permission, so existing schools need no grant step.
- **In-app only (Obed's choice):** each family gets an `AnnouncementPosted` notice (badge) and
  the announcement in the app's News tab. No SMS: a school-wide one would cost about one unit per
  family. Can be added later as a per-announcement choice with the cost shown first.
- **Never edited once sent (Obed's choice):** withdraw (hidden from parents, kept, logged with
  who and when) and send a corrected one. Withdrawing also deletes its notices, so the badge
  does not point at something parents can no longer open. Senders withdraw their own; heads any.
- **Text only (Obed's choice):** attachments come with chat (Sprint 7).
- **Who receives it:** guardians with full **or limited** access (notices are part of limited)
  to a child currently in a target stream, or every such guardian for the whole school. Notices
  are worked out when sent; the News list is worked out when read, from the children's current
  streams, so a child who moves class sees the new class's announcements from then on.
- **Sent in chunks of 200 families** (`SendAnnouncementNotices` job via the cron-run queue), so
  sending never waits on hundreds of rows. Safe to run twice: a family that has the notice is
  skipped, and nothing goes out after a withdrawal.
- **"Seen by N of M families"** counts the notices opened (opening the announcement, or tapping
  its notice, marks it read). It reads the notices' JSON column without an index; fine at today's
  sizes (689 families locally), to revisit if schools grow far larger.
- **API:** `GET /api/v1/announcements` and `/{id}`, newest first, each with the names of the
  family's children it concerns. Another class's or a withdrawn announcement is 404. The sender's
  name is not shown to parents: it comes from the school.
- **Different from Sprint 7's class broadcasts**, which are part of chat (parents can reply
  privately). Announcements are one-way.

## 2026-10-31 — SaaS census and invoices (Sprint 4 step 9)

- **Plans table (Obed's choice):** `plans` holds Orange Tree's rate per active student per term;
  each school has `plan_id`. The rate and plan name are **copied onto every invoice**, so a later
  price change never alters an invoice. The old free-text `schools.plan` column (empty on every
  school) is left in place; dropping it is a later clean-up, with Obed's OK.
- **Only active schools are billed (Obed's choice):** trial and suspended schools get no
  invoice; the census run still shows a trial school's count.
- **Census count:** students enrolled on the census date by the register's rule (started on or
  before it; not ended before it; a leaver counts on their last day; a student moved that day
  counts once). Each student counts once, even when an old enrolment ends and a new one starts
  that day (e.g. promotion). Deleted student records do not count.
- **`saas:census` runs daily at 01:00** and bills each active school whose **current** term's
  census date has passed with no live invoice, so a missed night is caught up the next. It does
  not go back to earlier terms (a school joining mid-year is not billed for terms it did not use).
  `--school=` and `--dry-run` for checking. Staff can also issue the invoice from the school's
  Billing page.
- **One invoice per school per term:** a `live` column that is true, or NULL once voided, under a
  unique index with school and term (the true-or-NULL pattern from `is_default`). A voided term
  can be invoiced again.
- **Invoice numbers `OT/INV/{year}/{0001}`, one series for all schools**, from
  `saas_invoice_sequences` under a row lock; tested with five real processes taking 100 numbers
  at once (no gaps, no repeats). Numbers are never reused, even after a void.
- **Payments recorded by hand (Obed's choice):** amount, date, method, reference. Part payments
  allowed; more than the balance refused; the invoice is Paid once covered. Payments are never
  changed or deleted (the model refuses). An invoice with payments cannot be voided. Online
  payment to Orange Tree (Paystack) is a later step.
- **Status is worked out, not stored:** void, paid, overdue (past due with a balance) or unpaid.
  `SaasInvoice::whereStatus()` does the same in SQL for the list filters.
- **Due 30 days after issue** (`SAAS_DUE_DAYS`). Overdue invoices are shown in red in the
  console; **nothing in the school changes yet**. The read-only lock after the grace period (SPEC
  section 8) is its own step, added as Pilot preparation step 4 (Obed's choice).
- **Platform tables, console only:** `plans`, `saas_invoices`, `saas_invoice_sequences`,
  `saas_payments` have no school scope and are listed in the architecture test. Every Orange Tree
  user can view billing (`view-billing`); only super admins issue, record and void
  (`manage-billing`). Plans, invoices, payments and school plan changes are in the activity log.
- **Invoice PDF** (A4, dompdf) with Orange Tree's details from `.env` (`SAAS_INVOICE_*`, blank
  until Obed fills them) and a "How to pay" box. Not yet looked at by eye.

## 2026-10-31 — Production setup and releases (Pilot preparation step 1)

- **One-command releases (Obed's choice):** `scripts/release.sh` on Obed's machine checks that
  `main` is clean and pushed, builds the front-end, uploads it over SSH, runs
  `scripts/deploy.sh` on the server and checks `/up`. The server never needs Node, and nothing
  connects to the server unless Obed runs the script.
- **`deploy.sh`:** pre-flight while still up → maintenance mode with a bypass secret → note the
  previous commit → pull → composer → migrate → swap in the uploaded build → optimize →
  queue:restart → up. On failure the site stays down with instructions. `--rollback` returns code
  and front-end one release back (migrations are never undone; they only ever add). Everything
  sits inside `main()` so the `git pull` can replace the script while it runs.
- **Tried for real against a throwaway clone** on the test database: a release (two commits
  forward, build swapped), a rollback, a refused second rollback, and a release failing after
  maintenance mode (stays down; rollback then works). That trial found that the previous commit
  was recorded only at the end, so a failed release could not be rolled back; it is now recorded
  before anything changes. Not yet run on Stellar Plus itself.
- **Security headers in the app (Obed's choice):** `SecurityHeaders` middleware in production and
  staging: HSTS 6 months with subdomains, no preload yet (hard to undo); `nosniff`;
  `X-Frame-Options: SAMEORIGIN`; `Referrer-Policy: strict-origin-when-cross-origin`. Cloudflare's
  own HSTS stays off to avoid two sources of truth; "Always use HTTPS" on.
- **Backups to Cloudflare R2 (Obed's choice):** `league/flysystem-aws-s3-v3` added (R2 is
  S3-compatible; Obed's OK). Nightly: the database and `storage/app/private` only (code is in
  Git; `.env` is kept by hand and never backed up). Encrypted with `BACKUP_ARCHIVE_PASSWORD`,
  verified after zipping, kept 7 days / 7 dailies / 4 weeklies / 6 monthlies, only problems
  emailed. The local backup folder is excluded so backups never contain older backups. A
  monthly test restore on staging is a checklist in DEPLOYMENT.md.
- **`app:preflight` (Obed's choice):** read-only checks run by `deploy.sh` before the site goes
  down. Errors stop the release (debug on, no key, http, base domain mismatch, non-database
  drivers, insecure cookies, test mail in production, test Paystack key in production, live
  Paystack key or real SMS on staging, incomplete R2 settings, unwritable folders). Warnings for
  things Obed switches on later (no Paystack yet, SMS still logged, backups not off-site or not
  encrypted).
- **Idle timeout:** `SESSION_LIFETIME=60` in production (Laravel's session lifetime counts from
  the last request, so it is an idle timeout).

## 2026-10-31 — Import hardened for real school files (Pilot preparation step 2)

- **Balances brought forward (Obed's choice):** optional `opening_balance` column. Each amount
  becomes one ledger adjustment, "Balance brought forward from previous records", through
  `AdjustBalance` (so it is logged under "payments"), recorded as made by the person who started
  the import. "1,250.50" or "GH₵ 1,250" is owed; "-200", "(200)" or "200 CR" is in credit. Only
  staff with `fees.manage` may import balances; others get a row error asking them to clear the
  column. The preview shows the count and totals owed and in credit before anything is saved.
- **The same child twice is refused (Obed's choice):** first and last name with the date of
  birth, or with the class when the date of birth is blank, matched against students on file
  (any status) and earlier rows. The message names the student on file and their admission
  number. A date that was typed but cannot be read does not fall back to the class (it already
  has its own error); this was found by the 600-row test, where two planted bad dates shared a
  name and class. So importing the same file twice now gives errors, not doubled students.
- **Names typed all in capitals are tidied (Obed's choice):** "AMA SERWAA MENSAH" → "Ama Serwaa
  Mensah", for students and guardians. Any lower-case letter leaves the name exactly as typed
  (McCarthy, deGraft).
- **Error report (Obed's choice):** "Download the file with errors marked" returns the school's
  rows with an "errors" column and the problem cells in red, made on request (nothing stored).
  The columns are the template's, so the fixed report uploads again as it is (tested).
- **Also accepted now:** non-breaking and zero-width spaces (cleaned from every cell); two phones
  in a guardian cell (first is the phone, second the alternative phone); dates in words ("8 Sep
  2015", "8th September 2015", "September 8, 2015"; two-digit years still refused); other heading
  names ("Surname", "DOB", "Sex", "Adm No", "Form", "Parent Phone", "Arrears"…), used only when
  the template's own heading is missing.
- **Day or boarding:** optional `residence` column (blank is day), checked against the school's
  "offers boarding" setting, applied with `SetResidence` when the row is imported.
- **New columns go at the end** of the template (`residence`, `opening_balance`), so files made
  from the old template still read.
- **Not yet:** a real file from the pilot school. The 600-row test file is made up, with every
  kind of mistake above; the school's own layout may still surprise us.

## 2026-11-02 — Read-only lock for unpaid schools (Pilot preparation step 4)

- **Automatic (Obed's choice):** a school is read-only once any live Orange Tree invoice is still
  unpaid `SAAS_GRACE_DAYS` (14) days after its due date, so from day 15. Worked out from the
  invoices each request (`SaasLock`), never stored: paying or voiding the invoice reopens the
  school at once; a part payment does not. Another school's invoice never affects it.
- **Kept open by Orange Tree:** a super admin can keep a school open until a date (today to 90
  days ahead) with a reason, on the school's Billing page; logged on the school. The lock then
  starts the day after, if the invoice is still unpaid.
- **Warning first (Obed's choice):** every staff page shows a banner from the day after the due
  date with the date it becomes read-only; once locked, a red banner says what still works.
- **Fee payments still allowed (Obed's choice):** `RecordPayment` and `ReversePayment` run inside
  `ReadOnlyGuard::permit()`; the money is the school's and parents need receipts.
- **How writes are stopped:** a database guard (`ReadOnlyGuard`, via `DB::beforeExecuting`)
  refuses insert, update and delete on school-owned tables (every `BelongsToSchool` model's table,
  found automatically) plus `schools` and Spatie's role tables. Users, sessions, cache, jobs and
  the activity log are left alone, so staff still sign in and change their own password and
  two-factor. *Rejected:* a check in each of ~60 screens (easy to forget on the next one; 17
  places write with the query builder and would skip model events).
- **Only staff screens:** `EnforceSaasReadOnly` switches the guard on, on the staff route group
  and as Livewire persistent middleware (where saves happen). The parent API, webhooks, queued
  jobs (the worker clears per-job state), the scheduler and the console never switch it on.
- **A refused save is a message, not an error page:** a Livewire `exception` hook shows "This
  school is read-only until the Orange Tree invoice is paid. Nothing was changed." Other requests
  get a 423 page. Every staff page still opens exactly as when open (tested by comparing all
  staff GET routes open versus locked).
- **Testing note:** `Livewire::test()` does not run route middleware, so the lock is tested with
  real requests (load the page, post a Livewire update to the real endpoint), clearing
  per-request state in between as a new server request would. The first version of that helper
  did not, and a bite check (middleware removed from Livewire updates) went unnoticed until it did.
- **"Suspended" is unchanged:** still a full stop for everyone, set by hand. The read-only lock is
  the softer, automatic state.
- **Not done:** a pre-flight warning when `SAAS_GRACE_DAYS` is missing. With config cached, a
  missing value cannot be told apart from the default (14), so the check would mean nothing.

## 2026-11-23 — Parents download the fee statement and receipts (added with Obed's OK)

- **Why now:** a gap in what Sprint 4 built. Staff could print receipts; parents could not, and
  nobody could print a statement. Obed chose to close it while staging is set up (option B),
  before Phase 2.
- **One set of documents for staff and parents** (`App\Support\Pdf\FeeDocuments`): the receipt
  (A5, unchanged) and a new fee statement (A4: every bill, payment and adjustment with the balance
  after each, and the balance to pay or in credit). Staff get "Download statement (PDF)" on the
  student's fees panel (`view-payments`).
- **Parent API:** `GET children/{id}/statement.pdf` and `GET children/{id}/receipts/{payment}.pdf`,
  full access only (limited is 403). A receipt must be for that child: any other payment is 404,
  even through the parent's own child's URL. Statement lines now carry `payment_id`.
- **In the app:** the token cannot ride on a plain link, so the app fetches the PDF with it and
  hands the file to the phone to save or open; the app keeps nothing.
- **Demo data:** `DemoParentSeeder` (in `DatabaseSeeder`, local and staging only) gives a Greenhill
  guardian with children in Primary 4A and two other classes a parent login (their phone and
  `DemoSchoolsSeeder::PASSWORD`), this term's bills, a cash payment, ten days of register marks
  (one absence, one late), a welcome announcement and SMS credit. Running it again changes nothing.

## 2026-11-23 — Parent app design pass (Obed's go-ahead)

- **Direction:** a quiet, legible app where each school's own colour is the only accent. The one
  bold element is the child's **school ID card** (a band in the school colour, an initials
  crest, name, class, admission number, and today / this month / fees underneath). Attendance is
  shown as the **class register**: school days by week with the teacher's letters (P, L, A, E).
- **Type:** Atkinson Hyperlegible (one family, 400 and 700), chosen for legibility on small
  screens and for parents of every reading level; its slashed zero tells 0 from O apart in
  amounts and phone numbers. Loaded from Bunny Fonts (no tracking); offline the system font is used.
- **Tokens** in `resources/js/parent/parent.css`: ink, muted, faint, paper (#F4F5F1), surface,
  line, and the four register colours with soft tints. No new packages: icons are inline SVG
  (`Icon.vue`), state is Vue's own.
- **Avoided on purpose:** stacks of identical floating cards (lists share one surface with
  dividers), all-caps labels, gradient decoration, meta strings joined with dots.
- **States everywhere:** shaped loading skeletons, empty states that say what to do, and errors
  with "Try again". Pull down at the top of a list to refresh.
- **Layout:** phones get a frosted bottom bar; from tablet width the tabs move into the header;
  on wide screens the child's ID card stays in view on the left beside attendance or fees. Lists
  keep a reading width.
- **Small behaviour changes:** an absence notice opens that child; "Change password" signs out
  properly first, then sends the code; the phone shows as 024 412 3456.
- **Checked** with screenshots at 390, 820 and 1280 px (Playwright): children, child (register
  and fees), news, notices, account, sign in, set password. Sizes: 53 kB JS and 5.9 kB CSS
  gzipped, plus the font.

## 2026-11-23 — Assessment schemes (Sprint 5 step 1)

- **One scheme per school, year and level** (`assessment_schemes`, unique on school, year,
  level), not per class or subject. Every subject at a level is marked the same way, which is
  how Ghanaian report cards work. A per-subject override can be added later if a school asks.
- **Weights are whole percentages** (1 to 100) that must total exactly 100; up to 8 parts. Whole
  numbers keep the maths on the report card exact and are what heads expect to type.
- **Parts keep their id when edited** (matched by id, not by name), so the tasks and marks
  added in steps 2 and 3 stay attached when a part is renamed. Parts left out are deleted;
  once marks exist (step 3) that will be refused.
- **Descriptive levels have no parts.** Switching a level to "Comments only" removes its parts.
- **The standard setup**: Creche, Nursery and KG get comments only; other levels get Class
  exercises 10, Class tests 10, Project 10, End of term exam 70. Nothing is created
  automatically: the head picks "Use the standard setup" or "Copy from <last year>" on
  Settings → Assessment. Copying skips levels already set up and levels no longer offered.
- **Deleting an academic year** (allowed only without enrolments) now deletes its schemes too.
- Scheme and part changes go to the activity log under `grades`.

## 2026-11-23 — Assessment tasks (Sprint 5 step 2)

- **Tasks belong to a term, stream, subject and scheme part**, not to a teaching assignment.
  `MarkStaffLeft` deletes a leaver's assignments; tying tasks to them would lose a class's
  marks. A new teacher of the same class and subject sees and continues the same tasks.
- **Who:** the subject's teacher in that stream this year (`grades.enter` plus a teaching
  assignment), or anyone with `grades.approve` (proprietor, headteacher) for any subject the
  class takes. Administrators do not have grades permissions by default, so they don't see Marks.
- **Per stream:** 4A and 4B have separate tasks even when they write the same test.
- **Out of:** whole numbers from 1 to 1000. **Date:** required, inside the term.
- **The exam part takes one task per term.** If a school needs Paper 1 and Paper 2, it can add
  them as parts in its scheme, or we lift the limit later.
- **Guards:** a scheme part with tasks cannot be removed (rename it or change its weight), and a
  subject, stream, class or academic year with tasks cannot be deleted. Lowering the maximum
  mark below marks already given and deleting a task with marks will be refused in step 3.
- The `ClassTasks` component method is `classStream()`, because `stream()` is a Livewire
  method (`Component::stream()` sends streamed responses).

## 2026-11-24 — Score entry (Sprint 5 step 3)

- **Scoring (Obed):** inside a part, marks add up: part score = marks scored / marks possible ×
  the part's weight, so a test out of 50 counts more than one out of 20. Worked in tenths of a
  mark so halves add exactly; part scores and totals are rounded to 2 places
  (`App\Support\Assessment\PartScores`).
- **Absent counts as zero; Exempt is left out** for that student. Empty boxes are left out
  until filled, so the sheet shows a total "so far". Step 4 (submit) will require every box.
- **Half marks** are allowed (12.5); tenths are refused. A comma is read as a decimal point.
- **One row per student and task** in `assessment_scores`; clearing a box deletes the row.
- **Activity log:** a mark's first entry is not logged (a school would write well over 100,000
  rows a term); every change to a mark already given, and every clearing, is
  (`$recordEvents = ['updated', 'deleted']`).
- **Who is on a sheet:** everyone enrolled in the stream at any time in the term. A student who
  left or moved class during the term stays on it, greyed and read-only, so their marks are
  kept; the student appears on the new class's sheet too. SHS electives list only the
  programmes that include the subject.
- **Class teachers** can open every subject's sheet for their own class, to look only.
- **Guards from step 2 now in place:** "out of" cannot go below a mark already given, and a
  task with marks cannot be deleted.
- **Livewire 4 note:** `wire:model.blur` only updates the browser copy; `.live.blur` is what
  sends the save when the teacher leaves a box. And every cell is given a key up front (even
  empty), because an empty PHP array reaches the browser as a JSON list, on which
  `cells.t5-s10` cannot be set.

## 2026-11-24 — Submit and lock (Sprint 5 step 4)

- **`assessment_sheets`**, one row per term, stream and subject, created on the first submit.
  No row means still being filled in; `submitted` locks it; `reopened` after a head unlocks it.
- **Complete means** every part of the scheme has a task and every student still in the class
  has a mark, A or X in every box. Students who left during the term do not hold it up.
  The sheet says exactly what is missing ("Kofi Mensah has no mark for Exam.", up to 8 lines
  then "…and N more").
- **A submitted sheet is locked for everyone, heads included.** Marks and task add, edit and
  delete are refused until a head unlocks it. Chosen so every change after submit has a reason
  and a name attached.
- **Unlocking** needs `grades.approve` (proprietor and headteacher by default; a school can
  grant it to an administrator) and a reason of 10 to 500 characters, shown on the sheet and
  kept in the activity log.
- **After a sheet has been submitted once**, every mark save is logged, first entries too
  (`SaveScore` writes the "created" entry itself, since the model skips creates).
- The teacher learns about an unlock from the sheet itself and the activity log; no staff
  notifications yet.

## 2026-11-24 — Marks progress overview (Sprint 5 step 5)

- **Assessment → Progress**, for `grades.approve` (proprietor, headteacher). A grid per level:
  classes down, subjects across, each box linking to that sheet; a list per class on phones.
- **States:** not started (no tasks), in progress (with the share of boxes filled), ready
  (every part has a task and every box is filled, the same rule as submitting), submitted,
  reopened. A red dot marks a subject the class takes that has no teacher assigned.
- **Fast by design:** `BuildProgressOverview` counts boxes filled per class, subject and
  student in one grouped query instead of building every sheet. A test checks the number of
  queries stays the same as the school grows.
- **Filters:** level, state ("not submitted yet", any one state, no teacher) and teacher; the
  state chips in the summary filter too. Past terms can be picked.
- Levels with comments only, or with no assessment set up, show a short note instead of a grid.
- No reminders yet (no staff notifications); the head follows up in person.

## 2026-11-24 — Early-years comments (Sprint 5 step 6)

- **Comments only (Obed).** A written comment per child, learning area and term, up to 300
  characters; no rating scale. Considered and declined for now: NaCCA's five proficiency words
  (Highly proficient … Emerging) with an optional comment.
- **Learning areas are the class's subjects**, so class subjects, teaching assignments, sheets,
  submit and lock are all reused. Creche and Nursery get default areas (Personal, Social and
  Emotional Development; Communication and Language; Early Numeracy; Physical Development;
  Creative Play); KG keeps its five. All editable like any subject.
- **The class teacher writes every area** of a comments-only class without a teaching assignment
  for each (`TaskRules::canManage`), as well as any teacher assigned the area and heads.
- **Complete** means every child still in the class has a comment; the same submit, lock and
  unlock as mark sheets, and the same logging rules.
- The Tasks and Marks pages send comments-only classes to the Comments page; Marks and Progress
  list early-years sheets too, with the class teacher shown as the teacher.
- Comment bank (ready-made phrases): later.

## 2026-11-24 — Speed and demo assessment data (Sprint 5 step 7)

- **Speed tests compare a small and a large case** and expect the same number of queries
  (mark sheet with 5 or 45 students and a full term of marks; comment sheet with 3 or 30
  children; the Marks list with 1 or many classes; the Progress page). Saving one mark stays
  within 15 queries. Comparing sizes catches N+1 problems without pinning exact numbers.
- **`DemoAssessmentSeeder`** gives both demo schools a term of tasks, marks (by student
  ability, 2% absent, half marks) and early-years comments, with sheets in every state: about
  55% submitted, some ready, some in progress, a few not started, one reopened. The demo
  teacher's Primary 4 Mathematics is left part-filled to finish and submit.
- It writes marks and comments in bulk (no activity log: demo data), runs from
  `DatabaseSeeder` (about 15 s a school) and is skipped by the other seeder tests; it has its own
  test. Each sheet's state comes from its own random generator in a fixed order, so running it
  again adds nothing.
- **A demo KG class teacher**, `kg@greenhill.test` (Akosua Frimpong), class teacher of KG 1A,
  so the Comments page can be tried. Password: `DemoSchoolsSeeder::PASSWORD`.
- **Test runs:** run the full suite with `vendor/bin/pest`; `php artisan test` piped into
  another command hung twice with Pest spinning.

## 2026-11-24 — Grade scales (Sprint 6 step 1)

Obed asked to build Sprint 6 without stopping for each choice; these defaults are Claude's, for
review at the end of the sprint.

- **One scale per level** (`grade_scales`, unique school + level), not per year. Term results
  will store the grade given at the time, so changing a scale never rewrites past results.
- **Bands** (`grade_bands`): from a whole-number total up to the next band; one band must start
  at 0; grades distinct; 2 to 12 bands. **Points** (1 is best) are required for JHS and SHS
  because their aggregates add points.
- **Rounding:** a term total is rounded to a whole number (half up) before grading, so 79.5 is
  graded as 80. Common practice; avoids a child missing a grade by a tenth.
- **Defaults:** Primary uses NaCCA proficiency levels (HP 80+, P 68–79, AP 54–67, D 40–53,
  E below 40); JHS 1–9 BECE style (80, 70, 65, 60, 55, 50, 45, 40, 0); SHS A1–F9 WASSCE style
  (same cut-offs). Early years have no grades. Settings → Grading, "Use the standard scales".

## 2026-11-24 — Term results, aggregates and positions (Sprint 6 step 2)

- **`term_results`**: one row per student, subject and term, written when a marked sheet is
  submitted (total, grade, grade meaning, points, subject position, and each part's score for
  the report card). A snapshot: changing a grade scale later does not change it. Unlocking a
  sheet removes its results until it is submitted again. Students who left get no result.
- **Total** = the sum of the part scores (already weighted), out of 100; the grade comes from the
  level's scale after rounding to a whole number.
- **`report_cards`** (one per student per term) hold the overall result, refreshed on every
  submit and unlock: the **average** of the student's subject totals, the **aggregate** and the
  **position** in the class by average. Report cards already approved or published are not
  touched. Later steps add remarks, the PDF and publishing to the same row.
- **Aggregates** (`App\Support\Academic\Aggregates`): JHS = English, Mathematics, Science, Social
  Studies + best 2 others; SHS = English, Core Mathematics, Integrated Science + best 3 others,
  Social Studies not counted. Lower is better; none when a core subject has no grade yet.
- **Positions** share ties (1, 2, 2, 4), compared to two decimal places. They are always worked
  out but shown only when the school turns them on (Settings → Grading, off by default).
- **Assessment → Results**: a class's grades and totals by subject, average, aggregate and (if
  on) position. Heads see every class, class teachers their own.

## 2026-11-24 — Remarks and attendance (Sprint 6 step 3)

- **On the report card row** (`report_cards`): the class teacher's remark (400 characters),
  conduct (Excellent, Very good, Good, Fair, Needs improvement), interest (100 characters) and
  the head's remark (400). New nullable columns on a table with no production data.
- **Who:** the class teacher of the stream (or a head) writes the remark, conduct and interest;
  only a head (`grades.approve`) writes the head's remark. Nothing changes once a report card is
  approved or published. Changes are logged under `grades`.
- **Suggested head's remarks** from the average (80+, 65+, 50+, 40+, below; a general one for
  early years) fill only empty boxes, for the head to read and change. Saves heads with large
  schools a lot of typing; the head still owns every word.
- **Attendance on the report card** = days present (late counts as present) out of days on the
  register this term; excused and absent are not present. Worked out when needed, in one query
  per class.
- **Assessment → Remarks** (class teacher: own class; head: any class). Opening it makes sure every
  child in the class has a draft report card to write on. Early-years submits now also refresh
  the class's report cards.

## 2026-11-24 — Report card templates (Sprint 6 step 4)

- **A4, dompdf, plain CSS** (dompdf has no flexbox or Tailwind). One shared layout
  (`pdf/report-cards/layout`) with the school's logo and colour, the student, class, number on
  roll, attendance, term dates and **next term's start date** (the next term in the calendar, or
  "To be announced"), conduct, interest, both remarks and signature lines.
- **Three bodies:** primary (class score out of the continuous-assessment weight, exam out of
  the exam weight, total, grade, meaning, optional subject position, grade key); secondary for
  JHS and SHS (the same plus the aggregate, with how it is counted); early years (each learning
  area's comment). SPEC said "one template per level"; JHS and SHS share one because they
  differ only in the aggregate line.
- **Class score / exam split** comes from the parts stored with each term result, which now also
  record each part's kind (exam or not).
- **Staff preview:** Results → click a name, or `results/report-cards/{id}`; heads any, class
  teachers their own class. Rendered on request; step 5 stores generated PDFs.

## 2026-11-24 — Generating report cards (Sprint 6 step 5)

- **Assessment → Report cards** (heads): a row per class with subjects submitted and the state
  of its cards; "Make report cards" once **every subject the class takes is submitted**, so no
  card goes out half empty.
- **`GenerateReportCards` job**: 15 cards per job on the database queue (run by cron on shared
  hosting), timeout 120 s, 3 tries. Each PDF is stored on the private `local` disk at
  `report-cards/{school}/{term}/{card}.pdf`; the card becomes "Ready to approve". Cards approved
  or published meanwhile are not remade. "Make again" remakes the rest (after a remark changes).
- The page polls every 15 s while jobs run (no websockets on shared hosting).

## 2026-11-24 — Approving and publishing report cards (Sprint 6 step 6)

- **The head's steps per class** on Assessment → Report cards: make → **approve** (only when
  every card is made) → **publish**. **Withdraw** takes approved or published cards back to
  "ready to approve" so marks or remarks can be corrected, and parents lose access until the
  class is published again. Each is a separate Action (Approve/Publish/WithdrawReportCards),
  heads only, and every status change is logged.
- **Parents see a report card only once published** (tested). Every guardian who can see the
  child in the parent app may see it: **full and limited access** (report cards are about
  learning, not fees; limited access hides only fees).
- **Notice:** publishing sends each guardian an in-app notice ("Kofi's report card for First
  term is ready.") of kind `report_card`; it is stored on the guardian like all parent notices,
  so a parent who signs up later still finds it. Tapping it opens the child's Results tab.
- **Parent API:** `GET children/{id}/report-cards` (newest first: term, class, average,
  aggregate, position only if the school shows positions, each subject's total and grade, both
  remarks) and `GET children/{id}/report-cards/{card}.pdf` (the stored PDF, or made on the spot
  if the file is missing). Another child's card through this child's address is "not found".
- **Parent app:** the child page's tabs are Attendance, Results and (full access) Fees.

## 2026-11-24 — Promotion rules (Sprint 6 step 7)

- **A rule per level** on Settings → Grading: "recommend promotion when the year's average is at
  least N" (1–100), stored on the level's grade scale; empty means no rule. Not set by default:
  a school decides its own pass mark.
- **Year average** = the mean of the student's term averages that year (report cards), rounded
  to a whole number before comparing, like grades. No averages (early years) or no rule: the
  recommendation is to move up.
- **The Promotion screen** shows each student's year average and recommendation and starts from
  it (repeat into the same stream when recommended). Following recommendations needs only the
  usual promotion permission; **going against one is the head's call** (`grades.approve`) and
  needs a reason; each override is logged with the recommendation, the decision and the reason
  (`ApplyPromotions`, which then calls the existing `PromoteStudents`).

## 2026-11-30 — Demo results and speed (Sprint 6 step 8)

- **Demo heads:** `head@greenhill.test` (Joseph Asamoah) and `head@hillview.test` (Grace
  Ofori), headteachers, password `DemoSchoolsSeeder::PASSWORD`. Heads must set up two-factor at
  first sign-in, so whoever tests sets it up on their own phone.
- **`DemoResultsSeeder`** (after `DemoAssessmentSeeder`, skipped by the other seeder tests): the
  standard grade scales with a pass mark of 50; results for every submitted sheet; averages for
  every class; remarks for Greenhill's Primary 2A and 3A; and those two classes' report cards
  made, approved and published **through the real Actions** by the demo head, so the demo
  parent (Comfort Opoku) has report cards and notices for Fiifi and Prince Kwabena. Those two
  classes are always fully submitted in the demo data. Running it again changes nothing.
- **Speed:** compiling a class reads all its report cards in one query (it was one per student);
  tests check compiling and gathering a report card take the same number of queries for small
  and large classes.

## 2026-11-30 — Parent–teacher chat: threads and messages (Sprint 7 step 1)

Obed chose the recommended options for Sprint 7 (see PROGRESS.md). For this step:

- **One thread per child, guardian and teacher** (`chat_threads`, unique on all three). Either
  side may start it. Two guardians of one child each have their own thread with the teacher.
- **Who:** a guardian who sees the child in the parent app (any access but "contact only") and
  the child's teachers this year: the class teacher of the child's current stream and the
  teachers of the subjects the child takes (SHS electives only for students of those
  programmes, the mark sheet's rule). The teacher must be active, have a login and
  `messages.parents`. Students are never part of a thread (`ChatRules`).
- **Closed, not deleted:** when either side loses the link (new school year, a teacher removed
  from the class, access set to "contact only"), the thread stops taking messages but stays
  readable. Threads and messages refuse to be edited or deleted at the model level.
- **Read marks** are one number per side on the thread: the id of the last message that side
  has seen. "Seen" and unread counts come from comparing ids, so reading is one small update and
  no per-message rows. Sending marks the thread read for the sender.
- Messages are plain text up to 2,000 characters (attachments come in step 4).

## 2026-11-30 — Teacher inbox (Sprint 7 step 2)

- **Staff → Parents → Messages** (`messages.index`, `messages.parents`): the teacher's own
  conversations only (looked up through their staff record), newest first, unread counts, the
  last message, search by child or parent. Heads and administrators without a teaching staff
  record see an explanation; reviewing other teachers' threads is step 7's safeguarding review.
- **Polling:** the screen refreshes every 12 s with a conversation open and every 30 s without;
  each refresh also moves the teacher's read mark, so parents see "Seen".
- **Starting a conversation:** "New message" lists only the pupils the teacher teaches this year
  (`ChatRules::studentIdsTaughtBy`) and their guardians above "contact only"; the list is loaded
  only while the picker is open, so polling stays cheap.
- Enter sends, Shift + Enter starts a new line. The last 50 messages show, with "Show earlier".

## 2026-11-30 — Parent chat in the parent app (Sprint 7 step 3)

- **A Messages tab** in the parent app (between Children and News) with its own unread badge.
  "New message" asks which child (skipped with one child), then lists that child's teachers by
  name and role ("Class teacher, Mathematics"). Teachers' phone numbers and emails are never
  sent to the app.
- **API** (`/api/v1`, parent token): `children/{id}/teachers`, `POST
  children/{id}/teachers/{staff}/thread`, `messages`, `messages/{id}` (latest 50, or
  `?after=id` for polling; opening marks it read and returns the teacher's read mark for
  "Seen"), `POST messages/{id}` (20 a minute per parent).
- **Polling:** a conversation every 12 s and the list every 30 s, only while on screen.
- **Access:** a guardian sees conversations only about children they still see in the app; if
  a guardian is set to "contact only", their threads about that child disappear from their
  app. The teacher keeps them, and the school keeps every message. A thread whose teacher no
  longer teaches the child stays readable, closed.
- **Response expectation:** `chat_response_expectation` in school settings, default "Teachers
  usually reply within 2 school days.", shown above the list and each conversation (editable
  in step 7).

## 2026-11-30 — Chat attachments (Sprint 7 step 4)

- **One photo or PDF per message**, with or without text: JPEG, PNG, WebP or PDF, up to 5 MB.
  No video, no other files. The type is read from the file's own bytes (`finfo`), so a renamed
  file is refused; the shown name is cleaned of paths and odd characters.
- **Private storage:** the `local` disk under `chat/{school}/{thread}/` with a random file
  name. Never a public URL: the teacher opens files through `messages/attachments/{id}` (only
  for their own threads), the parent through `/api/v1/messages/{thread}/attachments/{id}` with
  their token. Others get "not found". Photos open inline, PDFs download.
- **Parent app:** photos are fetched with the token and shown from memory; PDFs download on
  tap. The app checks type and size before uploading, and the server checks again.
- Attachments are kept with their messages and are never deleted (the retention rule). On
  shared hosting they count towards the school's disk space; R2 can replace the disk later.

## 2026-11-30 — Class broadcasts (Sprint 7 step 5)

- **A class broadcast is an announcement** from the class teacher to their own class. Class
  teachers could already send those, with "seen by" counts and the parent app's News tab, so
  there is no second broadcast system to keep in step with it. What step 5 adds is the
  one-way-then-private part: a notice from a teacher of the family's child shows **"Reply
  privately to {teacher}"**, which opens (or starts) the conversation about that child with a
  first line naming the notice. Whole-school notices from the office have no reply button.
- **Messages → "Message the class"** (class teachers and heads) opens Announcements' form,
  with the class already chosen when the teacher has only one.
- Who may reply is worked out per child with the chat rules (`AnnouncementReplyOptions`), and
  only for a single announcement, not the list.

## 2026-11-30 — Chat notifications (Sprint 7 step 6)

- **Web push** (`laravel-notification-channels/webpush`, already installed; VAPID keys only in
  `.env`). Each parent phone and teacher browser turns it on itself (Messages → "Turn on");
  the browser asks first. Parents: the parent app's service worker. Teachers: a small
  `public/staff-sw.js` that only shows pushes and caches nothing. A queued job
  (`NotifyChatMessage`) sends the push after the message is saved.
- **A push says who wrote and which child, never what they wrote**, because lock screens are
  seen by others. Same for the email and the SMS below.
- **No in-app Notices for chat:** the Messages tab's own badge is the in-app signal, so the
  Notices list is not flooded with every message.
- **Teachers' quiet hours:** the school's default is 18:00–07:00 and all weekend
  (`chat_quiet_hours`); each teacher may set their own or go back to the school's (Messages →
  Quiet hours). No push and no email in quiet hours; messages still arrive. Parents have no
  quiet hours.
- **Email to teachers:** `chat:follow-up` (every 5 minutes) emails a teacher about parents'
  messages that have been unread for an hour, one email listing the families, at most once per
  message, never in quiet hours (it goes when they end). Parents get no email.
- **Urgent:** only teachers can tick "Urgent". If the parent has not read it within the school's
  delay (`chat_urgent_sms_minutes`, default 30, 5–1,440), one SMS asks them to open the app. It
  uses SMS credit (event `urgent_chat`, always on because the teacher chose it). Without credit
  it is recorded as "not sent" and not retried. Messages over two days old are left alone.
- Local Windows only: `php artisan webpush:vapid` needs
  `OPENSSL_CONF=C:/xampp/php/extras/ssl/openssl.cnf`, or PHP cannot make EC keys.

## 2026-11-30 — Safeguarding and the context panel (Sprint 7 step 7)

- **Report:** both sides can report a conversation (parent app: "Report" under the header;
  inbox: ⋮ → "Report this conversation") with a reason. The other side is not told. Reports
  are kept (`chat_reports`) and logged.
- **Review (Parents → Message review):** for users with `audit.view` (proprietor, head,
  administrator). A conversation opens only when it has an open report, or after a complaint
  the reviewer types in (at least 10 characters). **Every opening is logged** (`chat` log,
  event `reviewed`, with the reason and report ids). The opened thread is held server-side
  (locked property and session), so the screen cannot be made to show a thread without the
  log. Attachments are shown only for threads opened that way. A report is closed with a note.
- **Settings → Message settings** (`settings.manage`): the reply time shown to parents, the
  teachers' default quiet hours, and the urgent SMS delay. Logged.
- **When a teacher leaves** (`MarkStaffLeft`), each of their conversations moves to the child's
  current class teacher, who sees the whole history. It stays put (closed, still reviewable)
  if there is no class teacher, the leaver was the class teacher, or the class teacher already
  has a conversation with that family about that child. Each move is logged.
- **Context panel ("About {child}" in the inbox):** attendance this term (days present and
  the last five registers) and the six most recent marks, only those the teacher may see: all
  subjects for the class teacher, their own subjects otherwise. Loaded only while the panel is
  open. Homework is added in Sprint 8.
- Phone numbers and emails are never sent to the other side; there is no teacher–student chat.

## 2026-11-30 — Chat speed and demo data (Sprint 7 step 8)

- **Speed:** listing a teacher's conversations, refreshing the inbox, and the parent app's two
  polls (`messages`, `messages/{id}?after=`) take the same number of queries for 3 or 30
  conversations (`ChatSpeedTest`). The unread counts and last messages are subqueries, not a
  query per thread.
- **`DemoChatSeeder`** (Greenhill, run by DatabaseSeeder after DemoParentSeeder), through the
  real Actions: the demo parent (Comfort Opoku) and the demo teacher (Kwame Owusu, Primary 4A)
  talk about Kofi over the last few days. The parent's last message is unread, so the inbox
  shows a count. The teacher has notes to a few other 4A families. A class notice from the
  teacher lets the parent try "Reply privately". It does nothing if the teacher already has
  conversations, and running it again changes nothing.

## 2026-11-30 — Sprint 8 choices and homework (Sprint 8 step 1)

Obed chose the recommended options for Sprint 8 (listed in PROGRESS.md). For homework:

- **Who sets it:** the subject's teacher in the class (the marks rule), the class teacher for
  any subject their class takes (primary class teachers teach most subjects), and heads
  (`grades.approve`). Assessment → Homework lists exactly those classes and subjects.
- **What:** title (3–120), optional details (up to 3,000), optional due date (not in the past
  when set), one optional photo or PDF (the chat attachments' rules, now shared as
  `Support\Files\PrivateFile`, stored under `homework/{school}/{stream}/`). Changing it is
  allowed; removing it soft-deletes, so the record stays. Logged (`homework` log).
- **Parents:** a Homework tab on each child (between Attendance and Results), this term's
  homework newest first, for the child's current class and the subjects they take (SHS
  electives only for those programmes). Items since the last visit show "New", and the tab
  shows a count (`homework_seen_id` on the guardian's link, moved when the list is opened).
- **17:00 summary:** `homework:summary` (weekdays at 17:00) sends one push per family with
  notices on, e.g. "Kofi: Mathematics, Science". Nothing on a day with no new homework.
- **Context panel:** the teacher's "About {child}" panel shows the child's three latest homework.

## 2026-11-30 — Pickup persons (Sprint 8 step 2)

- **Who may add or remove:** a guardian with **full** access to the child. Every guardian who
  sees the child (full or limited) sees the list and is told of every change (in-app notice
  "pickup", and a push on devices with notices on). Any full-access guardian may remove a
  person, even one another guardian added: safety comes first.
- **Registering:** name, Ghana phone (not the parent's own), relationship, kind (relative,
  driver, rider, other); vehicle and plate for drivers and riders; which children; permanent
  or from/until dates. **A photo is required for a permanent person** (photos only; private
  disk under `pickup/{school}/`). The person stays "pending" until the parent enters the
  6-digit code texted to the parent's own phone: 10 minutes, 5 tries, a new code on request.
- **The PIN:** on confirmation the person gets a personal 6-digit PIN by SMS. Only its hash is
  kept, and the app never shows it. "Send a new PIN" replaces it. Codes and PINs always go by SMS
  (event `pickup_code`) and use the school's credit; 5 SMS-sending calls a minute per parent.
- **Removing** takes effect at once: status "removed", the PIN hash cleared, the record kept
  (never deleted) and logged (`pickup` log).
- The parent app: Children → "Who can collect".

## 2026-11-30 — One-time substitutes (Sprint 8 step 3)

- **A guardian with full access** names a substitute (name, phone, who they are, optional
  photo) for some of their children on one day: **today before the cut-off**
  (`pickup_substitute_cutoff`, default 13:00, set per school), or any later day up to two weeks
  ahead. After the cut-off, the app tells the parent to call the school office.
- **The substitute gets a one-time 6-digit code by SMS**, valid on that day only and used once
  (only its hash is kept; `used_at` is set at handover in step 5). The parent may cancel it
  before then; records are never deleted.
- **Alerts:** the children's class teachers and every gate staff user who turned notices on get
  a push at once. The handover screen (step 5) also highlights today's substitutes, so nobody
  depends on the push.
- The parent app: "Who can collect" → "Someone else, just for one day".

## 2026-11-30 — Pickup restrictions (Sprint 8 step 4)

- **Pickup → Restrictions** (`pickup.restrict`: proprietor, head, administrator): the child,
  the person's name, an optional phone, description and photo, and a reason (required, e.g.
  the court order). Lifted, never deleted; both are logged (`pickup` log).
- **Never shown to parents**: the restricted person may be a parent. No parent API returns
  restrictions.
- **A restricted phone number cannot be authorised** by a parent for that child, as a pickup
  person or a substitute. The message only says to contact the school office, so it does not
  reveal the restriction.
- At handover (step 5) restrictions show at the top, in red, for every child who has one.

## 2026-11-30 — Handover at the gate (Sprint 8 step 5)

- **Pickup → Handover** (`pickup.release`): gate staff and heads see the whole school; class
  teachers only their own classes. Find a child by name (first, last or full) or admission
  number. Restrictions show first, in red, with any photo.
- **Who a child may go to today:** a guardian allowed to pick up (`can_pick_up`), an active
  pickup person whose dates include today, or today's one-time substitute. Never anyone whose
  phone is under a restriction for that child; restricted guardians drop off the list too.
- **Checks:** a pickup person needs their PIN and "face matches the photo". Their first
  pickup is highlighted, and releasing records who verified them. A substitute needs their
  one-time code (then used up) and a face check. A guardian needs "I know this parent, or
  have checked their ID". **Five wrong PINs or codes lock that person for the day.** A
  second handover on the same day needs an explicit tick.
- **Every handover is recorded** (`pickups`: child, outcome, who, what was checked, staff
  member, time; never changed or deleted). The guardians are told at once: in-app, push,
  and SMS only if the school turns on the new optional event "A child is collected at the
  gate" (School profile → SMS), like absence SMS.
- **Cannot verify:** "Hold the child" records a hold with who came, and tells the guardians
  the child is safe at school. Then **only a head or administrator** may release on their own
  decision, with who is collecting and a reason (at least 10 characters). Restrictions still
  apply.
- **The substitute cut-off** is set on Pickup → Restrictions (`settings.manage`).

## 2026-11-30 — Boarding houses and beds (Sprint 8 step 6)

- **Boarding → Houses** (`boarding.manage`: proprietor, head, house master): houses (boys,
  girls or mixed) with their house masters or mistresses (any active staff; the House master
  role gives the permissions), dormitories in a house, and beds added by number (e.g. 1 to 24;
  numbers already there are skipped).
- **Beds:** only boarders (`residence` = boarding) get one. A bed holds one boarder and a
  boarder has one bed at a time. A move ends the old allocation and starts a new one, so the
  history is kept. Click a bed to fill or empty it; the screen counts boarders without a bed.
  A bed that was never used can be removed; a used bed stays for the record. Logged
  (`boarding` log).
- A boarder's house (through their current bed) decides their house master, who approves
  their exeats (step 7).

## 2026-11-30 — Exeats (Sprint 8 step 7)

- **Asking (parent app → Children → Exeats):** a guardian with full access asks for a boarder:
  leaving and return date and time (return after leaving; at most two months ahead), a reason,
  and **who collects**, chosen from the child's guardians allowed to pick up and active
  pickup persons. Someone new is added under "Who can collect" first, so the gate check always
  applies. The parent may cancel while it is waiting or approved.
- **Deciding (Boarding → Exeats, `exeat.approve`):** the **house master of the boarder's
  house** (through their bed) or a **head** approves or declines. Declining needs a note. The
  guardians are told (in-app "exeat", push). House masters see only their houses' boarders and
  get a push for each new request.
- **At the gate:** a boarder is released **only on an approved exeat for now** (leaving time
  today, up to 30 minutes early) **and only to the person it names**. Otherwise the handover
  screen shows a red warning; a head's recorded decision can still override. The release marks
  the exeat "out" and links the handover record.
- **Return:** "Back at school" (the house master, a head, or handover staff) marks it
  returned. One still out after its return time shows as **overdue**, in red.

## 2026-11-30 — Parent backlog items (Sprint 8 step 8)

- **School documents** (Parents → Documents; parent app News → School documents): heads and
  administrators publish a PDF or photo for the whole school or chosen classes; parents see
  the live ones for their children's current classes and download them. Withdrawn, never
  deleted.
- **Permission slips** (Parents → Permission slips; parent app News → Permission slips): class
  teachers send to their own classes, heads to any (the announcements rule), with an
  answer-by date and an optional cost. Families get a notice. **One final answer per child**,
  from a guardian with full access, until the answer-by date. **Agreeing to a slip with a
  cost adds it to the child's fees** as a ledger adjustment ("Permission slip: …", made in the
  sender's name through `AdjustBalance`), paid like any fee. Nothing is charged for a decline.
  Staff see agreed, declined and no answer, per slip.
- **Updating details** (parent app Account → Update my details; People → Change requests):
  parents ask to change their email, other phone, occupation and address (not the main phone,
  their sign-in), and, with full access, a child's emergency contacts (up to three) and
  allergies and medical notes. **Nothing changes until the office (`students.manage`)
  approves.** Declining needs a note. A newer request replaces a waiting one. Each request
  keeps what it replaced. New: `students.allergies` and `medical_notes`, and
  `emergency_contacts`. Both are shown on the staff student page, with allergies in red.

## 2026-11-30 — Sprint 8 speed and demo data (Sprint 8 step 9)

- **Speed:** the handover list for a child, and the parent's homework list, take the same number
  of queries for 1 or 8 pickup persons and for 3 or 20 homework items (`PickupSpeedTest`).
- **`DemoPickupSeeder`** (Greenhill, after DemoChatSeeder): two homework items for Primary 4A;
  "Abena Mensah (Aunt)" as an active pickup person for the demo parent's child in 4A, with a
  photo and the demo PIN `DemoPickupSeeder::PIN` (the SMS confirmation step is skipped for the
  demo only); a restriction on another 4A child; a permission slip with a GH₵30.00 cost from
  the demo teacher; and the school rules document. Running it again changes nothing.
- **No demo boarders:** making demo students boarders would change the fee demo (boarding fee
  structures), so boarding and exeats are tried by setting up a house by hand.

## 2026-11-30 — Sprint 9 choices and the collections report (Sprint 9 step 1)

Obed chose the recommended options for Sprint 9 (listed in PROGRESS.md). For collections:

- **Reports → Collections** (`finance.view`: bursar, proprietor, head). Payments dated in the
  period and not reversed, with totals by method, by day (bars), by class (the student's class
  now) and by recorder: the **cash-up**, one row per staff member and method, Paystack shown as
  "Paystack (online)". Every payment is listed. Quick periods: today, this week, this month,
  this term (the default).
- Reversed payments in the period are counted apart, not in the totals. **Paystack charges**
  that parents paid are shown separately: they are Paystack's, not school income.
- All totals are summed in the database from the same rows, so they agree with each other and
  with the ledger.
- **Exports:** one shared `ReportTable` (sections of headings, rows and totals) becomes an
  Excel workbook (a sheet per section, through the installed `maatwebsite/excel`) or an A4 PDF
  with the school header (dompdf, landscape for wide tables). `reports/{report}/export` serves
  every report with the screen's filters.

## 2026-12-01 — Debtors report and fee reminders (Sprint 9 step 2)

- **Reports → Debtors** (`finance.view`): every student with a balance above zero (from the
  ledger, one grouped query), biggest first. Each balance is split into **this term** (what
  is still owed of this term's bill; payments clear the oldest debt first) and **earlier
  terms** (the rest).
- **Overdue** = earlier-term arrears, plus, where this term's bill is on an instalment plan
  (two or more instalments), the instalments already due that payments have not covered. A
  bill with a single instalment is not a plan, so its unpaid term fee is not counted overdue.
- Filters: class, level, day or boarding, owing at least, overdue only. The main contact
  (primary guardian, else the first with access) and their phone are shown to staff.
- **Fee reminders** (new: there was no existing fee-reminder SMS): finance staff
  (`fees.manage` or `payments.record`) choose families and send. Every full-access guardian
  gets an in-app notice and a push, and the main contact gets one SMS (event `fee_reminder`,
  using credit). Students owing nothing, or reminded in the last 3 days, are skipped; at most
  500 at a time; logged. In the parent app the notice opens the child's Fees tab.
- Excel and PDF downloads with the same filters.

## 2026-12-01 — Term billing summary (Sprint 9 step 3)

- **Reports → Term billing** (`finance.view`, any of the last 12 terms; the current term by
  default): per class, students billed, gross fees, discounts and scholarships, net billed,
  paid, still owed, and the collection rate (paid ÷ net). Also totals per fee item and per
  discount or scholarship.
- **Paid of a term's bill** = net − what the student still owes of it, using the debtors rule
  (what is owed now is counted against the newest charges first). An overpayment (credit) is
  therefore not counted as more than the bill, and payments for older arrears are not counted
  against this term.
- Excel and PDF downloads.

## 2026-12-01 — Paystack reconciliation (Sprint 9 step 4)

- **Reports → Paystack checks** (`finance.view`): online payments that the webhook or the
  nightly check flagged (amount mismatches, payments Paystack later reversed, failed starts),
  the last nightly check's result, and, for information only, checkouts started over a day ago
  and never finished (nothing was charged).
- **Resolving:** finance staff (`fees.manage` or `payments.record`) mark a flagged transaction
  resolved with a note on what was done (new columns `resolved_at`, `resolved_by`,
  `resolution`). The flag's text stays, so the history is kept. The resolution is logged
  (`payments` log, event `paystack_resolved`), and the transaction drops off the warning on
  Fees → Payments.
- **Resolving records nothing in the ledger.** Any payment, or reversal of a receipt, is done
  on the Payments screen first, so the ledger stays the single record of money.

## 2026-12-01 — Finance dashboard and exports (Sprint 9 steps 5 and 6)

- **Dashboard → Fees** (shown to `finance.view` only, loaded after the page so it opens at
  once): collected today, collected this term, owed to the school (and by how many students),
  this term's collection rate with a bar, collections per week for 8 weeks, the five classes
  owing most, and a warning with a link when Paystack checks are waiting. Each figure links
  to its report.
- The numbers come from the reports themselves (`CollectionsReport`, `DebtorsReport`,
  `BillingSummaryReport`), so the dashboard and the reports always agree.
- **Step 6 (exports)** came with steps 1 to 3: Collections, Debtors and Term billing each
  download as Excel (a sheet per section) and PDF with the screen's filters. Paystack checks
  is a working list, not a report, so it has no download.

## 2026-12-01 — Report-card dry run and fixes (Sprint 9 steps 7 and 8)

- **Dry run:** seven classes across both demo schools and all four layouts were taken through
  the whole cycle with the real actions and timed. Write-up and timings are in `docs/DRY-RUN.md`.
- **Stream names:** a space goes between the class and the stream when the class name does not
  end in a number ("Creche A"; "Primary 1A" is unchanged). This changes every screen that
  shows a stream, not just the cards. Alternative: store a display name per stream. Rejected:
  it would need a migration and editing for no gain.
- **Card marks always show one decimal place** (87.0, not 87), so columns line up.
  Attendance with no registers reads "Not recorded". The SHS aggregate note names the rule in
  full (best 3 electives; Social Studies not counted).
- **PDF speed is left as it is.** dompdf layout is about 0.5 s a report card and 11 ms a row in
  a report. Turning off font subsetting saves 20% but makes every PDF carry the whole DejaVu
  font. DejaVu is kept because it prints Ghanaian letters.
- **Open for Obed:** at about 80 report cards a minute shared by every school, many schools
  generating in the same week will queue for hours. The options are in `docs/DRY-RUN.md`
  (recommended: leave it for the pilot and re-measure on the server).
- **Demo fees:** `DemoFeesSeeder` bills every demo student through the real billing run and
  records about 500 payments per school over eight weeks. It uses `Carbon::setTestNow` so each
  payment is recorded on its own day, within the 30-day back-dating rule. It runs with the other
  slow seeders, so it is skipped under tests; it has its own test.

## 2026-12-01 — Parents report absences (Parent app 2, step 1)

- **Who:** any guardian who can see the child in the app (full or limited access), only for
  their own children (Obed's choice A).
- **When:** from today until the register locks (10:00 by default), up to 30 days ahead, at most
  14 days in one report, and only if the range includes a school day. A report can be cancelled
  until its first day; after that the parent messages the class teacher. Reports are never
  deleted (cancelled ones are kept), and both are in the `attendance` activity log.
- **Register:** a child not yet marked opens as **Excused** with the note "Reported by parent:
  Sick (…)" and a badge naming who reported. "Mark all present" leaves them excused. If the
  register was already taken with the child absent and no notice sent, the mark becomes
  excused at once (logged as `parent_reported`).
- **No absence notice** goes to a family who reported the absence, even if a teacher marks the
  child absent anyway. Alternative: notify anyway. Rejected: the parent already knows, and each
  SMS costs credit.
- **Head's view:** Today's attendance lists the day's reports. A push to the class teacher was
  considered, but the register already shows the report where the teacher needs it.

## 2026-12-01 — School calendar (Parent app 2, step 2)

- **School setup → School calendar** (`settings.manage`): this year's terms, plus dates of three
  kinds. **Public holiday** and **School closed** (e.g. mid-term break) mean no school.
  **School event** (sports day, PTA meeting) does not, and may have a start time. One entry
  runs up to 31 days; the long vacation is the gap between terms. Changes go in the `calendar`
  activity log.
- **"Add public holidays"** fills in Ghana's statutory holidays that fall inside the academic
  year, as amended by Act 1142 (2025): New Year's Day, Constitution Day (7 Jan), Independence
  Day (6 Mar), Good Friday, Easter Monday, May Day, Republic Day (1 Jul), Founder's Day
  (21 Sep), Farmers' Day (first Friday of December), Christmas and Boxing Day. 4 August is no
  longer a holiday.
  - Easter is calculated in code (the PHP calendar extension isn't needed).
  - **Eid al-Fitr, Shaqq Day and Eid al-Adha** follow the moon and are announced each year, so
    the school adds them.
  - The President may move a midweek holiday to the Friday or Monday, so every date can be
    edited. Pressing the button again adds nothing twice.
- **Holidays and closures block registers** (Obed's choice E) and absence reports. The rule
  lives in `AttendanceRules::dayProblem()` and `isSchoolDay()`.
- **Parent app:** a Calendar page linked from the Children page. "Add to my calendar"
  downloads an `.ics` file for one date or for the whole year (Obed's choice D). Terms appear
  as "begins" and "ends" entries, so a whole term doesn't fill the phone's calendar. Holidays
  are all-day entries; an event with a time runs two hours. A live calendar link was not built:
  it would need a secret address that works without signing in.

## 2026-12-01 — Fee due-date reminders (Parent app 2, step 3)

- **`fees:due-reminders`**, every morning at 07:00. It covers this term's bills on an instalment
  plan (two or more instalments, as the debtors report counts a plan):
  - **due soon:** an unpaid instalment due in the next 3 days;
  - **overdue:** an unpaid instalment whose day passed in the last 14 days.
- **What is unpaid** is counted the same way as the debtors report: payments clear the oldest
  debt first (`InstalmentSchedule`). The notice asks for what makes the family *up to date*: a
  missed GH₵330 plus an earlier missed GH₵440 is "pay GH₵770".
- **Once per instalment:** each instalment records when its "due soon" and "overdue" reminders
  were dealt with (`due_reminded_at`, `overdue_reminded_at`, two new nullable columns), even
  when nothing was owed. A day of cron missed is caught up the next morning. Only the most
  urgent reminder goes out in one run; the others are marked done.
- **Quiet period:** a family reminded in the last 3 days, by the bursar or by this job, is
  skipped and tried again tomorrow. `SendFeeReminders::remindedRecently()` is shared by both.
- **Who and how:** in-app and push to guardians with full access, opening the child's Fees with
  "Pay now" set to the amount (`?pay=770.00`). **SMS only if the school turns on** "A fee
  instalment is due soon or missed" (new optional SMS event `fee_due`, off by default; Obed's
  choice B).
- **Parent app:** the child's card and the children list show the next payment ("GH₵330.00 due
  30 Oct", or "GH₵770.00 overdue" in red), the same figure the reminder gives.
- New `Money::decimal()` ("1100.00", no separators) for URLs and API fields; `plain()` keeps
  the comma for display.

## 2026-12-01 — One payment for several children (Parent app 2, step 4)

- **Lines for every online payment** (Obed's choice C): new `paystack_transaction_lines`, one
  per child with that child's amount and, once settled, their payment. The migration gives every
  existing transaction its one line (checked on a temporary row). A transaction made without
  lines (an old row, or a factory in tests) gets its line when it is settled, so there is only
  one way to settle.
- **`paystack_transactions.student_id` is now nullable**: it holds the child for a payment for
  one child and is empty for several. Nothing was dropped or renamed. `payment_id` on the
  transaction is the first child's payment, so "already recorded" checks work as before.
- **Settling:** Paystack's confirmation is checked against the transaction's *total*, as before.
  If it matches, a payment is recorded for each line, inside one database transaction: every
  child gets a receipt and a ledger entry, or none does. Payment references must be unique per
  method, so with several children they are `REF-1`, `REF-2`, … The note says "Part of one
  online payment of GH₵… for …". If the amount differs, the whole payment is flagged on
  Paystack checks and nothing is recorded for anyone.
- **The Paystack charge** (when the school passes it on) is worked out once on the total. The
  collections report counts each transaction's charge once, through its lines.
- **Who:** a parent can pay only for children whose fees they see (full access); up to 10
  children, each once. Each amount follows the usual fee rules. Paying more than is owed leaves
  a credit, as with a payment for one child.
- **Parent app:** "Pay for several children" on the Children page, shown when the parent pays
  fees for two or more children and something is owed. Each child who owes is ticked, with the
  amount due now (the instalment figure if there is a plan, else the balance). The parent sees
  the breakdown with any charge, then one Paystack page.
- **Staff screens:** Paystack checks, the warning on Payments, and the return page show every
  child's name ("Ama Mensah and Kofi Mensah"). The return page lists each child's receipt.

## 2026-12-01 — Bell schedules (Sprint 10, timetable step 1)

- **A school day is a named bell schedule:** rows of lesson, break or assembly, with start and
  end times. It is the same Monday to Friday. A different Friday (e.g. early closing) can be
  added later as a schedule for the day; not needed for the pilot.
- **Each class follows one schedule** (`school_classes.bell_schedule_id`). A class with none
  follows the school's default (Obed's choice B). The first schedule made becomes the default;
  the default can't be removed, and removing another sends its classes back to the default.
- **"Set up the usual school days"** makes a Primary day (assembly, eight 35-minute periods,
  break and lunch, 08:00–13:55) and a Secondary day (nine 40-minute periods, 07:30–14:55). JHS
  and SHS classes follow the Secondary day, the rest the Primary day. Every time is editable.
- **Rows keep their ids when edited**, because lessons (step 3) point at a lesson period. Once
  lessons are placed, a period can't be removed or turned into a break, and a class can't
  change school day, until those lessons are moved. Until step 3 there are no lessons, so these
  checks (`TimetableRules::periodInUse`, `classHasLessons`) answer "no"; step 3 fills them in.
- Changes are in the new `timetable` activity log. Staff with `settings.manage` may edit.

## 2026-12-01 — Periods a week (Sprint 10, timetable step 2)

- **School setup → Periods a week:** for each class, how many periods a week each of its
  subjects gets (0 to 15; 0 means it is not timetabled). The same number applies to every
  stream of the class. Changes are logged.
- **"Fill in the usual numbers"** sets a target for each class subject that has none. The
  numbers fit the usual school days:
  - Primary: 38 of 40 lessons (English and Mathematics 6, Science 5, OWOP and Ghanaian
    Language 4, Creative Arts, RME and Computing 3, PE and French 2);
  - JHS: 43 of 45;
  - KG: 32, early years 30;
  - SHS: core 5 (Social Studies 4), each elective 5.

  A subject without a usual number gets 2. These are my starting numbers for Obed to adjust;
  they are not a GES rule.
- **The screen shows** the class's total against the week's lessons (from its bell schedule),
  in red when it is over. For SHS it says electives share periods, because elective blocks put
  several subjects in one period, so the total can be higher. It also lists any stream with
  no teacher assigned for a timetabled subject this year.
- Teachers stay where they are: the teaching assignments (Staff → teaching) decide who teaches a
  subject to a stream, and the builder uses them.

## 2026-12-01 — The timetable builder (Sprint 10, step 3)

- **One timetable per term** (`timetables`), made as a draft the first time it is opened. A
  lesson (`timetable_lessons`) is a subject for a stream in a lesson period on a weekday
  (Monday to Friday), with an optional venue note (Obed's choice C: no room booking).
- **The teacher is not stored on the lesson.** It is the stream's teacher for that subject in
  the term's year, from the teaching assignments. Changing an assignment therefore changes the
  timetable everywhere at once. The alternative, copying the teacher onto each lesson, would
  leave old names behind. The cost: a change of assignment can create a clash, so the builder
  lists every clash for the whole school ("Kojo Addo on Monday: Mathematics, Primary 4A and
  Science, Primary 5A at the same time").
- **Clashes are judged by the clock**, not by period number, because classes can follow
  different school days. A teacher in Primary 4A at 08:15–08:50 can't take SHS 1A's 07:45–08:25
  or 08:25–09:05 period, but can take 09:05–09:45.
- **Refused:** a teacher in two places at once; a break or a period of another school day; a
  subject the class doesn't take; Saturday. **Warned, but allowed:** a subject over its periods
  a week, a subject with no teacher yet, and a teacher with more than 7 lessons in a day.
- **Elective blocks** (Obed's choice D): in an SHS class, "Add electives beside what is there"
  puts another elective in the same period. An elective is a subject that is an elective in
  some programme and core in none. Core subjects are always whole-class. Without the tick,
  placing a subject replaces what was in the period.
- **The screen:** subjects on the left with "placed/target" (green when done, red when over)
  and each subject's teacher; the week on the right. Once a subject is chosen, periods where its
  teacher is already teaching another class show "Teacher busy". "Copy the whole school" from
  another term fills an empty timetable; "Clear this class" empties one class's week.
- **Logging:** building a draft isn't logged lesson by lesson (hundreds of rows). Every change
  after publishing is (step 5). Bell schedule rows with lessons now can't be removed or turned
  into breaks, and a class with lessons can't change school day.
- Found by PHPStan while building: a computed property called `stream()` overrode Livewire's
  own `Component::stream()` method. It is named `currentStream` instead.

## 2026-12-01 — Teachers' timetables and printing (Sprint 10, step 4)

- **Timetable → Timetable** (new `view-timetable` gate: anyone with an active staff record, or
  who manages settings), in three views:
  - **My timetable:** a teacher's week as a list per day in time order, not a grid, because a
    teacher's classes can follow different school days.
  - **A class:** the class's week as a grid. Teachers can open only the classes they teach or
    are class teacher of.
  - **A teacher:** for staff who build the timetable.
- **Teachers see only a published timetable.** Staff who build it see the draft too, marked
  "draft: teachers and parents cannot see it yet".
- **Dashboard:** "Your lessons today" with the lesson going on now and the next one, for any
  teacher with lessons on the published timetable. It loads after the page, like the finance
  summary.
- **PDFs** (dompdf, landscape A4, one page each): a class's week, a teacher's week, and the
  whole school (every class) for the staff room. The same rules decide who may print which; the
  whole school is for staff who build the timetable.

## 2026-12-01 — Publishing the timetable, and the parent app (Sprint 10, step 5)

- **Publish** (in the builder, for staff who manage settings): refused while the timetable is
  empty or a teacher is in two places at once. Once published, teachers and parents see it and
  every lesson placed or removed is logged with who did it. There is no "unpublish". A
  correction is just an edit, and it is logged.
- **No notice to parents on publishing.** That would be one in-app notice per family, which
  could be added later if schools want it.
- **Parent app:** a "Timetable" link under the child's card opens their week, one day at a time
  (Mon–Fri, today first, the lesson going on now marked), with breaks between lessons and
  each lesson's teacher and venue. Any guardian who can see the child may open it; while the
  timetable is a draft it says so.
- **SHS children** see every whole-class subject and only their own programme's electives. In
  an elective block of Physics and Economics, a General Science pupil sees Physics only.
  A child with no programme sees the whole block. Electives are found in one query
  (`TimetableRules::electiveIds()`) rather than one per subject.

## 2026-12-01 — Demo timetables and speed (Sprint 10, step 6)

- **`DemoTimetableSeeder`** gives both demo schools a full, published timetable. It first gives
  every subject a teacher (new staff records without logins):
  - nursery to primary: the class teacher takes most subjects, with one teacher each for
    French, Computing and PE;
  - JHS and SHS: one teacher per subject.

  It then fills each class's week, spreading each subject over the days and varying its time
  of day. Teachers shared by many classes go first, because they are the hardest to fit.
  It publishes through the real action, which refuses any clash.
- **SHS elective blocks in the demo:** three electives per programme are timetabled. Each
  elective goes in exactly one block, and no programme has two of its subjects in one block
  (a greedy colouring). The test checks this, as well as no teacher clashes and every subject
  getting its periods a week. Electives the demo doesn't timetable are set to 0 a week.
  Two mistakes were caught by that test before they reached the demo:
  - "the n-th elective of every programme" put shared electives (Elective Mathematics,
    Chemistry, Economics) in two blocks, doubling their periods;
  - an elective could share a block with another subject of a programme that lists it,
    which would show that programme's students two lessons at once.
- **Speed at full size** (Hillview, 609 lessons, 49 teachers):
  - builder week about 40 ms, 9 queries (14 for SHS with a subject chosen);
  - whole-school clash list about 90 ms, 6 queries;
  - a teacher's week about 10 ms;
  - whole-school PDF (12 pages) 2.5–4 s.

  `TimetableSpeedTest` checks that the week, the clash list and the parent timetable use
  the same number of queries however full the timetable is.
- **PDF:** a big elective block shows two subjects to a row, using subject codes and teachers'
  initials, with a key of the codes under the grid, so an SHS class fits on one landscape page.

## 2026-12-01 — Opening admissions (Sprint 11, step 1)

- **New permission `admissions.manage`**: proprietor, headteacher and administrator by default.
  It is not marked sensitive (no money; recording an office-paid fee will need
  `payments.record`). Existing schools' roles of those names get it from a one-off data
  migration, because re-running role setup never changes an existing role. A school can take
  it away under Roles.
- **Admissions → Open admissions:** one row per class and **entry year**, with opening and
  closing dates (a year at most), places (or no limit), the application fee (empty or 0 for
  free), up to 6 documents parents must upload, and a note for parents (e.g. the entrance
  test). It can be closed early and opened again. Changes go in the `admissions` log.
- **The entry year is a label** ("2027/2028"), not an academic year in the system. Schools
  take applications for next September before that year is set up here. The year and stream
  are chosen when a child is admitted (step 5). Alternative: make schools create next year
  first. Rejected: it would block admissions on an unrelated set-up step.

## 2026-12-01 — The public application form (Sprint 11, step 2)

- **`/apply` on the school's own address** (Obed's choice C): no account. A light page with the
  school's name, logo and colour (its own layout, not the staff app's), marked `noindex`.
  Four numbered parts: which class (only open ones), the child, the parent, documents. An SHS
  class also asks for the programme.
- **Phone confirmed by SMS code** (choice B): a six-digit code, good for 10 minutes, five tries.
  A confirmed number may send applications for the next hour. Limits: one code a minute and
  five an hour per number, twenty codes and five applications an hour per visitor (IP). A
  hidden field that only robots fill in refuses the form. Codes live in the cache, stored
  hashed, not in the database. Each code costs the school one SMS of credit; with no credit
  the parent is told to contact the office.
- **Documents:** each one the class asks for must be attached (photo or PDF, up to 5 MB),
  typed by its contents and stored on the private disk. If saving fails, the stored files are
  removed again.
- **Reference and tracking:** "GA-APP-2027-0001" (school prefix, entry year, a counter locked
  per class). A 40-character tracking key goes in the parent's link (`/apply/GA-APP-…?key=…`);
  only its hash is stored, it is compared in constant time, and a wrong key gives the same 404
  as no application. The parent sees the link once on screen, and by email if they gave an
  address (queued). No SMS with the link, to save credit.
- **The fee** is recorded on the application as the class's fee when the parent applied, so a
  later change of fee doesn't change what earlier applicants owe. Paying it is step 3.
- MySQL's 64-character limit on index names struck again; the two long ones have short names.

## 2026-12-01 — The application fee (Sprint 11, step 3)

- **Online** (Obed's choice A): "Pay by card or mobile money" on the parent's tracking page
  starts a Paystack payment to the school's subaccount, as fee payments do, with the same
  charge rule. The transaction points at the application (`admission_application_id`) and has
  **no lines and no student**. When Paystack confirms the right amount, the application is
  marked paid (method, Paystack reference, logged), and **nothing is written to payments or
  the ledger**, because there is no student yet. Paystack sends the parent back to the
  tracking page, which checks the payment at once. The webhook and the nightly check work as
  for other payments.
- **A different amount** flags the transaction on Paystack checks (shown as "Abena Mensah
  (application GA-APP-2027-0001)") and marks nothing paid. If Paystack reverses a fee already
  marked paid, the flag says to correct the application.
- **At the office:** staff with `payments.record` mark it paid by cash, mobile money or bank
  (the last two need their reference). There's no printed receipt in this step; the
  application's reference serves. Refused when already paid, when there is no fee, or when
  the application is closed.
- **Reports:** the collections report shows application fees on a line of their own, "not on
  any student's fee account", outside the students' total. They are filtered by dates,
  method and class (the class applied for), and appear as their own section in the export.

## 2026-12-01 — Reviewing applications (Sprint 11, step 4)

- **Admissions → Applications** (new `view-applications` gate: `admissions.manage`, or
  `payments.record` so a bursar can open one to mark an office fee paid): every application with
  a count per status, filters by class and status, and a search by child's or parent's name,
  reference or phone. Phones are matched only when the search has at least four digits, so
  searching a name never matches every phone.
- **One application's page:** the child, the parent (phone shown as confirmed), the documents
  (opened through a controller that finds them through the application, in this school only),
  the fee, and the history from the activity log.
- **Decisions** (`admissions.manage` only), each with an optional note for the parent:
  - **invite** for an interview or test at a date and time from now on (it can be moved);
  - **offer a place**, refused once offers, accepted places and admissions reach the class's
    places;
  - **waiting list**;
  - **decline**.

  An offer can still be withdrawn (to the waiting list or declined) before the parent
  answers. Declined, withdrawn and admitted applications are closed.
- **Telling the parent** (Obed's choice D): their tracking page always shows the latest message
  and note. Email goes when they gave one; it doesn't resend the private link. SMS for
  invitations and offers only goes if the school turns on the new optional SMS event "An
  applicant is invited or offered a place" (off by default, since each SMS costs credit).

## 2026-12-01 — Acceptance and admission (Sprint 11, step 5)

- **The parent answers on their tracking page:** accept or decline an offered place, or withdraw
  the application at any point before admission. Declining an offer counts as withdrawing.
  Each answer is logged, with no staff member as the one who did it.
- **Admit** (`admissions.manage`, once the parent has accepted): makes the student through the
  usual `AdmitStudent` (the school's admission number, enrolled in the chosen stream of the
  class applied for, with the SHS programme), and adds the applying parent as a guardian with
  full access and pickup. A parent already on file by phone (a brother or sister at the school)
  is **linked, not added twice**. The application records the student and is closed. The
  parent then signs up to the parent app with "Get started" on the same phone; the tracking
  page tells them so.
- **Only for the current school year.** `AdmitStudent` enrols into the current academic year,
  and admitting adds the child to this year's registers and next billing run. So an
  application for next September's entry year can be accepted now, but is admitted when that
  year starts here; the screen says so. Alternative: let Admit create next year early.
  Rejected: academic years are set up by the school's own process, and starting one early has
  wide effects.

## 2026-12-01 — Admissions summary, clean-up and demo (Sprint 11, step 6)

- **Summary** at the top of Admissions → Applications: for each class open for applications,
  applied, invited, offered, accepted, admitted, places left (offers, acceptances and
  admissions count as taken) and fees paid, with totals. Two queries, however many
  applications.
- **`admissions:clean-up`**, every night at 02:30 (Obed's choice E): 12 months after an
  application is declined or withdrawn, its uploaded files are deleted and the documents
  marked "Removed". The application stays as a bare record of who applied, when and the
  outcome. Admitted children's documents stay. Logged.
- **`DemoAdmissionsSeeder`:** each demo school's entry classes (KG 1, Primary 1, JHS 1, SHS 1
  where taught) are open for next year, with applications at every stage and half the fees
  paid at the office. A mid-year Primary 3 place this year is already accepted, so Admit can be
  tried. One application per school has the fixed key `DemoAdmissionsSeeder::DEMO_KEY`, and
  the seeder prints its tracking link. The demo has no one who records payments, so those fees
  are marked paid directly rather than through the action.

## 2026-12-01 — PTA meeting days (Sprint 12, step 1)

- **Parents → PTA meetings** (`settings.manage`, Obed's choice E): a meeting has a name, a day,
  hours, a slot length (5–30 minutes, 10 by default) and an optional break, a booking window
  (closing before the meeting starts), who meets parents, and which classes (all by default).
  Changes go in the `meetings` log.
- **Slots** are the same for every teacher: from the start in steps of the slot length, leaving
  out any slot that would run into the break (`MeetingSlots`). Teachers block their own in
  step 2.
- **Who meets whom** (choice A, per meeting): a child's class teacher, plus (with "all teachers")
  each teacher of their subjects, from this year's assignments. A teacher of several subjects is
  listed once ("Kojo Addo: Mathematics, Science").
- **On the school calendar:** saving a meeting adds or moves its calendar event (an event at its
  start time), so parents see it with the other dates. Found while testing: on an edit, the
  meeting's cached (empty) calendar relation made a second entry. The event is now looked up
  by id.

## 2026-12-01 — Teachers' times for a meeting (Sprint 12, step 2)

- **Timetable → My PTA meetings** (any active member of staff): for each coming meeting they
  meet parents at, a teacher says where parents find them and taps any slot they are not
  available. A teacher with nothing set is free for every slot. Staff who manage settings can
  choose any of the meeting's teachers and set it for them.
- **A booked slot can't be blocked.** It shows as "booked", and blocking it is refused until the
  parent is moved.
- The bookings table (`pta_bookings`) came in this step rather than step 3, because blocking
  needs to know what is booked. The unique index (meeting, teacher, slot) is the last guard
  against booking a slot twice.

## 2026-12-01 — Booking in the parent app (Sprint 12, step 3)

- **Parents → PTA meetings** lists coming meetings that include one of the family's children.
  For each child: their class teacher first, then subject teachers (one row per teacher, the
  subjects joined), each with their free times. The next meeting is also a card on the
  Children page, highlighted while booking is open.
- **One time per teacher per child.** Two children with the same teacher means two times.
- **A parent is never in two places at once**, checked per guardian across all their children.
  Two guardians of the same child (say mother and father) can each book their own times; the
  child's booking with a teacher still blocks the other guardian from booking that teacher again.
- **Only the guardian who booked can change or cancel it**, and only while booking is open.
  After it closes, the school changes it (step 4). A cancelled booking is deleted; the activity
  log keeps booked, moved and cancelled.
- **Double booking:** the teacher's staff row is locked while checking, and the unique index
  catches anything that slips past; the parent sees "Someone has just booked that time".
- **Editing a meeting once parents have booked:** the day can't change, and every booked time
  must still be a slot. Alternative considered: moving bookings automatically, rejected because
  parents would not know their time had changed.

## 2026-12-01 — PTA meeting on the day (Sprint 12, step 4)

- **PTA meetings → On the day** (and "My list for the day" from My PTA meetings): a teacher's
  slots in order, each with the pupil, the family and what they want to talk about, a
  **Mark as came** button, and **Walk-in** on every free time. Staff who manage settings start
  on **every teacher at a glance** (booked, walk-ins, seen) and can open any teacher's list.
- **Walk-ins** go to a free time with one of the teacher's own pupils and the name of whoever
  came; no parent account is needed. They can be added up to the end of the meeting day, also
  for a family who phones before the day.
- **Who came** can be ticked only from the meeting day. Ticking and unticking are both logged.
- **The school can take a booking off the list** (the teacher, or settings staff), except for a
  family marked as came. Parents change their own only while booking is open.
- **Print-out:** one A4 page per teacher (dompdf), with a tick box per slot and free rows for
  writing in walk-ins. A teacher always gets their own list; settings staff can print one
  teacher or every teacher.

## 2026-12-01 — PTA meeting notices (Sprint 12, step 5)

- **`meetings:notices` every 15 minutes** (cron, like the other jobs). Each notice is stamped so
  it goes once, and the stamp is written before sending, so a failure never sends twice.
- **Booking open:** in-app and push to every family who sees, in the app, a child in one of the
  meeting's classes (one notice per parent, however many children). Not to contact-only links.
- **The evening before** (from 18:00; skipped if the scheduler only runs after 09:00 on the
  day): each parent's own times, e.g. "14:10 with Abena Asante (Ama); 14:30 with Kofi Owusu
  (Kwame)". **SMS only with this one**, and only if the school turns on the new optional event
  "A PTA meeting reminder, the evening before" (School profile → SMS). Alternative considered:
  SMS also when booking opens; rejected for cost, since every family would get it.
- **An hour before** each parent's first time (not once it has started): their times again,
  in-app and push only.
- Walk-in families have no parent account, so they get no notices.
- Opening any of these notices in the app goes to PTA meetings.

## 2026-12-01 — Demo PTA meetings (Sprint 12, step 6)

- **DemoMeetingsSeeder** (in the full seed, after fees): each demo school has a "First term PTA
  meeting" on a Friday afternoon three to nine days after seeding, booking open since the day
  before. Class teachers are in their classroom, subject teachers in the staff room, and one
  teacher is away for the last 40 minutes.
- About a quarter of families have booked their class teacher, and some a subject teacher too;
  families are picked by a hash of the child's id, because children are enrolled round the
  classes in turn and "every fourth child" landed on only three classes. A couple of busy
  teachers end up full, which shows the "no free times left" message.
- The demo parent has one time (their first child's class teacher, "Reading at home") and the
  rest free to try.
- **A primary class teacher's role** now reads "Class teacher, 7 subjects" rather than listing
  every subject; two or fewer are still named.
- Browser check (parent app, phone size): the next meeting shows on the Children page; booking
  marks the time the parent is already with another teacher as "with another teacher"; book,
  change time (topic kept) and cancel all work.

## 2026-12-01 — Analytics foundation and overview (Sprint 13, steps 1–2)

- **`analytics.view`** for the proprietor, headteacher and administrator (default roles, and
  granted once to existing schools by migration). Fee cards also need `finance.view`, so the
  administrator sees the school without its money. The bursar keeps the Sprint 9 finance summary.
- **Cache:** ten minutes per school, with a version number in the keys; saving a payment, bill,
  ledger entry, register mark, absence report, enrolment, student, term result, application or
  PTA booking bumps the version once per request (no cache tags on the database store). The page
  says "Updated 09:03 · Refresh".
- **Charts without a package** (choice B): line charts are an SVG path that stretches to its
  box (non-scaling strokes) with HTML axis labels, so text never shrinks on a phone; bars and
  stacked shares are plain HTML. Every chart has "Show as table". Colours are the validated
  reference palette (fixed order, separate dark steps, status colours kept apart). Hover and
  keyboard focus show the figures for a week.
- **Attendance** is counted as the registers count it: present or late, over every mark made.
  A week with no register is blank, never zero. Rate axes start just below the data (never
  closer than 10% of the top), so a dip from 96% to 92% is visible but noise is not a swing.
- **Pupils "joined"** are those admitted after the term's first day; first-day pupils were
  there from the start.
- Step 1 merged with step 2, because PHPStan only analyses the filters trait once a page uses it.
- Staff screens need two-factor in the browser, so the visual check renders the overview with
  the demo data into a temporary local page (deleted afterwards) at desktop, dark and phone widths.

## 2026-12-01 — Attendance analytics (Sprint 13, step 3)

- **Analytics → Attendance:** the term's weekly rate (a class against the whole school when a
  class is chosen), every class by week as a heat map, late arrivals, registers not taken, and
  pupils below the line with search, sort and paging. Each figure agrees with the registers mark
  for mark (tested).
- **Persistent absence line:** a school setting, 90% by default (choice E). Staff who manage
  settings change it on the page (50–99%); logged. Excused days count as days not attended.
- **Registers not taken** counts school days (weekdays in a term, not a holiday or closure)
  up to yesterday with no register for a class that has pupils on roll; today is left out
  because its register may still be coming.
- **Heat map colour:** one blue ramp, darker the further a week fell below full attendance;
  steps at 97%, 94%, the school's line and 10 points under it. Each cell shows its figure, so
  colour is never the only signal.
- **Dark mode:** the app's body sets no text colour, so every chart sets its own; caught in
  the dark-mode screenshots.
- The demo has registers only for recent weeks, so the dashboards show many registers not
  taken. Step 7 seeds a term of demo registers with realistic patterns.

## 2026-12-01 — Fee analytics (Sprint 13, step 4)

- **Analytics → Fees** needs both `analytics.view` and `finance.view` (gate
  `view-fee-analytics`): heads and proprietors, not the administrator or the bursar (the
  bursar has the finance reports themselves).
- **Built from the reports:** billed and paid from Term billing, money in and methods from
  Collections, owed from Debtors. A test checks each figure against its report to the pesewa,
  and that the age buckets and methods add up to the totals.
- **Age of debt:** payments clear the oldest charges first (FIFO over the ledger), and what is
  left is bucketed 0–30, 31–60, 61–90 and over 90 days. The buckets add up to the debtors'
  total exactly. (The plan said "0–30 / 31–60 / 61–90 / 90+": kept.)
- **Instalment plans:** a family on a plan (two or more instalments this term) is behind when an
  instalment's day has passed and part of it is unpaid, using the same schedule as the due-date
  reminders.
- **Collected through the term:** cumulative money in by week against a flat "billed this
  term" line, one money axis. Money in includes old balances paid, so it can pass the line.

## 2026-12-02 — Results analytics (Sprint 13, step 5)

- **Analytics → Results** works from the compiled term results (each pupil's total out of 100
  per subject, as on the report card), so it shows nothing until a class's results are compiled.
- **A pass is 50 or more.** The system had no pass mark: grade scales differ by level (A–F,
  1–9), so a score line is the one measure that compares across levels. Said on the page; easy
  to make a school setting later if a school asks.
- **Score bands** (80+, 70–79, 60–69, 50–59, below 50) rather than grades, for the same reason.
- **Last term** is the term before this one (the previous term this year, else the last of the
  year before). Pupils whose average across their subjects fell by 10 points or more are listed,
  biggest fall first.
- **By teacher** (choice D): the results of the subject and class pairs each teacher was given
  this year (teaching assignments), on the same page heads see, marked "For internal use".
  Teachers cannot open the page.

## 2026-12-02 — Pupils and families, the class teacher's panel, taking it away (Sprint 13, step 6)

- **Analytics → Pupils and families:** on roll by class (girls and boys), who joined (admitted
  after the first day of term) and left (withdrawn or transferred out), this academic year's
  applications by where each stands now, and PTA meetings (booked, walk-ins, came).
- **Applications "where they stand", not a funnel:** the system keeps each application's
  current status, not the path it took, so a true funnel (how many ever reached interview)
  would be a guess. In analytics a new application reads "Waiting for a decision" (the parent's
  word "Received" clashed with "all applications received").
- **The class teacher's panel** (choice A) on their dashboard: their own class only, with this
  term's attendance by week, today's register (a button to take it), pupils below the line,
  and the class's average once results are compiled.
- **Taking it away (choice F):** each analytics page downloads as an **Excel workbook (a sheet
  per panel) or PDF**, through the same export the finance reports use, rather than CSV files.
  Excel opens anywhere a CSV does and keeps each panel separate. The "Term at a glance" PDF is
  one A4 page (checked with the demo data): pupils, attendance, results and, with finance, fees
  as headline figures; attendance by class; results by subject; fees; admissions; PTA meetings.
  Fee figures only for staff with finance.view.

## 2026-12-02 — Analytics checks and demo registers (Sprint 13, step 7)

- **DemoAttendanceSeeder** (full seed, before the PTA meetings): registers for every school day
  of the term to yesterday, the same every run. About one pupil in 25 is often away (around 82%),
  everyone else around 97%; the sixth week dips (the rains); one upper class misses about one day
  in nine. Days that already have a register are left alone. Bulk inserts fire no model events,
  so the seeder drops the dashboard cache itself. On the demo: about 95.7% attendance and 23
  pupils below 90% at Greenhill.
- **Tenancy:** with both demo schools seeded, each figure (pupils, attendance marks, money owed,
  results) equals a count of that school's own rows only (tested).
- **Speed:** with about 600 pupils and a term of registers, the overview takes about 0.8 s
  worked out and well under 0.5 s from the cache (tested under 1 s and 0.5 s). Each detail
  page's figures take under 0.5 s on the full demo.

## 2026-12-02 — The staff file (Sprint 14, step 1)

- **New permissions** `hr.manage` (proprietor, administrator) and `leave.approve` (proprietor,
  headteacher), both sensitive (two-factor; only someone who holds one can give it). Granted once
  to existing schools by migration.
- **Staff file page** (Staff → a name; "My staff file" in the user menu). Employment details are
  plain columns, logged as usual. **Private details** (date of birth, Ghana Card, SSNIT number,
  address, bank account, mobile money number) use Laravel's `encrypted` cast, so the database
  holds ciphertext; they cannot be searched or sorted in SQL, which nothing needs. A change to
  them is logged as "private details changed" with the field names only; the model's own log
  never includes them (tested by searching every log entry for the values).
- **Who sees what:** staff who manage staff or HR see the file; private details and pay details
  only HR staff and the person themself; only HR staff edit. Staff see their own file read-only
  and are told to speak to the school office for changes.
- **Formats checked:** Ghana Card `GHA-123456789-0`, SSNIT number a letter and 12 digits, phone
  numbers normalised to +233, a contract needs an end date, bank pay needs a bank and account.
- **Kinds of staff** (choice F) and **how they are paid** (bank, mobile money, cash) are enums;
  `StaffKind::paysSsnit()` is ready for payroll.

## 2026-12-02 — Staff documents and staff dates (Sprint 14, step 2)

- **Documents** (contract, certificate, teaching licence, ID, other) are PDFs or photos up to 5 MB
  on the private disk, checked by their bytes (the same PrivateFile as chat and homework). Opened
  only by HR staff and the person themself, like private details. Adding and removing are
  logged; a removed document's file is deleted and its row soft-deleted.
- **Staff dates reminder** (`hr:reminders`, 07:30 daily): contracts, probations and document
  expiries in the next 30 days (or missed in the last 7) for people still working here, in one
  email to everyone who manages HR. Each date is reminded once; a renewed date is reminded
  afresh.
- **Email, not in-app:** staff screens have no notification bell, so the reminder is an email,
  and the same dates will show on the HR overview and the dashboard (step 6). The plan said "in
  the app and by email".

## 2026-12-02 — Leave types and balances (Sprint 14, step 3)

- **HR → Leave types** (`hr.manage`): an empty school is offered the usual types in one click:
  annual 15 working days, sick (no limit, recorded), maternity 84 calendar days (12 weeks,
  women), paternity 5 working days (men), compassionate 3, study (no limit, unpaid). Each school
  changes any; a type is switched off rather than deleted, so past leave keeps its name.
- **The leave year is the academic year.** Schools plan in academic years; a calendar-year
  leave year would split a school year in two.
- **Working days** skip weekends and public holidays and closures on the school calendar;
  calendar-day types (maternity) count every day. A request keeps the days worked out when it
  was made, so a holiday added later never changes it.
- **Balances** per person and year: the type's days (or their own, for part-time or someone who
  joined mid-year), plus days carried over (up to the type's limit), less approved and pending
  leave. Shown on the staff file; HR staff adjust a person's days, never below what they have
  already taken or asked for. Changes to types and a person's days are logged.
- The leave requests table came in this step, since balances count it; asking and approving is
  step 4.

## 2026-12-02 — Asking for and approving leave (Sprint 14, step 4)

- **HR → My leave** (every member of staff): what is left of each kind, asking for leave with
  the days worked out as dates are chosen, and their requests, which they can cancel while
  waiting or until approved leave starts.
- **HR → Leave** (`leave.approve` or `hr.manage`): requests waiting (approve, or decline with a
  reason the person sees), who is away day by day for the next four weeks, and all leave with
  search, status filter and pages. HR staff record leave for someone (asked on paper, or sick
  leave already taken); it still needs a decision.
- **Rules:** a balance never goes below zero (a request for more than is left is refused, and a
  waiting request already counts, so approving cannot overdraw); no overlapping leave; nobody
  decides their own leave; staff can ask for up to 14 days back (sick leave is often asked for
  afterwards), older leave is recorded by HR; leave stays within one academic year.
- **Emails:** a request to everyone who approves leave (not the person themself); the decision
  to the person. Queued emails name the school in their links, since a queued job has no
  request to take it from. Every request, decision and cancellation is logged.

## 2026-12-02 — Staff sign-in (Sprint 14, step 5)

- **"I'm here" on the dashboard** (choice D): each member of staff signs in once a day and signs
  out when leaving. After the school's late time (07:30 by default, a school setting HR staff
  change on the board) they are marked late; "late" is fixed when they sign in.
- **HR → Staff today** (`leave.approve` or `hr.manage`): counts and a list of everyone working
  here, in, late, on approved leave or not in (yet), for today or an earlier day, with a filter
  and search. HR staff record a sign-in for someone (forgot, or signed the book at the gate)
  with a reason; logged, and shown as "recorded by HR".
- No location or device checks: a sign-in is the person's own word, like the paper book it
  replaces. A check against the school's location would need the phone's GPS and is easy to
  add later if a school asks.

## 2026-12-02 — HR overview (Sprint 14, step 6)

- **HR → HR overview** (`leave.approve` or `hr.manage`): staff working here by kind, signed in
  today and on time over the last 30 days, on leave today, leave waiting; dates coming up in the
  next 60 days (or ended in the last 30 and not dealt with), each linking to the staff file;
  staff by department; leave taken this year by kind. No private details.
- **Dashboard reminder** for HR staff: staff dates needing attention in the next 30 days, the
  on-screen twin of the daily email.
- **Staff list download** (Excel, HR staff only): employment details only. Private details never
  leave the app in a download.

## 2026-12-02 — Demo HR data (Sprint 14, step 7)

- **DemoHrSeeder** (full seed, after the PTA meetings): every member of staff gets a kind
  (mostly permanent, some contract, a national service person), a department from the classes
  they teach, a grade, start date, gender, made-up private details and a way to be paid; two
  contracts and a teaching licence end within the month, to show the reminders; the usual
  leave types, some leave taken this year, two requests waiting and someone on leave today; and
  four weeks of sign-ins on working days (about 5% late), with today left for the demo user.
  The same every run; a school with sign-ins already is left alone.
- **Route gate for staff files:** the route guard test needs a `can:` check on every signed-in
  screen, so the staff file routes need `view-staff-files` (an active staff record, or
  `staff.manage` or `hr.manage`); which file and which parts are still checked on the page.

## 2026-12-02 — Payroll rates and the calculator (Sprint 15, step 1)

- **Rates are a platform table** (`payroll_rates`), the same for every school, changed only by
  Orange Tree staff who manage billing, in the console (Payroll rates). Each set applies from the
  first of a month until the next; a month is paid with the set in force then. A set already in
  force cannot be changed: a budget change is a new set. Seeded with the GRA monthly bands from
  1 September 2026 and SSNIT's 2026 limits.
- **Calculator:** SSNIT on basic salary held between the lowest and highest insurable earnings
  (GH₵587.79 and GH₵69,000); employee 5.5%, employer 13%; 13.5% to Tier 1 and the rest to Tier 2,
  so the tiers always add up. Chargeable income is taxable pay less the employee's SSNIT. PAYE is
  kept exact across bands (pesewas × basis points) and rounded once, half up. Tested at every
  band edge, both SSNIT limits and with worked examples.
- **To check:** SSNIT's 2026 notice gives the lowest contribution as GH₵79.40, which is 13.5% of
  about GH₵588.15; another source gives the lowest insurable earnings as GH₵587.79 (GH₵79.35). We
  use GH₵587.79 as agreed; if SSNIT's figure is the one to use, Orange Tree changes it in the
  console from the next month.
- Staff who pay no SSNIT (national service, volunteers) pay PAYE on what the school pays them.

## 2026-12-02 — Pay details (Sprint 15, step 2)

- **Permissions** `payroll.manage` (proprietor, bursar) and `payroll.approve` (proprietor), both
  sensitive; granted once to existing schools by migration. Gate `view-payroll` for either.
- **Payroll → Pay details:** everyone with this month's basic, allowances, what is taken off and
  an estimated take-home (the calculator on the month's rates); a panel per person to set the
  basic salary, add or end allowances (taxable or not) and deductions, and add or stop loans.
- **History is kept:** each pay item runs from a month until it ends; a raise ends the old basic
  and starts the new one. Every change is logged (log "payroll").
- **Loans and advances** (choice C): a total and a monthly repayment, taken until repaid; what is
  repaid comes from approved payslips, so a stopped or finished loan stops on its own.
- **Approved months never change:** pay items cannot start or end in or before the last approved
  month (PayrollLock). The runs and payslips tables came in this step, since the lock and loan
  balances read them; the run itself is step 3.
- **Who sees pay:** payroll staff and the person (a "Pay this month" section on their own staff
  file). HR staff without payroll permission and the headteacher see none.

## 2026-12-02 — The monthly payroll (Sprint 15, step 3)

- **Payroll → Monthly payroll:** start a month (not in the future; one at a time, in order: a
  month starts only when the one before is approved; only with rates for it). It is worked out
  from the pay details at once and again on "Work out again" or any one-off line.
- **Each payslip:** basic and allowances for the calendar days worked (choice B: from the start
  date, to the day someone left, less approved unpaid leave), rounded half up; one-off lines
  (bonus, overtime: ordinary taxable pay for now, as agreed; or a deduction); deductions; loan
  repayments up to what is left. SSNIT on the paid basic, PAYE on chargeable income.
- **A leaving date** (`staff.left_on`) is now recorded when someone is marked as having left,
  so a leaver is paid for the days of their last month.
- **Steps:** draft (payroll.manage) → submitted → approved (payroll.approve, never by whoever
  submitted it; or sent back with a reason) → paid (with the day the school paid). Submitting
  refuses a payslip that would take home less than nothing. Every step is logged with the
  month's totals.
- **Approved is locked for ever:** nothing recomputes, no one-off lines, no pay details in or
  before that month (tested); loans count as repaid only from approved months. Each payslip keeps
  a snapshot of the person's details (encrypted, since it holds account numbers), so it reads the
  same even after their file changes.

## 2026-12-02 — Payslips (Sprint 15, step 4)

- **Payslip PDF** (one A4 page each): the person's details from the payslip's snapshot, pay lines
  (untaxed ones marked), what was taken off (SSNIT on its base, PAYE on chargeable income,
  deductions, loan repayments), take-home, what the school paid to SSNIT and how it splits
  between Tier 1 and Tier 2, what is left on each loan, and this calendar year so far (approved
  months). Only the last four digits of an account or mobile money number are printed.
- **My payslips** (HR menu): a member of staff's payslips from approved months; drafts are never
  shown to staff (a draft's PDF says "draft, not approved" for payroll staff). Others' payslips
  answer "not found", like other people's private records.
- **All payslips in one PDF** for payroll staff to print and hand out (choice D); none are emailed.
- Submitting works a draft out again, so its payslips are recreated; links to a payslip are only
  handed to staff once it is approved and fixed.

## 2026-12-02 — Payroll files and deadlines (Sprint 15, step 5)

- **Files for an approved month** (Excel, or PDF), from the payslips' own figures and snapshots
  so they always match: **payment lists** (bank: name, bank, branch, full account number, amount;
  mobile money; cash or not set, flagged), **SSNIT Tier 1** (SSNIT number, Ghana Card, insurable
  basic, 5.5%, 13%, 18.5%, Tier 1, Tier 2; staff who pay none left out), **Tier 2**, and the
  **GRA PAYE return** (TIN = Ghana Card, basic, taxable and untaxed allowances, SSNIT, chargeable
  income, PAYE). Clean Excel for now (choice E); matched to SSNIT's and GRA's own templates when
  Obed has them.
- **Deadlines:** SSNIT by the 14th and PAYE by the 15th of the next month. Payroll staff get an
  email three days before, on the day and the day after while unpaid (`payroll:deadlines`,
  08:00); marking it "paid over" on the month stops them, and is logged.

## 2026-12-02 — Payroll corrections and cost (Sprint 15, step 6)

- **Corrections** ("Correct" on an approved month's payslip): pay still owed or an overpayment to
  take back, with a reason, into the next open month (the month after the last approved one).
  The approved payslip never changes; the new payslip shows "Correction for October 2026: …".
  Pay still owed is taxed in the month it is paid, at that month's rates (simple and how most
  payroll does it; GRA allows the earlier month to be re-filed instead, which is out of scope).
  A correction can be withdrawn while its month is not yet submitted; logged both ways.
- **Payroll at a glance** on Monthly payroll, for payroll staff only: cost to the school (gross
  plus the school's 13% SSNIT) and take-home for the last twelve approved months, and the latest
  month's cost by department (from the payslips' snapshots). Kept out of the analytics pages,
  since heads there may not see salaries.

## 2026-12-02 — Demo payroll (Sprint 15, step 7)

- **DemoPayrollSeeder** (full seed, after HR): a proprietor (`proprietor@…test`) and a bursar
  (`bursar@…test`) login with the demo password, so payroll can be tried (both need two-factor,
  like the other money roles); pay details for everyone (basic by grade, responsibility allowance
  for class teachers, transport, welfare dues, a few salary advances); the last three months
  worked out, approved and paid, SSNIT and PAYE paid over except for the latest month (so the
  deadlines show); and a correction waiting for this month. This month is left to run.
- Checked by eye: a demo payslip agrees with a hand calculation to the pesewa.

## 2026-12-02 — Routes, stops and buses (Sprint 16, step 1)

- **Permissions:** `transport.manage` (proprietor, headteacher, administrator) and
  `transport.board` (proprietor and a new **Bus attendant / driver** role, the tenth default
  role). Added once to existing schools by migration, including the new role.
- **Transport → Routes and buses:** buses (name, number plate, seats for pupils), and routes with
  a bus, driver, attendant (any staff) and optionally an optional Transport fee item (each fee
  item charges one route only). Stops are kept in morning order with pick-up and drop-off times;
  editing keeps each stop (so riders stay on it) and a stop pupils ride from cannot be removed.
  Changes are logged (log "transport").

## 2026-12-02 — Bus riders (Sprint 16, step 2)

- **Seats are checked per route and trip**, not across routes: a bus often does a first and a
  second round, so each route it serves may fill it. Adding a pupil locks the route row so two
  people cannot overfill the bus at once. A bus's seats cannot drop below its fullest trip.
- **History is kept** like bed allocations: a change ends the old row the day before and starts a
  new one (a second change on the same day replaces that day's row). Logged under "transport".
- **The route's Transport fee item** is ticked when a pupil joins and unticked when they leave the
  route or the bus (through SetFeeOption, so the fee change is logged under "fees" too).
- **Must be met** is stored per rider, ticked by default for Creche, Nursery and KG, and can be
  ticked for an older pupil. Pupils who leave the school or graduate stop riding.
- Alternatives: one seat count across all routes of a bus (rejected: blocks second rounds);
  working out "must be met" from the class each time (rejected: no way to flag an older pupil).

## 2026-12-02 — Bus trips (Sprint 16, step 3)

- **One trip per route, direction and day**, started from the attendant's phone (Transport → My
  bus). Each rider gets one mark: on the bus, not here, dropped off (at school in the morning, at
  their stop in the afternoon) or back to school. Riders are listed in stop order, reversed in the
  afternoon. "Arrived at school" marks everyone still on the bus as at school; the afternoon trip
  cannot finish while anyone is on the bus.
- **Must be met:** the attendant hands the pupil only to someone on their approved list, checked
  exactly as at the gate (`ReleaseChild::verifyCollector`): a guardian who may pick up by face; a
  pickup person by PIN and face; today's substitute by one-time code and face. Restricted people are
  never offered. The collector is stored on the mark. Otherwise the pupil comes back to school.
- **The office is told** on Transport today, which refreshes every 15 seconds (polling, as the
  shared-hosting rules require) and lists pupils brought back to school at the top. Parents are
  told in step 4.
- **Who marks:** the route's named driver or attendant (`transport.board`), or anyone with
  `transport.manage` for any route. Bus staff may see the pickup photos of pupils on their routes
  only, for the face check.
- Alternatives: creating a gate `Pickup` record for each bus hand-over (rejected: it would show the
  pupil as collected at the gate and send a second notice); hand-over by name only, without the PIN
  (rejected: weaker than the gate, and the PIN is what pickup persons already carry).

## 2026-12-02 — Parents and the bus (Sprint 16, step 4)

- **Bus section** in the parent app (`/parent#/bus`, linked from Children when a child rides):
  route, bus, stop and times, today's trips as the attendant marks them (the page checks again
  every 30 seconds while open), and the days off the bus. Parents see only their own children.
- **Not taking the bus:** a guardian with full access picks today or a day in the next four weeks
  and the morning, afternoon or both; a trip that has already left today cannot be changed. One
  entry per child per day; undo deletes it (logged). The attendant sees it on their sheet.
- **Notices (choice E):** in-app and push when a child gets on the bus, is dropped off (at school
  in the morning, at the stop in the afternoon, with the collector's name) or is brought back to
  school. "Not here" sends nothing. SMS only through the new optional event "A child gets on or
  off the school bus", off until the school turns it on. Sent at once, like the gate's notice.
- The children list loads the bus flag for all children in one query (the query-count test).

## 2026-12-03 — Transport reports (Sprint 16, step 5)

- **Transport → Transport reports** (transport.manage), three reports built as `ReportTable`s so
  they show on screen and download as Excel or PDF through the existing `ReportExport`:
  riders by route and stop (with "must be met" and the main contact's phone, plus seats by route),
  the trip register for a period (rode, not here, back to school, marked, start and finish
  times), and hand-overs and returns (afternoon only: pupils brought back to school, and pupils
  who must be met with who they were handed to).
- Figures at the top: riders, seats filled (the fuller trip of each route against its bus, so a
  bus doing two rounds counts its seats once per route), trips and rides in the period, and
  pupils brought back to school. Periods are a year or less; the default is the last 30 days.

## 2026-12-05 — Demo transport (Sprint 16, step 6)

- `DemoTransportSeeder` (run by `migrate:fresh --seed`): per demo school three buses and routes
  with stops, drivers, a bus attendant login (`bus@{sub}.test`, the demo password) who runs Adenta –
  East Legon, about one day pupil in nine riding (the demo parent's day children from Ritz
  Junction, the Primary 4A child flagged "must be met" so the aunt's PIN hand-over can be tried),
  ten past school days of trips (a few "not here", one pupil brought back to school, every
  must-be-met drop-off with a named guardian), and one "not taking the bus" day ahead. Today's trips
  are left for the demo user. A school that already has routes is left alone.
- Past trips are written straight to the tables (not through `RunTrip`), so no notices are sent
  for history.
- Route stops are now logged too (log "transport"), closing a gap found in the final check.

## 2026-12-07 — Store items and the stock ledger (Sprint 17, step 1)

- **Permissions:** `stores.manage` (items, stock, counter, issuing: proprietor, administrator,
  bursar, Storekeeper), `stores.request` (asking the store: every staff role except gate and bus
  staff) and `stores.approve` (approving requests: proprietor, headteacher, administrator). Manage
  and approve are sensitive (money and approvals). Added to existing schools by a migration, like
  transport. A third permission for approving was needed so the head can approve without running
  the store.
- **Storekeeper role** without required two-factor, like gate and bus staff: SPEC section 5 names
  the four roles that need it. Open for Obed: the storekeeper takes cash at the counter, so it may
  belong on that list.
- **Sizes are rows (choice D):** each size is its own `store_items` row sharing the item's name,
  category and unit; the form saves them together. Unique per school on name + size (size '' for
  an item without sizes). A size with stock history cannot be removed, only marked not stocked.
- **Categories** are typed with suggestions and created on first use, rather than a separate
  settings screen.
- **Stock ledger:** `stock_movements` is append-only (changes and deletes throw, like the fee
  ledger). `StockLedger::post()` is the only writer: it locks the item row, refuses to go below
  zero, keeps `on_hand` (a cached sum of the movements) and the average cost (choice B), and
  records the balance after each movement. Costs are pesewas per unit; stock coming in at a cost
  moves the average, everything else moves at the current average.

## 2026-12-07 — Goods received and adjustments (Sprint 17, step 2)

- **Stores → Goods received:** a delivery is the supplier, their invoice or waybill number, the
  day it came in (today or in the past year) and its lines (item, quantity, cost of one). The
  lines are the delivery's stock movements (source = the delivery), not a second table, so the
  ledger stays the only record of stock. All lines are saved or none. Picking an item fills the
  cost with its average cost as a starting point.
- A delivery is never changed or deleted (like the ledger); a mistake is put right with an
  adjustment, which keeps the history honest.
- **Adjustments** live on each size's **stock card** (open it from the stock figure on Store
  items), beside its movements and running balance. Adding: opening stock, found, other. Taking
  out: damaged, lost or stolen, expired, other. "Other" needs a note; the reason and note are kept
  on the movement. Stock added may carry a cost (opening stock usually does), otherwise it comes in
  at the average cost.
