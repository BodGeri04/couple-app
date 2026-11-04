<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class ThinkingOfYouTest extends TestCase
{
    use RefreshDatabase;

    private function couple(): array
    {
        return [User::factory()->create(['name' => 'Anna']), User::factory()->create(['name' => 'Bence'])];
    }

    public function test_partner_receives_the_nudge_exactly_once(): void
    {
        [$anna, $bence] = $this->couple();

        $this->actingAs($anna)->postJson(route('thinking.store'))->assertOk();

        $first = $this->actingAs($bence)->getJson(route('thinking.show'))->assertOk();
        $first->assertJsonPath('incoming.from_name', 'Anna');
        $this->assertNotNull($first->json('incoming.sent_at'));

        $this->actingAs($bence)->getJson(route('thinking.show'))->assertJsonPath('incoming', null);
    }

    public function test_sender_does_not_see_their_own_nudge(): void
    {
        [$anna] = $this->couple();

        $this->actingAs($anna)->postJson(route('thinking.store'))->assertOk();

        $this->actingAs($anna)->getJson(route('thinking.show'))->assertJsonPath('incoming', null);
    }

    public function test_sender_is_limited_to_one_nudge_per_15_minutes(): void
    {
        [$anna, $bence] = $this->couple();

        $this->actingAs($anna)->postJson(route('thinking.store'))->assertOk();
        $this->actingAs($anna)->postJson(route('thinking.store'))->assertStatus(429);

        $cooldown = $this->actingAs($anna)->getJson(route('thinking.show'))->json('cooldown');
        $this->assertGreaterThan(0, $cooldown);
        $this->assertLessThanOrEqual(900, $cooldown);

        // The partner has their own, independent limit.
        $this->actingAs($bence)->postJson(route('thinking.store'))->assertOk();

        $this->travel(16)->minutes();

        $this->actingAs($anna)->postJson(route('thinking.store'))->assertOk();
    }

    public function test_unseen_nudge_expires_after_15_minutes(): void
    {
        [$anna, $bence] = $this->couple();

        $this->actingAs($anna)->postJson(route('thinking.store'))->assertOk();

        $this->travel(16)->minutes();

        $this->actingAs($bence)->getJson(route('thinking.show'))->assertJsonPath('incoming', null);
    }

    public function test_opening_the_dashboard_delivers_and_clears_the_nudge(): void
    {
        [$anna, $bence] = $this->couple();

        $this->actingAs($anna)->postJson(route('thinking.store'))->assertOk();

        $this->actingAs($bence)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('thinkingIncoming.from_name', 'Anna'));

        $this->actingAs($bence)->getJson(route('thinking.show'))->assertJsonPath('incoming', null);
    }

    public function test_partner_gets_a_push_notification_only_for_accepted_nudges(): void
    {
        [$anna, $bence] = $this->couple();

        $push = Mockery::mock(PushService::class);
        $push->shouldReceive('sendToUser')
            ->once()
            ->withArgs(fn (User $to, array $payload) => $to->is($bence)
                && str_contains($payload['title'], 'Anna')
                && $payload['url'] === '/dashboard');
        $this->app->instance(PushService::class, $push);

        $this->actingAs($anna)->postJson(route('thinking.store'))->assertOk();
        $this->actingAs($anna)->postJson(route('thinking.store'))->assertStatus(429); // no second push
    }

    public function test_it_needs_a_partner_and_does_not_touch_the_database(): void
    {
        $alone = User::factory()->create();

        $this->actingAs($alone)->postJson(route('thinking.store'))->assertStatus(422);
        $this->assertSame(1, User::count());
        $this->assertNull(Cache::get('thinking-of-you:cooldown:'.$alone->id));
    }
}
