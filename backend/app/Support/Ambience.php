<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * «أجواء الموسم»: the season or the occasion that passes over the home banner. ONE file, the same in the three shops, like the
 * store's side of it (ambience/season.js, which picks by the date, and ambience/looks.json, which names the looks).
 * Off until the owner turns it on; what is stored is always the full shape below.
 */
final class Ambience
{
    public const MODES = ['off', 'auto', 'fixed'];

    public const PLAYS = ['once', 'loop'];

    public const AMOUNTS = ['calm', 'medium', 'full'];

    /** Where the store keeps the files: the public folder, or next to the backend in the shop of static pages. */
    public static function dir(): string
    {
        $public = public_path('ambience');

        return is_dir($public) ? $public : base_path('../assets/ambience');
    }

    /** @return list<array{key: string, type: string, name: string, when: string, looks: list<array{key: string, name: string}>}> */
    public static function items(): array
    {
        static $items = [];
        $file = self::dir().'/looks.json';

        return $items[$file] ??= is_file($file) ? (json_decode((string) file_get_contents($file), true)['items'] ?? []) : [];
    }

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        $items = self::items();

        return [
            'mode' => 'off',
            'fixed' => $items[0]['key'] ?? '',
            'looks' => array_column(array_map(fn ($i) => [$i['key'], $i['looks'][0]['key']], $items), 1, 0),
            'play' => 'once',
            'seconds' => 14,
            'amount' => 'medium',
            'clarity' => 100,
            'hero' => true,
            'dividers' => true,
            'pile' => true,
        ];
    }

    /**
     * What is stored (or null) in the full shape: unknown keys are dropped, and a look that is no longer there becomes the first one.
     *
     * @return array<string, mixed>
     */
    public static function normalize(mixed $stored): array
    {
        $d = self::defaults();
        $s = is_array($stored) ? $stored : [];
        $one = fn (string $key, array $list) => in_array($s[$key] ?? null, $list, true) ? $s[$key] : $d[$key];
        $number = fn (string $key, int $min, int $max) => is_numeric($s[$key] ?? null) ? max($min, min($max, (int) $s[$key])) : $d[$key];
        $looks = [];
        foreach (self::items() as $item) {
            $look = $s['looks'][$item['key']] ?? null;
            $looks[$item['key']] = in_array($look, self::looksOf($item), true) ? $look : $d['looks'][$item['key']];
        }

        return [
            'mode' => $one('mode', self::MODES),
            'fixed' => $one('fixed', array_keys($looks)),
            'looks' => $looks,
            'play' => $one('play', self::PLAYS),
            'seconds' => $number('seconds', 8, 60),
            'amount' => $one('amount', self::AMOUNTS),
            'clarity' => $number('clarity', 30, 100),
            'hero' => (bool) ($s['hero'] ?? $d['hero']),
            'dividers' => (bool) ($s['dividers'] ?? $d['dividers']),
            // what falls stays at the foot of the banner until the visitor brushes it away
            'pile' => (bool) ($s['pile'] ?? $d['pile']),
        ];
    }

    /**
     * The rules of the dashboard's form.
     *
     * @param  string  $at  where the fields are in the request, e.g. `ambience.`
     * @return array<string, mixed>
     */
    public static function rules(string $at = ''): array
    {
        $rules = [
            $at.'mode' => ['required', Rule::in(self::MODES)],
            $at.'fixed' => ['required', Rule::in(array_column(self::items(), 'key'))],
            $at.'looks' => ['required', 'array'],
            $at.'play' => ['required', Rule::in(self::PLAYS)],
            $at.'seconds' => ['required', 'integer', 'between:8,60'],
            $at.'amount' => ['required', Rule::in(self::AMOUNTS)],
            $at.'clarity' => ['required', 'integer', 'between:30,100'],
            $at.'hero' => ['required', 'boolean'],
            $at.'dividers' => ['required', 'boolean'],
            $at.'pile' => ['sometimes', 'boolean'],
        ];
        foreach (self::items() as $item) {
            $rules[$at.'looks.'.$item['key']] = ['required', Rule::in(self::looksOf($item))];
        }

        return $rules;
    }

    /** What the store needs, or null when it is off: then the store loads nothing of it. */
    public static function forStore(mixed $stored): ?array
    {
        $s = self::normalize($stored);

        return $s['mode'] === 'off' || ! ($s['hero'] || $s['dividers']) ? null : $s;
    }

    /** Changes whenever one of the files does, so they can be kept by the browser for a year (?v=). Digits only. */
    public static function version(): string
    {
        $files = glob(self::dir().'/*') ?: [];

        return (string) hexdec(substr(hash('sha256', implode('|', array_map(fn ($f) => basename($f).filesize($f).filemtime($f), $files))), 0, 12));
    }

    /** @return list<string> */
    private static function looksOf(array $item): array
    {
        return [...array_column($item['looks'], 'key'), 'off'];
    }
}
