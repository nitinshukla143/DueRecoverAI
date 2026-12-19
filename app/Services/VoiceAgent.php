<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class VoiceAgent
{
    public const Scripts = [
        'en-US' => ['English', 'Automated call from %s. Press 1 to agree to storing a transcript and optional AI analysis, 2 for a human callback or 9 to stop calls.', 'Please say the amount and date you intend to pay, or request help. Do not share bank details.', 'Thank you. A person will review your response.', 'Voice calls stopped.'],
        'es-ES' => ['Español', 'Llamada automática de %s. Pulse 1 para aceptar guardar la transcripción y su posible análisis con IA, 2 para hablar con una persona más tarde o 9 para dejar de recibir llamadas.', 'Diga el importe y la fecha prevista de pago o pida ayuda. No facilite datos bancarios.', 'Gracias. Una persona revisará su respuesta.', 'Se han desactivado las llamadas.'],
        'fr-FR' => ['Français', 'Appel automatisé de %s. Tapez 1 pour accepter la conservation de la transcription et une éventuelle analyse par IA, 2 pour être rappelé ou 9 pour arrêter les appels.', 'Indiquez le montant et la date de paiement prévus ou demandez de l’aide. Ne donnez aucune coordonnée bancaire.', 'Merci. Une personne examinera votre réponse.', 'Les appels sont désactivés.'],
        'de-DE' => ['Deutsch', 'Automatischer Anruf von %s. Drücken Sie 1 für Zustimmung zu Speicherung der Abschrift und optionaler KI-Analyse, 2 für einen persönlichen Rückruf oder 9 zum Abbestellen.', 'Bitte nennen Sie Betrag und Zahlungsdatum oder bitten Sie um Hilfe. Keine Bankdaten nennen.', 'Danke. Wir prüfen Ihre Antwort persönlich.', 'Anrufe abbestellt.'],
    ];

    public static function enabled(int $workspace): bool
    {
        return (string) config('services.voice.workspace') === (string) $workspace && preg_match('/^AC[a-f0-9]{32}$/iD', (string) config('services.voice.sid')) && filled(config('services.voice.token')) && self::validPhone(config('services.voice.from')) && str_starts_with(config('app.url'), 'https://');
    }

    public static function validPhone(?string $phone): bool
    {
        return (bool) preg_match('/^\+[1-9]\d{7,14}$/D', (string) $phone);
    }

    public static function url(int $id, string $step): string
    {
        return rtrim(config('app.url'), '/').route('voice.callback', [$id, $step], false);
    }

    public static function withdraw(object $contact, string $reason, ?int $actor = null): void
    {
        DB::table('workspace_customers')->where('id', $contact->id)->update(['voice_opt_in' => false, 'updated_at' => now()]);
        DB::table('voice_calls')->where('customer_id', $contact->id)->whereIn('state', ['scheduled', 'dialing', 'listening', 'practice'])->update(['state' => 'cancelled', 'reason' => 'Consent withdrawn', 'updated_at' => now()]);
        Regional::record($contact->workspace_id, 'voice', $contact->phone, false, $reason, $contact->id, $actor);
    }

    public static function blocked(object $call): ?string
    {
        $customer = DB::table('workspace_customers')->where('workspace_id', $call->workspace_id)->find($call->customer_id);
        $bill = Ledger::workspaceBalances($call->workspace_id)->where('i.id', $call->invoice_id)->first();
        if (! $customer || ! $bill || $bill->customer_id != $customer->id || ! $customer->voice_opt_in || $customer->phone !== $call->phone || ! self::validPhone($customer->phone) || DB::table('workspace_customers')->where('workspace_id', $call->workspace_id)->where('phone', $call->phone)->count() !== 1) {
            return 'Verify a unique international phone and voice permission.';
        }
        if ($call->live && (! self::enabled($call->workspace_id) || DB::table('workspaces')->where('id', $call->workspace_id)->value('private_ai'))) {
            return 'External voice processing is disabled.';
        }
        if ($call->live && DB::table('workspace_recovery')->where('invoice_id', $call->invoice_id)->where('kind', 'reply')->where('state', 'pending')->exists()) {
            return 'Review pending customer replies before calling.';
        }
        $bill->invoice_id = $call->invoice_id;
        $bill->phone = $call->phone;
        $bill->balance = $call->balance;

        return app(FollowUps::class)->blocked($bill, 'voice', now($call->timezone)->toDateString());
    }

    public static function change(int $id, string $state, ?string $reason = null, array $fields = []): void
    {
        DB::table('voice_calls')->where('id', $id)->update(['state' => $state, 'reason' => $reason, 'updated_at' => now()] + $fields);
    }

    public static function respond(object $call, string $text): void
    {
        if (preg_match('/\b(stop|unsubscribe|do not call|don.t call|no me llamen|no llamar|ne m.appelez plus|nicht mehr anrufen|stopp)\b/iu', $text)) {
            if ($call->live) {
                self::withdraw(DB::table('workspace_customers')->lockForUpdate()->find($call->customer_id), 'Spoken opt-out');
            }
            self::change($call->id, 'stopped', 'Voice opt-out');

            return;
        }
        $human = preg_match('/\b(human|agent|person|help|dispute|wrong|persona|ayuda|disputa|aide|litige|conseiller|hilfe|mitarbeiter|falsch)\b/iu', $text);
        self::change($call->id, $human ? 'escalated' : 'review', $human ? 'Customer needs assistance' : 'Check transcript', ['transcript' => $text]);
    }

    public static function suggestion(string $text, object $bill, string $today): ?array
    {
        if (! preg_match('/^(?:I will pay|I’ll pay|I\x27ll pay|pagaré|je paierai|ich zahle) (\d{1,12}(?:[.,]\d{1,2})?)(?: ([A-Z]{3}))? (?:on|el|le|am) (\d{4}-\d\d-\d\d)[.!]?$/iu', trim($text), $match)) {
            return null;
        }
        if (($match[2] !== '' && strtoupper($match[2]) !== $bill->currency) || Validator::make(['date' => $match[3]], ['date' => 'date_format:Y-m-d|after_or_equal:'.$today])->fails()) {
            return null;
        }
        try {
            $amount = Ledger::minor(str_replace(',', '.', $match[1]), $bill->currency);
        } catch (ValidationException) {
            return null;
        }

        return $amount <= $bill->balance ? ['amount' => $amount, 'promised_on' => $match[3]] : null;
    }
}
