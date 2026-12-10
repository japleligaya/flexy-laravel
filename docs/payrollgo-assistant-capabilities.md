# PayrollGO General Assistant capability matrix

PayrollGO provides the application-side operations below. A gateway still needs an approved contract, account assignment, and end-to-end acceptance for each exposed task.

All paths are relative to `/api/v1/integrations/agent`. The new `GET /assistant/...` endpoints require the existing account-bound bearer token. They return 404 unless `PAYROLLGO_ASSISTANT_API=true` is set in a local or testing environment. They also reject the Vercel entry point and Vercel environment. The existing `/capabilities` payload and ADI Standard adapter are unchanged.

| Functional role and task | PayrollGO operation | Access | Effect |
| --- | --- | --- | --- |
| Attendance Officer · Check employee attendance | Existing `GET /attendance?employee_id=...` and `GET /verified-attendance/{id}` | Attendance read | Read |
| Attendance Officer · Identify late and absent employees | New `GET /assistant/attendance-summary` with `status=late` or `absent` | Attendance read | Read |
| Attendance Officer · Generate attendance summary | New `GET /assistant/attendance-summary` | Attendance read | Read |
| Payroll Officer · Retrieve payroll totals | Existing `GET /workflow-status/{id}` for batch net where permitted. New `GET /assistant/payroll/{period}` for recorded components, gross and net | Payroll read for new report | Read |
| Payroll Officer · Review payroll breakdown | New `GET /assistant/payroll/{period}/entries/{entry}` | Payroll read | Read |
| Payroll Officer · Create payroll draft | Existing `POST /routine/period-create/{preview\|execute}` | Payroll, plus existing ticket checks | Preview reads. Execute creates a draft |
| HR Assistant · Retrieve employee information | Existing `GET /employees/{id}` | People | Read |
| HR Assistant · Review employee records | Existing `GET /employees` and `GET /employees/{id}` | People | Read |
| HR Assistant · Generate employee summary | New `GET /assistant/employee-summary` | People | Read |
| Leave Officer · Check leave balances | New `GET /assistant/leave/balances` | Own linked employee, or HR, Approver, or Super Admin | Read |
| Leave Officer · Review leave requests | New `GET /assistant/leave/requests` | Own linked employee, or HR, Approver, or Super Admin | Read |
| Leave Officer · Generate leave summary | New `GET /assistant/leave/summary` | Own linked employee, or HR, Approver, or Super Admin | Read |
| Payroll Auditor · Review payroll discrepancies | New `GET /assistant/payroll/{period}?issue=flagged` | Payroll read | Read |
| Payroll Auditor · Check payroll calculation results | New `GET /assistant/payroll/{period}/entries/{entry}` | Payroll read | Read |
| Payroll Auditor · Generate audit reports | New `GET /assistant/payroll/{period}` and `GET /assistant/payroll/{period}/audit-events` | Payroll read for results, export for events | Read |

## Local read contracts

Unknown query parameters return 422. Invalid date ranges, filters or page numbers return 422. Existing bearer middleware handles authentication. An authenticated account outside an operation's permission or ownership scope receives 403. A missing bound period or entry, or an entry outside the requested period, receives 404. Amounts are integer centavos. Collection endpoints return `records`, one-based `page` and `has_more`, with up to 25 records per page.

| New endpoint | Query | Response |
| --- | --- | --- |
| `/assistant/attendance-summary` | Required `starts_on`, `ends_on` in `YYYY-MM-DD`, inclusive up to 93 dates. Optional `employee_id`, `department_id`, `status` (`late`, `absent`, `present`, `leave`, `untimed`), `page` | `rule` with `starts_at` and `grace_minutes` or null. `summary` has present, absent, leave, late and untimed counts before the status filter. `records` has employee ID/name, work date, recorded status, time-in and a nullable late flag. |
| `/assistant/employee-summary` | Optional `department_id` | `summary` has department ID, total, active and inactive counts. |
| `/assistant/leave/balances` | Optional `year` (current year by default), `employee_id`, `department_id`, `leave_type_id`, `page` | Employee ID, leave type ID/name, year, entitled, used and remaining whole days. |
| `/assistant/leave/requests` | Balance filters plus optional `status` (`pending`, `approved`, `rejected`, `cancelled`) | Request ID, employee ID, leave type ID, date span, days and status. Free-text reasons stay in the web workflow. |
| `/assistant/leave/summary` | Request filters except `page` | `summary` maps each status to request and day counts. Non-staff can request their own employee ID only, without a department filter. |
| `/assistant/payroll/{period}` | Optional `employee_id`, `page` and `issue` (`flagged` or a key from the response's `issues` object) | Period ID/status, stored totals, entry count, flagged count, issue counts and paged entry rows. `missing_entry_count` checks current eligibility for open ordinary cutoffs and is null for locked historical or correction cutoffs. Totals and counts describe the selected employee scope before the issue filter. |
| `/assistant/payroll/{period}/entries/{entry}` | None | `record` includes stored totals, recorded discrepancy codes, source, review and snapshot flags, engine version, calculation lines (type, label, date and amount) and exception count. `current_sources_match` is null where a draft-source fingerprint check is unavailable or inappropriate. |
| `/assistant/payroll/{period}/audit-events` | Optional `employee_id`, exact `action`, `page` | Event ID, action, subject type/ID, actor ID and timestamp. Entry history includes removed drafts. The employee filter narrows events to that employee's entries. Raw before/after payloads remain outside this response. |

## Business rules and deployment

- A Super Admin sets the attendance start time and grace period. The report compares recorded time-in to the work date and current rule. Exactly at the threshold is on time. A missing time-in is unclassified and an absence requires an explicit attendance record.
- A Super Admin configures active leave types and annual employee allocations. Each type counts either all calendar days or Monday through Friday. Requests cover whole days in one entitlement year. Linked employees submit and may cancel pending requests. Approvers and Super Admins may decide other employees' pending requests and cancel approved requests. An approved cancellation releases the days. Submission and approval check available days. Overlapping pending or approved requests are blocked. Leave decisions remain separate from attendance and payroll entries.
- Payroll reports use existing stored data, calculations, immutable snapshots and scoped audit events. The detail view can check the current source fingerprint using the existing workflow. Reports do not run a payroll write, change a formula or mark an entry reviewed.
- Apply `2026_12_10_000002_create_payroll_assistant_tables` after the account lifecycle migration before rolling out the new web code. Leave the new API switch off on hosted deployments. Connector enrollment, access grants, data projection approval, hosted writes and acceptance in ADI are separate activities.
