<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\Subscriptions;
use App\Services\WorkspaceAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TeamController extends Controller
{
    private function members(int $workspace): Builder
    {
        return DB::table('team_members')->where('workspace_id', $workspace);
    }

    private function access(int $workspace): object
    {
        $business = DB::table('workspaces')->find($workspace);
        abort_unless($business, 404);
        $business->role = $business->owner_id === auth()->id() ? 'owner' : $this->members($workspace)->where('user_id', auth()->id())->value('role');
        abort_unless($business->role, 404);

        return $business;
    }

    private function log(int $workspace, string $action, ?int $invoice = null, ?string $note = null): void
    {
        DB::table('team_events')->insert(['workspace_id' => $workspace, 'actor_id' => auth()->id(), 'action' => $action, 'invoice_id' => $invoice, 'note' => $note, 'created_at' => now()]);
    }

    public function index(): View
    {
        $teams = DB::table('workspaces')->where('owner_id', auth()->id())->orWhereIn('id', DB::table('team_members')->where('user_id', auth()->id())->select('workspace_id'))->orderBy('name')->orderBy('id')->paginate(15);

        return view('team', compact('teams'));
    }

    public function join(Request $request): RedirectResponse
    {
        $data = $request->validate(['invite' => 'required|string|size:48']);
        $hash = hash('sha256', $data['invite']);
        $workspace = DB::table('team_members')->where('invite_hash', $hash)->value('workspace_id');
        DB::transaction(function () use ($workspace, $hash, $request): void {
            if ($workspace) {
                Subscriptions::lock($workspace);
                $member = $this->members($workspace)->where('invite_hash', $hash)->whereNull('user_id')->where('expires_at', '>', now())->first();
                if ($member && $member->email === strtolower($request->user()->email)) {
                    $this->members($workspace)->where('id', $member->id)->update(['user_id' => auth()->id(), 'invite_hash' => null, 'expires_at' => null]);
                    $this->log($workspace, 'Joined as '.$member->role);

                    return;
                }
            }
            throw ValidationException::withMessages(['invite' => 'Check the invitation, expiry and signed-in email.']);
        });

        return to_route('team.board', $workspace);
    }

    public function member(Request $request, int $workspace): RedirectResponse
    {
        return DB::transaction(function () use ($workspace, $request): RedirectResponse {
            Subscriptions::lock($workspace);
            abort_unless($this->access($workspace)->role === 'owner', 403);
            $data = $request->validate(['action' => 'required|in:invite,role,remove', 'email' => 'required_if:action,invite|email:filter|max:255', 'member' => 'required_unless:action,invite|integer', 'role' => ['required_unless:action,remove', Rule::in(array_keys(WorkspaceAccess::roles($workspace)))]]);
            $members = $this->members($workspace);
            if ($data['action'] === 'invite') {
                $email = strtolower($data['email']);
                if ($email === strtolower($request->user()->email) || $members->where('email', $email)->exists()) {
                    throw ValidationException::withMessages(['email' => 'Already added. Remove an expired invitation before inviting again.']);
                }
                $code = Str::random(48);
                $members->insert(['workspace_id' => $workspace, 'email' => $email, 'role' => $data['role'], 'invite_hash' => hash('sha256', $code), 'expires_at' => now()->addDays(2)]);
                $this->log($workspace, 'Invited '.$email.' as '.$data['role']);

                return to_route('team.board', $workspace)->with('team_code', $code);
            }
            $person = $members->find($data['member']);
            abort_unless($person, 404);
            $target = $this->members($workspace)->where('id', $person->id);
            if ($data['action'] === 'remove' || ! in_array($data['role'], ['agent', 'manager'], true)) {
                if ($person->user_id) {
                    $released = DB::table('team_cases')->whereIn('invoice_id', DB::table('workspace_invoices')->where('workspace_id', $workspace)->select('id'))->where('agent_id', $person->user_id);
                    foreach ((clone $released)->pluck('invoice_id') as $invoice) {
                        $this->log($workspace, $data['action'] === 'remove' ? 'Unassigned after member removal' : 'Unassigned after role change', $invoice);
                    }
                    $released->update(['agent_id' => null]);
                }
            }
            if ($data['action'] === 'remove') {
                $target->delete();
                $this->log($workspace, 'Removed '.$person->email.' and released assignments');
            } else {
                abort_unless($person->user_id, 422);
                $target->update(['role' => $data['role']]);
                $this->log($workspace, $person->email.' changed from '.$person->role.' to '.$data['role']);
            }

            return back()->with('status', 'Team updated.');
        });
    }

    public function change(Request $request, int $workspace, int $invoice): RedirectResponse
    {
        DB::transaction(function () use ($request, $workspace, $invoice): void {
            Subscriptions::lock($workspace);
            $role = $this->access($workspace)->role;
            abort_unless(in_array($role, ['owner', 'manager', 'agent'], true), 403);
            abort_unless(DB::table('workspace_invoices')->where('workspace_id', $workspace)->lockForUpdate()->find($invoice), 404);
            $case = DB::table('team_cases')->where('invoice_id', $invoice)->first();
            $lead = $role !== 'agent';
            abort_unless($lead || $case?->agent_id === auth()->id(), 404);
            $data = $request->validate(['action' => 'required|in:assign,note,escalate,acknowledge,resolve', 'agent' => 'nullable|integer', 'note' => 'required_if:action,note,escalate,resolve|string|max:1500']);
            $action = $data['action'];
            abort_unless($lead || in_array($action, ['note', 'escalate'], true), 403);
            $changes = [];
            $description = 'Internal note';
            if ($action === 'assign') {
                $agent = $data['agent'] ?? null;
                $email = $agent !== null ? $this->members($workspace)->whereIn('role', ['agent', 'manager'])->whereIn('user_id', DB::table('users')->whereNull('suspended_at')->select('id'))->where('user_id', $agent)->value('email') : null;
                abort_if($agent !== null && ! $email, 422);
                $description = $email ? 'Assigned to '.$email : 'Unassigned';
                $changes = ['agent_id' => $agent];
            } elseif ($action !== 'note') {
                $stage = $case?->stage ?? 'open';
                $allowed = match ($action) {
                    'escalate' => in_array($stage, ['open', 'resolved'], true),
                    'acknowledge' => $stage === 'escalated',
                    'resolve' => $stage === 'reviewing'
                };
                if (! $allowed) {
                    throw ValidationException::withMessages(['action' => 'Stage changed. Refresh the case before continuing.']);
                }
                $next = match ($action) {
                    'escalate' => 'escalated','acknowledge' => 'reviewing','resolve' => 'resolved'
                };
                $changes = ['stage' => $next, 'review_by' => $action === 'escalate' ? now()->addDay() : null];
                $description = ucfirst($next);
            }
            if ($changes) {
                DB::table('team_cases')->updateOrInsert(['invoice_id' => $invoice], $changes);
            }
            $this->log($workspace, $description, $invoice, $data['note'] ?? null);
        });

        return back()->with('status', 'Case updated.');
    }

    public function role(Request $request, int $workspace): RedirectResponse
    {
        return DB::transaction(function () use ($request, $workspace): RedirectResponse {
            Subscriptions::lock($workspace);
            abort_unless($this->access($workspace)->role === 'owner', 403);
            $roles = DB::table('workspace_roles')->where('workspace_id', $workspace);
            $id = $request->validate(['id' => 'nullable|integer|min:1'])['id'] ?? null;
            if ($id) {
                abort_unless((clone $roles)->find($id), 404);
            }
            if ($request->input('action') === 'delete') {
                abort_unless($id, 422);
                if ($this->members($workspace)->where('role', 'r'.$id)->exists()) {
                    throw ValidationException::withMessages(['role' => 'Reassign members and remove pending invitations first.']);
                }
                $roles->where('id', $id)->delete();
                $this->log($workspace, 'Deleted custom role #'.$id);
            } else {
                $data = $request->validate(['name' => ['required', 'string', 'max:40', 'regex:/^[\pL\pN _-]+$/u', Rule::unique('workspace_roles')->where('workspace_id', $workspace)->ignore($id)], 'permissions' => 'required|array|min:1|max:7', 'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_keys(WorkspaceAccess::PERMISSIONS))]]);
                if (in_array(strtolower($data['name']), ['owner', 'admin', 'super admin', 'manager', 'agent', ...array_keys(WorkspaceAccess::PRESETS)], true)) {
                    throw ValidationException::withMessages(['name' => 'Choose a distinct custom role name.']);
                }
                $values = ['name' => $data['name'], 'permissions' => json_encode(array_values($data['permissions']), JSON_THROW_ON_ERROR)];
                if ($id) {
                    $roles->where('id', $id)->update($values);
                } else {
                    $id = $roles->insertGetId($values + ['workspace_id' => $workspace]);
                }
                $this->log($workspace, 'Saved role #'.$id.' '.$data['name'], null, implode(', ', $data['permissions']));
            }

            return to_route('team.board', $workspace)->with('status', 'Role updated.');
        });
    }

    public function customer(Request $request, int $workspace): RedirectResponse
    {
        return DB::transaction(function () use ($workspace, $request): RedirectResponse {
            Subscriptions::lock($workspace);
            $business = $this->access($workspace);
            abort_unless(in_array('create_customer', WorkspaceAccess::permissions($workspace, $business->role), true), 403);
            $data = $request->validate(['name' => 'required|string|max:255', 'email' => 'required|email:filter|max:255']);
            $data['email'] = strtolower($data['email']);
            validator($data, ['email' => Rule::unique('workspace_customers')->where('workspace_id', $workspace)])->validate();
            Subscriptions::check($business, 'customers');
            $id = DB::table('workspace_customers')->insertGetId($data + ['workspace_id' => $workspace, 'created_at' => now(), 'updated_at' => now()]);
            $this->log($workspace, 'Added customer #'.$id);

            return to_route('team.board', $workspace)->with('status', 'Customer added.');
        });
    }

    private function specialist(object $business): View
    {
        $id = $business->id;
        $permissions = WorkspaceAccess::permissions($id, $business->role);
        $title = WorkspaceAccess::roles($id)[$business->role];
        $sections = [];
        foreach ($permissions as $permission) {
            if ($permission === 'create_customer') {
                continue;
            }
            $query = match ($permission) {
                'customers' => DB::table('workspace_customers')->where('workspace_id', $id)->select('name', 'email')->latest('id'),
                'invoices' => DB::query()->fromSub(Ledger::workspaceBalances($id), 'b')->select('number', 'customer', 'due_on', 'currency', 'balance')->latest('id'),
                'receipts' => DB::table('workspace_payments as p')->join('workspace_invoices as i', 'i.id', '=', 'p.invoice_id')->where('i.workspace_id', $id)->select('i.number', 'p.paid_on', 'i.currency', 'p.amount')->latest('p.id'),
                'stock' => DB::table('inventory_items')->where('workspace_id', $id)->where('kind', 'product')->select('sku', 'name', 'stock', 'reorder_at')->orderBy('stock')->orderBy('id'),
                'orders' => DB::table('purchase_orders')->where('workspace_id', $id)->select('reference', 'status', 'updated_at')->latest('id'),
                'tickets' => DB::table('support_tickets')->where('workspace_id', $id)->select('subject', 'priority', 'status', 'updated_at')->latest('id'),
            };
            $sections[$permission] = $query->simplePaginate(10, ['*'], $permission)->withQueryString();
        }

        return view('staff-dashboard', compact('business', 'title', 'sections', 'permissions'));
    }

    public function board(Request $request, int $workspace): View
    {
        $business = $this->access($workspace);
        if (! in_array($business->role, ['owner', 'manager', 'agent'], true)) {
            return $this->specialist($business);
        }
        $roles = $business->role === 'owner' ? WorkspaceAccess::roles($workspace) : [];
        $customRoles = $business->role === 'owner' ? DB::table('workspace_roles')->where('workspace_id', $workspace)->get() : collect();
        $lead = $business->role !== 'agent';
        $input = $request->validate(['invoice' => 'sometimes|integer', 'filter' => 'sometimes|in:all,unassigned,mine,escalated,reviewing,resolved']);
        $filter = $input['filter'] ?? 'all';
        $members = $lead ? $this->members($workspace)->whereNotNull('user_id')->whereIn('role', ['agent', 'manager'])->orderBy('email')->get(['user_id', 'role', 'email']) : collect();
        $base = DB::table('workspace_invoices as i')->join('workspace_customers as c', 'i.customer_id', '=', 'c.id')
            ->leftJoin('team_cases as t', 't.invoice_id', '=', 'i.id')->where('i.workspace_id', $workspace)->where('c.workspace_id', $workspace);
        if (! $lead) {
            $base->where('t.agent_id', auth()->id());
        }
        $stats = (clone $base)->selectRaw("t.agent_id, count(*) as invoices, sum(case when t.stage='escalated' then 1 else 0 end) as waiting, sum(case when t.stage='reviewing' then 1 else 0 end) as reviewing, sum(case when t.stage='resolved' then 1 else 0 end) as resolved, sum(case when t.review_by < ? then 1 else 0 end) as late", [now()])->groupBy('t.agent_id')->get();
        $cases = $base->select('i.id', 'i.number', 'c.name', 'i.currency', 'i.due_on', 't.stage', 't.review_by', 't.agent_id')
            ->selectRaw('i.total - i.settlement_credit - coalesce((select sum(amount) from workspace_payments where invoice_id=i.id),0) as balance');
        $audit = DB::table('team_events as e')->join('users as u', 'u.id', '=', 'e.actor_id')->leftJoin('workspace_invoices as b', 'b.id', '=', 'e.invoice_id')->where('e.workspace_id', $workspace)->select('e.*', 'u.name as actor', 'b.number')->orderByDesc('e.id');
        $case = null;
        $history = null;
        if (isset($input['invoice'])) {
            $case = $cases->where('i.id', $input['invoice'])->first();
            abort_unless($case, 404);
            $history = $audit->where('e.invoice_id', $case->id)->paginate(15)->withQueryString();
            $cases = collect([$case]);
        } else {
            if ($filter === 'mine') {
                $cases->where('t.agent_id', auth()->id());
            } elseif ($filter === 'unassigned') {
                $cases->whereNull('t.agent_id');
            } elseif ($filter !== 'all') {
                $cases->where('t.stage', $filter);
            }
            $cases = $cases->orderByRaw("case t.stage when 'escalated' then 0 when 'reviewing' then 1 else 2 end")->orderBy('t.review_by')->orderByRaw('balance = 0')->orderBy('i.due_on')->orderBy('i.id')->paginate(12)->withQueryString();
            if ($lead) {
                $history = $audit->paginate(12, ['*'], 'audit')->withQueryString();
            }
        }

        $memberRows = $business->role === 'owner' ? $this->members($workspace)->orderBy('email')->orderBy('id')->paginate(15, ['*'], 'members_page') : null;
        $activeCount = $memberRows ? $this->members($workspace)->whereNotNull('user_id')->count() : 0;

        return view('team', compact('activeCount', 'memberRows', 'roles', 'customRoles', 'business', 'lead', 'members', 'stats', 'cases', 'filter', 'case', 'history'));
    }
}
