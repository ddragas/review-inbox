<?php

declare(strict_types=1);

namespace App\Http\Resources;

/**
 * Values that come from the review platform and end up in an attribute of the page. Vue escapes
 * text, but not what a link points to: a `javascript:` address in `href` would run in our page.
 */
final class SafeValue
{
    /**
     * The address when it is a plain web link, otherwise nothing.
     */
    public static function webUrl(?string $url): ?string
    {
        if ($url === null || preg_match('#^https?://[^\s<>"\']+$#i', $url) !== 1) {
            return null;
        }

        return filter_var($url, FILTER_VALIDATE_URL) === false ? null : $url;
    }

    /**
     * The colour when it is a hex colour, otherwise nothing (it is placed in a style).
     */
    public static function hexColor(?string $color): ?string
    {
        return $color !== null && preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i', $color) === 1 ? $color : null;
    }
}
