# Team collections

Run `php artisan migrate --no-interaction` after reviewing the additive migration. No new credentials, packages or queue processes are needed. Choose **Team** in the workspace menu or **Join or open a team** on onboarding. An account can own a business and join several teams. Open the desired business under **My teams**. A teammate can join without creating a business.

## Access

| Capability | Owner | Manager | Agent |
| --- | --- | --- | --- |
| Invite, remove and change roles | Yes | No | No |
| View cases, balances and internal case history | All | All | Assigned only |
| Add notes or escalate | All | All | Assigned only |
| Assign or release work, start review and resolve | Yes | Yes | No |
| Workload counts | Team | Team | Personal |
| Team audit log | Yes | Yes | No |
| Ledger, billing, inbox, customer messaging and payments for this business | Yes | No | No |

1. Under **Manage members**, enter the intended account email and select Agent or Manager. Create an invitation. Share the displayed code through a private channel after verifying the intended person. No email is sent. The code grants access to a matching signed-in account. Account registration does not independently verify ownership of the email.
2. Have the recipient enter the code on **My teams** within 48 hours. Only a hash is stored in the membership table. The raw code passes through the owner's session for display. Keep it out of screenshots and logs. Remove and recreate an invitation if lost, expired or disclosed.
3. Open a case from the board or choose **Team case** on an invoice. Assign a joined member, including a manager. Use **Unassigned** to release the case. Removing membership releases that person's assignments in this business and keeps notes and escalations. Role changes apply at the next request.
4. Add internal notes without secrets, payment details or unrelated personal data. Notes are visible to leads and current and future assignees. The team log includes membership changes, assignments, notes and escalation transitions with actor and time. The UI offers no editing or deletion. This log covers team actions only and has no external tamper protection. Protect database access and define appropriate retention and backups.
5. **Escalate** requires a reason. Pending cases sort first and show a 24-hour deadline for starting review in the business timezone. A lead selects **Start review**, then records a reason with **Resolve escalation**. A resolved case can be escalated again. Check the board for deadlines. No external alerts are sent. Escalations leave payments, disputes, promises and reminder rules unchanged.

## Reading the numbers

The dashboard counts current invoice states across all pages, including settled invoices. Filters change the case list. Awaiting review counts escalated cases, overdue counts missed review deadlines, and resolved counts current resolved stages. Reassignment moves the case to the new member's totals. These are workload counts, not historical performance scores or recovered amounts. Each invoice shows its own currency.

## Demo and operations

A fresh disposable demo from `bash scripts/demo.sh` includes one fictional agent, three assignments and an escalated DR-107. Use the printed owner login. The sample agent has no published password. Existing installations keep their original data. The migration adds team_members, team_cases and team_events. Rolling it back deletes membership, assignments, internal notes and audit data. Back up before rollback.

## Automatic assignments and alerts

Owners can configure [workflows](workflows.md) to assign joined agents and request review. The board shows in-app alerts to managers and owners. Starting review clears the waiting alert. Automated events use the rule name and ID.

Agency switching is limited to owned businesses. Team invites and case permissions remain workspace-specific. See [agency operations](agency.md).
