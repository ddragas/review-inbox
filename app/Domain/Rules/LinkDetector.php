<?php

declare(strict_types=1);

namespace App\Domain\Rules;

/**
 * Finds links in a reply. Review sites refuse replies with links.
 *
 * Checked against the sandbox on 2026-12-08: it refuses `example.com` and `taco-town.co.uk`,
 * and lets through e-mail addresses, "Dr.Smith", "9.99", "ok.no" and "file.txt". It also lets
 * through `HTTPS://X.Y` and `WWW.Tacos`, which a review site would still treat as links, so this
 * check ignores case and is stricter there. Whatever we miss, the platform still refuses.
 */
final class LinkDetector
{
    /**
     * Endings that make "word.ending" a web address. Two-letter endings that are also everyday
     * words (it, me, no, is, to, in, at, so) are left out: "Great.it was" is a missing space.
     */
    private const string ENDINGS = 'com|net|org|edu|gov|io|co|uk|ca|de|fr|es|hr|eu|info|biz|app|dev|ly|pizza|restaurant|menu|shop|store|online|site|xyz|example';

    public function containsLink(string $text): bool
    {
        return $this->firstLink($text) !== null;
    }

    public function firstLink(string $text): ?string
    {
        $patterns = [
            '~https?://\S*~iu',
            '~\bwww\.\S+~iu',
            // A domain name, unless it is the part of an e-mail address after the @.
            '~(?<![@\w.-])(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+(?:'.self::ENDINGS.')\b(?![\w@-])~iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $match) === 1) {
                return $match[0];
            }
        }

        return null;
    }
}
