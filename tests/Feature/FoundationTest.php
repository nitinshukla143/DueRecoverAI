<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_preview_distinguishes_a_promise_from_a_verified_payment(): void
    {
        $this->withoutVite()->get(route('home'))
            ->assertSeeText('Sample data')
            ->assertSeeText('The full GBP 3,000 remains due')
            ->assertSeeText('remaining GBP 2,000');
    }

    public function test_owner_must_transfer_workspace_before_deletion(): void
    {
        $owner = User::factory()->create();
        DB::table('workspaces')->insert([
            'owner_id' => $owner->id,
            'name' => 'Northstar',
            'currency' => 'GBP',
        ]);

        $this->assertDatabaseHas('workspaces', [
            'owner_id' => $owner->id,
            'locale' => 'en',
            'timezone' => 'UTC',
        ]);

        $this->expectException(QueryException::class);
        $owner->delete();
    }
}
