<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AccountingClient
{
    public const PROVIDERS = ['quickbooks' => 'QuickBooks Online', 'xero' => 'Xero', 'zoho' => 'Zoho Books'];

    private const SIZE = 10;

    private PendingRequest $api;

    private string $base;

    private string $provider;

    private string $account;

    public static function configured(int $workspace, string $provider): bool
    {
        if (app()->environment('demo') || (string) $workspace !== (string) config('accounting.workspace') || ! isset(self::PROVIDERS[$provider])) {
            return false;
        }
        foreach (['account', 'client', 'secret', 'refresh'] as $key) {
            if (blank(config("accounting.$provider.$key"))) {
                return false;
            }
        }

        return true;
    }

    private function connect(object $source): void
    {
        $this->provider = $source->provider;
        $settings = config('accounting.'.$this->provider);
        $this->account = $this->id($settings['account']);
        $region = $settings['region'] ?? 'com';
        throw_unless(in_array($region, ['com', 'in', 'eu', 'com.au', 'jp', 'sa'], true), RuntimeException::class);
        $tokenUrl = match ($this->provider) {
            'quickbooks' => 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer',
            'xero' => 'https://identity.xero.com/connect/token',
            'zoho' => "https://accounts.zoho.$region/oauth/v2/token",
        };
        $request = Http::asForm()->acceptJson()->withoutRedirecting()->timeout(15)->connectTimeout(5);
        $seed = hash('sha256', $settings['refresh']);
        $useStored = $source->refresh && $source->seed_hash === $seed;
        $form = ['grant_type' => 'refresh_token', 'refresh_token' => $useStored ? Crypt::decryptString($source->refresh) : $settings['refresh']];
        if ($this->provider === 'zoho') {
            $form += ['client_id' => $settings['client'], 'client_secret' => $settings['secret']];
        } else {
            $request->withBasicAuth($settings['client'], $settings['secret']);
        }
        $tokens = $request->post($tokenUrl, $form)->throw()->json();
        throw_if(blank($tokens['access_token'] ?? null), RuntimeException::class);
        if (filled($tokens['refresh_token'] ?? null)) {
            DB::table('accounting_sources')->where('id', $source->id)->update(['seed_hash' => $seed, 'refresh' => Crypt::encryptString($tokens['refresh_token'])]);
        }
        $this->base = match ($this->provider) {
            'quickbooks' => ($settings['sandbox'] ? 'https://sandbox-quickbooks.api.intuit.com' : 'https://quickbooks.api.intuit.com').'/v3/company/'.$this->account,
            'xero' => 'https://api.xero.com/api.xro/2.0',
            'zoho' => "https://www.zohoapis.$region/books/v3",
        };
        $this->api = Http::acceptJson()->withoutRedirecting()->timeout(15)->connectTimeout(5)->withToken($tokens['access_token'], $this->provider === 'zoho' ? 'Zoho-oauthtoken' : 'Bearer');
        if ($this->provider === 'xero') {
            $this->api->withHeaders(['Xero-tenant-id' => $this->account]);
        }
    }

    private function id(mixed $value): string
    {
        throw_unless(is_scalar($value) && preg_match('/^[a-zA-Z0-9_-]{1,100}$/D', (string) $value), RuntimeException::class);

        return (string) $value;
    }

    private function get(string $path, array $query = []): array
    {
        if ($this->provider === 'zoho') {
            $query['organization_id'] = $this->account;
        }
        $data = (clone $this->api)->get($this->base.$path, $query)->throw()->json();
        throw_unless(is_array($data) && ! isset($data['Fault']) && ($data['code'] ?? 0) === 0, RuntimeException::class);

        return $data;
    }

    /** @return array{rows:array,more:bool} */
    public function page(object $source): array
    {
        $this->connect($source);
        $size = self::SIZE;
        $start = ($source->page - 1) * $size + 1;
        if ($this->provider === 'quickbooks') {
            $result = $this->get('/query', ['query' => "SELECT * FROM Invoice STARTPOSITION $start MAXRESULTS $size"]);
            throw_unless(isset($result['QueryResponse']), RuntimeException::class);
            $rows = $result['QueryResponse']['Invoice'] ?? [];
        } elseif ($this->provider === 'xero') {
            $rows = $this->get('/Invoices', ['page' => $source->page, 'pageSize' => $size, 'where' => 'Type=="ACCREC"', 'Statuses' => 'AUTHORISED,PAID'])['Invoices'];
        } else {
            $result = $this->get('/invoices', ['page' => $source->page, 'per_page' => $size, 'sort_column' => 'created_time', 'sort_order' => 'A']);
            $rows = $result['invoices'];
        }

        return ['rows' => $rows, 'more' => $result['page_context']['has_more_page'] ?? (count($rows) >= $size)];
    }

    public function normalize(array $row): ?array
    {
        return match ($this->provider) {
            'quickbooks' => $this->quickbooks($row),
            'xero' => $this->xero($row),
            'zoho' => $this->zoho($row),
        };
    }

    private function quickbooks(array $row): array
    {
        $remote = $this->id($row['Id']);
        $party = $row['CustomerRef'];
        $email = $row['BillEmail']['Address'] ?? null;
        if (! $email) {
            $email = $this->get('/customer/'.$this->id($party['value']))['Customer']['PrimaryEmailAddr']['Address'] ?? null;
        }
        $payments = [];
        foreach ($row['LinkedTxn'] ?? [] as $link) {
            if ($link['TxnType'] !== 'Payment') {
                continue;
            }
            $id = $this->id($link['TxnId']);
            $payment = $this->get('/payment/'.$id)['Payment'];
            throw_unless((string) $payment['Id'] === $id && $payment['CustomerRef']['value'] === $party['value'] && $payment['TotalAmt'] > 0 && ($payment['CurrencyRef']['value'] ?? $row['CurrencyRef']['value']) === $row['CurrencyRef']['value'], RuntimeException::class);
            $allocated = 0;
            foreach ($payment['Line'] as $line) {
                $allocated += Ledger::minor((string) $line['Amount'], $row['CurrencyRef']['value']);
                $links = $line['LinkedTxn'] ?? [];
                foreach ($links as $target) {
                    throw_if($target['TxnType'] !== 'Invoice', RuntimeException::class);
                    if ((string) $target['TxnId'] === $remote && count($links) === 1) {
                        $payments[] = ['id' => $id, 'amount' => $line['Amount'], 'date' => $payment['TxnDate']];
                    }
                }
            }
            throw_if($allocated > Ledger::minor((string) $payment['TotalAmt'], $row['CurrencyRef']['value']), RuntimeException::class);
        }

        return compact('remote', 'email', 'payments') + ['customer' => $party['name'], 'number' => $row['DocNumber'], 'issued' => $row['TxnDate'], 'due' => $row['DueDate'], 'total' => $row['TotalAmt'], 'balance' => $row['Balance'], 'currency' => $row['CurrencyRef']['value']];
    }

    private function xeroDate(string $date): string
    {
        if (preg_match('~^/Date\((\d+)(?:[+-]\d+)?\)/$~D', $date, $parts)) {
            return CarbonImmutable::createFromTimestampMsUTC($parts[1])->toDateString();
        }

        return substr($date, 0, 10);
    }

    private function xero(array $row): ?array
    {
        if ($row['Type'] !== 'ACCREC' || ! in_array($row['Status'], ['AUTHORISED', 'PAID'], true)) {
            return null;
        }
        $remote = $this->id($row['InvoiceID']);
        $party = $row['Contact'];
        $email = $party['EmailAddress'] ?? null;
        if (! $email) {
            $email = $this->get('/Contacts/'.$this->id($party['ContactID']))['Contacts'][0]['EmailAddress'] ?? null;
        }
        $payments = [];
        foreach ($row['Payments'] ?? [] as $link) {
            $id = $this->id($link['PaymentID']);
            $payment = $this->get('/Payments/'.$id)['Payments'][0];
            throw_unless($payment['PaymentID'] === $id && $payment['Status'] === 'AUTHORISED' && $payment['PaymentType'] === 'ACCRECPAYMENT' && $payment['Invoice']['InvoiceID'] === $remote, RuntimeException::class);
            $payments[] = ['id' => $id, 'date' => $this->xeroDate($payment['Date']), 'amount' => $payment['Amount']];
        }

        return compact('remote', 'email', 'payments') + ['customer' => $party['Name'], 'number' => $row['InvoiceNumber'], 'issued' => $this->xeroDate($row['DateString'] ?? $row['Date']), 'due' => $this->xeroDate($row['DueDateString'] ?? $row['DueDate']), 'total' => $row['Total'], 'balance' => $row['AmountDue'], 'currency' => $row['CurrencyCode']];
    }

    private function zoho(array $row): ?array
    {
        if (! in_array($row['status'], ['sent', 'overdue', 'partially_paid', 'paid', 'viewed'], true)) {
            return null;
        }
        $remote = $this->id($row['invoice_id']);
        $email = $row['email'] ?? null;
        if (! $email) {
            $email = $this->get('/contacts/'.$this->id($row['customer_id']))['contact']['email'] ?? null;
        }
        $payments = [];
        if ($row['total'] != $row['balance']) {
            foreach ($this->get('/invoices/'.$remote.'/payments')['payments'] as $payment) {
                throw_unless((string) $payment['invoice_id'] === $remote, RuntimeException::class);
                $payments[] = ['id' => $this->id($payment['payment_id']), 'date' => $payment['date'], 'amount' => $payment['amount']];
            }
        }

        return compact('remote', 'email', 'payments') + ['customer' => $row['customer_name'], 'number' => $row['invoice_number'], 'issued' => $row['date'], 'due' => $row['due_date'], 'total' => $row['total'], 'balance' => $row['balance'], 'currency' => $row['currency_code']];
    }
}
