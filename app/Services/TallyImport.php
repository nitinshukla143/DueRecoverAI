<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use SimpleXMLElement;
use Throwable;

class TallyImport
{
    private function check(bool $valid): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['file' => 'Use UTF-8 Tally XML with up to 500 posted Sales and Receipt vouchers, unique bill references and matching party allocations.']);
        }
    }

    private function minor(string $amount, string $currency): int
    {
        try {
            return Ledger::minor($amount, $currency);
        } catch (ValidationException) {
            throw ValidationException::withMessages(['file' => 'Check Tally receipt amounts and currency precision.']);
        }
    }

    public function read(UploadedFile $file, string $currency, int $terms): array
    {
        $xml = $file->get();
        $this->check(mb_check_encoding($xml, 'UTF-8') && ! str_contains($xml, "\0") && ! preg_match('/<!DOCTYPE|<!ENTITY|<\?xml[^>]*encoding=["\'](?!UTF-8)/i', $xml));
        try {
            $document = new SimpleXMLElement($xml, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
        } catch (Throwable) {
            $this->check(false);
        }
        $vouchers = $document->xpath('//VOUCHER');
        $this->check(count($vouchers) > 0 && count($vouchers) <= 500);
        $rows = [];
        $payments = [];
        foreach ($vouchers as $voucher) {
            $type = trim((string) $voucher->VOUCHERTYPENAME) ?: trim((string) $voucher['VCHTYPE']);
            $this->check(in_array($type, ['Sales', 'Receipt'], true));
            foreach (['ISCANCELLED', 'ISOPTIONAL', 'ISDELETED', 'ISPOSTDATED'] as $flag) {
                $this->check(in_array(strtolower(trim((string) $voucher->$flag)), ['', 'no', 'false', '0'], true));
            }
            $customer = trim((string) $voucher->PARTYLEDGERNAME);
            $voucherId = trim((string) $voucher->VOUCHERNUMBER);
            $raw = trim((string) $voucher->DATE);
            $this->check($customer !== '' && $voucherId !== '' && preg_match('/^\d{8}$/D', $raw) && checkdate((int) substr($raw, 4, 2), (int) substr($raw, 6, 2), (int) substr($raw, 0, 4)));
            $date = CarbonImmutable::createFromFormat('!Ymd', $raw, 'UTC');
            $issued = $date->toDateString();
            $count = 0;
            foreach ($voucher->xpath('./ALLLEDGERENTRIES.LIST|./LEDGERENTRIES.LIST') as $entry) {
                if (trim((string) $entry->LEDGERNAME) !== $customer) {
                    continue;
                }
                $allocated = 0;
                foreach ($entry->xpath('./BILLALLOCATIONS.LIST') as $allocation) {
                    $number = trim((string) $allocation->NAME);
                    $amount = trim((string) $allocation->AMOUNT);
                    $kind = trim((string) $allocation->BILLTYPE);
                    $this->check($number !== '' && $amount !== '');
                    $count++;
                    if ($type === 'Sales') {
                        $this->check($kind === 'New Ref' && str_starts_with($amount, '-') && ! isset($rows[$number]) && $count === 1 && trim((string) $entry->AMOUNT) === $amount);
                        $rows[$number] = compact('customer', 'number', 'currency', 'issued') + ['remote' => trim((string) $voucher->GUID) ?: $voucherId, 'due' => $date->addDays($terms)->toDateString(), 'total' => substr($amount, 1)];
                    } else {
                        $this->check($kind === 'Agst Ref' && ! str_starts_with($amount, '-'));
                        $allocated += $this->minor($amount, $currency);
                        $payments[$number][] = ['customer' => $customer, 'id' => trim((string) $voucher->GUID) ?: $voucherId, 'amount' => $amount, 'date' => $issued];
                    }
                }
                if ($type === 'Receipt') {
                    $this->check($allocated === $this->minor(trim((string) $entry->AMOUNT), $currency));
                }
            }
            $this->check($count > 0);
        }
        $this->check(! array_diff_key($payments, $rows));
        foreach ($rows as $number => $row) {
            $rows[$number]['payments'] = $payments[$number] ?? [];
            foreach ($rows[$number]['payments'] as $payment) {
                $this->check($payment['customer'] === $row['customer']);
            }
        }

        return array_values($rows);
    }
}
