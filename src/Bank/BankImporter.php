<?php

declare(strict_types=1);

namespace App\Bank;

use App\Entity\BankImport;
use App\Entity\Question;
use App\Enum\Pack;
use App\Fix\Regrader;
use App\Kernel;
use App\Repository\BankImportRepository;
use App\Repository\QuestionFixRepository;
use App\Repository\QuestionRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use UnexpectedValueException;

/**
 * Upserts one pack's questions by stable key in one transaction: inserts, updates, retires missing rows and revives
 * returning ones. It never deletes a question and never writes a question fix; a changed question with a fix is
 * regraded, so that a fix gone stale stops counting in past attempts too.
 */
final readonly class BankImporter
{
    /**
     * Takes the pack reader, the row builder, the entity manager, the repositories, the regrader and the clock.
     *
     * @param PackReader $packReader
     * @param QuestionBuilder $questionBuilder
     * @param EntityManagerInterface $entityManager
     * @param QuestionRepository $questionRepository
     * @param BankImportRepository $bankImportRepository
     * @param QuestionFixRepository $questionFixRepository
     * @param Regrader $regrader
     * @param ClockInterface $clock
     */
    public function __construct(
        private PackReader $packReader,
        private QuestionBuilder $questionBuilder,
        private EntityManagerInterface $entityManager,
        private QuestionRepository $questionRepository,
        private BankImportRepository $bankImportRepository,
        private QuestionFixRepository $questionFixRepository,
        private Regrader $regrader,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Imports the pack; with $ifChanged it skips a pack whose input hash matches the last import, and with $dryRun
     * it only counts the changes.
     *
     * @param Pack $pack
     * @param string $banksDirectory
     * @param bool $ifChanged
     * @param bool $dryRun
     *
     * @return ImportReport
     */
    public function import(Pack $pack, string $banksDirectory, bool $ifChanged, bool $dryRun): ImportReport
    {
        $contents = $this->packReader->read($pack, $banksDirectory);
        $isSkipped = ($ifChanged && $this->isAlreadyImported($contents));

        return match ($isSkipped) {
            true => $this->skippedReport($contents, $dryRun),
            false => $this->importContents($contents, $dryRun),
        };
    }

    /**
     * Tells whether the last written import of the pack had the same input hash.
     *
     * @param PackContents $contents
     *
     * @return bool
     */
    private function isAlreadyImported(PackContents $contents): bool
    {
        $latest = $this->bankImportRepository->findLatest($contents->pack);
        $latestHash = $latest?->getFilesHash();

        return ($contents->filesHash === $latestHash);
    }

    /**
     * Returns the report of a pack that "--if-changed" skipped.
     *
     * @param PackContents $contents
     * @param bool $dryRun
     *
     * @return ImportReport
     */
    private function skippedReport(PackContents $contents, bool $dryRun): ImportReport
    {
        $questionCount = count($contents->questions);

        return new ImportReport(
            $contents->pack,
            $contents->version,
            $contents->filesHash,
            $questionCount,
            insertedCount: 0,
            updatedCount: 0,
            retiredCount: 0,
            revivedCount: 0,
            unchangedCount: $questionCount,
            isSkipped: true,
            isDryRun: $dryRun,
        );
    }

    /**
     * Builds the rows, then counts the changes (dry run) or writes them with a bank_import row in one transaction.
     *
     * @param PackContents $contents
     * @param bool $dryRun
     *
     * @return ImportReport
     */
    private function importContents(PackContents $contents, bool $dryRun): ImportReport
    {
        $imported = $this->questionBuilder->build($contents);
        $result = null;

        if (true === $dryRun) {
            $changes = $this->changes($contents->pack, $imported);
            $result = $this->report($contents, $changes, isDryRun: true);
        }

        if (false === $dryRun) {
            $writeChanges = fn (): ImportReport => $this->write($contents, $imported);
            $result = $this->entityManager->wrapInTransaction($writeChanges);
        }

        return $result;
    }

    /**
     * Plans one change per imported row, plus a retirement for each live row the pack no longer holds.
     *
     * @param Pack $pack
     * @param list<ImportedQuestion> $imported
     *
     * @return list<QuestionChange>
     */
    private function changes(Pack $pack, array $imported): array
    {
        $result = [];
        $existing = $this->questionRepository->findByPackKeyed($pack);
        $importedKeys = [];

        foreach ($imported as $importedQuestion) {
            $stableKey = $importedQuestion->stableKey;
            $importedKeys[$stableKey] = true;
            $question = $existing[$stableKey] ?? null;
            $kind = $this->kind($importedQuestion, $question);
            $result[] = new QuestionChange($kind, $importedQuestion, $question);
        }

        foreach ($existing as $stableKey => $question) {
            $isGone = ((false === isset($importedKeys[$stableKey])) && (false === $question->isRetired()));

            if (true === $isGone) {
                $result[] = new QuestionChange(ChangeKind::Retire, imported: null, existing: $question);
            }
        }

        return $result;
    }

    /**
     * Decides what the import does with one imported row and its stored row, if any.
     *
     * @param ImportedQuestion $imported
     * @param Question|null $question
     *
     * @return ChangeKind
     */
    private function kind(ImportedQuestion $imported, ?Question $question): ChangeKind
    {
        return match (true) {
            (null === $question) => ChangeKind::Insert,
            $question->isRetired() => ChangeKind::Revive,
            $question->matchesImport($imported) => ChangeKind::Unchanged,
            default => ChangeKind::Update,
        };
    }

    /**
     * Counts the planned changes into the pack's report.
     *
     * @param PackContents $contents
     * @param list<QuestionChange> $changes
     * @param bool $isDryRun
     *
     * @return ImportReport
     */
    private function report(PackContents $contents, array $changes, bool $isDryRun): ImportReport
    {
        $counts = [];

        foreach ($changes as $change) {
            $kindName = $change->kind->name;
            $counts[$kindName] = ($counts[$kindName] ?? 0) + 1;
        }

        $questionCount = count($contents->questions);

        return new ImportReport(
            $contents->pack,
            $contents->version,
            $contents->filesHash,
            $questionCount,
            insertedCount: $counts[ChangeKind::Insert->name] ?? 0,
            updatedCount: $counts[ChangeKind::Update->name] ?? 0,
            retiredCount: $counts[ChangeKind::Retire->name] ?? 0,
            revivedCount: $counts[ChangeKind::Revive->name] ?? 0,
            unchangedCount: $counts[ChangeKind::Unchanged->name] ?? 0,
            isSkipped: false,
            isDryRun: $isDryRun,
        );
    }

    /**
     * Applies the planned changes and records the import; runs inside the transaction.
     *
     * @param PackContents $contents
     * @param list<ImportedQuestion> $imported
     *
     * @return ImportReport
     */
    private function write(PackContents $contents, array $imported): ImportReport
    {
        $now = $this->now();
        $changes = $this->changes($contents->pack, $imported);

        foreach ($changes as $change) {
            $this->apply($change, $now);
        }

        $this->regradeFixed($changes);
        $result = $this->report($contents, $changes, isDryRun: false);
        $bankImport = new BankImport($result, $now);
        $this->entityManager->persist($bankImport);

        return $result;
    }

    /**
     * Returns the current time in UTC.
     *
     * @return DateTimeImmutable
     */
    private function now(): DateTimeImmutable
    {
        $timeZone = new DateTimeZone(Kernel::TIME_ZONE);
        $now = $this->clock->now();

        return $now->setTimezone($timeZone);
    }

    /**
     * Writes one planned change to the entities.
     *
     * @param QuestionChange $change
     * @param DateTimeImmutable $now
     *
     * @return void
     */
    private function apply(QuestionChange $change, DateTimeImmutable $now): void
    {
        match ($change->kind) {
            ChangeKind::Insert => $this->insert($change),
            ChangeKind::Update => $this->update($change),
            ChangeKind::Revive => $this->revive($change),
            ChangeKind::Retire => $this->retire($change, $now),
            ChangeKind::Unchanged => null,
        };
    }

    /**
     * Persists a new row.
     *
     * @param QuestionChange $change
     *
     * @return void
     */
    private function insert(QuestionChange $change): void
    {
        $imported = $this->importedOf($change);
        $question = new Question($imported);
        $this->entityManager->persist($question);
    }

    /**
     * Copies the new values into the stored row.
     *
     * @param QuestionChange $change
     *
     * @return void
     */
    private function update(QuestionChange $change): void
    {
        $imported = $this->importedOf($change);
        $question = $this->questionOf($change);
        $question->applyImport($imported);
    }

    /**
     * Brings a retired row back with the new values.
     *
     * @param QuestionChange $change
     *
     * @return void
     */
    private function revive(QuestionChange $change): void
    {
        $imported = $this->importedOf($change);
        $question = $this->questionOf($change);
        $question->revive($imported);
    }

    /**
     * Retires a row the pack no longer holds.
     *
     * @param QuestionChange $change
     * @param DateTimeImmutable $now
     *
     * @return void
     */
    private function retire(QuestionChange $change, DateTimeImmutable $now): void
    {
        $question = $this->questionOf($change);
        $question->retire($now);
    }

    /**
     * Returns the imported values that an insert, update or revival needs.
     *
     * @param QuestionChange $change
     *
     * @return ImportedQuestion
     */
    private function importedOf(QuestionChange $change): ImportedQuestion
    {
        $result = $change->imported;

        if (null === $result) {
            throw new UnexpectedValueException('The change has no imported values.');
        }

        return $result;
    }

    /**
     * Returns the stored row that an update, revival or retirement needs.
     *
     * @param QuestionChange $change
     *
     * @return Question
     */
    private function questionOf(QuestionChange $change): Question
    {
        $result = $change->existing;

        if (null === $result) {
            throw new UnexpectedValueException('The change has no stored row.');
        }

        return $result;
    }

    /**
     * Regrades each updated or revived question that has a fix: its new content may make the fix stale (or current).
     *
     * @param list<QuestionChange> $changes
     *
     * @return void
     */
    private function regradeFixed(array $changes): void
    {
        $questionIds = [];

        foreach ($changes as $change) {
            $isContentChange = ((ChangeKind::Update === $change->kind) || (ChangeKind::Revive === $change->kind));

            if ($isContentChange && (null !== $change->existing)) {
                $questionIds[] = (int)$change->existing->getId();
            }
        }

        $fixes = $this->questionFixRepository->findByQuestionIds($questionIds);

        foreach ($fixes as $fix) {
            $question = $fix->getQuestion();
            $this->regrader->regrade($question, $fix);
        }
    }
}
