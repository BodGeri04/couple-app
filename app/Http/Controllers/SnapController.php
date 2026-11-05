<?php

namespace App\Http\Controllers;

use App\Models\DailySnap;
use App\Services\EncryptedFileService;
use App\Services\PushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

use function Illuminate\Support\defer;

class SnapController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();

        $mine = fn ($query) => $query->where('sender_id', $me->id)->orWhere('recipient_id', $me->id);

        // Newest 30 threads, each loaded in full so a thread is never cut in half.
        $threadIds = DailySnap::visible()
            ->where($mine)
            ->selectRaw('COALESCE(thread_id, id) as tid')
            ->groupByRaw('COALESCE(thread_id, id)')
            ->orderByRaw('MAX(created_at) desc, MAX(id) desc')
            ->limit(30)
            ->pluck('tid');

        $snaps = DailySnap::with('sender:id,name')
            ->visible()
            ->where($mine)
            ->where(fn ($query) => $query->whereIn('thread_id', $threadIds)->orWhere(fn ($q) => $q->whereNull('thread_id')->whereIn('id', $threadIds)))
            ->latest()
            ->latest('id')
            ->get();

        return Inertia::render('Snaps/Index', [
            'snaps' => $snaps->map(fn (DailySnap $snap) => $snap->toPayload($me))->values(),
            'openId' => $request->integer('open') ?: null,
        ]);
    }

    public function store(Request $request, EncryptedFileService $files, PushService $push): RedirectResponse
    {
        $me = $request->user();
        $partner = $me->partner();

        if (! $partner) {
            return back()->withErrors(['photo' => 'Nincs kinek elküldeni.']);
        }

        $data = $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpeg,png,webp', 'max:12288'],
            'thumb' => ['nullable', 'file', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
            'caption' => ['nullable', 'string', 'max:140'],
            'mood' => ['nullable', 'string', 'max:8'],
            'reply_to_id' => ['nullable', 'integer'],
        ], [], ['photo' => 'kép', 'caption' => 'felirat']);

        // A reply must point at a snap that was sent TO me.
        $parent = isset($data['reply_to_id'])
            ? DailySnap::where('id', $data['reply_to_id'])->where('recipient_id', $me->id)->first(['id', 'thread_id'])
            : null;
        $replyTo = $parent?->id;

        // Encrypted before it ever touches the disk.
        $photo = $files->store($request->file('photo'));
        $thumb = $request->hasFile('thumb') ? $files->store($request->file('thumb')) : null;

        $snap = new DailySnap([
            'caption' => $data['caption'] ?? null,
            'mood' => $data['mood'] ?? null,
        ]);
        $snap->sender_id = $me->id;
        $snap->recipient_id = $partner->id;
        $snap->reply_to_id = $replyTo;
        $snap->file_path = $photo['path'];
        $snap->mime_type = $photo['mime_type'];
        $snap->file_size = $photo['size'];
        $snap->thumb_path = $thumb['path'] ?? null;
        $snap->thread_id = $parent ? ($parent->thread_id ?? $parent->id) : null;
        $snap->save();

        // A brand-new photo starts its own thread.
        if (! $snap->thread_id) {
            $snap->forceFill(['thread_id' => $snap->id])->save();
        }

        // Runs after the response is sent, so the upload feels instant.
        defer(fn () => $push->sendToUser($partner, [
            'title' => $replyTo ? "{$me->name} válaszolt 💬" : "{$me->name} küldött neked egy pillanatot 📸",
            'body' => $snap->caption ?: 'Koppints a megnyitáshoz 💗',
            'url' => '/snaps?open='.$snap->id,
            'tag' => 'snap-'.$snap->id,
        ]));

        return back();
    }

    /** Decrypts in memory and streams the image, only to the sender or recipient. */
    public function image(Request $request, DailySnap $snap, EncryptedFileService $files)
    {
        abort_unless(in_array($request->user()->id, [$snap->sender_id, $snap->recipient_id], true), 403);
        abort_if($snap->hidden_at, 404); // removed by moderation

        if ($request->query('size') === 'thumb' && $snap->thumb_path) {
            return $files->response($snap->thumb_path, 'image/jpeg');
        }

        return $files->response($snap->file_path, $snap->mime_type);
    }

    public function seen(Request $request, DailySnap $snap): JsonResponse
    {
        if ($snap->recipient_id === $request->user()->id && ! $snap->viewed_at) {
            $snap->forceFill(['viewed_at' => now()])->save();
        }

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, DailySnap $snap, EncryptedFileService $files): RedirectResponse
    {
        abort_unless($snap->sender_id === $request->user()->id, 403);

        $files->delete($snap->file_path);

        if ($snap->thumb_path) {
            $files->delete($snap->thumb_path);
        }

        $snap->delete();

        return back();
    }
}