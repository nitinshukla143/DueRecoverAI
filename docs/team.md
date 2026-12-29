# Team collections

[Deploy rc.5 to private staging](staging-rc5.md) · [Nine test logins](staging-rc5.md#6-create-the-nine-role-accounts) · [Cron and worker setup](staging-rc5.md#8-install-the-queue-worker)

Run `php artisan migrate --no-interaction` after reviewing the additive migration. No new credentials, packages or queue processes are needed. Choose **Team** in the workspace menu or **Join or open a team** on onboarding. An account can own a business and join several teams. Open the desired business under **My teams**. A teammate can join without creating a business.

## Platform administrators

Apply `php artisan migrate --no-interaction` first. These commands require an interactive private terminal. Substitute a real address you control. Passwords stay out of arguments, source and environment files.

```sh
php artisan app:create-super-admin you@example.com --name="Platform operator"
```

Use a new email address. Enter a unique 14–72 byte password twice. The command refuses to promote an existing user. Sign in at `/login`, open `/admin` and enroll an authenticator under **My security**. A platform administrator does not automatically own customer workspaces.

**Users & security** at `/admin/users` supports search, standard account creation, session revocation, suspension, reactivation and filtered login history. Mutations require the acting administrator’s password. Created users must request **Forgot password** to set their own credentials. Verify reset email delivery before provisioning. The creation action itself sends nothing. Review flagged events, including unfamiliar sign-ins, repeated failures and administrator actions. Account suspension blocks authentication and invalidates sessions across workspaces. It does not stop scheduled work, subscriptions or public links. Reassign open cases when taking staff offline.

To remove a console grant, confirm that another trusted operator has access, then run the following command and confirm the prompt.

```sh
php artisan app:revoke-super-admin you@example.com
```

Revocation preserves the standard user and ends active sessions. Legacy `SUPER_ADMIN_IDS` is independent. Only configure verified existing IDs. Remove the ID and refresh configuration first if it appears there. The web interface cannot promote users, suspend an administrator or change its own access.

## Specialist dashboards

Owners open **Team → business → Roles & permissions**. Use **Manage members** for invitations and changes. Each permission applies only to the selected business. Specialist dashboards show these sections, without owner navigation or collection-management rights.

| Role | Workspace capabilities |
| --- | --- |
| Accountant | Invoice balances, verified receipts and purchase order status |
| Sales | Customer names and emails, customer creation within plan limits and invoice balances |
| Inventory | Stock levels, reorder warnings and purchase order status |
| Support | Ticket summaries and invoice balances, without ticket conversations |
| Custom | Any combination of the seven specialist permissions, including separate customer viewing and creation |

Only owners can define or edit custom roles. Changes apply on the next request. Reassign members and clear pending invitations before deleting a role. Moving a collector to a specialist role releases their assigned cases. Managers and agents retain the collection roles below. The Support workspace role does not grant platform support access. Financial posting, receiving stock and supplier payments remain owner actions.

With no intended destination, sign-in opens the admin overview for platform administrators, the business dashboard for owners, the assigned team for single-team staff or the team selector for multiple teams.

## Isolated staging accounts

Use a dedicated private local or staging instance with an empty, migrated MySQL database whose name ends in `_access_demo`. Set `APP_ENV=staging` or `local`, clear `SUPER_ADMIN_IDS`, use separate cache and sessions, and disable live providers. Confirm the effective configuration. Never repoint a working installation or copy this database into production.

```sh
php artisan app:access-demo
```

Enter nine different passwords at the hidden prompts. The accounts use `@example.test` with the names `admin`, `owner`, `manager`, `agent`, `accountant`, `sales`, `inventory`, `support` and `reviewer`. The custom Reviewer sees stock and receipts. No password is printed or emailed. The command rejects populated user tables. Use separate private browser profiles. Verify the sample USD 150 invoice with USD 50 paid, the assigned case, low stock and the sample support ticket. Disable the test instance after review. This fixture includes a platform administrator and is distinct from the public challenge demo.

## Collection roles

| Capability | Owner | Manager | Agent |
| --- | --- | --- | --- |
| Invite, remove and change roles | Yes | No | No |
| View cases, balances and internal case history | All | All | Assigned only |
| Add notes or escalate | All | All | Assigned only |
| Assign or release work, start review and resolve | Yes | Yes | No |
| Workload counts | Team | Team | Personal |
| Team audit log | Yes | Yes | No |
| Ledger, billing, inbox, customer messaging and payments for this business | Yes | No | No |

1. Under **Manage members**, enter the intended account email and select the appropriate role. Create an invitation. Share the displayed code through a private channel after verifying the intended person. No email is sent. The code grants access to a matching signed-in account. Account registration does not independently verify ownership of the email.
2. Have the recipient enter the code on **My teams** within 48 hours. Only a hash is stored in the membership table. The raw code passes through the owner's session for display. Keep it out of screenshots and logs. Remove and recreate an invitation if lost, expired or disclosed.
3. Open a case from the board or choose **Team case** on an invoice. Assign an active agent or manager. Use **Unassigned** to release the case. Removing membership releases that person's assignments in this business and keeps notes and escalations. Role changes apply at the next request.
4. Add internal notes without secrets, payment details or unrelated personal data. Notes are visible to leads and current and future assignees. The team log includes membership changes, assignments, notes and escalation transitions with actor and time. The UI offers no editing or deletion. This log covers team actions only and has no external tamper protection. Protect database access and define appropriate retention and backups.
5. **Escalate** requires a reason. Pending cases sort first and show a 24-hour deadline for starting review in the business timezone. A lead selects **Start review**, then records a reason with **Resolve escalation**. A resolved case can be escalated again. Check the board for deadlines. No external alerts are sent. Escalations leave payments, disputes, promises and reminder rules unchanged.

## Reading the numbers

The dashboard counts current invoice states across all pages, including settled invoices. Filters change the case list. Awaiting review counts escalated cases, overdue counts missed review deadlines, and resolved counts current resolved stages. Reassignment moves the case to the new member's totals. These are workload counts, not historical performance scores or recovered amounts. Each invoice shows its own currency.

## Demo and operations

A fresh disposable demo from `bash scripts/demo.sh` includes one fictional agent, three assignments and an escalated DR-107. Use the printed owner login. The sample agent has no published password. Existing installations keep their original data. The migration adds team_members, team_cases and team_events. Rolling it back deletes membership, assignments, internal notes and audit data. Back up before rollback.

## Automatic assignments and alerts

Owners can configure [workflows](workflows.md) to assign joined agents and request review. The board shows in-app alerts to managers and owners. Starting review clears the waiting alert. Automated events use the rule name and ID.

Agency switching is limited to owned businesses. Team invites and case permissions remain workspace-specific. See [agency operations](agency.md).
