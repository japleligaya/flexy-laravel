# PayrollGO API capabilities for ADI planning

The separate draft ADI Standard pilot declares three read-only GETs under `/api/v1/integrations/adi/{tenant}`. Identity provides account and operation metadata. The two business operations are active employee count and department count. The pilot adapter, runbook and OpenAPI contract are separate local work. Pilot activation requires approval for the dedicated test deployment, model provider and account enrollment.

The following capabilities exist in the [agent API](../routes/api.php). Paths below are relative to `/api/v1/integrations/agent`. A PayrollGO account must have the live permission required for each operation. Existing API availability does not grant permission to enable an ADI task or forward its data to a model.

| Area | Bounded read candidates for approval | Existing business writes that require separate connector approval |
| --- | --- | --- |
| Employee records | `GET /employees`, `GET /employees/{id}` and department reads under `people`. Approve a minimal field set and purpose first. | Employee or department create/update/delete uses preview/execute. Employee deletion is blocked by history or an account link. Salary reads and writes require separate salary access and purpose. |
| Attendance | `GET /attendance` and `GET /verified-attendance/{id}` under `attendance_read`. Use approved employee and date filters. | Routine create/delete under `attendance`. Approved records are protected from deletion. Overtime/leave input approval uses the separate approval permission and existing step-up workflow. |
| Payroll drafts | `GET /payroll-periods`, count and detail under `read`. Preparation, verified drafts, draft previews, entry review state and simulation use `payroll`. Start with readiness metadata. | Draft creation/cancellation, generation, draft-entry mutations and review actions are existing preview/execute operations. Approval, finalization, payment and company policy changes carry separate business authority. |
| Payslips | `GET /payslips` lists finalized/paid snapshots for the authenticated account's linked employee. `GET /documents/payslip/{id?}` and `GET /document-files/payslip/{id}` enforce ownership or export permissions. | Approve private delivery and handling of documents before connecting these operations. |
| Reports | `GET /reports`, `GET /documents/report/{id}`, and `GET /document-files/report/{id}` require `export`. CSV downloads are capped at 1,000 entries by the API. | Approve export recipients, retention and delivery separately. Prefer summary metadata for a first reporting task. |

Account creation, role changes, password recovery, linking and status changes are admin web operations. Account changes revoke existing agent tokens and invalidate previous web sessions. The five assignable PayrollGO roles remain distinct from ADI task groups. The existing restricted `adi_work` integration account type retains its dashboard-only permission and is unavailable when creating users.

## Remaining contract work

- Verify the Standard adapter on an explicitly approved dedicated PostgreSQL deployment. Its configured tenant identifies that bound database. Exercise enrollment, denial, expiry, rotation and response handling before claiming gateway acceptance.
- The draft Standard OpenAPI describes success responses. Its error responses still need acceptance against the gateway. The custom agent JSON exception handler covers the original agent namespace.
- Before adding any connector capability, approve the user assignment, data fields, delivery channel and action type. Keep payroll approval, payment recording, administrative actions and hosted mutations outside the initial connector demo.
