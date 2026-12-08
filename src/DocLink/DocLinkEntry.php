<?php

declare(strict_types=1);

namespace App\DocLink;

use App\Enum\DocLinkStatus;

/**
 * Holds what the link check found for one doc link: the checked 8.2 (or php.net) URL, its status and the date.
 */
final readonly class DocLinkEntry
{
    public const string KEY_URL = 'url';

    public const string KEY_STATUS = 'status';

    public const string KEY_CHECKED = 'checked';

    /**
     * Takes the checked URL (null when the bank's link stays), the status and the "YYYY-MM-DD" date of the check.
     *
     * @param string|null $url
     * @param DocLinkStatus $status
     * @param string $checked
     */
    public function __construct(
        public ?string $url,
        public DocLinkStatus $status,
        public string $checked,
    ) {
    }

    /**
     * Tells whether the other entry found the same URL and status (the date may differ).
     *
     * @param DocLinkEntry $other
     *
     * @return bool
     */
    public function hasSameResult(self $other): bool
    {
        return ($this->url === $other->url) && ($this->status === $other->status);
    }

    /**
     * Returns the entry as the map file stores it.
     *
     * @return array{url: string|null, status: string, checked: string}
     */
    public function toArray(): array
    {
        return [self::KEY_URL => $this->url, self::KEY_STATUS => $this->status->value, self::KEY_CHECKED => $this->checked];
    }
}
