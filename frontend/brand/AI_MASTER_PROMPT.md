# البرومت الرئيسي لتوليد صور الواجهات المرجعية (نَسَق)

انسخ ما بين الخطين إلى أداة الذكاء الاصطناعي. بعدها اطلب الدفعات بالترتيب (الجدول في آخر الملف). أرسل لي الصور بأسمائها المرقّمة وأنا أربطها بالباك اند.

---

# PROJECT BRIEF: Nasaq (نَسَق), school management platform

You are the lead product designer. Produce high-fidelity **reference screens** for a real product. A developer will implement each image pixel-faithfully and connect it to an existing backend, so every screen must be buildable with standard web components and must only show data and actions that really exist (listed below). Do not invent features.

## 1. The product
Nasaq is an Arabic-first (RTL) web platform to run ONE school (each school has its own deployment). Users: school administrator, registrar, accountant, teacher; guardians and students have a minimal portal (notifications + announcements). It covers: academic structure (years, terms, stages, grades, sections, rooms, holidays), people (students, admissions, enrollments, guardians, teachers, staff), subjects and curriculum, weekly timetables, attendance (per lesson, daily, staff), assessments and marks, grading scales and weights, published results with Arabic report cards (PDF), finance (fees, discounts, invoices, payments, refunds, ledger), announcements and notifications, CSV/XLSX reports, users/roles/permissions and an audit log.
Tone: calm, precise, trustworthy, professional. Used for hours on desktop (1440 wide), also tablet and phone.

## 2. Language and data conventions
All UI in Arabic (plain modern standard). Western digits 0-9, tabular numerals. Dates `YYYY-MM-DD`, times 24h `08:45`, weekdays start Sunday (الأحد…الخميس). Money is `1,150.50 JOD`. Realistic content only (no lorem ipsum). Demo school: «مدرسة الأفق النموذجية», year 2026/2027, second term current, ~640 students, ~42 teachers, 24 sections. Names: أحمد علي، سارة خالد، ياسر محمد، لينا يوسف، المعلمة منى سالم. Subjects: الرياضيات، اللغة العربية، العلوم، اللغة الإنجليزية، التربية الإسلامية. Statuses: حاضر/متأخر/غائب/معذور، مدفوع/جزئي/غير مدفوع/ملغاة.

## 3. Visual identity: "Obsidian & Copper" (fixed)
Dark obsidian sidebar, cool slate-teal data surfaces, ONE warm copper accent that always means "now" (current/active/unread/today/selected).
Colors (only these): Obsidian #202C32 · Obsidian 900 #141C20 (dark page) · Slate #45636B · Slate 700 #365058 · Slate 300 #8FB6BF · Paper #F4F6F7 (page) · Mist #DCE5E8 (hairlines, table header) · White #FFFFFF (cards) · COPPER #ECA47C (fill only) · Copper 700 #A24F25 (copper as text) · Copper 100 #FBE9DF (selected row / key stat) · Muted #5B6E75 · Success #1F7A55 · Warning #8A5A00 · Error #B3263E.
Rules: copper #ECA47C is never small text on light backgrounds; status is never color alone (dot + word); no purple, no neon/lime, no gradients on buttons/tables (only a faint obsidian-to-slate wash with a thin copper line in hero/login backgrounds). Dark mode: page #141C20, cards #202C32, hairlines #2E3F47.
The Dot rule: a solid 8px copper circle means "now": current term/year, unread items, today's column in timetables, the selected row (4px copper bar on the row edge), the active sidebar item (3px copper bar). In bar charts exactly one bar (today/current) is copper, the rest slate. Nothing else is copper.
Typography: Aref Ruqaa Bold only for page titles, the greeting, the wordmark and result announcements. IBM Plex Sans Arabic (400/500/600) for everything else. Sentence case, no ALL CAPS, no eyebrow labels, no single highlighted words in headlines.
Shape: radii 10px (controls) and 18px (cards/panels/dialogs) only; 4px grid; table rows 44px; soft cool shadows; cards white with 1px Mist hairline; one emphasized card per screen, the rest plain panels. 1.75px outline icons (Lucide style).
Logo: obsidian rounded-square tile with the Arabic letter noon (ن) as one thick rounded stroke in Paper and its dot in copper; wordmark «نَسَق» in Aref Ruqaa. No faces/caps/books/leaves.

## 4. App shell (same on every authenticated screen)
RTL. Sidebar on the RIGHT, 240px, obsidian: logo, then items (icon + label): نظرة عامة، الطلاب، المعلمون والموظفون، البنية الأكاديمية، الجدول الدراسي، الحضور والغياب، الاختبارات والنتائج، المالية والرسوم، الإعلانات، التقارير والتصدير، ثم الإعدادات والصلاحيات. Items are shown according to the user's permissions (design a variant for teacher and accountant with fewer items). Top bar: school name, academic-year/term selector (copper dot on the current one), search, notifications bell (copper dot if unread), user menu. Breadcrumbs under the top bar. Next arrows point left; charts and progress flow right-to-left.

## 5. Component rules (design these consistently)
Data tables: Mist header, sortable-looking headers, filter bar (search + chips), status chips with dot+word, row action "…" menu at the left edge, keyset "load more" footer (no page numbers). Forms: labels always visible, helper and error text under fields, required marker, sticky save bar. Dialogs for destructive/confirm actions with consequences stated. Toasts: «حُفظ الحضور» (same verb as the button «احفظ الحضور»). Empty states: one sentence telling what to do + one button. Loading: Mist skeletons. Errors state cause then fix, e.g. «السنة الدراسية مقفلة. افتح القفل من الإعدادات ثم أعد المحاولة.» Locked/published records show a lock badge and read-only fields.

## 6. Screen catalog (what each screen contains; show ONLY this data)
**A. Auth** 01 Login (email, password, forgot link, error/throttled states) · 02 Forgot password · 03 Reset password (token link; password rules ≥12 chars) · 04 Request account (name, email, password; no role picker).
**B. Shell** 05 Notifications page (list, unread filter, mark read, mark all) · 06 Announcements feed (title, body, audience tag, read state).
**C. Dashboards** 07 Admin dashboard: greeting + "needs your attention today" strip; cards: active students, teachers, staff, active sections; today's attendance (present/absent/late/excused, rate); results status (sections with term/final results published); finance (invoiced, collected, receivable, overdue, unapplied credit); unread notifications/announcements. 08 Teacher dashboard (today's lessons, sections, attendance to record). 09 Accountant dashboard (finance totals, overdue invoices, recent payments). 10 Guardian/student home (notifications + announcements only).
**D. People** 11 Students list (search, status, archived; number, name, status) · 12 Student profile with tabs (data, enrollment, guardians, attendance summary, financial account, report cards) · 13 Student create/edit form · 14 Admissions list with status filters · 15 Admission detail (documents upload/download, status transitions submitted→under review→accepted→enrolled, convert to student dialog) · 16 Guardians list + guardian profile (linked students, relationship, primary/emergency/custody/pickup flags, link a portal account) · 17 Teachers list + profile (linked account, assignments, timetable link) · 18 Staff, departments, positions.
**E. Academic structure** 19 Academic years and terms (current dot, lock/unlock, term dates) · 20 Educational stages and grade levels · 21 Class sections list + section detail (roster, capacity, gender, room, active teachers) · 22 Rooms · 23 Holidays calendar (year view, types holiday/break/non-instructional) · 24 Subjects + curriculum per grade (weekly periods, elective) · 25 Teacher assignments per section (role lead/co-teacher/assistant/substitute, dates).
**F. Enrollment** 26 Enroll a student · 27 Transfer between sections (date, capacity check) · 28 Year-end promotion wizard (per-student outcome promoted/retained/graduated + target section, validation summary).
**G. Timetable** 29 School periods setup · 30 Section weekly timetable editor (grid weekday x period, room, teacher, subject; conflict messages) · 31 School overview and teacher timetable · 32 Copy timetable between terms (result: copied/skipped list).
**H. Attendance** 33 Lesson attendance sheet · 34 Daily attendance sheet · 35 Corrections history of a record · 36 Staff attendance (teachers + staff, check-in/out) · 37 Attendance summary (per section/student, per month, rate).
**I. Assessment** 38 Assessments of a section (title, date, max score, type) · 39 Marks entry grid (graded/absent, score, max) · 40 Mark correction dialog (mandatory reason) + history.
**J. Grading and results** 41 Grading scales and bands (0-100 coverage check) · 42 Assessment types and weights per subject (must total 100) · 43 Results completeness check (list of blocking problems) · 44 Publish results (live preview table with rank/letter/pass, publish, revoke with reason, version history) · 45 Arabic report card PDF preview + transcript.
**K. Finance** 46 Fee categories and fee structures (grade x year) · 47 Discounts and scholarships · 48 Student fee setup (optional fees, discounts) · 49 Invoices list (status, payment status, search) · 50 Generate invoices dialog/wizard (scope student/section/grade, period, due date, result counts) · 51 Invoice detail (lines, discounts, applied payments, void with reason) · 52 Record payment with allocation (auto or manual per invoice, over-allocation validation) · 53 Payment detail + refund dialog · 54 Student account statement (ledger with running balance).
**L. Communication** 55 Announcements management (list: scheduled/active/expired, read count) · 56 Compose announcement (audience school/grade/section/guardians, publish and expiry date-times).
**M. Reports** 57 Reports and export center (enrollments, section roster, attendance, published results, invoices, payments, balances; CSV or XLSX; filters per report).
**N. Administration** 58 Users list + create/edit (activate/deactivate, assign roles) · 59 Roles and permissions editor (grouped permission checklist, system role locked) · 60 Audit log (filters actor/entity/action/date, expandable old vs new values) · 61 School profile and settings (logo upload, currency, timezone, terms per year).

## 7. What does NOT exist (do not draw)
Self-registration approval flows, online payment gateways, chat/messaging between users, parent-portal pages for marks/invoices, calendar sync, mobile-app-only gestures, AI assistants, weekly-attendance trend charts, distribution-by-stage charts, activity feeds, "pending transactions" counters.

## 8. Output rules (very important)
1. First deliver ONE UI-kit board (buttons all states, inputs, selects, date and time pickers, tables, chips, tabs, dialogs, toasts, empty and error states, skeletons, sidebar and top bar) in light and dark. I will approve it before screens.
2. Then, per batch I request, deliver each screen as a SEPARATE image, named `NN-screen-name-light-desktop` (e.g. `07-admin-dashboard-light-desktop`), 1440x900 (taller allowed for long pages), plus `-dark-desktop`, and `-light-mobile` (390px) for key screens (login, dashboard, attendance, marks, invoices).
3. For forms and tables also deliver the states needed to implement: empty, loading, validation error, server error (409), read-only/locked.
4. After each batch, list the components used and every copper usage so I can check the Dot rule, and flag any place where you had to deviate from this brief.
5. Keep the exact hex values, fonts and radii. If a request conflicts with this brief, follow the brief and tell me.

Acknowledge, then wait for the UI-kit request.

---

## ترتيب الطلب (دفعات)
| الدفعة | المحتوى | الشاشات |
|---|---|---|
| 0 | لوحة المكوّنات (UI kit) فاتح وداكن | — |
| 1 | الدخول واللوحة | 01-10 |
| 2 | الأشخاص | 11-18 |
| 3 | البنية الأكاديمية والتسجيل | 19-28 |
| 4 | الجدول والحضور | 29-37 |
| 5 | الاختبارات والنتائج | 38-45 |
| 6 | المالية | 46-54 |
| 7 | التواصل والتقارير والإدارة | 55-61 |

نبدأ الربط بالباك اند من الدفعة 1 فور وصولها، ولا ننتظر الباقي.
