<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountSecurity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class UserAccessController extends Controller
{
    public function index(Request $request): View
    {
        $input = $request->validate(['q' => 'nullable|string|max:120', 'user' => 'nullable|integer|min:1', 'flagged' => 'nullable|boolean']);
        $term = $input['q'] ?? '';
        $users = User::query()->when($term !== '', fn ($query) => $query->where('email', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%'))->latest('id')->paginate(12)->withQueryString();
        $events = DB::table('account_events as e')->join('users as u', 'u.id', '=', 'e.user_id')
            ->when($input['user'] ?? null, fn ($query, $id) => $query->where('e.user_id', $id))
            ->when($request->boolean('flagged'), fn ($query) => $query->where('e.flagged', true))
            ->latest('e.id')->paginate(20, ['e.*', 'u.email'], 'activity')->withQueryString();

        return view('admin-users', compact('users', 'events', 'term'));
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate(['action' => 'required|in:create,suspend,activate,revoke', 'password' => 'required|string|current_password']);
        DB::transaction(function () use ($input, $request): void {
            $action = $input['action'];
            if ($action === 'create') {
                $data = $request->validate(['name' => 'required|string|max:100', 'email' => 'required|email:filter|max:255']);
                $data['email'] = strtolower($data['email']);
                validator($data, ['email' => 'unique:users,email'])->validate();
                $user = User::create($data + ['password' => Str::random(60)]);
                abort_if($user->can('super-admin'), 403);
            } else {
                $id = $request->validate(['user' => 'required|integer|min:1'])['user'];
                $user = User::lockForUpdate()->findOrFail($id);
                abort_if($request->user()->is($user) || $user->platform_admin || in_array((string) $user->id, config('billing.admins'), true), 403);
                if ($action !== 'revoke') {
                    $user->suspended_at = $action === 'suspend' ? now() : null;
                }
                $user->security_version++;
                $user->remember_token = null;
                $user->save();
                DB::table('account_sessions')->where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            }
            AccountSecurity::log($user, $request, 'Admin #'.$request->user()->id.' '.$action, true);
        });

        return back()->with('status', $input['action'] === 'create' ? 'Account created. The user can set a password through Forgot password.' : 'Account access updated. Existing sessions revoked.');
    }
}
