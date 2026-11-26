<?php

namespace Tests\Feature;

use App\Models\LoveLetter;
use App\Models\User;
use App\Services\PushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LoveLetterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function couple(): array
    {
        return [User::factory()->admin()->create(), User::factory()->create()];
    }

    private function payload(User $to, array $overrides = []): array
    {
        return [
            'title' => 'Boldog évforduló',
            'body' => "Köszönöm, hogy vagy nekem.\nSzeretlek.",
            'recipient_id' => $to->id,
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
            ...$overrides,
        ];
    }

    private function letter(User $from, User $to, string $when = '+1 day', array $attrs = []): LoveLetter
    {
        $letter = new LoveLetter(['title' => 'Szia', 'body' => 'Titkos üzenet', 'scheduled_at' => now()->modify($when)]);
        $letter->sender_id = $from->id;
        $letter->recipient_id = $to->id;
        $letter->forceFill($attrs)->save();

        return $letter;
    }

    public function test_only_admins_can_manage_letters(): void
    {
        [$admin, $partner] = $this->couple();

        $this->actingAs($partner)->get(route('admin.letters.index'))->assertForbidden();
        $this->actingAs($partner)->post(route('admin.letters.store'), $this->payload($admin))->assertForbidden();
        $this->assertDatabaseCount('love_letters', 0);
    }

    public function test_admin_can_schedule_a_letter_with_photos(): void
    {
        [$admin, $partner] = $this->couple();

        $this->actingAs($admin)->post(route('admin.letters.store'), $this->payload($partner, [
            'photos' => [UploadedFile::fake()->image('a.jpg', 20, 20), UploadedFile::fake()->image('b.png', 20, 20)],
        ]))->assertSessionHasNoErrors();

        $letter = LoveLetter::with('photos')->firstOrFail();
        $this->assertSame($admin->id, $letter->sender_id);
        $this->assertSame($partner->id, $letter->recipient_id);
        $this->assertCount(2, $letter->photos);
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.letter.created']);

        $this->actingAs($admin)->get(route('admin.letters.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->has('letters', 1)->has('letters.0.photos', 2)->where('letters.0.status', 'scheduled'));

        // stored encrypted, never as a readable image
        $path = $letter->photos[0]->file_path;
        $this->assertStringNotContainsString("\xFF\xD8", Storage::disk('local')->get($path));
    }

    public function test_validation_rules(): void
    {
        [$admin, $partner] = $this->couple();

        $this->actingAs($admin)->post(route('admin.letters.store'), $this->payload($partner, ['scheduled_at' => now()->subHour()->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors('scheduled_at');
        $this->actingAs($admin)->post(route('admin.letters.store'), $this->payload($admin))->assertSessionHasErrors('recipient_id');
        $this->actingAs($admin)->post(route('admin.letters.store'), $this->payload($partner, ['title' => '', 'body' => '']))
            ->assertSessionHasErrors(['title', 'body']);
        $this->actingAs($admin)->post(route('admin.letters.store'), $this->payload($partner, [
            'photos' => array_fill(0, 7, UploadedFile::fake()->image('a.jpg', 20, 20)),
        ]))->assertSessionHasErrors('photos');
        $this->actingAs($admin)->post(route('admin.letters.store'), $this->payload($partner, [
            'photos' => [UploadedFile::fake()->create('evil.svg', 5, 'image/svg+xml')],
        ]))->assertSessionHasErrors('photos.0');

        $this->assertDatabaseCount('love_letters', 0);
    }

    public function test_admin_can_edit_photos_and_reschedule_resets_delivery(): void
    {
        [$admin, $partner] = $this->couple();

        $this->actingAs($admin)->post(route('admin.letters.store'), $this->payload($partner, [
            'photos' => [UploadedFile::fake()->image('a.jpg', 20, 20), UploadedFile::fake()->image('b.jpg', 20, 20)],
        ]));
        $letter = LoveLetter::with('photos')->firstOrFail();
        $letter->forceFill(['delivered_at' => now(), 'opened_at' => now()])->save();
        [$keep, $drop] = $letter->photos;
        $dropPath = $drop->file_path;

        // same time: delivery state untouched, one photo swapped for a new one
        $this->actingAs($admin)->patch(route('admin.letters.update', $letter), $this->payload($partner, [
            'title' => 'Új cím',
            'scheduled_at' => $letter->scheduled_at->format('Y-m-d\TH:i'),
            'remove_photos' => [$drop->id],
            'photos' => [UploadedFile::fake()->image('c.jpg', 20, 20)],
        ]))->assertSessionHasNoErrors();

        $letter->refresh()->load('photos');
        $this->assertSame('Új cím', $letter->title);
        $this->assertCount(2, $letter->photos);
        $this->assertNotNull($letter->opened_at);
        Storage::disk('local')->assertMissing($dropPath);

        $this->actingAs($admin)->patch(route('admin.letters.update', $letter), $this->payload($partner, [
            'scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
        ]))->assertSessionHasNoErrors();

        $letter->refresh();
        $this->assertNull($letter->delivered_at);
        $this->assertNull($letter->opened_at);
    }

    public function test_admin_can_delete_a_letter_and_its_files(): void
    {
        [$admin, $partner] = $this->couple();

        $this->actingAs($admin)->post(route('admin.letters.store'), $this->payload($partner, [
            'photos' => [UploadedFile::fake()->image('a.jpg', 20, 20)],
        ]));
        $letter = LoveLetter::with('photos')->firstOrFail();
        $path = $letter->photos[0]->file_path;

        $this->actingAs($admin)->delete(route('admin.letters.destroy', $letter))->assertSessionHasNoErrors();

        $this->assertModelMissing($letter);
        $this->assertDatabaseCount('love_letter_photos', 0);
        Storage::disk('local')->assertMissing($path);
    }

    public function test_letter_stays_secret_until_its_time_comes(): void
    {
        [$admin, $partner] = $this->couple();
        $letter = $this->letter($admin, $partner, '+1 hour');

        $this->actingAs($partner)->getJson(route('letters.show', $letter))->assertNotFound();
        $this->actingAs($partner)->getJson(route('letters.pending'))->assertOk()->assertJson(['letter' => null]);
        $this->actingAs($partner)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('pendingLetter', null)->where('lettersCount', 0));

        $this->travel(2)->hours();

        $this->actingAs($partner)->getJson(route('letters.pending'))->assertJsonPath('letter.id', $letter->id);
        $this->actingAs($partner)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('pendingLetter.id', $letter->id)->where('lettersCount', 1));
    }

    public function test_opening_returns_the_letter_and_marks_it_read(): void
    {
        [$admin, $partner] = $this->couple();
        $letter = $this->letter($admin, $partner, '-1 minute');

        $this->actingAs($partner)->getJson(route('letters.show', $letter))->assertOk()
            ->assertJsonPath('body', 'Titkos üzenet')
            ->assertJsonPath('from', $admin->name);

        $this->assertNotNull($letter->fresh()->opened_at);
        $this->actingAs($partner)->getJson(route('letters.pending'))->assertJson(['letter' => null]);
        $this->actingAs($partner)->get(route('letters.index'))->assertInertia(fn ($page) => $page->has('letters', 1)->where('letters.0.opened', true));
    }

    public function test_only_the_recipient_can_read_a_letter_and_its_photos(): void
    {
        [$admin, $partner] = $this->couple();
        $stranger = User::factory()->create();
        $letter = $this->letter($admin, $partner, '-1 minute');

        $this->actingAs($admin)->post(route('admin.letters.store'), $this->payload($partner, ['photos' => [UploadedFile::fake()->image('a.jpg', 20, 20)]]));
        $withPhoto = LoveLetter::with('photos')->latest('id')->firstOrFail();
        $withPhoto->forceFill(['scheduled_at' => now()->subMinute()])->save();
        $photo = $withPhoto->photos[0];

        $this->actingAs($stranger)->getJson(route('letters.show', $letter))->assertNotFound();
        $this->actingAs($stranger)->get(route('letters.photo', [$withPhoto, $photo]))->assertNotFound();
        $this->actingAs($partner)->get(route('letters.photo', [$withPhoto, $photo]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($partner)->get(route('letters.photo', [$letter, $photo]))->assertNotFound(); // photo of another letter
    }

    public function test_guests_are_sent_to_login(): void
    {
        [$admin, $partner] = $this->couple();

        $this->get(route('letters.show', $this->letter($admin, $partner, '-1 minute')))->assertRedirect(route('login'));
    }

    public function test_delivery_sends_one_push_per_due_letter(): void
    {
        [$admin, $partner] = $this->couple();
        $due = $this->letter($admin, $partner, '-1 minute');
        $this->letter($admin, $partner, '+1 hour');
        $this->letter($admin, $partner, '-2 hours', ['delivered_at' => now()->subHour()]);

        $push = $this->mock(PushService::class);
        $push->shouldReceive('sendToUser')->once()->withArgs(fn (User $user, array $payload) => $user->is($partner) && $payload['tag'] === 'love-letter-'.$due->id);

        $this->artisan('letters:deliver')->assertSuccessful();
        $this->assertNotNull($due->fresh()->delivered_at);

        // a second run has nothing left to send (the mock allows only one call)
        $this->artisan('letters:deliver')->assertSuccessful();
    }
}
