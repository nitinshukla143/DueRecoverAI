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
