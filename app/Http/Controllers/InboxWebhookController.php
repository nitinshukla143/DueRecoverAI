<?php

namespace App\Http\Controllers;

use App\Services\DeliveryTracking;
use App\Services\Inbox;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class InboxWebhookController extends Controller
{
    private function workspace(): int
    {
        $id = config('services.inbox.workspace');
        abort_unless(! app()->environment('demo') && ctype_digit((string) $id) && DB::table('workspaces')->where('id', $id)->exists(), 503);

        return (int) $id;
    }

    public function verify(Request $request): Response
    {
        $secret = config('services.inbox.verify_token');
        $challenge = $request->query('hub_challenge');
        abort_unless(filled($secret) && $request->query('hub_mode') === 'subscribe' && is_string($challenge)
            && is_string($request->query('hub_verify_token')) && hash_equals($secret, $request->query('hub_verify_token')), 403);

        return response($challenge, 200, ['Content-Type' => 'text/plain']);
    }

    public function whatsapp(Request $request, Inbox $inbox): Response
    {
        $secret = config('services.inbox.app_secret');
        $phone = config('services.reminders.phone_id');
        abort_unless(filled($secret) && filled($phone), 503);
        abort_unless(hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), (string) $request->header('X-Hub-Signature-256')), 403);
        $workspace = $this->workspace();
        $data = $request->json()->all();
        abort_unless(($data['object'] ?? null) === 'whatsapp_business_account', 400);
        foreach ($data['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];
                if (($change['field'] ?? null) !== 'messages' || ($value['metadata']['phone_number_id'] ?? null) !== (string) $phone) {
                    continue;
                }
                foreach ($value['messages'] ?? [] as $message) {
                    $body = $message['text']['body'] ?? $message['button']['text'] ?? $message['interactive']['button_reply']['title'] ?? $message['interactive']['list_reply']['title'] ?? '';
                    $action = $message['button']['payload'] ?? $message['interactive']['button_reply']['id'] ?? '';
                    if (is_string($action) && in_array(strtoupper($action), ['STOP', 'UNSUBSCRIBE', 'OPT_OUT'], true)) {
                        $body = 'STOP';
                    }
                    $inbox->receive($workspace, 'whatsapp', $message['id'] ?? '', '+'.($message['from'] ?? ''), $body,
                        $this->timestamp($message['timestamp'] ?? null), null, $message['context']['id'] ?? null);
                }
                foreach ($value['statuses'] ?? [] as $status) {
                    DeliveryTracking::record($workspace, 'whatsapp', $status['id'] ?? '', '+'.($status['recipient_id'] ?? ''), $status['status'] ?? '', $this->timestamp($status['timestamp'] ?? null));
                }
            }
        }

        return response('OK');
    }

    private function timestamp(mixed $timestamp): CarbonImmutable
    {
        return is_numeric($timestamp) && $timestamp > 0 && $timestamp <= now()->timestamp + 300
            ? CarbonImmutable::createFromTimestampUTC((int) $timestamp) : CarbonImmutable::now('UTC');
    }

    public function email(Request $request, Inbox $inbox): Response
    {
        $config = config('services.inbox');
        abort_unless(filled($config['username']) && filled($config['password']), 503);
        abort_unless(hash_equals($config['username'], (string) $request->getUser()) && hash_equals($config['password'], (string) $request->getPassword()), 403);
        $workspace = $this->workspace();
        $data = $request->json()->all();
        $type = $data['RecordType'] ?? 'Inbound';
        $id = $data['MessageID'] ?? '';
        if ($type === 'Inbound') {
            abort_unless(filled($config['address']) && strtolower($data['OriginalRecipient'] ?? '') === strtolower($config['address']), 403);
            $body = filled($data['StrippedTextReply'] ?? null) ? $data['StrippedTextReply'] : ($data['TextBody'] ?? '');
            $inbox->receive($workspace, 'email', $id, $data['FromFull']['Email'] ?? '', $body, CarbonImmutable::now('UTC'), $data['Subject'] ?? null);
        } else {
            abort_unless(filled($config['server']) && (string) ($data['ServerID'] ?? '') === (string) $config['server'], 403);
            $recipient = strtolower($data['Recipient'] ?? $data['Email'] ?? '');
            if ($type === 'SubscriptionChange' && ($data['SuppressSending'] ?? false) === true && filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                Inbox::suppress($workspace, 'email', $recipient, 'Postmark suppression');
            }
            if (in_array($type, ['Delivery', 'Bounce', 'SpamComplaint'], true)) {
                if ($type === 'SpamComplaint' && filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                    Inbox::suppress($workspace, 'email', $recipient, 'Spam complaint');
                }
                $at = $data['DeliveredAt'] ?? $data['BouncedAt'] ?? null;
                DeliveryTracking::record($workspace, 'email', $id, $recipient, $type === 'Delivery' ? 'delivered' : 'failed',
                    $at ? CarbonImmutable::parse($at) : CarbonImmutable::now('UTC'));
            }
        }

        return response('OK');
    }
}
