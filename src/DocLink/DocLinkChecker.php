<?php

declare(strict_types=1);

namespace App\DocLink;

use App\Enum\DocLinkStatus;
use Symfony\Component\DependencyInjection\Attribute\When;

/**
 * Builds a doc link map: each Symfony docs link checked offline against the 8.2 checkout, a php.net link kept as the
 * last online check left it (else unknown), and with --online each link checked on the live site too.
 */
#[When('dev')]
#[When('test')]
final readonly class DocLinkChecker
{
    /**
     * Takes the source reader and both checkers.
     *
     * @param DocLinkSource $docLinkSource
     * @param OfflineDocChecker $offlineChecker
     * @param OnlineDocChecker $onlineChecker
     */
    public function __construct(
        private DocLinkSource $docLinkSource,
        private OfflineDocChecker $offlineChecker,
        private OnlineDocChecker $onlineChecker,
    ) {
    }

    /**
     * Returns the map of the links; an entry whose result did not change keeps its earlier check date.
     *
     * @param list<string> $sources
     * @param DocLinkMap $previous
     * @param DocsCheckout $docs
     * @param bool $isOnline
     * @param string $today
     *
     * @return DocLinkMap
     */
    public function check(array $sources, DocLinkMap $previous, DocsCheckout $docs, bool $isOnline, string $today): DocLinkMap
    {
        $entries = [];

        foreach ($sources as $source) {
            $target = $this->docLinkSource->target($source);
            $previousEntry = $previous->find($source);

            if (null !== $target) {
                $offlineEntry = $this->offlineEntry($target, $previousEntry, $docs, $today);
                $entry = $isOnline ? $this->onlineChecker->check($target, $offlineEntry, $today) : $offlineEntry;
                $isUnchanged = (null !== $previousEntry) && $previousEntry->hasSameResult($entry);
                $entries[$source] = $isUnchanged ? $previousEntry : $entry;
            }
        }

        return new DocLinkMap($entries);
    }

    /**
     * Returns the offline entry: the checkout's answer for the Symfony docs, the earlier entry (or unknown) for php.net.
     *
     * @param DocTarget $target
     * @param DocLinkEntry|null $previousEntry
     * @param DocsCheckout $docs
     * @param string $today
     *
     * @return DocLinkEntry
     */
    private function offlineEntry(DocTarget $target, ?DocLinkEntry $previousEntry, DocsCheckout $docs, string $today): DocLinkEntry
    {
        $unknown = new DocLinkEntry(null, DocLinkStatus::Unknown, $today);

        return match ($target->site) {
            DocSite::Symfony => $this->offlineChecker->check($target, $docs, $today),
            DocSite::Php => $previousEntry ?? $unknown,
        };
    }
}
