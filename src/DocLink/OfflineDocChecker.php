<?php

declare(strict_types=1);

namespace App\DocLink;

use App\Enum\DocLinkStatus;

/**
 * Checks a Symfony docs target against a symfony-docs 8.2 checkout: the page as an .rst file (or the page a docs
 * redirect names), then the anchor among its labels and title ids. A missing anchor falls back to the page.
 */
final readonly class OfflineDocChecker
{
    /**
     * Takes the source reader that builds the 8.2 URLs and the RST anchor rules.
     *
     * @param DocLinkSource $docLinkSource
     * @param RstAnchors $rstAnchors
     */
    public function __construct(
        private DocLinkSource $docLinkSource,
        private RstAnchors $rstAnchors,
    ) {
    }

    /**
     * Returns the entry for the target: ok, redirected, anchor-missing (the page URL) or page-missing (no URL).
     *
     * @param DocTarget $target
     * @param DocsCheckout $docs
     * @param string $today
     *
     * @return DocLinkEntry
     */
    public function check(DocTarget $target, DocsCheckout $docs, string $today): DocLinkEntry
    {
        $hasPage = $docs->hasPage($target->page);
        $redirect = $hasPage ? null : $docs->redirect($target->page);
        $anchors = array_filter([$target->anchor, $redirect['anchor'] ?? null], is_string(...));

        return match (true) {
            $hasPage => $this->pageEntry($target->page, $anchors, DocLinkStatus::Ok, $docs, $today),
            (null !== $redirect) => $this->pageEntry($redirect['page'], $anchors, DocLinkStatus::Redirected, $docs, $today),
            default => new DocLinkEntry(null, DocLinkStatus::PageMissing, $today),
        };
    }

    /**
     * Returns the entry of an existing page with the first anchor it has (the link's own anchor before a redirect's),
     * else the page alone (anchor-missing); a link without an anchor is the page.
     *
     * @param string $page
     * @param array<string> $anchors
     * @param DocLinkStatus $foundStatus the status when an anchor is found (or there is none)
     * @param DocsCheckout $docs
     * @param string $today
     *
     * @return DocLinkEntry
     */
    private function pageEntry(string $page, array $anchors, DocLinkStatus $foundStatus, DocsCheckout $docs, string $today): DocLinkEntry
    {
        $pageTarget = $this->docLinkSource->symfonyTarget($page, null);
        $result = new DocLinkEntry($pageTarget->url, $foundStatus, $today);

        if ([] !== $anchors) {
            $ids = $docs->anchorIds($page);
            $id = null;

            foreach ($anchors as $anchor) {
                $id ??= $this->anchorId($anchor, $ids);
            }

            $url = $this->docLinkSource->withAnchor($pageTarget->url, $id);
            $status = (null === $id) ? DocLinkStatus::AnchorMissing : $foundStatus;
            $result = new DocLinkEntry($url, $status, $today);
        }

        return $result;
    }

    /**
     * Returns the page's id for the anchor: the anchor itself, else its Sphinx form ("Foo_Bar" => "foo-bar"); null when
     * the page has neither.
     *
     * @param string $anchor
     * @param array<string, true> $ids
     *
     * @return string|null
     */
    private function anchorId(string $anchor, array $ids): ?string
    {
        $decoded = rawurldecode($anchor);
        $normalized = $this->rstAnchors->normalize($decoded);

        return match (true) {
            isset($ids[$anchor]) => $anchor,
            isset($ids[$normalized]) => $normalized,
            default => null,
        };
    }
}
