<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration\Support;

/** What an administrator reads on a page SuiteCRM answered. */
final class Page
{
    /** The text of the element with this id, its tags removed and its spaces collapsed; '' when it is not there. */
    public static function textOf(string $id, string $body): string
    {
        if (preg_match('~<(\w+) id="' . preg_quote($id, '~') . '"[^>]*>(.*?)</\1>~s', $body, $element) !== 1) {
            return '';
        }

        return trim((string) preg_replace('/\s+/', ' ', strip_tags($element[2])));
    }
}
