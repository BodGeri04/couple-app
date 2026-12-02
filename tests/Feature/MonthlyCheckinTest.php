<?php

namespace Tests\Feature;

use App\Models\CheckinNote;
use App\Models\MonthlyCheckin;
use App\Models\User;
use App\Services\CheckinStamp;
use App\Services\PushService;
use App\Services\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class MonthlyCheckinTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Dec 2nd: November's check-in is open.
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(12, 0));
    }

    private function couple(): array
    {
        return [User::factory()->create(['name' => 'Anna']), User::factory()->create(['name' => 'Bence'])];
    }

    private function answers(array $overrides = []): array
    {
        return ['vibe' => 4, 'highlight' => 'A vasárnapi reggeli', 'hard_moment' => 'A költözés napja', 'wish' => 'Több séta', ...$overrides];
    }

    private function cycle(): MonthlyCheckin
    {
        return MonthlyCheckin::where('period', '2026-11')->firstOrFail();
    }

    /** @param  list<array{0: string, 1: string}>  $pushes */
    private function mockPush(array &$pushes = []): void
    {
        $push = Mockery::mock(PushService::class);
        $push->shouldReceive('sendToUser')->andReturnUsing(function (User $user, array $payload) use (&$pushes) {
            $pushes[] = [$user->name, $payload['title'], $payload['tag']];

            return 1;
        });
        $this->app->instance(PushService::class, $push);
    }

    public function test_opening_the_page_creates_last_months_cycle(): void
    {
        [$anna] = $this->couple();

        $this->actingAs($anna)->get(route('checkins.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Checkins/Index')
                ->where('cycle.period', '2026-11')
                ->where('cycle.label', '2026. november')
                ->where('cycle.state', 'due'));

        $this->assertDatabaseCount('monthly_checkins', 1);
        $this->actingAs($anna)->get(route('checkins.index'));
        $this->assertDatabaseCount('monthly_checkins', 1);
    }

    public function test_partners_answers_stay_hidden_until_both_have_submitted(): void
    {
        [$anna, $bence] = $this->couple();
        $this->mockPush();
        $this->actingAs($anna)->get(route('checkins.index'));
        $cycle = $this->cycle();

        $this->actingAs($anna)->post(route('checkins.submit', $cycle), $this->answers(['highlight' => 'TITKOS-ANNA']))
            ->assertRedirect(route('checkins.index'));

        $page = $this->actingAs($bence)->get(route('checkins.index'));
        $page->assertInertia(fn ($p) => $p
            ->where('cycle.state', 'partner_done')
            ->where('partnerSubmitted', true)
            ->where('mine.highlight', null));
        $this->assertStringNotContainsString('TITKOS-ANNA', $page->getContent());

        // The recap is locked for the one who is waiting, too.
        $this->actingAs($bence)->get(route('checkins.show', $cycle))->assertRedirect(route('checkins.index'));
        $this->actingAs($anna)->get(route('checkins.show', $cycle))->assertRedirect(route('checkins.index'));

        $this->actingAs($bence)->post(route('checkins.submit', $cycle), $this->answers(['highlight' => 'TITKOS-BENCE']))
            ->assertRedirect(route('checkins.show', $cycle));

        foreach ([$anna, $bence] as $user) {
            $this->actingAs($user)->get(route('checkins.show', $cycle))
                ->assertOk()
                ->assertInertia(fn ($p) => $p
                    ->component('Checkins/Show')
                    ->has('entries', 2)
                    ->where('entries.0.user_id', $user->id)
                    ->where('cycle.stamp.key', 'sunny'));
        }
    }

    public function test_drafts_are_private_and_cannot_unlock_the_recap(): void
    {
        [$anna, $bence] = $this->couple();
        $this->actingAs($anna)->get(route('checkins.index'));
        $cycle = $this->cycle();

        $this->actingAs($anna)->putJson(route('checkins.draft', $cycle), ['highlight' => 'Félkész gondolat'])->assertOk();
        $this->actingAs($bence)->putJson(route('checkins.draft', $cycle), ['highlight' => 'Másik'])->assertOk();

        $this->assertNull($cycle->fresh()->revealed_at);
        $this->actingAs($anna)->get(route('checkins.index'))
            ->assertInertia(fn ($p) => $p->where('mine.highlight', 'Félkész gondolat')->where('mine.submitted', false));
        $this->actingAs($bence)->get(route('checkins.index'))
            ->assertInertia(fn ($p) => $p->where('mine.highlight', 'Másik')->where('partnerSubmitted', false));
    }

    public function test_the_vibe_is_required_to_submit_but_everything_else_is_optional(): void
    {
        [$anna] = $this->couple();
        $this->actingAs($anna)->get(route('checkins.index'));
        $cycle = $this->cycle();

        $this->actingAs($anna)->post(route('checkins.submit', $cycle), ['highlight' => 'x'])->assertSessionHasErrors('vibe');
        $this->actingAs($anna)->post(route('checkins.submit', $cycle), ['vibe' => 3])->assertSessionHasNoErrors();
    }

    public function test_notes_are_only_ever_visible_to_their_author(): void
    {
        [$anna, $bence] = $this->couple();

        $this->actingAs($anna)->post(route('checkins.notes.store'), ['body' => 'ANNA-JEGYZET'])->assertSessionHasNoErrors();
        $note = CheckinNote::firstOrFail();
        $this->assertSame('2026-12', $note->period);
        $this->assertNotSame('ANNA-JEGYZET', DB::table('checkin_notes')->value('body'), 'stored encrypted');

        $page = $this->actingAs($bence)->get(route('checkins.index'));
        $page->assertInertia(fn ($p) => $p->has('notes', 0));
        $this->assertStringNotContainsString('ANNA-JEGYZET', $page->getContent());

        $this->actingAs($bence)->delete(route('checkins.notes.destroy', $note))->assertNotFound();
        $this->assertDatabaseCount('checkin_notes', 1);

        $this->actingAs($anna)->get(route('checkins.index'))->assertInertia(fn ($p) => $p->has('notes', 1)->where('notes.0.body', 'ANNA-JEGYZET'));
        $this->actingAs($anna)->delete(route('checkins.notes.destroy', $note))->assertRedirect();
        $this->assertDatabaseCount('checkin_notes', 0);
    }

    public function test_notes_stay_private_even_after_the_recap_unlocks(): void
    {
        [$anna, $bence] = $this->couple();
        $this->mockPush();
        $this->actingAs($anna)->post(route('checkins.notes.store'), ['body' => 'ANNA-JEGYZET']);
        $this->actingAs($anna)->get(route('checkins.index'));
        $cycle = $this->cycle();
        $this->actingAs($anna)->post(route('checkins.submit', $cycle), $this->answers());
        $this->actingAs($bence)->post(route('checkins.submit', $cycle), $this->answers());

        $page = $this->actingAs($bence)->get(route('checkins.show', $cycle));
        $this->assertStringNotContainsString('ANNA-JEGYZET', $page->getContent());
    }

    public function test_snoozing_pushes_the_reminder_back_a_few_days_and_it_comes_back(): void
    {
        [$anna, $bence] = $this->couple();
        $pushes = [];
        $this->mockPush($pushes);
        $this->actingAs($anna)->get(route('checkins.index'));
        $cycle = $this->cycle();

        $this->actingAs($anna)->post(route('checkins.snooze', $cycle), ['days' => 5])->assertSessionHasErrors('days');
        $this->actingAs($anna)->post(route('checkins.snooze', $cycle), ['days' => 3])->assertSessionHasNoErrors();

        $this->actingAs($anna)->get(route('checkins.index'))
            ->assertInertia(fn ($p) => $p->where('cycle.state', 'snoozed'));

        // Bence was not snoozed and hears about the check-in; Anna stays quiet.
        $this->artisan('checkins:remind')->assertSuccessful();
        $this->assertSame([['Bence', 'Havi visszatekintés 🌙', 'checkin-due-'.$cycle->id]], $pushes);

        // Still snoozed two days later: nothing.
        $this->travel(2)->days();
        $this->artisan('checkins:remind');
        $this->assertCount(1, $pushes);

        // The snooze is over: one reminder, and only one.
        $this->travel(2)->days();
        $this->artisan('checkins:remind');
        $this->artisan('checkins:remind');
        $this->assertCount(2, $pushes);
        $this->assertSame('Anna', $pushes[1][0]);
        $this->assertSame('checkin-remind-'.$cycle->id, $pushes[1][2]);

        // A fresh snooze re-arms it.
        $this->actingAs($anna)->post(route('checkins.snooze', $cycle), ['days' => 2]);
        $this->travel(3)->days();
        $this->artisan('checkins:remind');
        $this->assertCount(3, $pushes);
    }

    public function test_due_reminder_is_sent_once_and_not_before_ten(): void
    {
        $this->couple();
        $pushes = [];
        $this->mockPush($pushes);

        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(9, 0));
        $this->artisan('checkins:remind');
        $this->assertCount(0, $pushes);

        $this->travelTo(now()->setTime(10, 5));
        $this->artisan('checkins:remind');
        $this->artisan('checkins:remind');
        $this->assertCount(2, $pushes);
    }

    public function test_partner_is_notified_when_the_other_finishes_and_when_the_recap_unlocks(): void
    {
        [$anna, $bence] = $this->couple();
        $pushes = [];
        $this->mockPush($pushes);
        $this->actingAs($anna)->get(route('checkins.index'));
        $cycle = $this->cycle();

        $this->actingAs($anna)->post(route('checkins.submit', $cycle), $this->answers());
        $this->assertSame([['Bence', 'Anna elkészült a havi visszatekintéssel 💗', 'checkin-partner-'.$cycle->id]], $pushes);

        // Editing before the reveal does not ping again.
        $this->actingAs($anna)->post(route('checkins.submit', $cycle), $this->answers(['vibe' => 5]));
        $this->assertCount(1, $pushes);

        $this->actingAs($bence)->post(route('checkins.submit', $cycle), $this->answers());
        $this->assertCount(2, $pushes);
        $this->assertSame(['Anna', 'Kinyílt a közös havi emlékkártyátok ✨', 'checkin-revealed-'.$cycle->id], $pushes[1]);

        // Once unlocked, nothing can be changed any more.
        $this->actingAs($anna)->post(route('checkins.submit', $cycle), $this->answers())->assertStatus(409);
        $this->actingAs($anna)->post(route('checkins.snooze', $cycle), ['days' => 2])->assertStatus(409);
    }

    public function test_nobody_is_reminded_once_they_have_submitted(): void
    {
        [$anna, $bence] = $this->couple();
        $pushes = [];
        $this->mockPush($pushes);
        $this->actingAs($anna)->get(route('checkins.index'));
        $this->actingAs($anna)->post(route('checkins.submit', $this->cycle()), $this->answers());
        $pushes = [];

        $this->artisan('checkins:remind');

        $this->assertSame(['Bence'], array_column($pushes, 0));
    }

    public function test_the_unlocked_recap_stops_being_new_once_its_owner_has_opened_it(): void
    {
        [$anna, $bence] = $this->couple();
        $this->mockPush();
        $this->actingAs($anna)->get(route('checkins.index'));
        $cycle = $this->cycle();
        $this->actingAs($anna)->post(route('checkins.submit', $cycle), $this->answers());
        $this->actingAs($bence)->post(route('checkins.submit', $cycle), $this->answers());

        $this->actingAs($anna)->get(route('checkins.index'))->assertInertia(fn ($p) => $p->where('cycle.recap_seen', false));
        $this->actingAs($anna)->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('checkin.recap_seen', false));

        $this->actingAs($anna)->get(route('checkins.show', $cycle))->assertOk();

        $this->actingAs($anna)->get(route('checkins.index'))->assertInertia(fn ($p) => $p->where('cycle.recap_seen', true));
        $this->actingAs($anna)->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('checkin.recap_seen', true));

        // Seen is per person: the partner who has not opened it yet still gets the highlight.
        $this->actingAs($bence)->get(route('checkins.index'))->assertInertia(fn ($p) => $p->where('cycle.recap_seen', false));
    }

    public function test_the_archive_lists_unlocked_months_newest_first(): void
    {
        [$anna, $bence] = $this->couple();
        $this->mockPush();

        foreach (['2026-09', '2026-10'] as $period) {
            $past = new MonthlyCheckin;
            $past->forceFill(['period' => $period, 'due_at' => now(), 'revealed_at' => now(), 'stamp_key' => 'cozy'])->save();
        }
        $unfinished = new MonthlyCheckin;
        $unfinished->forceFill(['period' => '2026-08', 'due_at' => now()])->save();

        $this->actingAs($anna)->get(route('checkins.index'))
            ->assertInertia(fn ($p) => $p
                ->has('archive', 2)
                ->where('archive.0.label', '2026. október')
                ->where('archive.1.label', '2026. szeptember')
                ->where('archive.0.stamp.label', 'Plédes, nyugis hónap'));
    }

    public function test_stamp_is_always_warm_and_matches_the_mood(): void
    {
        $choose = fn (int $a, int $b, bool $hard = false) => CheckinStamp::choose($a, $b, $hard);

        $this->assertSame('sparkle', $choose(5, 5));
        $this->assertSame('sunny', $choose(4, 4));
        $this->assertSame('cozy', $choose(3, 3));
        $this->assertSame('weathered', $choose(1, 2));
        $this->assertSame('weathered', $choose(3, 3, true));
        $this->assertSame('two_views', $choose(5, 2));
        $this->assertSame('two_views', $choose(1, 4));
    }

    public function test_feature_can_be_switched_off(): void
    {
        [$anna] = $this->couple();
        Settings::set(['feature_checkins' => false]);

        $this->actingAs($anna)->get(route('checkins.index'))->assertNotFound();
        $this->artisan('checkins:remind')->assertSuccessful();
        $this->assertDatabaseCount('monthly_checkins', 0);
    }

    public function test_guests_cannot_reach_the_checkins(): void
    {
        $this->get(route('checkins.index'))->assertRedirect(route('login'));
    }
}
