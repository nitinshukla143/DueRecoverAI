<?php

namespace Tests\Feature;

use App\Jobs\SendSalesFollowUp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SalesPipelineTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $buyer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->withoutVite();
        $this->buyer = User::factory()->create();
        $this->admin = User::factory()->create();
        config(['billing.admins' => [(string) $this->admin->id], 'billing.sales_email' => true, 'mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'array']);
        Mail::purge('smtp');
    }

    private function requestQuote(): int
    {
        $this->actingAs($this->buyer)->post('/sales/request', ['plan' => 'starter', 'timeline' => 'now', 'consent' => 1])->assertRedirectToRoute('sales');

        return DB::table('sales_leads')->value('id');
    }

    public function test_only_admin_can_publish_and_only_requester_sees_snapshot(): void
    {
        $this->get('/sales/request')->assertRedirectToRoute('login');
        $this->actingAs($this->buyer)->get('/sales/request')->assertOk();
        $this->post('/sales/request', ['plan' => 'free', 'timeline' => 'invalid'])->assertSessionHasErrors(['plan', 'timeline']);
        $id = $this->requestQuote();
        $this->requestQuote();
        $this->assertDatabaseCount('sales_leads', 1);
        $url = '/admin/sales/'.$id;
        $this->get('/admin/sales')->assertForbidden();
        $this->post($url, ['stage' => 'qualified'])->assertForbidden();
        $this->actingAs($this->admin)->post($url, ['stage' => 'won'])->assertSessionHasErrors('stage');
        $this->post($url, ['stage' => 'proposal'])->assertConflict();
        $this->post($url, ['stage' => 'qualified'])->assertRedirect();
        $this->post($url, ['stage' => 'proposal'])->assertRedirect();
        $this->get('/admin/sales?stage=proposal')->assertOk()->assertSee($this->buyer->email)->assertSee('Learning from outcomes');
        config(['billing.plans.starter.usd' => 20]);
        $this->get('/sales/request')->assertDontSee('Indicative quote');
        $this->actingAs($this->buyer)->get('/sales/request')->assertSee('USD 9 or INR 799')->assertSee('USD 108');
    }

    public function test_worker_honors_opt_out_after_dispatch(): void
    {
        Queue::fake();
        $id = $this->requestQuote();
        $this->travel(2)->days();
        $this->artisan('sales:follow-up --preview')->expectsOutput('1 pending checks')->assertSuccessful();
        $this->artisan('sales:follow-up')->assertSuccessful();
        Queue::assertPushed(SendSalesFollowUp::class, 1);
        $this->post('/sales/request', ['action' => 'stop']);
        (new SendSalesFollowUp($id))->handle();
        $this->assertDatabaseHas('sales_leads', ['delivery' => 'off', 'recipient' => null]);
        $this->assertCount(0, Mail::mailer('smtp')->getSymfonyTransport()->messages());
    }

    public function test_one_reminder_only_after_two_days(): void
    {
        $id = $this->requestQuote();
        $this->artisan('sales:follow-up')->assertSuccessful();
        $this->assertDatabaseHas('sales_leads', ['delivery' => 'pending']);
        $this->travel(2)->days();
        $this->artisan('sales:follow-up')->assertSuccessful();
        (new SendSalesFollowUp($id))->handle();
        $this->assertDatabaseHas('sales_leads', ['delivery' => 'sent']);
        $this->assertCount(1, Mail::mailer('smtp')->getSymfonyTransport()->messages());
    }
}
