<?php

declare(strict_types=1);

namespace App\Tests;

use App\DocLink\DocLinkEntry;
use App\DocLink\DocLinkMap;
use App\Doctrine\DbValue;
use App\Enum\DocLinkStatus;
use Doctrine\DBAL\Connection;

/**
 * Builds answer check entries as a check file holds them, and the doc link map their Symfony docs evidence needs.
 */
trait CheckDataTrait
{
    private const string DOCS_EVIDENCE_URL = 'https://symfony.com/doc/8.2/routing.html#creating-routes-as-attributes';

    private const string SOURCE_EVIDENCE_URL = 'https://github.com/symfony/symfony/blob/v8.2.0/src/Symfony/Component/Clock/README.md#L1-L3';

    /**
     * @param array<string, mixed> $changes fields to replace (a null value removes the field)
     *
     * @return array<string, mixed>
     */
    private function checkEntry(string $contentHash, array $changes = []): array
    {
        $result = [
            'content_hash' => $contentHash,
            'trust' => 92,
            'verdict' => 'correct',
            'suggested_keys' => [],
            'explanation' => 'The attribute is `#[Route]`; the <b>annotation</b> class is gone.',
            'evidence' => [
                ['kind' => 'symfony-docs', 'url' => self::DOCS_EVIDENCE_URL, 'label' => 'Routing: Creating Routes as Attributes'],
                ['kind' => 'symfony-source', 'url' => self::SOURCE_EVIDENCE_URL, 'label' => 'Clock README'],
                ['kind' => 'php-docs', 'url' => 'https://www.php.net/manual/en/language.attributes.php', 'label' => 'Attributes'],
                ['kind' => 'project-source', 'url' => 'https://github.com/timoffmax/symfony-cert-trainer/blob/' . str_repeat('a1', 20) . '/src/Kernel.php#L5', 'label' => 'Kernel'],
            ],
            'checked' => '2026-12-08',
        ];

        foreach ($changes as $field => $value) {
            $result[$field] = $value;

            if (null === $value) {
                unset($result[$field]);
            }
        }

        return $result;
    }

    private function evidenceDocLinks(): DocLinkMap
    {
        return new DocLinkMap([self::DOCS_EVIDENCE_URL => new DocLinkEntry(self::DOCS_EVIDENCE_URL, DocLinkStatus::Ok, '2026-12-08')]);
    }

    /**
     * @param array<string, mixed> $entries
     */
    private function writeChecks(string $file, array $entries): void
    {
        file_put_contents($file, json_encode($entries, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function storedContentHash(Connection $connection, string $stableKey): string
    {
        return DbValue::toString($connection->fetchOne('SELECT content_hash FROM question WHERE stable_key = ?', [$stableKey]));
    }

    private function storedAnswerKey(Connection $connection, string $stableKey, int $index): string
    {
        $answers = json_decode(DbValue::toString($connection->fetchOne('SELECT answers FROM question WHERE stable_key = ?', [$stableKey])), associative: true);
        self::assertIsArray($answers);
        self::assertIsArray($answers[$index]);

        return DbValue::toString($answers[$index]['key']);
    }

    private function writeDocLinks(string $directory): void
    {
        $url = self::DOCS_EVIDENCE_URL;
        file_put_contents("{$directory}/doc-links.json", json_encode([$url => ['url' => $url, 'status' => 'ok', 'checked' => '2026-12-08']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }
}
