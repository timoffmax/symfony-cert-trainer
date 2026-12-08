<?php

declare(strict_types=1);

namespace App\Tests\Stats;

use App\Bank\ImportedQuestion;
use App\Entity\Question;
use App\Enum\AttemptMode;
use App\Enum\AttemptStatus;
use App\Enum\Bank;
use App\Enum\ExamTopic;
use App\Enum\FixStatus;
use App\Fix\FixInput;
use App\Fix\FixSaver;
use App\Fix\Regrader;
use App\Repository\QuestionFixRepository;
use App\Stats\Accuracy;
use App\Stats\ExamScore;
use App\Stats\GroupStats;
use App\Stats\StatsBuilder;
use App\Stats\StatsReport;
use App\Stats\TopicStats;
use App\Stats\WeakQuestion;
use App\Stats\WeakQuestions;
use App\Tests\AttemptFactoryTrait;
use App\Tests\MigratedDatabaseTrait;
use App\Tests\QuestionFactoryTrait;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class StatsBuilderTest extends KernelTestCase
{
    use AttemptFactoryTrait;
    use ClockSensitiveTrait;
    use MigratedDatabaseTrait;
    use QuestionFactoryTrait;

    private const string NOW = '2026-12-07 12:00:00';

    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $this->resetDatabase($kernel);
        self::mockTime(new DateTimeImmutable(self::NOW));
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testOnlyScoredItemsOfFinishedOrExpiredAttemptsCount(): void
    {
        $right = $this->question('right');
        $wrong = $this->question('wrong');
        $skipped = $this->question('skipped');
        $disputed = $this->question('disputed');
        $this->storeAttempt($this->entityManager, [[$right, ['right-a']], [$wrong, ['wrong-b']], [$skipped, null], [$disputed, ['disputed-a']]]);
        $this->storeAttempt($this->entityManager, [[$right, ['right-a']]], AttemptMode::Training, AttemptStatus::Expired);
        $this->storeAttempt($this->entityManager, [[$right, ['right-a']], [$wrong, ['wrong-a']]], AttemptMode::Training, AttemptStatus::Abandoned);
        $this->storeAttempt($this->entityManager, [[$right, ['right-a']], [$wrong, ['wrong-a']]], AttemptMode::Training, AttemptStatus::Active);
        self::getContainer()->get(FixSaver::class)->save($disputed, new FixInput(FixStatus::Disputed, [], null, null));

        $report = $this->build();

        $forms = $this->topic($report, ExamTopic::Forms);
        self::assertSame([4, 2], $this->totals($forms->allTime));
        self::assertSame([4, 2], $this->totals($report->overall));
        self::assertSame([[Bank::Simulator->label(), 4, 2]], $this->groupTotals($report->banks));
        self::assertSame([['Forms', 4, 2]], $this->groupTotals($report->banks[0]->children));
        self::assertSame([3, 2], [$forms->poolCount, $forms->seenCount]);
    }

    public function testStaleFixQuestionLeavesThePoolAndCountsInNoAccuracy(): void
    {
        $plain = $this->question('plain');
        $stale = $this->question('stale');
        $this->storeAttempt($this->entityManager, [[$plain, ['plain-a']], [$stale, ['stale-b']]]);
        self::getContainer()->get(FixSaver::class)->save($stale, new FixInput(FixStatus::Overridden, ['stale-b'], null, null));
        $fix = self::getContainer()->get(QuestionFixRepository::class)->findOneBy(['question' => $stale]);
        self::assertNotNull($fix);
        $stale->applyImport(new ImportedQuestion($stale->getStableKey(), Bank::Simulator, $stale->getTrack(), 'Forms', ExamTopic::Forms, $stale->getRelevance(), 'Edited question?', $stale->getAnswers(), shuffleAnswers: true, docPath: null, docUrl: null, help: null, contentHash: hash('sha256', 'edited')));
        $this->entityManager->flush();
        self::assertTrue($fix->isStale());
        self::getContainer()->get(Regrader::class)->regrade($stale, $fix);
        $this->entityManager->flush();

        $report = $this->build();

        $forms = $this->topic($report, ExamTopic::Forms);
        self::assertSame([1, 1], [$forms->poolCount, $forms->seenCount]);
        self::assertSame([1, 1], $this->totals($forms->allTime));
        self::assertSame([1, 1], $this->totals($forms->recent));
        self::assertSame([1, 1], $this->totals($report->overall));
        self::assertSame([[Bank::Simulator->label(), 1, 1]], $this->groupTotals($report->banks));
        self::assertSame([['Single answer', 1, 1]], $this->groupTotals($report->answerKinds));
    }

    public function testThirtyDayWindowsTrendAndLocalWeekCells(): void
    {
        $question = $this->question('q', topic: ExamTopic::Routing);
        $this->storeAttempt($this->entityManager, [[$question, ['q-b']]], AttemptMode::Training, at: new DateTimeImmutable('2026-10-20 10:00:00'));
        $this->storeAttempt($this->entityManager, [[$question, ['q-a']], [$this->question('r', topic: ExamTopic::Routing), ['r-b']]], AttemptMode::Training, at: new DateTimeImmutable('2026-11-20 10:00:00'));
        $this->storeAttempt($this->entityManager, [[$question, ['q-a']]], AttemptMode::Training, at: new DateTimeImmutable('2026-12-06 22:30:00'));

        $report = $this->build();

        $routing = $this->topic($report, ExamTopic::Routing);
        self::assertSame([4, 2], $this->totals($routing->allTime));
        self::assertSame([3, 2], $this->totals($routing->recent));
        self::assertSame([1, 0], $this->totals($routing->previous));
        self::assertSame(66, $routing->trend());
        self::assertCount(StatsBuilder::GRID_WEEKS, $report->weeks);
        self::assertSame(['2026-W39', '2026-W50'], [$report->weeks[0], $report->weeks[StatsBuilder::GRID_WEEKS - 1]]);
        self::assertSame(['2026-W43', '2026-W47', '2026-W50'], array_keys($routing->weekCells));
        self::assertSame([1, 1], $this->totals($routing->weekCells['2026-W50']));
        self::assertNull($this->topic($report, ExamTopic::Forms)->trend());
    }

    public function testTimedExamScoresAndAnswerKinds(): void
    {
        $single = $this->question('single');
        $multi = $this->question('multi', [true, true, false, false]);
        $this->storeAttempt($this->entityManager, [[$single, ['single-a']], [$multi, ['multi-a']]], AttemptMode::TimedExam, at: new DateTimeImmutable('2026-12-01 10:00:00'));
        $this->storeAttempt($this->entityManager, [[$single, ['single-a']], [$multi, ['multi-a', 'multi-b']]], AttemptMode::TimedExam, AttemptStatus::Expired, new DateTimeImmutable('2026-12-02 10:00:00'));
        $this->storeAttempt($this->entityManager, [[$single, ['single-a']]], AttemptMode::TimedExam, AttemptStatus::Abandoned);
        $this->storeAttempt($this->entityManager, [[$multi, ['multi-a', 'multi-b']]], AttemptMode::Exam);

        $report = $this->build();

        $scores = array_map(static fn (ExamScore $score): array => [$score->finishedAt->format('Y-m-d'), $score->accuracy->percent()], $report->examScores);
        self::assertSame([['2026-12-01', 50], ['2026-12-02', 100]], $scores);
        self::assertSame([['Single answer', 2, 2], ['Multiple answers', 3, 2]], $this->groupTotals($report->answerKinds));
    }

    public function testWeakQuestionsUseOnlyScoredAnswersOfClosedAttemptsAndSkipExcludedOnes(): void
    {
        $weak = $this->question('weak', topic: ExamTopic::Twig);
        $recovered = $this->question('recovered');
        $abandonedOnly = $this->question('abandoned');
        $excluded = $this->question('excluded');
        $this->storeAttempt($this->entityManager, [[$weak, ['weak-b']], [$recovered, ['recovered-b']], [$excluded, ['excluded-b']]], at: new DateTimeImmutable('2026-12-01 10:00:00'));
        $this->storeAttempt($this->entityManager, [[$weak, ['weak-a']], [$recovered, ['recovered-a']]], AttemptMode::Drill, at: new DateTimeImmutable('2026-12-02 10:00:00'));
        $this->storeAttempt($this->entityManager, [[$recovered, ['recovered-a']]], AttemptMode::Drill, AttemptStatus::Expired, new DateTimeImmutable('2026-12-03 10:00:00'));
        $this->storeAttempt($this->entityManager, [[$weak, ['weak-a']]], AttemptMode::Drill, AttemptStatus::Active, new DateTimeImmutable('2026-12-04 10:00:00'));
        $this->storeAttempt($this->entityManager, [[$abandonedOnly, ['abandoned-b']]], AttemptMode::Training, AttemptStatus::Abandoned);
        self::getContainer()->get(FixSaver::class)->save($excluded, new FixInput(FixStatus::Excluded, [], null, null));
        $weakQuestions = self::getContainer()->get(WeakQuestions::class);

        $all = $weakQuestions->find($this->testUser($this->entityManager), null);

        self::assertSame(['weak'], $this->keys($all));
        self::assertSame(1, $all[0]->spot->rightStreak);
        self::assertSame('2026-12-01 10:00', $all[0]->lastWrongAt->format('Y-m-d H:i'));
        self::assertSame(['weak'], $this->keys($weakQuestions->find($this->testUser($this->entityManager), ExamTopic::Twig)));
        self::assertSame([], $weakQuestions->find($this->testUser($this->entityManager), ExamTopic::Forms));
    }

    public function testStatsAndWeakQuestionsCountOnlyTheUsersOwnAttempts(): void
    {
        $mine = $this->question('mine', topic: ExamTopic::Routing);
        $theirs = $this->question('theirs', topic: ExamTopic::Routing);
        $other = $this->testUser($this->entityManager, 'other');
        $this->storeAttempt($this->entityManager, [[$mine, ['mine-a']]], AttemptMode::TimedExam, at: new DateTimeImmutable('2026-12-01 10:00:00'));
        $this->storeAttempt($this->entityManager, [[$theirs, ['theirs-b']], [$mine, ['mine-b']]], AttemptMode::TimedExam, at: new DateTimeImmutable('2026-12-02 10:00:00'), user: $other);

        $report = $this->build();
        $routing = $this->topic($report, ExamTopic::Routing);

        self::assertSame([1, 1], $this->totals($report->overall));
        self::assertSame(1, $routing->seenCount);
        self::assertCount(1, $report->examScores);
        self::assertSame([], self::getContainer()->get(WeakQuestions::class)->find($this->testUser($this->entityManager), null));
        self::assertSame(['theirs', 'mine'], $this->keys(self::getContainer()->get(WeakQuestions::class)->find($other, null)));
    }

    public function testSkippedExamQuestionBecomesWeakAtItsAttemptsEnd(): void
    {
        $skipped = $this->question('skipped');
        $answered = $this->question('answered');
        $this->storeAttempt($this->entityManager, [[$skipped, null], [$answered, ['answered-a']]], AttemptMode::Exam, at: new DateTimeImmutable('2026-12-03 10:00:00'));

        $weak = self::getContainer()->get(WeakQuestions::class)->find($this->testUser($this->entityManager), null);

        self::assertSame(['skipped'], $this->keys($weak));
        self::assertSame('2026-12-03 10:00', $weak[0]->lastWrongAt->format('Y-m-d H:i'));
        self::assertSame([2, 1], $this->totals($this->build()->overall));
    }

    /**
     * @param list<bool> $correctFlags
     */
    private function question(string $key, array $correctFlags = [true, false, false, false], ExamTopic $topic = ExamTopic::Forms): Question
    {
        $question = $this->makeQuestion($key, $correctFlags, examTopic: $topic);
        $this->entityManager->persist($question);
        $this->entityManager->flush();

        return $question;
    }

    private function build(): StatsReport
    {
        return self::getContainer()->get(StatsBuilder::class)->build($this->testUser($this->entityManager));
    }

    private function topic(StatsReport $report, ExamTopic $topic): TopicStats
    {
        $rows = array_values(array_filter($report->topics, static fn (TopicStats $row): bool => $topic === $row->topic));
        self::assertCount(1, $rows);

        return $rows[0];
    }

    /**
     * @return array{int, int}
     */
    private function totals(Accuracy $accuracy): array
    {
        return [$accuracy->total, $accuracy->correct];
    }

    /**
     * @param list<GroupStats> $groups
     *
     * @return list<array{string, int, int}>
     */
    private function groupTotals(array $groups): array
    {
        return array_map(static fn (GroupStats $group): array => [$group->label, $group->accuracy->total, $group->accuracy->correct], $groups);
    }

    /**
     * @param list<WeakQuestion> $weakQuestions
     *
     * @return list<string>
     */
    private function keys(array $weakQuestions): array
    {
        return array_map(static fn (WeakQuestion $weak): string => substr($weak->question->getStableKey(), strlen('simulator:symfony:')), $weakQuestions);
    }
}
