# 05 — Chat and finance

17 routes. Conventions: [00_OVERVIEW_AND_CONVENTIONS.md](00_OVERVIEW_AND_CONVENTIONS.md).

## Chat

Two kinds of conversation:

- **group**: one room per group, created with the group. Its teacher and its actively enrolled students (with a login)
  are participants; a withdrawn student leaves, a completed one stays. The administrator (`chat.moderate`) can read and
  write in every group room and joins it on the first message or read.
- **direct**: two people. Allowed only between a teacher and a student of one of the teacher's **active** groups, or
  between anyone and an account with `chat.moderate` (the administration). Two students can never talk directly, nor
  two teachers. The rule is checked when the conversation opens **and on every message**, so a direct conversation
  closes for writing when the student leaves the teacher's group (history stays readable).

There is no push channel yet: poll `GET .../messages?after_id=<last id>` every few seconds.

Message object (a removed message keeps its place but loses its text):

```json
{"id": 210, "conversation_id": 8, "sender": {"id": 14, "name": "أحمد علي"}, "body": "Hello", "is_deleted": false,
 "created_at": "2026-11-27T10:00:00+00:00"}
```

### `GET /api/conversations`
`chat.use`. The caller's conversations, most recently active first:

```json
{"data": [{"id": 8, "type": "group", "group_id": 3, "title": "بايثون — صباحي", "counterpart": null,
  "last_message": {...}, "unread_count": 2, "updated_at": "..."},
 {"id": 11, "type": "direct", "group_id": null, "title": "منى سالم", "counterpart": {"id": 12, "name": "منى سالم"},
  "last_message": {...}, "unread_count": 0, "updated_at": "..."}]}
```

`unread_count` counts other people's messages after the caller's read marker.

### `GET /api/conversations/contacts`
`chat.use`. The people the caller may message directly, ordered by name, at most 50: for a moderator every active
chat user; for a teacher the students of their active groups; for a student the teachers of their active groups; and
for everyone the administration. Filter: `search` (name or email). Not paginated: narrow it with `search`.
Item: `{id, name, email, is_active, roles, created_at}`.

### `POST /api/conversations/direct`
`chat.use`. JSON `{"user_id": 12}`. Returns the existing conversation between the two (200) or creates it (201), in
the inbox shape above. 403 `direct_chat_not_allowed` outside the allowed pairs (including inactive accounts and
oneself); 422 for an unknown user.

### `GET /api/conversations/{conversation}/messages`
Participant, or `chat.moderate` for group rooms (404 otherwise). Messages in chronological order, 50 per page:

- no cursor: the latest 50; `meta.next_before_id` is set when older messages exist;
- `?before_id=`: the 50 before that id (scroll back); `meta.next_before_id` again;
- `?after_id=`: messages after that id (polling); `meta.next_after_id` when more than 50 are waiting.

Sending both cursors is 422.

### `POST /api/conversations/{conversation}/messages`
Participant, or `chat.moderate` for group rooms. JSON `{"body": "..."}` (1–4000 characters after trimming). 201 with
the message; the sender's read marker moves to it. 30 messages per minute per account (429 `too_many_requests`).
403 `direct_chat_not_allowed` when the direct pairing no longer holds.

### `POST /api/conversations/{conversation}/read`
Participant, or `chat.moderate` for group rooms. JSON `{}` or `{"message_id": 230}` (a message of this conversation).
Moves the read marker forward to that message or to the latest one; it never moves back.
200 `{"data": {"conversation_id": 8, "last_read_message_id": 230}}`.

### `DELETE /api/messages/{message}`
The sender, the teacher of the group (in a group room) or `chat.moderate`; others who can see the conversation get
403, others 404. 204. The text is kept for moderation but never returned again.

## Finance

All amounts are money strings with two decimals in the institute currency (`settings/profile.currency_code`).

The database enforces the money rules on its own: invoices, lines, payments, allocations, refunds and the ledger are
append-only (`finance_record_immutable`); an invoice's lines add up to its total; an allocation never exceeds what the
payment has left or what the invoice still owes; a refund never exceeds what was applied (or left unallocated); every
document writes its own ledger entry.

Invoice object:

```json
{"id": 21, "invoice_number": "INV-2026-000021", "student_id": 14, "student": {"id": 14, "student_number": "ST-2026-001", "full_name": "أحمد علي"},
 "enrollment_id": 9, "status": "partially_paid", "total_amount": "250.00", "amount_paid": "100.00", "balance_due": "150.00",
 "due_date": "2026-12-05", "notes": null,
 "lines": [{"id": 30, "description": "أساسيات بايثون — بايثون — صباحي", "amount": "250.00"}],
 "allocations": [{"id": 7, "payment_id": 4, "amount": "100.00", "created_at": "..."}],
 "refunds": [], "voided_at": null, "void_reason": null, "created_at": "..."}
```

`status` is derived by the database from allocations and refunds: `issued` (nothing paid), `partially_paid`, `paid`;
`void` is set by the void endpoint. `lines`, `allocations` and `refunds` appear on the detail and on create/void
responses.

Payment object:

```json
{"id": 4, "receipt_number": "RCP-2026-000004", "student_id": 14, "student": {...}, "amount": "150.00", "method": "cash",
 "reference": null, "notes": null, "paid_on": "2026-11-27", "allocated_amount": "100.00", "refunded_amount": "0.00",
 "unallocated_amount": "50.00", "allocations": [{"id": 7, "invoice_id": 21, "invoice_number": "INV-2026-000021", "amount": "100.00"}],
 "refunds": [], "created_at": "..."}
```

`method`: `cash`, `bank_transfer`, `card`, `cheque`, `other`. `unallocated_amount` is credit the student still has on
this payment.

### `GET /api/invoices`
`finance.manage`. Keyset list, newest first. Filters: `student_id`, `status`.

### `POST /api/invoices`
`finance.manage`. JSON, one of:

- `{"enrollment_id": 9}`: bills the enrollment's student one line, "course — group", at the agreed price. Optional
  `lines` replace that line (for a discount or extra items).
- `{"student_id": 14, "lines": [{"description": "Books", "amount": "20.00"}]}`: a free invoice.

Plus `due_date` (nullable) and `notes` (nullable, ≤2000). 1–50 lines, amounts ≥ 0; the total is their sum. 201 with
the invoice. The student is notified (`invoice_issued`). 409 `enrollment_already_invoiced` (one open invoice per
enrollment; void it to bill again).

### `GET /api/invoices/{invoice}`
`finance.manage`, or the student it belongs to (another student gets 404).

### `POST /api/invoices/{invoice}/void`
`finance.manage`. JSON `{"reason": "..."}` (3–500). Only an `issued` invoice with nothing paid on it (409
`invoice_not_voidable`: refund its payments first). The ledger gets a reversing credit.

### `GET /api/payments`
`finance.manage`. Keyset list, newest first. Filter: `student_id`.

### `POST /api/payments`
`finance.manage`. JSON: `student_id`, `amount` (> 0), `method`, `reference` (≤100), `notes` (≤500), `paid_on`
(nullable, not in the future, default today), and optionally either `allocations: [{invoice_id, amount}]` or
`auto_allocate: true` (applies the payment to the student's open invoices, earliest due date first). 201 with the
payment. Allocation errors as below; the whole request is rolled back on any of them.

### `POST /api/payments/{payment}/allocate`
`finance.manage`. JSON `{"allocations": [{"invoice_id": 21, "amount": "50.00"}]}` or `{"auto_allocate": true}`.
200 with the payment. 409 `payment_over_allocation` (more than the payment has left), `invoice_over_allocation` (more
than the invoice owes), `allocation_target_invalid` (another student's or a void invoice).

### `POST /api/payments/{payment}/refund`
`finance.manage`. JSON: `amount` (> 0), `reason` (3–500), `invoice_id` (nullable). With `invoice_id`, money applied to
that invoice is returned and the invoice reopens (its status follows); without it, the unallocated part of the payment
is returned. 201 with the payment. 409 `refund_exceeds_available`.

### `GET /api/students/{student}/statement`
`finance.manage`, or the student themselves (another student gets 404). The ledger, oldest first, with the balance
after each entry, as a keyset page:

```json
{"data": [{"id": 1, "entry_type": "invoice", "direction": "debit", "amount": "250.00", "running_balance": "250.00",
  "invoice_id": 21, "payment_id": null, "refund_id": null, "description": "Invoice INV-2026-000021", "created_at": "..."}],
 "meta": {"next_after_id": null,
  "summary": {"invoiced": "250.00", "paid": "150.00", "refunded": "0.00", "balance": "100.00", "unallocated_credit": "50.00"}}}
```

`entry_type`: `invoice` (debit), `invoice_void` (credit), `payment` (credit), `refund` (debit). A positive balance is
owed by the student.

### `GET /api/me/finance`
`finance.view_own` (students). `{"data": {"summary": {...}, "invoices": [...], "payments": [...]}}` with the same
summary as the statement, every invoice that is not void (with lines), and every payment.
