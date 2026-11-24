# 06 — Finance: Fees, Invoicing, Payments, Refunds, Ledger

Prefix `/api/finance`. Shared conventions: [`00_OVERVIEW_AND_CONVENTIONS.md`](00_OVERVIEW_AND_CONVENTIONS.md).

Routes in this file: **28** (fee categories 4, discounts 4, fee structures 3, per-student fee setup 6, invoices 4, payments 5, account 2).

## Type and money rules for this file

- Every `id`, `*_id` in **responses** is a **string**. In **request bodies** foreign keys are **JSON integers** (strict —
  `"student_id": 41`, never `"41"`).
- **Money is a decimal string with exactly two decimals in responses** (`"1150.50"`, `"0.00"`; the ledger and balances can be
  negative, e.g. `"-1749.50"`). **Requests** must send money as a **JSON string**, matching `^(0|[1-9][0-9]{0,11})(\.[0-9]{1,2})?$`
  (no sign, no exponent, no thousands separators, at most 2 decimals, at most 12 integer digits) and **greater than zero**
  where the field is a payment/refund/allocation amount or discount value (fee-structure amounts and `amount_override` may be `0`). A JSON number such as `10.5` is rejected (`422`).
- The currency is the school's `currency_code` (set in the school profile, file 02). Until it is set, issuing invoices or
  recording payments answers `409 "Set the school currency before issuing invoices."` / `"Set the school currency before recording payments."`.
- Finance records are **append-only**: invoices cannot be edited (only voided), payments/refunds/allocations/lines/ledger
  entries cannot be changed or deleted. A direct attempt answers `409 "Financial records cannot be changed or removed."`.
- All finance writes are family S (`""` → `null`, trimmed text, unknown field / empty body / query string → `422 payload`).
- Numbers: invoices `INV-<year>-<6 digits>`, receipts `RCP-<year>-<6 digits>`, refunds `RFD-<year>-<6 digits>`; they come from database sequences (unique, not gap-free).

---

## Fee categories

Object: `{ "id": "1", "code": "TUITION", "name_ar": "الرسوم الدراسية", "name_en": "Tuition", "is_active": true }`. `code` is immutable.

#### `GET /api/finance/fee-categories`
- **Summary:** Lists fee categories.
- **Auth & Authorization:** `finance.fees.view`.
- **Path & Query Parameters:** `after_id`; `q` (text 1–100 over code/names); `is_active` (`true|false`).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <category>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/finance/fee-categories`
- **Summary:** Creates a fee category.
- **Auth & Authorization:** `finance.fees.manage`.
- **Path & Query Parameters:** none.
- **Request Body:** `code` (`string`, required, max 50), `name_ar` (`string`, required, max 100), `name_en` (`string|null`, max 100).
  ```json
  { "code": "TUITION", "name_ar": "الرسوم الدراسية", "name_en": "Tuition" }
  ```
- **Success Response `201`:** `{ "data": <category> }`.
- **Domain-Specific Errors:** `409 "A fee category with that code already exists."`; `422`; `403`.

#### `GET /api/finance/fee-categories/{category}`
- **Summary:** One category.
- **Auth & Authorization:** `finance.fees.view`.
- **Path & Query Parameters:** `category` (id). **Request Body:** none.
- **Success Response `200`:** `{ "data": <category> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `PATCH /api/finance/fee-categories/{category}`
- **Summary:** Edits or deactivates a category (inactive categories drop out of new fee structures and invoices).
- **Auth & Authorization:** `finance.fees.manage`.
- **Path & Query Parameters:** `category`.
- **Request Body (non-empty):** `name_ar`, `name_en`, `is_active` (`boolean`, strict).
  ```json
  { "is_active": false }
  ```
- **Success Response `200`:** `{ "data": <category> }`.
- **Domain-Specific Errors:** `404`; `422`; `403`.

---

## Discounts and scholarships

Object: `{ "id": "2", "code": "SIBLING", "name_ar": "خصم الأشقاء", "name_en": null, "kind": "percentage", "value": "10.00", "is_scholarship": false, "is_active": true }`.
`kind`: `percentage` (share of a line, 0 < value ≤ 100) or `fixed` (an amount). `code` and `kind` are immutable.

#### `GET /api/finance/discounts`
- **Summary:** Lists discounts.
- **Auth & Authorization:** `finance.discounts.view`.
- **Path & Query Parameters:** `after_id`; `q`; `is_active`; `kind` (`percentage|fixed`); `is_scholarship` (`true|false`).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <discount>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/finance/discounts`
- **Summary:** Creates a discount.
- **Auth & Authorization:** `finance.discounts.manage`.
- **Path & Query Parameters:** none.
- **Request Body:** `code` (`string`, required, max 50), `name_ar` (`string`, required, max 100), `name_en`, `kind` (`percentage|fixed`, required), `value` (money string > 0, required), `is_scholarship` (`boolean`, strict, optional).
  ```json
  { "code": "SIBLING", "name_ar": "خصم الأشقاء", "kind": "percentage", "value": "10" }
  ```
- **Success Response `201`:** `{ "data": <discount> }`.
- **Domain-Specific Errors:** `409 "A discount with that code already exists."`; `422 errors.value "A percentage discount cannot exceed 100."`; `422 errors.value "The value must be greater than zero."`; `403`.

#### `GET /api/finance/discounts/{discount}`
- **Summary:** One discount.
- **Auth & Authorization:** `finance.discounts.view`.
- **Path & Query Parameters:** `discount`. **Request Body:** none.
- **Success Response `200`:** `{ "data": <discount> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `PATCH /api/finance/discounts/{discount}`
- **Summary:** Edits a discount (not its code or kind).
- **Auth & Authorization:** `finance.discounts.manage`.
- **Path & Query Parameters:** `discount`.
- **Request Body (non-empty):** `name_ar`, `name_en`, `value`, `is_scholarship`, `is_active`. Sending `code` or `kind` is an unknown field (`422`).
  ```json
  { "value": "12.5" }
  ```
- **Success Response `200`:** `{ "data": <discount> }`.
- **Domain-Specific Errors:** `422 errors.value "A percentage discount cannot exceed 100."`; `404`; `403`.

---

## Fee structures (fee × grade × academic year)

Object: `{ "id": "11", "academic_year_id": "3", "grade_level_id": "4", "fee_category_id": "1", "amount": "1000.00", "is_mandatory": true, "is_active": true }`.
Mandatory fees go on every invoice of the grade; optional fees only for students who were assigned them.

#### `GET /api/finance/years/{year}/fee-structures`
- **Summary:** Fee structures of a year by id.
- **Auth & Authorization:** `finance.fees.view`.
- **Path & Query Parameters:** `year`; `after_id`; `grade_level_id`, `fee_category_id` (positive bigint); `is_active` (`true|false`).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <structure>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `POST /api/finance/years/{year}/fee-structures`
- **Summary:** Defines a fee for a grade in an unlocked year.
- **Auth & Authorization:** `finance.fees.manage`.
- **Path & Query Parameters:** `year`.
- **Request Body:** `grade_level_id` (`integer`, required), `fee_category_id` (`integer`, required), `amount` (money string ≥ 0, required; `"0"` is allowed for a free fee), `is_mandatory` (`boolean`, strict, default `true`).
  ```json
  { "grade_level_id": 4, "fee_category_id": 1, "amount": "1000.00", "is_mandatory": true }
  ```
- **Success Response `201`:** `{ "data": <structure> }`.
- **Domain-Specific Errors:** `409 "That fee already exists for this grade and academic year."`; `409 "The academic year is locked."`; `409 "The grade level is inactive or does not exist."`; `409 "The fee category is inactive or does not exist."`; `422`; `404`; `403`.

#### `PATCH /api/finance/years/{year}/fee-structures/{structure}`
- **Summary:** Changes the amount or flags. Invoices already issued are never rewritten.
- **Auth & Authorization:** `finance.fees.manage`.
- **Path & Query Parameters:** `year`, `structure`.
- **Request Body (non-empty):** `amount` (money string), `is_mandatory`, `is_active` (`boolean`, strict).
  ```json
  { "amount": "1100.00" }
  ```
- **Success Response `200`:** `{ "data": <structure> }`.
- **Domain-Specific Errors:** `409 "The academic year is locked."`; `404`; `422`; `403`.

---

## Per-student fee setup

#### `GET /api/finance/years/{year}/students/{student}/fee-assignments`
- **Summary:** Optional fees the student takes in a year (with optional price override).
- **Auth & Authorization:** `finance.fees.view`.
- **Path & Query Parameters:** `year`, `student`; `after_id` (only parameter).
- **Request Body:** none.
- **Success Response `200`:**
  ```json
  { "data": [ { "id": "5", "fee_structure_id": "12", "fee_category_id": "3", "structure_amount": "200.00", "amount_override": "199.99" } ],
    "meta": { "next_after_id": null } }
  ```
- **Domain-Specific Errors:** `404` (unknown year/student or archived student); `403`; `422`.

#### `POST /api/finance/years/{year}/students/{student}/fee-assignments`
- **Summary:** Assigns an (optional) fee structure to the student, optionally at a different price.
- **Auth & Authorization:** `finance.fees.manage`.
- **Path & Query Parameters:** `year`, `student`.
- **Request Body:** `fee_structure_id` (`integer`, required), `amount_override` (money string|null; `0` allowed).
  ```json
  { "fee_structure_id": 12, "amount_override": "199.99" }
  ```
- **Success Response `201`:** `{ "data": { "id": "5" } }`.
- **Domain-Specific Errors:** `409 "The fee does not exist in this academic year or is inactive."`; `409 "The student already has that fee."`; `404`; `422`; `403`.

#### `DELETE /api/finance/fee-assignments/{assignment}`
- **Summary:** Removes a fee assignment (affects only future invoices).
- **Auth & Authorization:** `finance.fees.manage`.
- **Path & Query Parameters:** `assignment` (id). **Request Body:** none.
- **Success Response `200`:** `{ "message": "The fee assignment was removed." }`
- **Domain-Specific Errors:** `404`; `403`.

#### `GET /api/finance/years/{year}/students/{student}/discounts`
- **Summary:** Discounts granted to the student for the year.
- **Auth & Authorization:** `finance.discounts.view`.
- **Path & Query Parameters:** `year`, `student`; `after_id`.
- **Request Body:** none.
- **Success Response `200`:**
  ```json
  { "data": [ { "id": "4", "discount_id": "2", "fee_category_id": null, "note": "Second sibling" } ], "meta": { "next_after_id": null } }
  ```
- **Domain-Specific Errors:** `404`; `403`; `422`.

#### `POST /api/finance/years/{year}/students/{student}/discounts`
- **Summary:** Grants a discount for the year, optionally scoped to one fee category. A percentage applies to each (matching) line; an unscoped fixed discount is a pool taken from the lines in order.
- **Auth & Authorization:** `finance.discounts.manage`.
- **Path & Query Parameters:** `year`, `student`.
- **Request Body:** `discount_id` (`integer`, required), `fee_category_id` (`integer|null`), `note` (`string|null`, max 500).
  ```json
  { "discount_id": 2, "fee_category_id": 1, "note": "Second sibling" }
  ```
- **Success Response `201`:** `{ "data": { "id": "4" } }`.
- **Domain-Specific Errors:** `409 "The discount is inactive or does not exist."`; `409 "The fee category does not exist."`; `409 "The student already has that discount."`; `404`; `422`; `403`.

#### `DELETE /api/finance/student-discounts/{assignment}`
- **Summary:** Removes a granted discount (future invoices only).
- **Auth & Authorization:** `finance.discounts.manage`.
- **Path & Query Parameters:** `assignment` (id). **Request Body:** none.
- **Success Response `200`:** `{ "message": "The discount assignment was removed." }`
- **Domain-Specific Errors:** `404`; `403`.

---

## Invoices

Invoice (list and detail):
```json
{ "id": "30", "invoice_number": "INV-2026-000030", "student_id": "41", "academic_year_id": "3", "fee_period": "annual",
  "status": "issued", "currency_code": "JOD", "subtotal": "1150.50", "discount_total": "0.00", "total": "1150.50",
  "amount_paid": "300.00", "amount_due": "850.50", "payment_status": "partial",
  "issue_date": "2026-09-01", "due_date": "2026-10-01", "notes": null, "void_reason": null }
```
`status`: `issued` | `void`. `payment_status`: `unpaid` | `partial` | `paid` | `void`. `amount_paid` is net of refunds; `amount_due` is `0.00` for void invoices.
The detail endpoint adds `lines` and `applications`:
```json
{ "lines": [ { "id": "61", "fee_structure_id": "11", "fee_category_id": "1", "description": "الرسوم الدراسية", "amount": "1000.00",
               "discount_amount": "100.00", "line_total": "900.00", "discount_details": [ { "discount_id": "2", "code": "SIBLING", "amount": "100.00" } ] } ],
  "applications": [ { "payment_id": "8", "receipt_number": "RCP-2026-000008", "amount": "300.00" } ] }
```

#### `GET /api/finance/invoices`
- **Summary:** Lists invoices by id.
- **Auth & Authorization:** `finance.invoices.view`.
- **Path & Query Parameters:** `after_id`; `student_id`, `academic_year_id` (positive bigint); `status` (`issued|void`); `payment_status` (`unpaid|partial|paid`); `q` (text; matches the invoice number).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <invoice>, … ], "meta": { "next_after_id": null } }` (no `lines`/`applications`).
- **Domain-Specific Errors:** `403`; `422`.

#### `GET /api/finance/invoices/{invoice}`
- **Summary:** One invoice with its lines and the payments applied to it.
- **Auth & Authorization:** `finance.invoices.view`.
- **Path & Query Parameters:** `invoice` (id). **Request Body:** none.
- **Success Response `200`:** `{ "data": <invoice + lines + applications> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `POST /api/finance/years/{year}/invoices/generate`
- **Summary:** Issues invoices from the fee structure of the student's grade (mandatory fees + the student's optional fees, with discounts). **Idempotent** per student, year and `fee_period`: an existing issued invoice is reported, not repeated. Guardians are notified (queued).
- **Auth & Authorization:** `finance.invoices.manage`.
- **Path & Query Parameters:** `year`.
- **Request Body:** name **exactly one** of `student_id`, `class_section_id`, `grade_level_id` (`integer`, strict). Plus: `fee_period` (`string`, `^[A-Za-z0-9_.-]{1,50}$`, default `annual`), `issue_date` (`YYYY-MM-DD`, default today), `due_date` (`YYYY-MM-DD`, **required**, on/after `issue_date`). Class-section/grade scope covers students with an `active` or `suspended` enrollment, at most **2000** at once.
  ```json
  { "class_section_id": 12, "fee_period": "term-1", "issue_date": "2026-09-01", "due_date": "2026-10-01" }
  ```
- **Success Response:** `201` when at least one invoice was created, otherwise `200`:
  ```json
  { "data": { "created": 26, "exists": 2, "no_fees": 0, "no_enrollment": 0, "invoice_ids": ["30", "31"] } }
  ```
  (`invoice_ids` lists only the invoices created now.)
- **Domain-Specific Errors:** `409 "Set the school currency before issuing invoices."`; `409 "The academic year is locked."`; `409 "Generate invoices for at most 2000 students at a time."`; `409 "The student already has an invoice for this period."` (race); `422 errors.student_id "Name exactly one of student_id, class_section_id and grade_level_id."`; `422 errors.due_date "The due date must be on or after the issue date."`; `404` (year, student, section or grade missing); `403`.

#### `POST /api/finance/invoices/{invoice}/void`
- **Summary:** Voids an issued invoice that has nothing applied to it (a reversing ledger entry is posted).
- **Auth & Authorization:** `finance.invoices.manage`.
- **Path & Query Parameters:** `invoice`.
- **Request Body:** `reason` (`string`, required, 3–500).
  ```json
  { "reason": "Issued to the wrong student." }
  ```
- **Success Response `200`:** `{ "data": <invoice + lines + applications> }` with `status: "void"`.
- **Domain-Specific Errors:** `409 "The invoice is already void."`; `409 "An invoice with payments applied cannot be voided. Refund the payments first."`; `404`; `422`; `403`.

---

## Payments, allocations and refunds

Payment (list shape): `{ "id": "8", "receipt_number": "RCP-2026-000008", "student_id": "41", "currency_code": "JOD", "amount": "500.00", "method": "cash", "reference": null, "payer_name": "علي", "notes": null, "paid_on": "2026-09-05", "received_by_user_id": "9" }`.
Payment detail adds:
```json
{ "unapplied_amount": "200.00",
  "allocations": [ { "invoice_id": "30", "amount": "300.00" } ],
  "refunds": [ { "id": "2", "refund_number": "RFD-2026-000002", "invoice_id": null, "amount": "50.00", "reason": "Overpayment returned" } ] }
```
`unapplied_amount` = amount − allocations − refunds not tied to an invoice. A payment can be applied to an invoice **of the same student** only,
at most once per (payment, invoice) pair, never beyond the payment's unapplied amount or the invoice's amount due.

#### `GET /api/finance/payments`
- **Summary:** Lists payments by id.
- **Auth & Authorization:** `finance.payments.view`.
- **Path & Query Parameters:** `after_id`; `student_id` (positive bigint); `method` (`cash|bank_transfer|cheque|card|other`); `q` (text; receipt number, reference, payer name); `from`, `to` (`YYYY-MM-DD` on `paid_on`).
- **Request Body:** none.
- **Success Response `200`:** `{ "data": [ <payment>, … ], "meta": { "next_after_id": null } }`.
- **Domain-Specific Errors:** `403`; `422`.

#### `POST /api/finance/payments`
- **Summary:** Records money received from a student's family and applies it to invoices.
- **Auth & Authorization:** `finance.payments.manage`.
- **Path & Query Parameters:** none.
- **Request Body:** `student_id` (`integer`, required), `amount` (money string > 0, required), `method` (enum, required), `reference` (`string|null`, max 100), `payer_name` (`string|null`, max 255), `notes` (`string|null`, max 500), `paid_on` (`YYYY-MM-DD`, default today, **not in the future**). Application: `allocate` (`"auto"` default — oldest due date first | `"none"` — keep all as credit) **or** `allocations` (`array` ≤ 50 of `{ "invoice_id": integer, "amount": money string }`, `invoice_id` distinct; `[]` = apply nothing) — never both.
  ```json
  { "student_id": 41, "amount": "500.00", "method": "cash", "paid_on": "2026-09-05",
    "allocations": [ { "invoice_id": 30, "amount": "300.00" } ] }
  ```
- **Success Response `201`:** `{ "data": <payment detail> }`.
- **Domain-Specific Errors:** `409 "Set the school currency before recording payments."`; `422 errors."allocations.N.invoice_id" "The invoice does not belong to the student or has nothing due."`; `422 errors."allocations.N.amount" "The amount exceeds what is due on the invoice."`; `422 errors.allocations "The applied amounts exceed the payment."` / `"Send either allocate or allocations, not both."`; `422 errors.paid_on` (future date); `404` (unknown or archived student); `403`.

#### `GET /api/finance/payments/{payment}`
- **Summary:** One payment with allocations and refunds.
- **Auth & Authorization:** `finance.payments.view`.
- **Path & Query Parameters:** `payment` (id). **Request Body:** none.
- **Success Response `200`:** `{ "data": <payment detail> }`.
- **Domain-Specific Errors:** `404`; `403`.

#### `POST /api/finance/payments/{payment}/allocations`
- **Summary:** Applies the unapplied part of an earlier payment to invoices.
- **Auth & Authorization:** `finance.payments.manage`.
- **Path & Query Parameters:** `payment`.
- **Request Body:** `allocations` (`array` 1–50 of `{ invoice_id, amount }`) **or** an empty object `{}` for automatic oldest-first application.
  ```json
  { "allocations": [ { "invoice_id": 31, "amount": "200.00" } ] }
  ```
- **Success Response `200`:** `{ "data": <payment detail> }`.
- **Domain-Specific Errors:** `409 "The payment has nothing left to apply."`; `409 "This payment is already applied to that invoice."`; `409 "The payment cannot be applied to this invoice."`; `409 "The allocation exceeds the unallocated amount of the payment."`; `409 "The allocation exceeds the amount due on the invoice."`; `422` allocation messages as for recording; `404`; `403`.

#### `POST /api/finance/payments/{payment}/refunds`
- **Summary:** Refunds part of a payment: either from its unapplied credit (`invoice_id` omitted/`null`) or from what it paid on one invoice (`invoice_id`).
- **Auth & Authorization:** `finance.refunds.manage`.
- **Path & Query Parameters:** `payment`.
- **Request Body:** `invoice_id` (`integer|null`), `amount` (money string > 0, required), `reason` (`string`, required, 3–500).
  ```json
  { "amount": "50.00", "reason": "Overpayment returned" }
  ```
- **Success Response `201`:** `{ "data": <payment detail> }` (the new refund appears under `refunds`).
- **Domain-Specific Errors:** `409 "The payment was not applied to that invoice."`; `409 "The refund exceeds the unallocated amount of the payment."`; `409 "The refund exceeds the amount applied to the invoice."`; `404`; `422`; `403`.

---

## Student account

#### `GET /api/finance/students/{student}/balance`
- **Summary:** A student's financial position.
- **Auth & Authorization:** `finance.accounts.view`.
- **Path & Query Parameters:** `student` (id; archived students are included). **Request Body:** none.
- **Success Response `200`:** `balance` = ledger debits − credits (what the family owes; **negative when the school holds credit**); `outstanding` = amount due on issued invoices; `unapplied_credit` = money received not applied to any invoice. `currency_code` is `null` for a student with no ledger entries.
  ```json
  { "data": { "student_id": "41", "currency_code": "JOD", "balance": "850.50", "outstanding": "850.50", "unapplied_credit": "0.00" } }
  ```
- **Domain-Specific Errors:** `404`; `403`.

#### `GET /api/finance/students/{student}/statement`
- **Summary:** The student's ledger in posting order with a running balance.
- **Auth & Authorization:** `finance.accounts.view`.
- **Path & Query Parameters:** `student`; `after_id` (a ledger entry id; only parameter).
- **Request Body:** none.
- **Success Response `200`:** `entry_type`: `invoice`, `invoice_void`, `payment`, `refund`; `direction`: `debit` (owed ↑) / `credit` (owed ↓). `balance` is the running total after the entry.
  ```json
  { "data": [ { "id": "120", "entry_type": "invoice", "direction": "debit", "amount": "1150.50", "currency_code": "JOD",
                "invoice_id": "30", "payment_id": null, "refund_id": null, "description": "Invoice INV-2026-000030",
                "balance": "1150.50", "created_at": "2026-09-01T08:00:00+00:00" } ],
    "meta": { "next_after_id": null } }
  ```
- **Domain-Specific Errors:** `404`; `403`; `422`.
