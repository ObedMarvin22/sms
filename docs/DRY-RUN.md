# Report-card dry run (Sprint 9 step 7)

Run on 1 December 2026 against the demo database (`migrate:fresh --seed`), first term 2026/2027.
Every stage went through the real Actions, as the head (`head@<school>.test`), in the same order
a school would follow. Timings are from a Windows laptop (PHP 8.5, MySQL 8); shared hosting
will be slower, so treat them as a floor.

## What was run

One stream per level in each school, covering all four report-card layouts (early years, primary,
JHS, SHS; JHS and SHS share the secondary template with a different aggregate rule).

| School | Class | Layout | Sheets finished | Boxes filled | Cards | Errors |
|---|---|---|---|---|---|---|
| Greenhill | Creche A | early years (comments) | 4 | 75 comments | 50 | none |
| Greenhill | KG 1A | early years (comments) | 3 | 0 (already complete) | 50 | none |
| Greenhill | Primary 4A | primary | 6 | 233 marks | 50 | none |
| Greenhill | JHS 3A | secondary (JHS) | 5 | 275 marks | 50 | none |
| Hillview | Primary 1A | primary | 4 | 274 marks | 50 | none |
| Hillview | JHS 1A | secondary (JHS) | 4 | 148 marks | 50 | none |
| Hillview | SHS 2A | secondary (SHS) | 10 | 206 marks | 50 | none |

Plus Greenhill Primary 2A and 3A, which the demo seeder already takes through the same cycle.

The cycle for each class:

1. **Marks.** Every unsubmitted sheet was completed and submitted: missing tasks created, every
   empty box filled with `SaveScore` / `SaveComment`, then `SubmitSheet`. This covered sheets in
   every state, including the demo teacher's half-done Primary 4 Mathematics and the one sheet
   reopened by the head.
2. **Results.** `SubmitSheet` records term results and recompiles the class: averages,
   positions and aggregates.
3. **Remarks.** A class-teacher remark, conduct and interest for all 50 children
   (`SaveReportRemarks`), then the head's suggested remarks (`FillSuggestedHeadRemarks`).
4. **Generate.** `GenerateClassReportCards` queued the jobs; the jobs were then run in place so
   each PDF could be timed.
5. **Approve and publish.** `ApproveReportCards`, then `PublishReportCards`, which notifies
   every guardian.
6. **Parent view.** The demo parent, signed in with a real token, opened `/api/v1/children`,
   each child's report cards and a PDF.

## Timings

| Stage | Per class of 50 | Notes |
|---|---|---|
| Fill and submit sheets | 2–11 s | about 35 ms a box, including the activity log |
| Remarks (50 teacher + head fill) | 1.4–1.8 s | |
| Generate PDFs | 24–31 s | **0.48–0.61 s a card**; a 15-card job takes about 9 s (timeout 120 s) |
| Approve + publish + notices | 0.9–1.4 s | 50 parent notices queued |
| Parent: list children | 109 ms | first call, cold |
| Parent: a child's report cards | 19–49 ms | |
| Parent: download PDF | 10–38 ms | served from storage, about 28 KB |

Where the PDF time goes (10 Hillview cards): gathering the data takes 24 ms and building the HTML
takes about the same. **dompdf's layout takes the other ~520 ms.** Turning off font subsetting
saves about 20% but embeds the whole DejaVu font in every PDF, which costs parents mobile
data. DejaVu stays because it prints Ghanaian letters (Ɛ, Ɔ). Not changed.

## Findings

| # | Finding | Severity | Action |
|---|---|---|---|
| 1 | Class names that don't end in a number run into the stream letter: the card says **"CrecheA"**. This shows everywhere a stream name appears, not just on cards. | Visible on every Creche/Nursery card | Fixed in step 8: "Creche A"; "Primary 1A" is unchanged. |
| 2 | Marks drop the decimal when it is zero: a row reads 20.5, **63**, 86.3, and a total of **87** sits next to 84.4. The column looks ragged and a parent can read "87" as a different kind of number. | Cosmetic | Fixed in step 8: marks always show one decimal place. |
| 3 | The SHS aggregate note says "English, Core Mathematics, Integrated Science + best 3". The rule (WASSCE) counts the best 3 **electives** and never Social Studies. On the sample card a parent adding it up would get 9, but the card says 11. The sum is right; the wording is wrong. | Confusing to parents | Fixed in step 8: "+ best 3 electives; Social Studies is not counted". |
| 4 | With no registers for the term, attendance prints a bare "–". | Cosmetic | Fixed in step 8: "Not recorded". (The demo only has registers for the parent's children's classes, so most dry-run cards showed this.) |
| 5 | **Queue capacity at term end.** Cron starts one worker a minute for at most 50 s, so it gets through about 80 cards a minute, shared by every school on the server. One 600-pupil school takes about 8 minutes, which is fine. But 20 schools generating in the same week would take about 2½ hours, and parent notices and SMS would queue behind the PDFs. | Risk at scale, not at pilot | **For Obed to decide** (see below). Not changed. |
| 6 | The demo had one payment in 60 days, so the finance reports and dashboard looked empty. | Demo data | Fixed in step 8: `DemoFeesSeeder` bills the whole school and records eight weeks of payments. |

Nothing in the workflow itself failed. Every action enforced its rules and every stage left the
cards in the expected state. Every published card reached the parent API, and the parent's
Primary 4A child saw the newly published card at once.

### Finding 5: options for Obed

- **a. Leave it for the pilot** (recommended): two or three schools fit easily. Re-measure on
  the Stellar Plus server before onboarding more.
- **b. Separate queues:** put notices and SMS on a `high` queue that the worker drains first
  (`queue:work --queue=high,default`), so parents aren't kept waiting behind PDFs. This is a
  small change that can go into a later sprint.
- **c. A second cron entry** for a worker that only processes the `pdf` queue. This doubles
  throughput, if the host's process limits allow it.

## How to repeat it

The scripts are not kept in the repository: they write to the demo database. To see the result,
sign in as the head at `http://greenhill.localhost:8001` after `php artisan migrate:fresh --seed`.
Primary 2A and 3A have published cards; every other class can be taken through
Marks → Results → Remarks → Report cards by hand.

## Finance reports at full-school size (step 8)

`DemoFeesSeeder` now bills every student in both demo schools (600 bills each) and records about
500 payments per school over eight weeks: cash, mobile money and bank, plus one reversal.
Timed on 1 December 2026:

| Report | Greenhill | Hillview | Queries |
|---|---|---|---|
| Collections (term totals) | 39 ms | 17 ms | 8 |
| Collections table (with every payment) | 174 ms | 217 ms | 14 |
| Debtors (about 335 students owing) | 180 ms | 226 ms | 11 |
| Term billing summary | 79 ms | 91 ms | 4 |
| Finance dashboard (all of the above) | 354 ms | 349 ms | 34 |
| Collections Excel | 686 ms | 814 ms | 14 |
| Debtors PDF | 4.6 s | 4.5 s | 11 |

The query counts stay the same however many students there are; `ReportsSpeedTest` now enforces
that. The only slow item is a PDF of a long list: dompdf takes about 11 ms a row, and the
styles make no difference (separate borders were tried and were no faster). A whole-school
debtors PDF of 600 rows would take about 7 s here, probably 15 s on shared hosting. That is
inside PHP's 30 s limit, so it is left as it is. **Excel is the format for long lists.** PDF is
for printing a class or a filtered list.
