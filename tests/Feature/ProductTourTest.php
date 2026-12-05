<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductTourTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_save_tour_choices(): void
    {
        $this->postJson('/api/me/tour', ['action' => 'dismiss'])->assertUnauthorized();
    }

    public function test_new_users_have_not_seen_the_tour(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->getJson('/api/me')->assertOk()
            ->assertJsonPath('user.tour_dismissed_at', null)
            ->assertJsonPath('user.tour_completed_at', null);
    }

    public function test_dont_show_again_is_saved_and_returned_by_me(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/me/tour', ['action' => 'dismiss'])->assertOk()->assertJsonPath('tour_completed_at', null);
        $this->assertNotNull($user->fresh()->tour_dismissed_at);
        $this->actingAs($user)->getJson('/api/me')->assertOk()->assertJsonPath('user.tour_dismissed_at', fn ($v) => $v !== null);
    }

    public function test_finishing_is_saved_once_and_does_not_change_dismiss(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/me/tour', ['action' => 'complete'])->assertOk();
        $first = $user->fresh()->tour_completed_at;
        $this->assertNotNull($first);
        $this->assertNull($user->fresh()->tour_dismissed_at);
        $this->travel(5)->minutes();
        $this->actingAs($user)->postJson('/api/me/tour', ['action' => 'complete'])->assertOk();
        $this->assertTrue($user->fresh()->tour_completed_at->equalTo($first));
    }

    public function test_only_known_actions_are_accepted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/me/tour', ['action' => 'reset'])->assertUnprocessable();
        $this->actingAs($user)->postJson('/api/me/tour', [])->assertUnprocessable();
    }

    public function test_support_sessions_cannot_change_the_customers_choice(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->withSession(['impersonation' => ['id' => 1, 'admin_id' => 999, 'target_id' => $user->id, 'expires_at' => now()->addHour()->getTimestamp()]])
            ->postJson('/api/me/tour', ['action' => 'dismiss'])->assertOk();
        $this->assertNull($user->fresh()->tour_dismissed_at);
    }
}
