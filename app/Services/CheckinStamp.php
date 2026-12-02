<?php

namespace App\Services;

/**
 * The playful stamp on a month's keepsake card. It only ever celebrates:
 * there is no score, ranking or "bad" outcome, just a warm name for how the month felt.
 */
class CheckinStamp
{
    public const STAMPS = [
        'sparkle' => ['emoji' => '✨', 'label' => 'Csillámos hónap', 'blurb' => 'Szinte repkedtetek ebben a hónapban. Ez a lendület nektek áll jól!', 'tone' => 'sparkle'],
        'sunny' => ['emoji' => '☀️', 'label' => 'Napos együttlét', 'blurb' => 'Sok jó pillanat, sok mosoly. Jó volt egymás mellett lenni.', 'tone' => 'sunny'],
        'cozy' => ['emoji' => '🧸', 'label' => 'Plédes, nyugis hónap', 'blurb' => 'Nem kellett nagy dolog hozzá, a közös csend és a hétköznapok is elég melegek voltak.', 'tone' => 'cozy'],
        'weathered' => ['emoji' => '🌈', 'label' => 'Együtt átvészeltük', 'blurb' => 'Egy sűrűbb, nehezebb szakasz volt, de egy csapatként fogtátok egymás kezét. Ez is számít.', 'tone' => 'weathered'],
        'two_views' => ['emoji' => '🌗', 'label' => 'Két szemszög, egy csapat', 'blurb' => 'Kicsit másképp éltétek meg ugyanazt a hónapot. Jó alkalom, hogy meghallgassátok egymást.', 'tone' => 'twoviews'],
    ];

    /** @param  bool  $bothHard  both partners described a tougher moment */
    public static function choose(int $vibeA, int $vibeB, bool $bothHard = false): string
    {
        $average = ($vibeA + $vibeB) / 2;

        return match (true) {
            abs($vibeA - $vibeB) >= 2 => 'two_views',
            $average >= 4.5 => 'sparkle',
            $average >= 3.75 => 'sunny',
            $average < 2.75, $bothHard && $average < 3.75 => 'weathered',
            default => 'cozy',
        };
    }

    /** @return array{key: string, emoji: string, label: string, blurb: string, tone: string}|null */
    public static function payload(?string $key): ?array
    {
        return isset(self::STAMPS[$key]) ? ['key' => $key, ...self::STAMPS[$key]] : null;
    }
}
