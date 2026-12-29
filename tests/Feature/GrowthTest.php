<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Agency;
use App\Services\PlanAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class GrowthTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = User::factory()->unverified()->create();
        $this->actingAs($this->owner)->post('/onboarding', ['name' => 'Blue Studio', 'currency' => 'USD', 'locale' => 'en', 'timezone' => 'UTC'])->assertSessionHasNoErrors();
    }

    public function test_live_email_needs_a_verified_destination_and_summary_requires_login(): void
    {
        $workspace = DB::table('workspaces')->first();
        config(['services.plan_alerts.email' => true]);
        $alerts = app(PlanAlerts::class);
        $this->assertNull($alerts->recipient($workspace, 'email'));
        $this->owner->markEmailAsVerified();
        $this->assertSame($this->owner->email, $alerts->recipient($workspace, 'email'));
        $this->getJson('/api/v1/receivables?workspace_id=999')->assertOk()->assertJsonPath('workspace_id', $workspace->id)->assertJsonPath('data', []);
        $this->post('/logout');
        $this->getJson('/api/v1/receivables')->assertUnauthorized();
        $this->get('/features?industry=bookkeepers')->assertOk()->assertSee('industry_bookkeepers');
    }

    public function test_trial_requires_verification_and_expires_once(): void
    {
        $this->post('/billing/trial', ['confirm' => 1])->assertSessionHasErrors('plan');
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addMinutes(10), ['id' => $this->owner->id, 'hash' => sha1($this->owner->email)]))->assertRedirect();
        $this->post('/billing/trial', ['confirm' => 1])->assertSessionHasNoErrors();
        $workspace = DB::table('workspaces')->first();
        $this->assertSame('professional', Agency::effectivePlan($workspace));
        $this->get('/billing')->assertOk()->assertSee('Professional trial ends');
        $this->travel(15)->days();
        $this->assertSame('free', Agency::effectivePlan($workspace));
        $this->post('/billing/trial', ['confirm' => 1])->assertSessionHasErrors('plan');
        $this->owner->update(['email' => 'changed@example.test']);
        $this->assertFalse($this->owner->hasVerifiedEmail());
    }

    public function test_code_is_required_and_consumed(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'array']);
        Mail::purge('smtp');
        $this->owner->markEmailAsVerified();
        $this->post('/account/security', ['enable' => 1, 'current_password' => 'password'])->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertSessionHas('challenge_key');
        $this->assertGuest();
        $key = session('challenge_key');
        $text = Mail::mailer('smtp')->getSymfonyTransport()->messages()->first()->getOriginalMessage()->getTextBody();
        preg_match('/\d{6}/', $text, $match);
        $this->post('/login', ['login_code' => $match[0]])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->owner);
        $this->post('/logout');
        $this->withSession(['challenge_key' => $key])->post('/login', ['login_code' => $match[0]])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_invoice_and_customer_save_together_and_preview_requires_confirmation(): void
    {
        $bill = ['number' => 'INV-01', 'description' => 'Design', 'issued_on' => '2025-01-01', 'due_on' => '2025-02-01', 'amount' => '10.00', 'new_name' => 'Lake', 'new_email' => 'lake@example.test'];
        $this->post('/invoices', ['amount' => 'bad'] + $bill)->assertSessionHasErrors();
        $this->assertDatabaseCount('workspace_customers', 0);
        $this->post('/invoices', $bill)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workspace_invoices', 1);
        $file = UploadedFile::fake()->createWithContent('example.csv', "email,customer,number,description,issued_on,due_on,amount\nlake@example.test,Lake,INV-02,Design,2025-01-01,2025-02-01,9.00\n");
        $token = $this->post('/imports', ['preview' => 1, 'file' => $file])->assertOk()->assertSee('Confirm import')->viewData('token');
        $this->assertDatabaseCount('workspace_invoices', 1);
        $this->post('/imports', ['confirmation' => $token])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workspace_invoices', 2);
        $this->post('/imports', ['confirmation' => $token])->assertSessionHasErrors('file');
    }

    public function test_weekly_review_and_requests_are_scoped(): void
    {
        config(['billing.admins' => []]);
        $this->get('/weekly')->assertOk();
        foreach (['first', 'revised'] as $note) {
            $this->post('/requests', ['kind' => 'feedback', 'message' => $note])->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('workspace_requests', 1);
        $id = DB::table('workspace_requests')->value('id');
        $this->post('/admin/requests/'.$id)->assertForbidden();
        config(['billing.admins' => [(string) $this->owner->id]]);
        $this->get('/admin')->assertOk()->assertSee('revised');
        $this->post('/admin/requests/'.$id)->assertRedirect();
        $this->assertNotNull(DB::table('workspace_requests')->value('closed_at'));
    }
}
