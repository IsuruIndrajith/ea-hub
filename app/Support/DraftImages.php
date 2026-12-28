<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** Pictures in AI text, matched by media ID: the model copies long file names and sometimes mistypes one. */
class DraftImages
{
    private const IMAGE = '!\[[^\]]*\]\([^)\s]*/storage/(\d+)/[^)\s]*\)';

    /** @return array<int, int> media IDs of the pictures in the text */
    public static function ids(?string $md): array
    {
        preg_match_all('~'.self::IMAGE.'~', (string) $md, $m);

        return array_map('intval', $m[1]);
    }

    /** Put the exact URL behind every picture that belongs to $media; other pictures stay as they are. */
    public static function fix(?string $md, Collection $media): ?string
    {
        $urls = $media->mapWithKeys(fn ($m) => [$m->id => $m->getUrl()]);

        return $md === null ? null : preg_replace_callback('~'.self::IMAGE.'~', fn ($m) => isset($urls[$m[1]])
            ? substr($m[0], 0, strpos($m[0], '](') + 2).$urls[$m[1]].')' : $m[0], $md);
    }

    /** For fresh AI output: correct the pictures of $media, remove every other one (the AI was given no others). */
    public static function onlyFrom(mixed $v, Collection $media): mixed
    {
        if (is_array($v)) {
            return array_map(fn ($x) => self::onlyFrom($x, $media), $v);
        }
        if (! is_string($v)) {
            return $v;
        }
        $urls = $media->map(fn ($m) => $m->getUrl())->all();

        return preg_replace_callback('~!\[[^\]]*\]\(\s*([^)\s]*)[^)]*\)~', fn ($m) => in_array($m[1], $urls, true) ? $m[0] : '', self::fix($v, $media));
    }

    /** Remove the pictures of $media from a text or a tree of texts (they are shown in the gallery instead). */
    public static function strip(mixed $v, Collection $media): mixed
    {
        if (is_array($v)) {
            return array_map(fn ($x) => self::strip($x, $media), $v);
        }
        if (! is_string($v)) {
            return $v;
        }
        $ids = $media->pluck('id')->all();
        $out = preg_replace_callback('~^[ \t>]*'.self::IMAGE.'[ \t]*$|'.self::IMAGE.'~m',
            fn ($m) => in_array((int) end($m), $ids, true) ? '' : $m[0], $v);

        return $out === $v ? $v : trim(preg_replace('/\n{3,}/', "\n\n", $out));
    }
}
