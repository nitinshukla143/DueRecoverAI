<?php

namespace App\Http\Controllers;

use App\Services\Ledger;
use App\Services\RecoveryAssistant;
use App\Services\Subscriptions;
use App\Services\SupportLibrary;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SupportController extends Controller
{
    private const Categories = ['setup' => 'Getting started', 'billing' => 'Subscription and billing', 'payments' => 'Invoice payments', 'messaging' => 'Reminders and voice', 'other' => 'Other'];

    public function help(Request $request): View
    {
        $term = trim($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? '');

        return view('help', ['term' => $term, 'articles' => SupportLibrary::search($term)]);
    }

    private function scope(Request $request): array
    {
        $staff = $request->routeIs('admin.support*');
        $workspace = $staff ? null : app(Ledger::class)->workspace;
        $tickets = DB::table('support_tickets');
        if (! $staff) {
            $tickets->where('workspace_id', $workspace->id);
        }

        return [$staff, $workspace, $tickets];
    }

    private function overdue(Builder $query): void
    {
        $query->whereNull('resolved_at')->where(function (Builder $due): void {
            $due->where('resolve_due', '<', now())->orWhere(function (Builder $reply): void {
                $reply->whereNull('first_reply_at')->where('reply_due', '<', now());
            });
        });
    }

    public function index(Request $request): View
    {
        [$staff,$workspace,$query] = $this->scope($request);
        $filter = $request->validate(['status' => 'sometimes|in:all,open,waiting,resolved,overdue'])['status'] ?? 'all';
        $counts = (clone $query)->groupBy('status')->selectRaw('status,count(*) as total')->pluck('total', 'status');
        $late = clone $query;
        $this->overdue($late);
        $counts['overdue'] = $late->count();
        $metrics = $staff ? (clone $query)->selectRaw('count(rating) as ratings,avg(rating) as average,count(first_reply_at) as answered,sum(case when first_reply_at<=reply_due then 1 else 0 end) as timely,count(resolved_at) as resolved,sum(case when resolved_at<=resolve_due then 1 else 0 end) as on_time')->first() : null;
        if ($filter === 'overdue') {
            $query = $late;
        } elseif ($filter !== 'all') {
            $query->where('status', $filter);
        }
        $tickets = $query->orderByRaw("case status when 'resolved' then 1 else 0 end")->orderByRaw('case when first_reply_at is null then reply_due else resolve_due end')->orderBy('id')->paginate(15)->withQueryString();
        $categories = self::Categories;

        return view('support', compact('staff', 'workspace', 'filter', 'counts', 'tickets', 'categories', 'metrics'));
    }

    private function checkWorkspace(Request $request, Ledger $ledger): void
    {
        $data = $request->validate(['workspace' => 'required|integer']);
        abort_unless((int) $data['workspace'] === $ledger->workspace->id, 409, 'Your active workspace changed. Open Support again.');
    }

    public function store(Request $request, Ledger $ledger): RedirectResponse
    {
        $this->checkWorkspace($request, $ledger);
        $data = $request->validate(['subject' => 'required|string|max:120', 'body' => 'required|string|max:3000', 'category' => ['required', Rule::in(array_keys(self::Categories))], 'priority' => 'required|in:normal,urgent']);
        $id = DB::transaction(function () use ($request, $ledger, $data): int {
            $urgent = $data['priority'] === 'urgent';
            $id = DB::table('support_tickets')->insertGetId(['workspace_id' => $ledger->workspace->id, 'subject' => $data['subject'], 'category' => $data['category'], 'priority' => $data['priority'], 'reply_due' => now()->addHours($urgent ? 4 : 24), 'resolve_due' => now()->addHours($urgent ? 24 : 72), 'created_at' => now(), 'updated_at' => now()]);
            $this->message($id, $request->user()->id, false, 'created', $data['body']);

            return $id;
        });

        return to_route('support.show', $id)->with('status', 'Ticket created. Check this thread for replies.');
    }

    private function message(int $ticket, int $user, bool $staff, string $action, string $body): void
    {
        DB::table('support_messages')->insert(['support_ticket_id' => $ticket, 'user_id' => $user, 'staff' => $staff, 'action' => $action, 'body' => $body, 'created_at' => now()]);
    }

    public function show(Request $request, int $ticket): View
    {
        [$staff,$workspace,$query] = $this->scope($request);
        $item = $query->find($ticket);
        abort_unless($item, 404);
        $messages = DB::table('support_messages')->where('support_ticket_id', $ticket)->latest('id')->paginate(20);

        return view('support-thread', compact('workspace', 'staff', 'item', 'messages'));
    }

    public function reply(Request $request, int $ticket): RedirectResponse
    {
        [$staff,$workspace,$query] = $this->scope($request);
        $data = $request->validate(['action' => ['required', Rule::in($staff ? ['reply', 'resolve'] : ['reply', 'reopen', 'rate'])], 'body' => 'required_unless:action,rate|nullable|string|max:3000', 'rating' => 'required_if:action,rate|integer|between:1,5']);
        DB::transaction(function () use ($query, $ticket, $data, $staff, $request): void {
            $item = $query->lockForUpdate()->find($ticket);
            abort_unless($item, 404);
            $action = $data['action'];
            if ($item->rating || ($item->status === 'resolved') !== in_array($action, ['rate', 'reopen'], true)) {
                throw ValidationException::withMessages(['action' => 'Ticket status changed. Refresh before continuing.']);
            }
            $updates = ['updated_at' => now()];
            if ($action === 'rate') {
                $updates += ['rating' => $data['rating'], 'rated_at' => now()];
            } else {
                if ($staff && ! $item->first_reply_at) {
                    $updates['first_reply_at'] = now();
                }
                $updates['status'] = $action === 'resolve' ? 'resolved' : ($staff ? 'waiting' : 'open');
                $updates['resolved_at'] = $action === 'resolve' ? now() : null;
                $this->message($ticket, $request->user()->id, $staff, $action, $data['body']);
            }
            DB::table('support_tickets')->where('id', $ticket)->update($updates);
        });

        return to_route($staff ? 'admin.support.show' : 'support.show', $ticket)->with('status', 'Ticket updated.');
    }

    public function assist(Request $request, Ledger $ledger, RecoveryAssistant $assistant): RedirectResponse
    {
        $this->checkWorkspace($request, $ledger);
        $data = $request->validate(['question' => 'required|string|max:400', 'consent' => 'accepted']);
        abort_if($ledger->workspace->private_ai || blank(config('services.openai.key')), 403);
        $attempt = Subscriptions::reserveAI($ledger->workspace);
        $outcome = 'invalid';
        try {
            $article = $assistant->supportArticle($data['question']);
            $outcome = $article ? 'matched' : 'unsupported';
        } catch (ValidationException) {
            return to_route('support')->withErrors(['question' => 'The assistant is unavailable. Search the help center or open a ticket.']);
        } finally {
            DB::table('workspace_ai_usage')->where('id', $attempt)->update(['outcome' => $outcome]);
        }

        return to_route('support')->with('support_match', ['workspace' => $ledger->workspace->id, 'article' => $article]);
    }
}
