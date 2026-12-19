# Phase 18 · Voice agent

## Walkthrough without providers

1. Run `php artisan migrate --no-interaction` and restart workers after deployment. Leave voice environment settings blank for practice. The demo launcher clears voice credentials.
2. In a fictional workspace, give a customer a unique international number including the country code. Open an outstanding invoice and choose **Voice agent**. Record verified automated call permission and a short reference. Use a fictional evidence reference only in the demo. Permission changes persist even if you only practice.
3. Preview the four prompts, choose Spanish, a future workspace time and **Practice**. Select **Schedule call → Practice now** to bypass the wait. Check simulated keypad consent. Enter “Pagaré 350 USD el 2027-01-15” using a future date and an amount within the USD balance.
4. Review the unconfirmed suggestion. Close with a resolution reference to clear the text. Practice makes no external requests and cannot create a Recovery reply, receipt or confirmed promise. Simulated stop responses leave actual voice permission intact.

## Optional live configuration

Set a canonical public HTTPS APP_URL with no path, VOICE_WORKSPACE_ID for one authorized workspace, TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN and TWILIO_VOICE_FROM for the outgoing number. Use protected configuration. Rebuild cached configuration and restart workers. Do not include secrets in screenshots, logs or Git. A workspace with external AI disabled cannot place calls since live speech processing is external.

Run the Laravel scheduler every minute and a supervised default queue worker. The scheduler dispatches up to 100 due calls per pass and flags stale provider requests after ten minutes. For local development use `php artisan schedule:work --no-interaction` and `php artisan queue:work --no-interaction`. Practice now works without either process.

Review [Twilio outbound calls](https://www.twilio.com/docs/voice/api/call-resource), [speech and keypad input](https://www.twilio.com/docs/voice/twiml/gather) and [webhook validation](https://www.twilio.com/docs/usage/security). Allow HTTPS form POSTs to `/webhooks/voice/{call}/{step}` for answer, choice, speech and status. Preserve the external URL and form values. The integration expects the configured account token, a valid Twilio signature and the stored call SID. It does not support JSON callbacks. Check webhook and provider status with an authorized test number before enabling customers. A callback arriving before the SID is saved can be rejected. Check the provider dashboard before rescheduling an uncertain call.

## Operating rules

- Live calls require explicit selection and owner confirmation. Verify recipient timezone, applicable permission, calling hours, provider restrictions and language availability before use. The built-in 09:00 through 17:59 window is in workspace time. The app rejects ambiguous or nonexistent scheduling times. Jobs over five minutes late expire. There is no automatic redial.
- Voice consent is separate from WhatsApp. A number change, owner withdrawal or portal opt-out clears voice permission and cancels outstanding calls. An already initiated phone call may still ring. Recheck the voice queue after a withdrawal. The portal link grants withdrawal access to its holder.
- Only one unfinished call per customer per mode is allowed. Dispatch checks the current contact, permission, outstanding balance, dispute, plan and confirmed promise. Pending customer replies also prevent live calls. A payment change cancels the scheduled attempt.
- The introductory prompt names the business and omits customer and invoice details. Press 1 to agree to transcription and possible AI analysis, 2 for a human callback or 9 to stop calls. One speech response follows consent. English (US), Spanish (Spain), French (France) and German (Germany) are supported. The app requests no audio recording. Provider data retention is separate.
- The dashboard links to live responses and escalations. Owners review the transcript, handle requests through the team case and close the call with a reference. No live transfer or automatic agent assignment occurs. Check free-form opt-outs and disputes manually. Voice review by itself does not suspend other channels.
- Local extraction recognizes explicit numeric commitments with ISO dates in the supported scripts. Spoken dates, vague replies and low-quality recognition need review. Moving to Recovery creates a pending reply and locks invoice edits. Optional OpenAI extraction requires the existing OpenAI key, permitted workspace settings and a separate owner confirmation for a live review. AI receives the transcript, date, timezone, currency and balance. Review sensitive content before authorizing. Only a separately confirmed receipt reduces the amount due.
- Closing clears the call transcript. Forwarding transfers it to Recovery. Phone, consent history, timestamps, status and resolution references remain. Inbox redaction does not cover voice records. The customer JSON includes the voice permission flag, without transcripts. Rollback refuses to discard voice history.

## Verification

Run `vendor/bin/phpunit --filter VoiceTest`. Tests use isolated fixtures and HTTP fakes. Verify actual speech recognition, carrier delivery, provider costs and language quality separately before deployment.
