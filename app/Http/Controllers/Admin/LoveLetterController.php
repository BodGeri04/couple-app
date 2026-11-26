<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoveLetter;
use App\Models\LoveLetterPhoto;
use App\Models\User;
use App\Services\Audit;
use App\Services\EncryptedFileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoveLetterController extends Controller
{
    public const MAX_PHOTOS = 6;

    private const TIME_FORMAT = 'Y-m-d\TH:i';

    public function index(Request $request): Response
    {
        $me = $request->user();

        $letters = LoveLetter::with(['recipient:id,name', 'photos'])
            ->where('sender_id', $me->id)
            ->orderByDesc('scheduled_at')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('Admin/Letters', [
            'letters' => $letters->map(fn (LoveLetter $letter) => [
                'id' => $letter->id,
                'title' => $letter->title,
                'body' => $letter->body,
                'recipient_id' => $letter->recipient_id,
                'recipient' => $letter->recipient?->name,
                'scheduled_at' => $letter->scheduled_at->format(self::TIME_FORMAT),
                'scheduled_iso' => $letter->scheduled_at->toIso8601String(),
                'status' => $letter->opened_at ? 'opened' : ($letter->isDue() ? 'arrived' : 'scheduled'),
                'opened_at' => $letter->opened_at?->toIso8601String(),
                'photos' => $letter->photos->map(fn (LoveLetterPhoto $photo) => [
                    'id' => $photo->id,
                    'url' => route('admin.letters.photo', ['letter' => $letter->id, 'photo' => $photo->id], false),
                ])->values(),
            ])->values(),
            'recipients' => User::where('id', '!=', $me->id)->orderBy('id')->get(['id', 'name']),
            'defaultRecipientId' => $me->partner()?->id,
            'maxPhotos' => self::MAX_PHOTOS,
        ]);
    }

    public function store(Request $request, EncryptedFileService $files): RedirectResponse
    {
        $data = $this->validated($request);

        $scheduledAt = $this->parseTime($data['scheduled_at']);

        $this->ensureFuture($scheduledAt);
        $this->ensurePhotoRoom($request, null, $data);

        $letter = new LoveLetter([
            'title' => $data['title'],
            'body' => $data['body'],
            'scheduled_at' => $scheduledAt,
        ]);
        $letter->sender_id = $request->user()->id;
        $letter->recipient_id = $data['recipient_id'];
        $letter->save();

        $this->attachPhotos($letter, $request, $files);

        Audit::record('admin.letter.created', "Szerelmes levél ütemezve (#{$letter->id})", $letter, [
            'recipient' => $letter->recipient?->name,
            'scheduled_at' => $letter->scheduled_at->toIso8601String(),
        ]);

        return back()->with('flash', ['type' => 'success', 'message' => 'A levél ütemezve lett. 💌']);
    }

    public function update(Request $request, LoveLetter $letter, EncryptedFileService $files): RedirectResponse
    {
        $this->authorizeSender($request, $letter);

        $data = $this->validated($request);
        $scheduledAt = $this->parseTime($data['scheduled_at']);
        $rescheduled = ! $scheduledAt->equalTo($letter->scheduled_at);

        if ($rescheduled) {
            $this->ensureFuture($scheduledAt);
        }

        $this->ensurePhotoRoom($request, $letter, $data);

        $letter->fill([
            'title' => $data['title'],
            'body' => $data['body'],
            'scheduled_at' => $scheduledAt,
        ]);
        $letter->recipient_id = $data['recipient_id'];

        // A new time means a new delivery: notify and show the envelope again.
        if ($rescheduled || $letter->isDirty('recipient_id')) {
            $letter->delivered_at = null;
            $letter->opened_at = null;
        }

        $letter->save();

        $remove = $letter->photos()->whereIn('id', $data['remove_photos'] ?? [])->get();
        foreach ($remove as $photo) {
            $files->delete($photo->file_path);
            $photo->delete();
        }

        $this->attachPhotos($letter, $request, $files);

        Audit::record('admin.letter.updated', "Szerelmes levél módosítva (#{$letter->id})", $letter, [
            'recipient' => $letter->recipient?->name,
            'scheduled_at' => $letter->scheduled_at->toIso8601String(),
        ]);

        return back()->with('flash', ['type' => 'success', 'message' => 'A levél mentve.']);
    }

    public function destroy(Request $request, LoveLetter $letter, EncryptedFileService $files): RedirectResponse
    {
        $this->authorizeSender($request, $letter);

        foreach ($letter->photos as $photo) {
            $files->delete($photo->file_path);
        }

        Audit::record('admin.letter.deleted', "Szerelmes levél törölve (#{$letter->id})", $letter, [
            'recipient' => $letter->recipient?->name,
        ]);

        $letter->delete();

        return back()->with('flash', ['type' => 'success', 'message' => 'A levél törölve.']);
    }

    /** The author previewing their own attachments while editing. */
    public function photo(Request $request, LoveLetter $letter, LoveLetterPhoto $photo, EncryptedFileService $files)
    {
        $this->authorizeSender($request, $letter);
        abort_unless($photo->love_letter_id === $letter->id, 404);

        return $files->response($photo->file_path, $photo->mime_type);
    }

    private function authorizeSender(Request $request, LoveLetter $letter): void
    {
        abort_unless($letter->sender_id === $request->user()->id, 404);
    }

    private function parseTime(string $value): Carbon
    {
        return Carbon::createFromFormat(self::TIME_FORMAT, $value, config('app.timezone'))->setSecond(0);
    }

    private function ensureFuture(Carbon $time): void
    {
        if ($time->isPast()) {
            throw ValidationException::withMessages(['scheduled_at' => 'Az időpontnak a jövőben kell lennie.']);
        }
    }

    /** Photos that stay, plus the new uploads, may not exceed the limit. */
    private function ensurePhotoRoom(Request $request, ?LoveLetter $letter, array $data): void
    {
        $kept = $letter ? $letter->photos()->whereNotIn('id', $data['remove_photos'] ?? [])->count() : 0;

        if ($kept + count($request->file('photos', [])) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages(['photos' => 'Legfeljebb '.self::MAX_PHOTOS.' kép csatolható.']);
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:20000'],
            'recipient_id' => ['required', 'integer', 'exists:users,id', Rule::notIn([$request->user()->id])],
            'scheduled_at' => ['required', 'date_format:'.self::TIME_FORMAT],
            'photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['file', 'image', 'mimes:jpeg,png,webp', 'max:12288'],
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['integer'],
        ], [
            'recipient_id.not_in' => 'A levelet nem küldheted saját magadnak.',
        ], [
            'title' => 'cím',
            'body' => 'levél szövege',
            'recipient_id' => 'címzett',
            'scheduled_at' => 'időpont',
            'photos' => 'képek',
        ]);
    }

    private function attachPhotos(LoveLetter $letter, Request $request, EncryptedFileService $files): void
    {
        $position = (int) $letter->photos()->max('position');

        foreach ($request->file('photos', []) as $file) {
            $stored = $files->store($file);

            $photo = new LoveLetterPhoto;
            $photo->love_letter_id = $letter->id;
            $photo->file_path = $stored['path'];
            $photo->mime_type = $stored['mime_type'];
            $photo->file_size = $stored['size'];
            $photo->position = ++$position;
            $photo->save();
        }
    }
}
