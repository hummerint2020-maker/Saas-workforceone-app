# Employee accounts and break alerts for the company admin (phase 9.4, design)

Architect: read-only subagent (opus), Dec 22 2026. The whole Phase 9 design, with the open questions for Ahmed, is in the HQ
repository: `docs/tasks/phase-9-launch.md`. Mockups: `docs/mockups/employee-accounts/`.


### 2a. Employee accounts (switch `ews_feature_employee_accounts`, off)

- Off: form, handlers and pages exactly as today (golden unchanged); the new action answers "Access denied".
- Data: no table, no schema bump. User meta `ews_invite` {created_by_invite, sent_at, sent_by, sends_today, day,
  accepted_at}; Audit Log rows `employee_invite_sent|failed|accepted`.
- New `src/Employees/AccountRules.php` (pure): modes invite | password | existing | none; codes `login_bad`,
  `login_taken`, `email_exists_unlinked` (needs the "link this user" tick), `email_user_taken`, `email_operator`,
  `password_weak`; `canResend()` → accepted | too_soon (60 s) | daily_cap (5); `inviteStatus()`.
- New port `src/People/Accounts.php` (findByEmail, create, deleteCreated, sendInvite, clearPendingKey), added to
  `PeoplePorts`, implemented in `includes/trait-services.php`.
- `EmployeeService::createWithAccount()`: inside `seats->within('max_employees', 1, …)` create the user, set
  `wp_user_id`, insert; delete the user if the insert fails. The email goes after the lock. Outside enforcement it
  runs under `ews_with_lock('employee_account')` (WordPress has no unique index on email). Archive clears a pending
  key.
- New `includes/trait-employee-accounts.php`: create (`wp_insert_user`, role `ews_employee`), send (the plugin's
  own email with a `get_password_reset_key()` link; a new key kills the old link), resend handler, accepted on
  `after_password_reset` / `wp_login`.
- Permissions: create needs `ews_manage_employees` and `create_users` (company admin yes, EWS Manager no); resend
  needs `edit_user` on the target and `created_by_invite`; nonces `ews31_employee_save`,
  `ews_employee_invite_<employee_id>`. The password is never stored, logged or shown again.
- UI: Add form Account choice (Send invitation [default], Set a password now, Link an existing user, No account
  yet); list Account column (Linked, Invitation sent … expires in …, Expired, Accepted) with Resend.
- Edge cases: same email linked elsewhere → refused; operator → refused and never listed; unlinked existing user →
  explicit tick, password and role untouched; resend replaces the key, 60 s / 5 a day, never after accepted; seat
  full → no user created; limited mode → `subscription`; blocked/setup → the Gate refuses; mail fails → employee
  stays, message to fix email and Resend; archived → link dies.

### 2b. Break escalation to the company admin (switch `ews_feature_break_escalation_company_admin`, off)

- New pure `src/Attendance/BreakRecipients.php`: off → today's roles; on → plus `wfo_company_admin`, and on a
  hosted site (`WFO_LOCKDOWN_VERSION`) Administrators are left out.
- Same channel as today (in-app, Web Push, WhatsApp if on). `new_company.sh --escalate-company-admin` turns it on
  for new companies.

### 2c. Tests

Unit: AccountRules, EmployeeService with fake ports (user created inside the seat callback, rolled back on insert
failure, none on seat_limit, mail after the lock), BreakRecipients, Options. E2E: `e2e_employee_accounts.py` (mail
captured; off unchanged; invite → link → password → /app/; resend kills the old link; expiry; existing email
cases; manager without create_users; bad nonce and forged targets; parallel creates; seat limit and limited mode;
archive) and `e2e_break_escalation.py` (off: operator as today; on: company admin, not the operator; limited still
escalates). Golden unchanged with both off.

### 2d. Mockups

`docs/mockups/employee-accounts/` in the company repo: Add form, existing-email states, list column and Resend,
invitation email, Features switches, refusal messages, the escalation as the company admin sees it.


## Open questions for Ahmed (defaults in use)
1. Accounts by invitation by default, with "set a password" and "link existing"? [yes]
2. Invitation link lifetime? [WordPress's 24 h]
3. 9.3 on staging: staging-only short licence, or a test over days? [staging-only constant]
4. Employees with no email? [email stays required; daily workers cover the rest]
5. Resend in limited mode? [denied]
6. May an EWS Manager create accounts? [no; company admin only]
7. Operator account stops getting customer escalations on hosted sites? [yes]
8. Escalation channel? [in-app and push as today; email later]
9. New companies get the escalation switch on? [yes]
13. Invitation email language? [the site's language]
