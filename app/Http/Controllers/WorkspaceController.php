<?php

namespace App\Http\Controllers;

use App\Models\User;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    private const CURRENCIES = ['USD', 'EUR', 'GBP', 'INR', 'AED', 'AUD', 'BRL', 'CAD', 'CHF', 'CNY', 'DKK', 'EGP', 'HKD', 'IDR', 'ILS', 'JPY', 'KES', 'KRW', 'MXN', 'MYR', 'NGN', 'NOK', 'NZD', 'PHP', 'PKR', 'PLN', 'SAR', 'SEK', 'SGD', 'THB', 'TRY', 'ZAR'];

    private const LOCALES = ['en' => 'English', 'en-GB' => 'English (UK)', 'en-IN' => 'English (India)', 'fr' => 'French', 'de' => 'German', 'es' => 'Spanish', 'pt-BR' => 'Portuguese (Brazil)', 'hi' => 'Hindi', 'ar' => 'Arabic', 'ja' => 'Japanese'];

    private function owned(Request $request): Builder
    {
        return DB::table('workspaces')->where('owner_id', $request->user()->id);
    }

    public function dashboard(Request $request): RedirectResponse|View
    {
        $workspace = $this->owned($request)->orderBy('id')->first();

        return $workspace ? view('dashboard', compact('workspace')) : to_route('onboarding');
    }

    public function create(Request $request): RedirectResponse|View
    {
        return $this->owned($request)->exists() ? to_route('dashboard') : $this->form();
    }

    public function edit(Request $request, int $workspace): View
    {
        $record = $this->owned($request)->find($workspace);
        abort_unless($record, 404);

        return $this->form($record);
    }

    private function form(?object $workspace = null): View
    {
        return view('workspace', [
            'workspace' => $workspace,
            'currencies' => self::CURRENCIES,
            'locales' => self::LOCALES,
            'zones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'currency' => ['required', 'string', Rule::in(self::CURRENCIES)],
            'locale' => ['required', 'string', Rule::in(array_keys(self::LOCALES))],
            'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $values = $this->validated($request);
        DB::transaction(function () use ($request, $values) {
            User::lockForUpdate()->findOrFail($request->user()->id);
            if (! $this->owned($request)->exists()) {
                DB::table('workspaces')->insert($values + [
                    'owner_id' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return to_route('dashboard');
    }

    public function update(Request $request, int $workspace): RedirectResponse
    {
        $query = $this->owned($request)->where('id', $workspace);
        abort_unless($query->exists(), 404);
        $query->update($this->validated($request) + ['updated_at' => now()]);

        return to_route('dashboard')->with('status', 'Business settings saved.');
    }
}
