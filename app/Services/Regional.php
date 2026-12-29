<?php

namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Regional
{
    public const CURRENCIES = ['USD', 'EUR', 'GBP', 'INR', 'AED', 'AUD', 'BRL', 'CAD', 'CHF', 'CNY', 'DKK', 'EGP', 'HKD', 'IDR', 'ILS', 'JPY', 'KES', 'KRW', 'MXN', 'MYR', 'NGN', 'NOK', 'NZD', 'PHP', 'PKR', 'PLN', 'SAR', 'SEK', 'SGD', 'THB', 'TRY', 'ZAR'];

    public static function tax(array $input, int $amount): array
    {
        $fields = Validator::make($input, [
            'tax_type' => 'sometimes|required|in:none,GST,VAT',
            'tax_mode' => 'sometimes|required|in:exclusive,inclusive',
            'tax_rate' => ['nullable', 'regex:/^\d{1,3}(\.\d{1,2})?$/D', 'numeric', 'between:0,100'],
            'tax_id' => 'nullable|string|max:50',
        ])->validate();
        $type = $fields['tax_type'] ?? 'none';
        $mode = $fields['tax_mode'] ?? 'exclusive';
        if ($type !== 'none' && ! isset($fields['tax_rate'])) {
            throw ValidationException::withMessages(['tax_rate' => 'Enter the applicable percentage, including zero if exempt.']);
        }
        $basis = $type === 'none' ? 0 : BigDecimal::of((string) $fields['tax_rate'])->multipliedBy(100)->toInt();
        $denominator = 10000 + ($mode === 'inclusive' ? $basis : 0);
        $tax = intdiv($amount * $basis + intdiv($denominator, 2), $denominator);
        $total = $mode === 'inclusive' ? $amount : $amount + $tax;

        return ['tax_type' => $type, 'tax_mode' => $mode, 'tax_basis' => $basis, 'tax_amount' => $tax, 'tax_id' => $type === 'none' ? null : ($fields['tax_id'] ?? null), 'total' => $total];
    }

    public static function convert(int|string $minor, string $from, string $to, string $rate): string
    {
        return (string) BigDecimal::of($minor)->multipliedBy($rate)->multipliedBy(Ledger::minor('1', $to))->dividedBy(Ledger::minor('1', $from), 0, RoundingMode::HalfUp);
    }

    public static function rates(Ledger $ledger): Collection
    {
        return DB::table('workspace_rates')->where('workspace_id', $ledger->workspace->id)->where('base', $ledger->workspace->currency)->where('effective_on', '<=', $ledger->today)->orderByDesc('effective_on')->get()->unique('currency')->keyBy('currency');
    }

    public static function date(string $date): string
    {
        $locale = app()->getLocale();
        if ($locale === 'en') {
            return $date;
        }

        return CarbonImmutable::parse($date, 'UTC')->locale(str_replace('-', '_', $locale))->isoFormat('LL');
    }

    public static function money(int|string $minor, string $currency): string
    {
        $value = Ledger::format($minor, $currency);

        return match (app()->getLocale()) {
            'es','de','pt-BR' => strtr($value, [',' => '.', '.' => ',']),
            'fr' => strtr($value, [',' => "\u{202F}", '.' => ',']),
            'ar' => strtr($value, [',' => '٬', '.' => '٫']),
            'en-IN','hi' => self::indian($minor, $currency),
            default => $value,
        };
    }

    private static function indian(int|string $minor, string $currency): string
    {
        $parts = explode('.', Ledger::format($minor, $currency, false));
        $parts[0] = preg_replace('/\B(?=(?:\d{2})*\d{3}$)/', ',', $parts[0]);

        return implode('.', $parts);
    }

    public static function record(int $workspace, string $channel, string $recipient, bool $granted, string $evidence, ?int $customer = null, ?int $actor = null): void
    {
        DB::table('consent_events')->insert(['workspace_id' => $workspace, 'customer_id' => $customer, 'actor_id' => $actor, 'channel' => $channel, 'destination' => hash_hmac('sha256', strtolower($recipient), config('app.key')), 'granted' => $granted, 'evidence' => $evidence, 'created_at' => now()]);
    }
}
