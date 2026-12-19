<?php

namespace App\Services;

use Illuminate\Http\Request;

class WebhookSignature
{
    public static function verify(Request $request, string $provider, ?string $secret): void
    {
        abort_unless(filled($secret), 503);
        $raw = $request->getContent();
        if ($provider === 'razorpay') {
            abort_unless(hash_equals(hash_hmac('sha256', $raw, $secret), (string) $request->header('X-Razorpay-Signature')), 400);

            return;
        }
        $header = (string) $request->header('Stripe-Signature');
        preg_match('/(?:^|,)t=(\d+)(?:,|$)/', $header, $timestamp);
        abort_unless(isset($timestamp[1]) && abs(now()->timestamp - (int) $timestamp[1]) <= 300, 400);
        $expected = hash_hmac('sha256', $timestamp[1].'.'.$raw, $secret);
        foreach (explode(',', $header) as $part) {
            if (hash_equals('v1='.$expected, trim($part))) {
                return;
            }
        }
        abort(400);
    }
}
