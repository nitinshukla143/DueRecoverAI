<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocumentVaultTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $recipient;

    private int $customer;

    private const BUSINESS = ['name' => 'Studio', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en'];

    private const TERMS = ['kind' => 'agreement', 'title' => 'Service agreement', 'terms' => 'Private design scope <script>test</script>'];

    private const SHARE = ['action' => 'share', 'days' => 7];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->freezeTime();
        $this->owner = User::factory()->create();
        $this->recipient = User::factory()->create();
        $this->actingAs($this->owner)->post('/onboarding', self::BUSINESS);
        $this->post('/customers', ['name' => 'Buyer', 'email' => $this->recipient->email])->assertSessionHasNoErrors();
        $this->customer = DB::table('workspace_customers')->value('id');
    }

    private function switchTo(User $user): void
    {
        $this->flushSession();
        $this->actingAs($user);
    }

    private function agreement(): object
    {
        $this->post('/documents', self::TERMS + ['customer_id' => $this->customer, 'renew_on' => now()->addDays(30)->toDateString()])->assertSessionHasNoErrors();

        return DB::table('document_versions')->first();
    }

    public function test_signature_requires_consent_password_and_current_digest_and_is_preserved_after_revision(): void
    {
        $doc = $this->agreement();
        $this->assertStringNotContainsString('design scope', $doc->payload);
        $this->get('/documents')->assertOk()->assertSee('Service agreement');
        $this->get('/dashboard')->assertSee('Review renewals');
        $this->post("/documents/$doc->id/access", self::SHARE)->assertSessionHasNoErrors();
        $this->switchTo($this->recipient);
        $url = "/my-documents/$doc->id";
        $this->get('/my-documents')->assertOk()->assertSee('Review and sign');
        $this->get($url)->assertOk()->assertSee(self::TERMS['terms']);
        $data = ['signer' => 'Jane Buyer', 'agree' => 1, 'current_password' => 'password', 'digest' => $doc->digest];
        $this->post("$url/sign", ['agree' => 0, 'current_password' => 'invalid'] + $data)->assertSessionHasErrors(['agree', 'current_password']);
        $this->post("$url/sign", ['digest' => str_repeat('a', 64)] + $data)->assertConflict();
        $this->post("$url/sign", $data)->assertRedirect($url);
        $this->post("$url/sign", $data)->assertConflict();
        $this->assertStringNotContainsString('Jane Buyer', DB::table('document_versions')->value('signature'));
        $this->get("$url/download")->assertHeader('Content-Type', 'application/pdf');
        $this->switchTo($this->owner);
        $next = ['previous' => $doc->id, 'terms' => 'Changed scope'] + self::TERMS;
        $this->post('/documents', $next)->assertSessionHasNoErrors();
        $this->post('/documents', $next)->assertConflict();
        $this->get('/documents?series='.$doc->series)->assertSee('Superseded')->assertSee('v2');
        $this->get('/dashboard')->assertDontSee('Review renewals');
        $this->get("/documents/$doc->id/download")->assertOk();
        $this->assertDatabaseHas('document_versions', ['revision' => 2, 'signature' => null, 'recipient_id' => null]);
        $this->switchTo($this->recipient);
        $this->get("$url/download")->assertNotFound();
    }

    public function test_sharing_enforces_recipient_expiry_revocation_and_workspace_boundaries(): void
    {
        $doc = $this->agreement();
        $access = "/documents/$doc->id/access";
        $url = "/my-documents/$doc->id/download";
        $this->switchTo($this->recipient);
        $this->get($url)->assertNotFound();
        $this->switchTo($this->owner);
        $this->post($access, self::SHARE)->assertSessionHasNoErrors();
        $this->switchTo(User::factory()->create());
        $this->post('/onboarding', self::BUSINESS);
        $this->get($url)->assertNotFound();
        $this->get("/documents/$doc->id/download")->assertNotFound();
        $this->post($access, ['action' => 'revoke'])->assertNotFound();
        $this->post('/documents', self::TERMS + ['customer_id' => $this->customer])->assertNotFound();
        $this->switchTo($this->recipient);
        $this->get($url)->assertOk();
        $this->switchTo($this->owner);
        $this->post($access, ['action' => 'revoke'])->assertRedirect();
        $this->switchTo($this->recipient);
        $this->get($url)->assertNotFound();
        $this->switchTo($this->owner);
        $this->post($access, self::SHARE)->assertSessionHasNoErrors();
        $this->travel(8)->days();
        $this->switchTo($this->recipient);
        $this->get($url)->assertNotFound();
        $this->switchTo(User::factory()->unverified()->create());
        $this->get('/my-documents')->assertForbidden();
    }

    public function test_invoice_attachment_requires_active_saved_invoice_and_returns_original_bytes(): void
    {
        $this->post('/invoices', ['customer_id' => $this->customer, 'number' => 'A-1', 'description' => 'Design', 'amount' => '100', 'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $invoice = DB::table('workspace_invoices')->value('id');
        $payload = ['customer_id' => $this->customer, 'invoice_id' => $invoice, 'title' => 'Delivery note', 'kind' => 'file'];
        $this->post('/documents', $payload + ['attachment' => UploadedFile::fake()->createWithContent('bad.pdf', 'plain text')])->assertSessionHasErrors('attachment');
        $file = UploadedFile::fake()->image('delivery.png');
        $bytes = $file->get();
        $this->post('/documents', $payload + ['attachment' => $file])->assertSessionHasNoErrors();
        $doc = DB::table('document_versions')->first();
        $this->get("/documents?invoice=$invoice")->assertSee('Delivery note');
        $this->post("/documents/$doc->id/access", self::SHARE)->assertSessionHasErrors('recipient');
        $this->post("/invoices/$invoice/portal");
        $link = session('portal_link_'.$invoice);
        $this->switchTo($this->recipient);
        $this->post('/my-invoices', ['invoice_link' => $link])->assertSessionHasNoErrors();
        $this->switchTo($this->owner);
        $this->post("/documents/$doc->id/access", self::SHARE)->assertSessionHasNoErrors();
        $this->switchTo($this->recipient);
        $this->get("/my-documents/$doc->id/download")->assertOk()->assertContent($bytes);
        $this->get("/my-documents/$doc->id")->assertNotFound();
        $this->delete("/my-invoices/$invoice");
        $this->get("/my-documents/$doc->id/download")->assertNotFound();
    }
}
