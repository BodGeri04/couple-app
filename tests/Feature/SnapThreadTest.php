<?php

namespace Tests\Feature;

use App\Models\DailySnap;
use App\Models\User;
use App\Services\PushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SnapThreadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->mock(PushService::class, fn ($mock) => $mock->shouldReceive('sendToUser')->andReturnNull());
    }

    private function send(User $from, ?int $replyTo = null): DailySnap
    {
        $this->actingAs($from)->post(route('snaps.store'), [
            'photo' => UploadedFile::fake()->image('p.jpg', 20, 20),
            'reply_to_id' => $replyTo,
        ])->assertSessionHasNoErrors();

        return DailySnap::latest('id')->firstOrFail();
    }

    public function test_new_photo_starts_a_thread_and_replies_join_it(): void
    {
        [$anna, $bence] = [User::factory()->create(), User::factory()->create()];

        $first = $this->send($anna);
        $this->assertSame($first->id, $first->thread_id);

        $reply = $this->send($bence, $first->id);
        $this->assertSame($first->id, $reply->thread_id);

        $answer = $this->send($anna, $reply->id);
        $this->assertSame($first->id, $answer->thread_id);

        $other = $this->send($anna);
        $this->assertSame($other->id, $other->thread_id);
        $this->assertNotSame($first->thread_id, $other->thread_id);
    }

    public function test_cannot_reply_into_a_thread_of_a_snap_not_sent_to_you(): void
    {
        [$anna, $bence] = [User::factory()->create(), User::factory()->create()];

        $first = $this->send($anna);
        $own = $this->send($anna, $first->id); // Anna can't reply to her own snap

        $this->assertNull($own->reply_to_id);
        $this->assertSame($own->id, $own->thread_id);
    }

    public function test_index_returns_whole_threads(): void
    {
        [$anna, $bence] = [User::factory()->create(), User::factory()->create()];

        $first = $this->send($anna);
        $this->send($bence, $first->id);

        $this->actingAs($anna)->get(route('snaps.index'))->assertInertia(
            fn ($page) => $page->has('snaps', 2)->where('snaps.0.thread_id', $first->id)->where('snaps.1.thread_id', $first->id),
        );
    }

    public function test_thread_survives_deleting_its_first_snap(): void
    {
        [$anna, $bence] = [User::factory()->create(), User::factory()->create()];

        $first = $this->send($anna);
        $reply = $this->send($bence, $first->id);
        $answer = $this->send($anna, $reply->id);

        $this->actingAs($anna)->delete(route('snaps.destroy', $first))->assertSessionHasNoErrors();

        $this->assertSame($first->id, $reply->fresh()->thread_id);
        $this->actingAs($anna)->get(route('snaps.index'))->assertInertia(
            fn ($page) => $page->has('snaps', 2)->where('snaps.0.thread_id', $first->id),
        );
    }
}
