<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class WorkspaceAccess
{
    public const PERMISSIONS = [
        'customers' => 'View customer names and emails',
        'create_customer' => 'Add customers within plan limits',
        'invoices' => 'View invoice balances',
        'receipts' => 'View payment history',
        'stock' => 'View stock and reorder levels',
        'orders' => 'View purchase order status',
        'tickets' => 'View workspace support ticket summaries',
    ];

    public const PRESETS = [
        'accountant' => ['invoices', 'receipts', 'orders'],
        'sales' => ['customers', 'create_customer', 'invoices'],
        'inventory' => ['stock', 'orders'],
        'support' => ['tickets', 'invoices'],
    ];

    public static function roles(int $workspace): array
    {
        $roles = ['agent' => 'Agent', 'manager' => 'Manager'];
        foreach (self::PRESETS as $key => $permissions) {
            $roles[$key] = ucfirst($key);
        }
        foreach (DB::table('workspace_roles')->where('workspace_id', $workspace)->orderBy('name')->get() as $row) {
            $roles['r'.$row->id] = $row->name;
        }

        return $roles;
    }

    public static function permissions(int $workspace, string $role): array
    {
        if (isset(self::PRESETS[$role])) {
            return self::PRESETS[$role];
        }
        abort_unless(preg_match('/^r[1-9][0-9]*$/D', $role), 404);
        $record = DB::table('workspace_roles')->where('workspace_id', $workspace)->find(substr($role, 1));
        abort_unless($record, 404);

        return json_decode($record->permissions, true, 512, JSON_THROW_ON_ERROR);
    }

    public static function landing(User $user): string
    {
        if ($user->can('super-admin')) {
            return route('admin');
        }
        if (! DB::table('workspaces')->where('owner_id', $user->id)->exists()) {
            $teams = DB::table('team_members')->where('user_id', $user->id)->limit(2)->pluck('workspace_id');
            if ($teams->count() === 1) {
                return route('team.board', $teams->first());
            }
            if ($teams->isNotEmpty()) {
                return route('team');
            }
        }

        return route('dashboard');
    }
}
