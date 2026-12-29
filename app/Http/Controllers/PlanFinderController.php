<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class PlanFinderController extends Controller
{
    public function __invoke(Request $request): View
    {
        $limits = ['customers' => 'Customers on file', 'invoices' => 'Invoices per month', 'ai' => 'AI requests per month', 'workspaces' => 'Businesses'];
        $plans = config('billing.plans');
        $estimate = [];
        $match = null;
        $quantity = 1;
        $invalid = false;
        if ($request->hasAny(array_keys($limits))) {
            $validator = Validator::make($request->query(), [
                'customers' => 'required|integer|between:0,999999',
                'invoices' => 'required|integer|between:0,999999',
                'ai' => 'required|integer|between:0,999999',
                'workspaces' => 'required|integer|between:1,999999',
            ]);
            $invalid = $validator->fails();
            if (! $invalid) {
                $estimate = $validator->validated();
                foreach ($plans as $name => $plan) {
                    $copies = ! isset($plan['workspaces']) && (int) $estimate['workspaces'] === 2 ? 2 : 1;
                    if ($estimate['workspaces'] > ($plan['workspaces'] ?? $copies)) {
                        continue;
                    }
                    if ($estimate['customers'] <= $plan['customers'] && $estimate['invoices'] <= $plan['invoices'] && $estimate['ai'] <= $plan['ai']) {
                        if ($match === null || $plans[$match]['usd'] * $quantity > $plan['usd'] * $copies) {
                            $match = $name;
                            $quantity = $copies;
                        }
                    }
                }
            }
        }

        return view('plans', compact('limits', 'plans', 'estimate', 'match', 'quantity', 'invalid'));
    }
}
