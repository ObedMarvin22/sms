# Progress

Every step and "Done when" line from `docs/ROADMAP.md`. Tick each one as it is finished.

---

## Sprint 0 — environment and project creation

- [x] 1. Check the local environment, report versions and anything missing, ask Obed for the
      server's PHP and MySQL/MariaDB versions, confirm the latest Laravel supports that PHP version.
- [x] 2. Create the project with the Laravel installer (Livewire starter kit, built-in auth, Pest,
      MySQL). Initialise Git and make the first commit.
- [x] 3. `php artisan install:api`; install the SPEC section 2 packages and publish their
      config/migrations; Larastan with `phpstan.neon` at level 5.
- [x] 4. Configure `.env` and `.env.example` (`APP_BASE_DOMAIN=localhost`, database queue/session/
      cache, Mailpit, SMS `log` driver); create `orange_sms` and `orange_sms_test`; point
      `phpunit.xml` at the test database.
- [x] 5. Folder structure from SPEC section 15, `docs/PROGRESS.md`, `docs/DECISIONS.md`,
      `.github/workflows/tests.yml`.

Done when:
- [x] the app runs at `localhost:8000`
- [ ] tests pass locally and in CI — **local: yes** (also on a fresh clone of the repo).
      **CI: blocked.** GitHub did not start the job: "your account is locked due to a billing
      issue". Re-run once the GitHub billing is fixed.
- [x] first push is on GitHub (`ObedMarvin22/sms`: `main` + `s0/*` branches)

**STOP for review.**

---

## Sprint 1 — foundation: tenancy, auth, roles

- [x] 1. `schools` migration, model, factory, `SchoolStatus` enum.
- [x] 2. `CurrentSchool` holder bound in the container.
- [x] 3. `IdentifySchool` middleware and the subdomain route group (web + API). Unknown → 404;
      suspended → suspended page.
- [x] 4. `BelongsToSchool` trait + Pest architecture test.
- [x] 5. Users per school: nullable `school_id`, composite unique email, login scoped to the
      current school, `EnsureUserBelongsToSchool` middleware for sessions and tokens.
- [x] 6. spatie/laravel-permission with teams (`school_id`); `SeedDefaultRoles` Action with the
      eleven roles and their permissions; team id set in `IdentifySchool`.
- [x] 7. Orange Tree console on `admin.localhost`: platform-user guard, `CreateSchool` Action
      (school, roles, invitation for first administrator), list of schools.
- [x] 8. Activity log on users and roles.
- [x] 9. Staff 2FA (starter kit's feature if present; otherwise note it for Sprint 4).
- [x] 10. Seeder: two demo schools (`greenhill`, `hillview`) with an admin each.

Done when:
- [x] each subdomain shows its own school's login; unknown subdomain 404s; suspended shows the page
- [x] a Greenhill user cannot log in on Hillview; a Greenhill session/token is rejected on Hillview
- [x] creating a school in the console seeds roles and invites the admin
- [ ] isolation and architecture tests pass; CI green — **local: yes (182 tests). CI: still blocked** by the GitHub billing lock (job not started).

**STOP for review.**

---

## Sprint 2 — school setup and academic structure

- [x] 1. Staff app shell: layout with school logo and colours; sidebar filtered by permissions.
      (Logo shows initials until step 2 adds uploads.)
- [x] 2. School profile and settings (logo upload under the school's storage folder, colours,
      contacts, levels offered, settings JSON).
- [x] 3. Academic years and terms/semesters (dates, census date, one current year/term).
- [x] 4. Levels, classes and streams with default class generation from levels offered.
- [x] 5. Subjects (preset list per level, editable) and SHS programmes with core/elective subjects.
- [x] 6. Class–subject mapping.
- [x] 7. Setup wizard for new schools (steps 2–6 in order); student entry blocked until a current
      term and a class exist.
- [x] 8. Permission checks on every screen, with tests that a teacher is refused on settings screens.
- [x] 9. Staging environment checklist written to `docs/DEPLOYMENT.md`.

Done when:
- [x] a fresh school completes the wizard unaided — tested end to end via the Actions; the
      wizard's states and banner were checked in the browser (a full click-through is for Obed's review)
- [x] logos cannot be read across schools
- [x] teacher refused on settings (tested)
- [ ] CI green

**STOP for review.**

---

## Sprint 3 — people and attendance

- [x] 1. Staff records, email invitations, role assignment, teaching assignments.
- [x] 2. Students with per-school admission number format, generated under a row lock
      (concurrency test).
- [x] 3. Enrolment on admission; promotion, transfer and withdrawal create new enrolment records.
- [x] 4. Guardians: create/link, relationship, access level, primary contact, `+233`
      normalisation, duplicate detection by phone. (Obed: parent accounts are per school.)
- [x] 5. Excel import for students + guardians: template download, dry-run preview with row
      errors, queued chunked import (100 rows per job).
- [x] 6. Daily attendance register by class teacher; lock at a school-set time; admin-only edits
      after lock, logged.
- [x] 7. Absence notification to guardians (in-app + log for now).
- [x] 8. Student search, class lists, printable class list PDF.
- [x] 9. Seeder upgrade: ~600 students per demo school with guardians; list pages stay fast.

Done when:
- [x] 600-row import works with clear errors (closed in Pilot preparation step 2: a made-up
      600-row file with planted mistakes lists each one by row and column, then imports cleanly)
- [x] concurrent admissions never collide (tested)
- [x] promotion keeps history
- [ ] teachers can only register their own class
- [ ] absence creates notification
- [ ] CI green

**STOP for review.**

---

## Sprint 4 — fees, payments, parent PWA, SMS

- [x] 1. Fee items, fee structures (class × day/boarding), optional items, discounts,
      scholarships, instalment plans.
      - [x] Part A: Money, fee items, fee structures per term, residence, optional items.
      - [x] Part B: discounts, scholarships, instalment plans (applied to bills in step 2).
- [x] 2. `GenerateTermBills` queued, chunked job; arrears carried forward. (Built as
      `StartTermBilling` + `BillStudentsChunk`; the ledger table and bill debits came forward from step 3.)
- [x] 3. Append-only ledger, `Money` cast, balance calculation, `RecordPayment` Action, receipt
      numbers under row lock, receipt PDF. (Plus reversals, balance adjustments, statement and
      the guardian payment notice.)
- [x] 4. Paystack: `PaystackClient`; subaccount creation from the console; transaction
      initialisation; webhook with signature check, verify call and idempotency; nightly
      reconciliation command. All tested with `Http::fake()`. (Not yet tried against Paystack's
      test mode with real test keys: needs Obed's test account.)
- [x] 5. SMS: `SmsGateway` interface, `log` driver, one provider driver (ask Obed which),
      notification channel, per-school credit wallet with low-credit warning; absence and
      payment notifications via SMS where enabled. (Arkesel, Obed's choice. Not yet sent for
      real: needs Obed's Arkesel key and an approved sender ID.)
- [x] 6. Parent API v1: phone OTP activation, password, Sanctum tokens, endpoints for children,
      attendance, bills, payment initialisation, announcements, notifications (scoped strictly
      to the guardian's own children — tested).
      - [x] Part A: phone code (activation and new password), password login, tokens, rate limits,
            parent-only users refused on the staff login.
      - [x] Part B: children, attendance, bills, statement, payment initialisation, notifications.
            (Announcements endpoint moved to step 8, Obed's OK.)
- [x] 7. Parent PWA v1 (Vue 3): login, children list, child dashboard, announcements,
      notifications; manifest + service worker; installable. (News screen added in step 8.
      Install prompt not tried on a real phone yet.)
- [x] 8. Announcements: school-wide and class broadcasts. (In-app only; staff screen, API and
      the parent app's News tab.)
- [x] 9. SaaS census command and invoices in the console. (Cut line: 8 and 9 may slip a week.)
      (Plans, daily `saas:census`, Billing page per school, Invoices list, PDF. Read-only lock
      for overdue schools moved to Pilot preparation step 4.)
- [x] 10. Staff 2FA if not done in Sprint 1. (Done in Sprint 1 step 9; checked at the end of
      Sprint 4 that every new staff screen sits behind `two-factor.required`.)

Done when:
- [x] term bills correct for day and boarding students (tested)
- [ ] Paystack test payment updates balance, issues receipt and SMS — **tested with faked
      Paystack only.** Needs Obed's Paystack test keys on staging for a real test payment.
- [x] duplicate webhook recorded once and bad signature rejected (tested)
- [x] a parent sees only their own children (tested)
- [x] SMS stops when credit runs out (tested; real sending through Arkesel not tried yet)
- [ ] CI green — **local: yes (993 tests). CI: still blocked** by the GitHub billing lock.

**STOP for review — Phase 1 complete.**

---

## Pilot preparation (no new features)

- [x] 1. `docs/DEPLOYMENT.md`: first-time server setup and the release script. (Plus
      `scripts/release.sh`, `app:preflight`, security headers and R2 backups. Tried against a
      local clone; not yet run on Stellar Plus.)
- [x] 2. Import tooling hardened for the pilot school's real data. (Balances brought forward,
      day/boarding, duplicates refused, messy cells, error report. Not yet tried with the pilot
      school's own file.)
- [ ] 3. Fix bugs found during pilot testing on staging.
- [x] 4. Read-only lock for schools past the SaaS grace period: staff can view but not change;
      parents keep access (SPEC section 8). (Added in Sprint 4 step 9, Obed's OK. Automatic 14
      days after the due date; Orange Tree can keep a school open; fee payments still allowed.)
- [x] Added with Obed's OK while staging is set up: parents download the fee statement and
      receipts as PDFs (staff get the statement PDF too), and `DemoParentSeeder` for testing.

---

## Phase 2

### Sprint 5 — assessments

Agreed with Obed (2026-11-23): default weights 30% continuous assessment / 70% exam; several
tasks inside each part; a head or administrator unlocks a submitted sheet with a reason; parents
see marks only on the published report card (Sprint 6); Creche and KG get comments per learning
area, no numbers. Pilot preparation step 3 stays open until Obed has tested staging.

- [x] 1. Assessment schemes per level and year: parts (class work, tests, project, exam) with
      weights that add up to 100; descriptive for Creche/Nursery/KG; defaults; copy from last year.
- [x] 2. Tasks: a teacher adds tasks (name, date, maximum mark) under each part, only for the
      subjects and streams they teach.
- [x] 3. Score entry sheet per teaching assignment: students × tasks, keyboard-friendly, saves as
      the teacher types, Absent / Exempt; the class teacher views every subject of their class.
- [x] 4. Submit and lock; a head or administrator unlocks with a reason; every later change logged.
- [x] 5. Progress overview for heads: every class and subject's sheet status and teacher.
- [x] 6. Creche/KG comments per child and learning area, with the same submit and lock.
- [x] 7. Speed (query-count tests at a full term's marks) and demo assessment data.

Done when:
- [x] a teacher can enter and submit marks only for their own subjects and classes (tested)
- [x] a submitted sheet cannot change without an unlock, and every change is logged (tested)
- [x] the head can see at a glance which sheets are missing (Assessment → Progress; screen tests pass, not yet seen in the browser by a head)
- [x] part scores are worked out correctly from tasks and weights, with Absent/Exempt (tested)
- [x] local suite green (1,228+ tests); GitHub CI not checked from here (no `gh`)

**Sprint 5 done (2026-11-24).** Obed asked to carry straight on to Sprint 6 and review both
together, so there was no stop here. Deferred: comment bank for early years; reminders to
teachers (needs staff notifications); a head's demo login (heads need two-factor, set up by
Obed); showing marks to parents during the term (per-school option, in the backlog).

### Sprint 6 — grading and report cards

Obed (2026-11-24): build Sprint 6 straight after Sprint 5 and stop when Sprint 6 is done, then
test the whole application. Defaults below were chosen by Claude to keep going; each is recorded
in DECISIONS.md and can be changed at the review.

Defaults: grade scales per level, all editable: NaCCA proficiency levels for Primary (80+
Highly proficient, 68–79 Proficient, 54–67 Approaching proficiency, 40–53 Developing, below 40
Emerging); BECE-style 1–9 for JHS; WASSCE-style A1–F9 for SHS; early years have no grades.
Aggregates: JHS = English, Mathematics, Science, Social Studies + best 2 others (6 grades);
SHS = English, Core Mathematics, Integrated Science + best 3 electives. Class positions off by
default (a school setting turns them on). Report cards are published per class by the head.

- [x] 1. Grade scales and bands per level, with the defaults above; Settings → Grading.
- [x] 2. Term results: when a sheet is submitted, each student's subject total and grade is
      stored (a snapshot), plus class average and, if turned on, subject and overall positions;
      aggregates for JHS and SHS.
- [x] 3. Remarks: the class teacher's remark, conduct and interest per child per term; the
      head's remark (suggested from the overall result, editable); attendance summary.
- [x] 4. Report card templates per level (early years, primary, JHS, SHS) with dompdf: school
      logo and colours, results, grades, remarks, attendance, next term's start date.
- [x] 5. Generating report cards as queued jobs in batches of 15, per class, stored as PDFs.
- [x] 6. Head's approval and publishing per class; parents see results and download the report
      card in the parent app, with a notification.
- [x] 7. Promotion rules per level (minimum average; head can override) feeding end-of-year
      promotion.
- [x] 8. Speed (query counts, a full school's batch) and demo results and report cards.

Done when:
- [x] grades and aggregates match hand-worked examples for every level (tested: band edges, rounding, JHS and SHS aggregates, class results)
- [x] a class's report cards generate in the background and match the template (15 per job; JHS card checked by eye as a PDF)
- [x] parents see a report card only after the head publishes it (tested; Results tab checked in the parent app)
- [x] local suite green; GitHub CI not checked from here (no `gh`)

**Sprint 6 done (2026-11-30). STOP for review**, as Obed asked: Sprint 5 and Sprint 6 are
reviewed together, then the whole application is tested.

Not checked in the browser yet: the head's pages (Progress, Report cards, approving and
publishing, the promotion override), because heads must set up two-factor at first sign-in.
The demo now has `head@greenhill.test` for that. Deferred: per-school aggregate rules; a zip of
a class's report cards; reminders to teachers; showing positions per subject on the parent app.

### Sprint 7 — parent–teacher chat (PTI)

Obed (2026-11-30): build Sprint 7 with the recommended choices. Parents can message the class
teacher and the child's subject teachers; chats refresh every 12 s while open and the list every
30 s; the urgent SMS fallback is built now (off unless the teacher ticks "urgent", default delay
30 minutes); teachers get an email for messages unread after 1 hour; quiet hours default to
18:00–07:00 and weekends, per teacher; parents see "Teachers usually reply within 2 school
days"; heads review only reported threads or after a logged complaint.

- [x] 1. Threads and messages: one thread per child, guardian and teacher; who may message whom;
      messages never deleted; read marks.
- [x] 2. Teacher inbox (staff app): threads, unread counts, conversation, reply, polling.
- [x] 3. Parent chat (parent app): Messages tab over `/api/v1`, polling, "Seen" marks.
- [x] 4. Attachments: photos and PDFs up to 5 MB, private per school.
- [x] 5. Class broadcasts from the class teacher; parents reply privately.
- [x] 6. Notifications: web push, email to teachers after 1 hour, quiet hours, urgent SMS fallback.
- [x] 7. Safeguarding and context: report button, head review (logged), response expectation,
      threads move to the class teacher when a teacher leaves, teacher's context panel.
- [x] 8. Speed (query counts for polling) and demo chat data.

Done when:
- [x] a parent and a teacher can chat about a child, and only the right people can (tested; both apps checked in the browser)
- [x] messages can never be deleted, and every head review is logged (tested; the review screen is not browser-checked, heads need two-factor)
- [x] polling is cheap: the same number of queries for small and large inboxes (tested)
- [x] local suite green; GitHub CI not checked from here (no `gh`)

**Sprint 7 done (2026-11-30). STOP for review.** Not checked in the browser: Message review and
Message settings (heads and administrators; heads need two-factor), and a real push arriving on
a phone (needs VAPID keys on the server and an https site; the embedded browser blocks
notifications). Deferred: homework in the teacher's context panel (Sprint 8); WhatsApp as the
urgent fallback (Phase 3); a staff-side badge for unread messages in the sidebar.

### Sprint 8 — pickup, homework, boarding

Obed (2026-11-30): build Sprint 8 with the recommended choices: 6-digit pickup PINs (resendable)
and same-day 6-digit substitute codes; a 13:00 substitute cut-off set per school; a photo
required for permanent pickup persons; the handover screen for gate staff (whole school) and
class teachers (their class); release notices by push and in-app, SMS only if the school turns
it on; homework shown with a "new" badge and a 17:00 push summary; exeats approved by the
child's house master or a head; the three parent backlog items below built in this sprint.

- [x] 1. Homework: teachers set homework by class and subject (with a file); parents see it per
      child; the teacher's context panel shows it; a 17:00 push summary.
- [x] 2. Pickup persons: parents register them (photo, phone, relationship, vehicle), for some
      children, permanent or for dates; SMS confirmation code; personal PIN; removal at once;
      every guardian told of changes.
- [x] 3. One-time substitutes before the cut-off: a same-day code by SMS; class teacher and gate
      staff alerted.
- [x] 4. Restrictions ("not allowed to collect"), set only by heads and administrators.
- [x] 5. Handover screen: today's people, photos, substitutes, restrictions; check face and PIN;
      release logged and parents told; first pickup verified; hold when not verified.
- [x] 6. Boarding: houses, dormitories, beds, bed allocations, house masters.
- [x] 7. Exeats: parent requests, house master or head approves, departure through the handover
      check, return recorded.
- [x] 8. Parent backlog: permission slips (agree, optional payment); requests to update contact,
      emergency and medical details (school approves); school documents for parents.
- [x] 9. Speed and demo data.

Done when:
- [x] a child is released only to a verified, authorised person, and every release is logged (tested; handover checked in the browser)
- [x] restrictions cannot be changed by parents and always show at handover (tested)
- [x] parents see homework and can request an exeat; house masters approve it (tested; homework checked in the browser)
- [x] local suite green; GitHub CI not checked from here (no `gh`)

**Sprint 8 done (2026-11-30). STOP for review.** Not checked in the browser: Restrictions,
Boarding houses, Exeats, Documents, Change requests and Permission slips as a head or
administrator (they must set up two-factor first), and the exeat screens (the demo data has no
boarders, so as not to disturb the fee demo). All are covered by tests. Deferred: demo
boarding data; photos of guardians for the handover screen; SMS for "child collected"
(built, off until a school turns it on).

### Sprint 9 — finance reports and dry run (done 2026-12-01)

Obed (2026-11-30): build Sprint 9 with the recommended choices: reports for everyone with
`finance.view` (bursar, proprietor, head); Excel and PDF exports; "overdue" means overdue
instalments where a plan exists, otherwise earlier terms' arrears; flagged Paystack
transactions are marked resolved with a logged note; the dry run covers both demo schools and
every level, with written findings; the open parent backlog goes to a short "Parent app 2"
sprint after Sprint 9.

- [x] 1. Collections report: payments by date range, method, day and class; the daily cash-up
      per recorder; Paystack charges; reversals.
- [x] 2. Debtors report: who owes, earlier-term arrears and this term, overdue instalments;
      filters; guardian phones; a link to the fee-reminder SMS.
- [x] 3. Term billing summary: billed against collected per class and fee item, collection
      rates, discounts and scholarships.
- [x] 4. Paystack reconciliation: flagged transactions, marked resolved with a logged note.
- [x] 5. Finance dashboard: collected this term and today, outstanding, collection rate, weekly
      chart, top debtors by class.
- [x] 6. Exports: Excel and PDF for every report.
- [x] 7. Report-card dry run on both demo schools, all four templates, findings in
      `docs/DRY-RUN.md`.
- [x] 8. Fixes from the dry run, and report speed at full-school size.

Done when:
- [x] collections, debtors and billing totals match the ledger exactly (tested)
- [x] every flagged Paystack transaction can be resolved, and the resolution is logged (tested)
- [x] the dry run is written up and its fixes are in (both schools, all levels)
- [x] local suite green (1,535 passed, 2 skipped)

### Parent app 2 — the parent backlog (done 2026-12-01)

The four parent features agreed on 2026-11-24. Choices (Obed, "Go" with the recommendations):
any guardian with app access may report an absence; due-date reminders go by push and in-app,
by SMS only if the school turns on the fee-reminder SMS event; every online payment gets lines
(one per child); "add to my calendar" is an `.ics` download; holidays block registers.

- [x] 1. Parent reports an absence (today until the register locks, or up to 30 days ahead, up
      to 14 days long); the register opens with the child excused and labelled; no absence
      notice for a reported child; Today's attendance lists the reports.
- [x] 2. School calendar: holidays, closures and events; Ghana's public holidays pre-filled;
      holidays block registers and absence reports; parent Calendar page with `.ics`.
- [x] 3. Fee due-date reminders: daily job, 3 days before and 1 day after; push and in-app,
      "Pay now" with the amount due; next due date on the child's card.
- [x] 4. One payment for several children: transaction lines, a receipt per child.
- [x] 5. Demo data and a browser check of the parent app.

Done when:
- [x] a reported absence shows as excused and sends no absence SMS (tested)
- [x] no register can be taken on a holiday (tested)
- [x] a payment for several children gives each child their own receipt and ledger entry (tested)
- [x] local suite green (1,585 passed, 2 skipped)

**STOP for review.**

(Each Phase 2 sprint will be broken into steps here before it starts. Phase 3 needs Obed's
go-ahead.)

### Parent app backlog (agreed 2026-11-24, not yet scheduled)

Obed: keep the roadmap order as it is, but make sure every feature is delivered. These parent
features came up while reviewing the parent app; each gets a slot when its sprint is planned
(or a short "Parent app 2" sprint after Sprint 9, if Obed prefers).

- [x] Parent reports an absence before the register ("Kofi is sick today"); shows on the
      register as excused, reported by parent, and no absence SMS is sent.
- [x] One payment for several children (one Paystack checkout, a receipt per child).
- [x] Fee due dates from instalment plans, with push reminders and "Pay now".
- [x] School calendar: term dates, holidays and school events, "add to my calendar".
- [x] Permission slips (excursions) with agree and optional payment. Fits Sprint 8. Done in Sprint 8.
- [x] Parent asks to update contact details, emergency contacts and medical notes; the school
      approves each change. Fits Sprint 8. Done in Sprint 8.
- [x] School documents for parents (booklist, rules, uniform list). Fits Sprint 8. Done in Sprint 8.
- Later: children in two schools under one login; feeding or canteen wallet; Twi, Ga and Ewe;
  optional per-school setting to show submitted marks to parents during the term.

---

## Phase 3

### Sprint 10 — timetable (done 2026-12-01, Obed's go-ahead)

Choices (Obed, "Go" with the recommendations): lessons placed by hand with clash and target
checks (no automatic generator yet); named bell schedules, one per class; no rooms, an optional
venue note per lesson; SHS elective blocks included; cover for absent teachers later.

- [x] 1. Bell schedules: periods, breaks and assembly with times; each class follows one; the
      usual Primary day (35 minutes) and Secondary day (40 minutes) set up in one step.
- [x] 2. Weekly period targets per class and subject, with level defaults; teachers from the
      teaching assignments, subjects with no teacher flagged.
- [x] 3. Timetable builder: a stream's week, clash checks (teacher double-booked refused; over
      target and overloaded day warned), periods still to place, SHS elective blocks, one
      timetable per term, copy last term's.
- [x] 4. My timetable for teachers, "now and next" on their dashboard, any class or teacher for
      heads, PDFs per class, per teacher and the whole school.
- [x] 5. Publishing (draft until the head publishes; changes after that logged); the child's
      timetable in the parent app, SHS children seeing their own electives.
- [x] 6. Demo timetables for both schools, a speed check at full size, a browser check.

Done when:
- [x] no teacher can be placed in two classes at the same time (tested)
- [x] a parent sees only their child's timetable, with their own electives (tested)
- [x] the builder stays quick at full-school size (tested)
- [x] local suite green (1,636 passed, 2 skipped)

**STOP for review.**

### Sprint 11 — online admissions (done 2026-12-01, Obed's choice)

Choices (Obed, "Go" with the recommendations): an application fee paid online through Paystack
or marked paid at the office; the parent's phone confirmed by SMS code before sending, with
rate limits and a hidden trap field; the form on the school's own address, no account needed;
parents kept up to date on a tracking page, by email when given, and by SMS for invitations and
offers only if the school turns that on; declined and withdrawn applications have their
documents removed after 12 months.

- [x] 1. Open admissions: classes taking applications for an entry year, with dates, places,
      fee, documents and a note; new `admissions.manage` permission.
- [x] 2. The public application form on the school's address: child, parent, documents, SMS
      code, reference and tracking link.
- [x] 3. The application fee: Paystack to the school, or paid at the office; its own line in
      the collections report.
- [x] 4. Reviewing applications: list, details and documents, statuses (invited with a date,
      offered, waiting list, declined), places counted.
- [x] 5. Offer, acceptance on the tracking page, and Admit: student, guardian, enrolment.
- [x] 6. Admissions summary, demo applications, the 12-month clean-up, a browser check.

Done when:
- [x] an application cannot be sent without the phone's SMS code (tested)
- [x] an admitted applicant becomes a student with a guardian and an enrolment, once (tested)
- [x] application fees never reach a student's fee account (tested)
- [x] local suite green (1,701 passed, 2 skipped)

**STOP for review.**

### Sprint 12 — PTA meetings and slot booking (done 2026-12-01, Obed's choice)

Choices (Obed, "Go" with the recommendations): who parents meet is set per meeting (default:
class and subject teachers); one family per slot, the school sets the length and a break; a
parent never holds two slots at the same time; reminders by push and in-app the evening before
and an hour before, SMS only if the school turns it on; meetings set up by staff who manage
settings; walk-ins and attendance on the day.

- [x] 1. Meeting days: hours, slot length, break, booking window, who meets parents, classes;
      on the school calendar.
- [x] 2. Teachers' times: blocked slots and where to find them.
- [x] 3. Booking in the parent app: one slot per teacher per child, no two at once, change or
      cancel until booking closes.
- [x] 4. On the day: each teacher's list and print-out, the head's view, walk-ins, who came.
- [x] 5. Notices when booking opens; reminders the evening before and an hour before.
- [x] 6. Demo meetings and bookings; the parent booking flow checked in the browser.

Done when:
- [x] a slot can never be booked twice, nor a parent be in two places at once (tested)
- [x] booking is refused outside the booking window (tested)
- [x] local suite green (1,762 passed, 2 skipped, 2026-12-01)

**STOP for review.**

### Sprint 13 — analytics dashboards (done 2026-12-02, Obed's choice)

Choices (Obed, "Go" with the recommendations): whole-school figures for the proprietor,
headteacher and administrator (`analytics.view`), fee figures only with `finance.view`, class
teachers see their own class; charts drawn as SVG/HTML on the server (no package); figures
cached ten minutes per school and dropped at once when the data changes; subject averages per
teacher for heads only; persistent absence below 90% (school setting); CSV for each panel and
a one-page "Term at a glance" PDF.

- [x] 1. Foundation: permission, per-school cache, chart components, term and class filters.
- [x] 2. The overview on the dashboard: KPI cards with trends, attendance and fees by week,
      needs attention; designed loading, empty and error states.
- [x] 3. Attendance: weekly trend, class-by-week heat map, late arrivals, missing registers,
      persistent absence list.
- [x] 4. Fees: collected against billed through the term, by method and class, debtors by
      age, instalments on track.
- [x] 5. Results: averages and pass rates by class and subject, grade spread, term on term,
      falling averages, per-teacher averages for heads.
- [x] 6. Enrolment, admissions funnel, PTA turnout, the class teacher's panel, CSV and the
      "Term at a glance" PDF.
- [x] 7. Speed, tenancy and screenshot checks; full suite; summary.

Done when:
- [x] fee figures reconcile to the collections and debtors reports, attendance to the registers (tested)
- [x] no figure includes another school (tested)
- [x] the overview loads in under 1 s for a 600-pupil school (tested)
- [x] local suite green (1,817 passed, 2 skipped, 2026-12-02)

**STOP for review.**

### Sprint 14 — HR: staff records, leave and attendance (done 2026-12-02, Obed's choice)

Choices (Obed, "Go" with the recommendations): `hr.manage` for the proprietor and
administrator, `leave.approve` for the headteacher and proprietor (both sensitive); private
details encrypted and seen only by HR staff and the person themself, changes logged by field;
leave types set by each school from Labour Act defaults, counted in working days; staff sign in
themselves with a school late time; staff documents with expiry reminders 30 days ahead; kinds of
staff (permanent, contract, part-time, national service, volunteer). Sprint 15 is payroll.

- [x] 1. The staff file: employment, private details (encrypted), how they are paid; My staff file.
- [x] 2. Documents and expiry reminders.
- [x] 3. Leave types and balances.
- [x] 4. Asking for and approving leave; who is away.
- [x] 5. Staff sign-in and today's board.
- [x] 6. HR overview and staff list download.
- [x] 7. Demo staff files, leave and sign-ins; full suite; summary.

Done when:
- [x] private staff details cannot be seen or changed without `hr.manage`, except by staff seeing their own (tested)
- [x] a leave balance never goes below zero, and leave days skip weekends and holidays (tested)
- [x] every change to staff details, documents and leave is in the activity log
- [x] local suite green (1,867 passed, 2 skipped, 2026-12-02)

**STOP for review.**

### Sprint 15 — payroll (done 2026-12-02, Obed's choice)

Choices (Obed, "Go" with the recommendations and the rates as listed): `payroll.manage` for the
bursar and proprietor, `payroll.approve` for the proprietor (both sensitive; nobody approves a
payroll they submitted); part months and unpaid leave by calendar days; loans and advances with
balances; payslips in the app (one combined PDF to print), not emailed; SSNIT and GRA files as
clean Excel until their own templates are to hand. Bonus and overtime are ordinary taxable pay
for now (GRA's special rates to be confirmed). Rates: GRA monthly bands from 1 Sep 2026; SSNIT
5.5% + 13%, 13.5% to Tier 1, GH₵587.79 to GH₵69,000.

- [x] 1. Tax and SSNIT rates (console) and the calculator, tested to the pesewa.
- [x] 2. Pay details per person: basic, allowances, deductions, loans.
- [x] 3. The monthly run: draft, submit, approve, paid, locked.
- [x] 4. Payslips and My payslips.
- [x] 5. Payment lists, SSNIT and GRA files, deadline reminders.
- [x] 6. Corrections and payroll analytics.
- [x] 7. Demo payroll; full suite; summary.

Done when:
- [x] PAYE and SSNIT match worked examples to the pesewa, including band edges and the SSNIT limits (tested)
- [x] an approved or paid month never changes (tested)
- [x] salaries are seen only by payroll staff and the person themself (tested)
- [x] every change to pay details, runs and corrections is in the activity log
- [x] local suite green (1,919 passed, 2 skipped, 2026-12-02)

**STOP for review.**

### Sprint 16 — school transport (2026-12-02 to 2026-12-05, done)

Choices (Obed, "Go" with the recommendations): a route charges an optional Transport fee item,
ticked for its riders and billed like other optional items; `transport.manage` for the
proprietor, headteacher and administrator, a Bus attendant role with `transport.board`; two trips
a day; Creche to KG 2 (and flagged pupils) must be met by an approved pickup person, otherwise
they go back to school; parents told when their child boards and is dropped off (SMS only through
an optional event); a Bus section and "Not taking the bus today" in the parent app.

- [x] 1. Routes, stops and buses; permissions and the Bus attendant role.
- [x] 2. Riders: pupils on a route and stop, seats checked, fee option ticked.
- [x] 3. The trip: the attendant's phone screen and Transport today.
- [x] 4. Parents: Bus section, not today, notices.
- [x] 5. Reports and downloads.
- [x] 6. Demo, browser checks, full suite, summary.

Done when:
- [x] a "must be met" pupil is never dropped off without a named collector from their approved pickup list (tested)
- [x] a bus never takes more riders than its seats (tested)
- [x] parents see only their own children's bus (tested)
- [x] every change to routes and riders, and every drop-off or return to school, is in the activity log
- [x] local suite green (1,948 passed, 2 skipped, 5 Dec 2026)

**STOP for review.**

### Sprint 17 — inventory and stores (started 2026-12-07, Obed's choice)

Choices (Obed, "Go" with the recommendations): a pupil's purchase is charged to their fee account
("Store: …"), or paid in cash at the counter (a charge and a receipt); a return reverses it;
average cost; `stores.manage` (proprietor, administrator, bursar, the new Storekeeper role),
`stores.request` for staff, `stores.approve` for the head and administrator; each size is its own
item grouped under one name; one store per school; a daily low-stock email to the storekeeper and
bursar, and a dashboard card.

- [x] 1. Categories, items and sizes, prices, reorder levels; permissions and the Storekeeper role; the stock ledger.
- [x] 2. Goods received and adjustments.
- [ ] 3. The counter: sales charged to the fee account or paid in cash; returns.
- [ ] 4. Staff requests: ask, approve, issue, by department.
- [ ] 5. Stock-take, low-stock email, reports and downloads, dashboard card.
- [ ] 6. Demo, browser checks, full suite, summary.

Done when:
- [x] stock never goes below zero (tested)
- [x] an item's quantity always equals the sum of its stock movements, which are never changed (tested)
- [ ] a pupil's purchase is on their fee account and a return reverses it (tested)
- [ ] every change to items, stock, sales and requests is in the activity log
- [ ] local suite green
