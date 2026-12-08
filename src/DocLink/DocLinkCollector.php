<?php

declare(strict_types=1);

namespace App\DocLink;

use App\Bank\BankFolders;
use App\Bank\PackReader;
use App\Check\CheckFileReader;
use App\Enum\Pack;

/**
 * Collects every doc link that the link check handles: each pack's question doc links and the docs evidence of each
 * answer check file, split into public links and the links only private packs have. It reads the packs without the
 * doc link maps, so a malformed map never stops the run that writes it again.
 */
final readonly class DocLinkCollector
{
    /**
     * Takes the pack reader, the check file reader and the source reader.
     *
     * @param PackReader $packReader
     * @param CheckFileReader $checkFileReader
     * @param DocLinkSource $docLinkSource
     */
    public function __construct(
        private PackReader $packReader,
        private CheckFileReader $checkFileReader,
        private DocLinkSource $docLinkSource,
    ) {
    }

    /**
     * Returns the handled links of the packs; a link that a public pack has is never in the private list.
     *
     * @param list<Pack> $packs
     * @param BankFolders $folders
     *
     * @return DocLinkSources
     */
    public function collect(array $packs, BankFolders $folders): DocLinkSources
    {
        $public = [];
        $private = [];

        foreach ($packs as $pack) {
            $links = $this->packLinks($pack, $folders);
            $linkSet = array_fill_keys($links, value: true);

            if (Pack::Private === $pack) {
                $private += $linkSet;
            }

            if (Pack::Private !== $pack) {
                $public += $linkSet;
            }
        }

        $privateOnly = array_diff_key($private, $public);
        $publicSources = $this->sorted($public);
        $privateSources = $this->sorted($privateOnly);

        return new DocLinkSources($publicSources, $privateSources);
    }

    /**
     * Returns the handled links of one pack: its questions' doc links and its check files' docs evidence.
     *
     * @param Pack $pack
     * @param BankFolders $folders
     *
     * @return list<string>
     */
    private function packLinks(Pack $pack, BankFolders $folders): array
    {
        $result = [];
        $noLinks = new DocLinkMap();
        $contents = $this->packReader->read($pack, $folders, docLinks: $noLinks);
        $questions = $contents->questions ?? [];
        $links = [];

        foreach ($questions as $question) {
            $links[] = (string)$question->docPath;
        }

        $checkFiles = $this->checkFiles($pack, $folders);

        foreach ($checkFiles as $checkFile) {
            $evidenceUrls = $this->checkFileReader->docEvidenceUrls($checkFile);
            array_push($links, ...$evidenceUrls);
        }

        foreach ($links as $link) {
            $target = $this->docLinkSource->target($link);

            if (null !== $target) {
                $result[] = $link;
            }
        }

        return $result;
    }

    /**
     * Returns the check files of a pack: banks/checks/<pack>.json, or each private folder's checks.json.
     *
     * @param Pack $pack
     * @param BankFolders $folders
     *
     * @return list<string>
     */
    private function checkFiles(Pack $pack, BankFolders $folders): array
    {
        $result = [$this->checkFileReader->publicFile($folders, $pack)];

        if (Pack::Private === $pack) {
            $privateFiles = $this->checkFileReader->privateFiles($folders->privateDirectory);
            $result = array_keys($privateFiles);
        }

        return $result;
    }

    /**
     * Returns the keys of the set in string order.
     *
     * @param array<array-key, true> $set
     *
     * @return list<string>
     */
    private function sorted(array $set): array
    {
        $result = array_map(strval(...), array_keys($set));
        sort($result, SORT_STRING);

        return $result;
    }
}
