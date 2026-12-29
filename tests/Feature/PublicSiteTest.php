<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_are_reachable_without_signing_in_or_calling_providers(): void
    {
        $this->withoutVite();
        foreach (['features' => 'Invoice management', 'demo' => 'Read the transcript', 'help' => 'Getting started', 'contact' => 'Workspace and account support', 'privacy' => 'Privacy questions', 'terms' => 'Plans and renewals'] as $page => $heading) {
            $this->get(route($page))->assertOk()->assertSee($heading)->assertSee(route('register'))->assertSee(route('privacy'))->assertSee(route('contact'));
        }
        Http::assertNothingSent();
    }

    public function test_plan_estimates_use_configured_limits_and_distinguish_customer_and_monthly_usage(): void
    {
        $this->withoutVite();
        config(['billing.plans.starter.usd' => 17]);
        $url = '/plans?customers=5&invoices=10&ai=10&workspaces=';
        $this->get($url.'1')->assertOk()->assertSee('Free fits your usage');
        $this->get('/plans?customers=6&invoices=10&ai=10&workspaces=1')->assertSee('Starter fits your usage · USD 17');
        $this->get('/plans?customers=1&invoices=101&ai=0&workspaces=1')->assertSee('Professional fits your usage');
        $this->get('/plans?customers=1&invoices=0&ai=501&workspaces=1')->assertSee('Business fits your usage');
        $this->get('/plans?customers=6&invoices=10&ai=10&workspaces=2')->assertSee('Starter × 2 workspaces · USD 34');
        $this->get($url.'3')->assertSee('Reseller fits your usage');
        $this->get($url.'11')->assertSee('Enterprise fits your usage');
        $this->get($url.'51')->assertSee('exceed the listed plans');
        $this->get($url.'0')->assertOk()->assertSee('Use whole numbers');
        Http::assertNothingSent();
    }

    public function test_local_video_supports_chapter_seeking(): void
    {
        $this->get('/demo/video', ['Range' => 'bytes=1024-2047'])->assertStatus(206)->assertHeader('Content-Type', 'video/mp4')->assertHeader('Content-Length', '1024')->assertHeader('Content-Range', 'bytes 1024-2047/'.filesize(resource_path('product-tour.mp4')));
    }

    public function test_contact_page_uses_only_the_configured_public_address(): void
    {
        $this->withoutVite();
        config(['app.support_email' => null, 'mail.from.address' => 'private@example.test']);
        $this->get('/contact')->assertSee('Direct email support is unavailable')->assertDontSee('private@example.test')->assertDontSee('mailto:');
        config(['app.operator' => 'Demo & Partners', 'app.support_email' => 'desk@example.test']);
        $this->get('/contact')->assertSee('Demo & Partners')->assertSee('mailto:desk@example.test')->assertDontSee('Direct email support is unavailable');
    }
}
