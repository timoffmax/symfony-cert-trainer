<?php

declare(strict_types=1);

namespace App\DocLink;

/**
 * Holds what the link check looks for: the 8.2 page (or the php.net page URL), the anchor, and the URL of both.
 */
final readonly class DocTarget
{
    /**
     * Takes the target values.
     *
     * @param DocSite $site
     * @param string $page the Symfony docs page path ("routing", "components/console"), or the php.net URL without the anchor
     * @param string|null $anchor
     * @param string $url the candidate URL with the anchor
     */
    public function __construct(
        public DocSite $site,
        public string $page,
        public ?string $anchor,
        public string $url,
    ) {
    }
}
