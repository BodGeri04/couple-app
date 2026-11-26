<?php

namespace App\Http\Controllers;

use App\Models\LoveLetter;
use App\Models\LoveLetterPhoto;
use App\Services\EncryptedFileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LoveLetterController extends Controller
{
    /** Every letter that has arrived, newest first. */
    public function index(Request $request): Response
    {
        $letters = LoveLetter::due()
            ->where('recipient_id', $request->user()->id)
            ->with('sender:id,name')
            ->orderByDesc('scheduled_at')
            ->orderByDesc('id')
            ->get();

        return Inertia::render('Letters/Index', [
            'letters' => $letters->map(fn (LoveLetter $letter) => [
                ...$letter->toEnvelope(),
                'scheduled_at' => $letter->scheduled_at->toIso8601String(),
                'opened' => (bool) $letter->opened_at,
            ])->values(),
        ]);
    }

    /** Poll: the unopened letter waiting for this user, if its time has come. */
    public function pending(Request $request): JsonResponse
    {
        return response()->json(['letter' => LoveLetter::pendingFor($request->user())?->toEnvelope()])
            ->header('Cache-Control', 'no-store');
    }

    /** Opening the envelope: hands over the letter and remembers that it has been read. */
    public function show(Request $request, LoveLetter $letter): JsonResponse
    {
        $this->authorizeRecipient($request, $letter);

        if (! $letter->opened_at) {
            $letter->forceFill(['opened_at' => now()])->save();
        }

        $letter->load(['sender:id,name', 'photos']);

        return response()->json($letter->toPayload())->header('Cache-Control', 'no-store');
    }

    /** Decrypts in memory and streams one photo, only to the recipient and only once the letter has arrived. */
    public function photo(Request $request, LoveLetter $letter, LoveLetterPhoto $photo, EncryptedFileService $files)
    {
        $this->authorizeRecipient($request, $letter);
        abort_unless($photo->love_letter_id === $letter->id, 404);

        return $files->response($photo->file_path, $photo->mime_type);
    }

    private function authorizeRecipient(Request $request, LoveLetter $letter): void
    {
        abort_unless($letter->recipient_id === $request->user()->id && $letter->isDue(), 404);
    }
}
