<?php

/**
 * The answer to a short link: a code and a Location; the link, unless it is the fallback.
 */

declare(strict_types=1);

namespace QrRedirect\Redirect;

final class Decision
{
    /** @param array<string,mixed>|null $link */
    public function __construct(
        public readonly int $status,
        public readonly string $location,
        public readonly ?array $link,
    ) {
    }
}
