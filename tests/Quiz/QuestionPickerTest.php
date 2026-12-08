<?php

declare(strict_types=1);

namespace App\Tests\Quiz;

use App\Enum\Bank;
use App\Enum\Track;
use App\Quiz\PickCandidate;
use App\Quiz\PickedQuestion;
use App\Quiz\PickRequest;
use App\Quiz\QuestionPicker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class QuestionPickerTest extends TestCase
{
    private const int SEED = 42;

    private QuestionPicker $picker;

    protected function setUp(): void
    {
        $this->picker = new QuestionPicker();
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function mixedLengths(): iterable
    {
        yield '10 questions' => [10, 1, 9];
        yield '20 questions' => [20, 3, 17];
        yield '75 questions' => [75, 10, 65];
    }

    #[DataProvider('mixedLengths')]
    public function testMixedRunTakesTheSfPracticePhpShare(int $length, int $phpCount, int $symfonyCount): void
    {
        $candidates = [...$this->candidates(1, 300, Track::Symfony), ...$this->candidates(1001, 100, Track::Php)];

        $picked = $this->picker->pick(new PickRequest($candidates, $length, isMixed: true, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        self::assertSame($phpCount, $this->picker->mixedPhpCount($length));
        self::assertCount($length, $picked);
        self::assertSame($phpCount, $this->countOnTrack($picked, $candidates, Track::Php));
        self::assertSame($symfonyCount, $this->countOnTrack($picked, $candidates, Track::Symfony));
    }

    public function testMixedRunFillsAShortTrackFromTheOther(): void
    {
        $candidates = [...$this->candidates(1, 100, Track::Symfony), ...$this->candidates(1001, 4, Track::Php)];

        $picked = $this->picker->pick(new PickRequest($candidates, 75, isMixed: true, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        self::assertCount(75, $picked);
        self::assertSame(4, $this->countOnTrack($picked, $candidates, Track::Php));
        self::assertSame(71, $this->countOnTrack($picked, $candidates, Track::Symfony));
    }

    public function testSameSeedGivesTheSamePickAndAnotherSeedAnother(): void
    {
        $candidates = $this->candidates(1, 200, Track::Symfony);

        $first = $this->picker->pick(new PickRequest($candidates, 20, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));
        $again = $this->picker->pick(new PickRequest(array_reverse($candidates), 20, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));
        $other = $this->picker->pick(new PickRequest($candidates, 20, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED + 1));

        self::assertEquals($first, $again);
        self::assertNotEquals($first, $other);
    }

    public function testPicksEachQuestionOnceAndNeverMoreThanThePool(): void
    {
        $candidates = $this->candidates(1, 7, Track::Symfony);

        $picked = $this->picker->pick(new PickRequest($candidates, 10, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        $ids = $this->ids($picked);
        sort($ids);
        self::assertSame([1, 2, 3, 4, 5, 6, 7], $ids);
    }

    public function testBothBanksDropTheCertificationyCopyOfASimulatorText(): void
    {
        $candidates = [
            new PickCandidate(1, 'key-1', Bank::Simulator, Track::Symfony, 'what is a bundle?', ['s-a', 's-b'], shuffleAnswers: true),
            new PickCandidate(2, 'key-2', Bank::Certificationy, Track::Symfony, 'what is a bundle?', ['c-a', 'c-b'], shuffleAnswers: true),
            new PickCandidate(3, 'key-3', Bank::Certificationy, Track::Symfony, 'what is a route?', ['r-a', 'r-b'], shuffleAnswers: true),
        ];

        $picked = $this->picker->pick(new PickRequest($candidates, 10, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        $ids = $this->ids($picked);
        sort($ids);
        self::assertSame([1, 3], $ids);
    }

    public function testAllBanksDropTheCertificationyCopyOfANewerBankText(): void
    {
        $candidates = [
            new PickCandidate(1, 'key-1', Bank::Certificationy, Track::Symfony, 'what is a bundle?', ['c-a', 'c-b'], shuffleAnswers: true),
            new PickCandidate(2, 'key-2', Bank::Manonlamarre, Track::Symfony, 'what is a bundle?', ['m-a', 'm-b'], shuffleAnswers: true),
            new PickCandidate(3, 'key-3', Bank::Certificationy, Track::Php, 'what is a trait?', ['t-a', 't-b'], shuffleAnswers: true),
            new PickCandidate(4, 'key-4', Bank::Private, Track::Php, 'what is a trait?', ['p-a', 'p-b'], shuffleAnswers: true),
        ];

        $picked = $this->picker->pick(new PickRequest($candidates, 10, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        $ids = $this->ids($picked);
        sort($ids);
        self::assertSame([2, 4], $ids);
    }

    public function testATextOfSeveralTrackPickedBanksIsKeptOnlyInTheFirstBankOfPackOrder(): void
    {
        $candidates = [
            new PickCandidate(1, 'key-1', Bank::Private, Track::Symfony, 'what is a bundle?', ['p-a', 'p-b'], shuffleAnswers: true),
            new PickCandidate(2, 'key-2', Bank::Manonlamarre, Track::Symfony, 'what is a bundle?', ['m-a', 'm-b'], shuffleAnswers: true),
            new PickCandidate(3, 'key-3', Bank::Sf8, Track::Symfony, 'what is a bundle?', ['s-a', 's-b'], shuffleAnswers: true),
            new PickCandidate(4, 'key-4', Bank::Certificationy, Track::Symfony, 'what is a bundle?', ['c-a', 'c-b'], shuffleAnswers: true),
            new PickCandidate(5, 'key-5', Bank::Private, Track::Php, 'what is a trait?', ['t-a', 't-b'], shuffleAnswers: true),
            new PickCandidate(6, 'key-6', Bank::CertTrainer, Track::Php, 'what is a trait?', ['u-a', 'u-b'], shuffleAnswers: true),
            new PickCandidate(7, 'key-7', Bank::Simulator, Track::Php, 'what is a closure?', ['v-a', 'v-b'], shuffleAnswers: true),
            new PickCandidate(8, 'key-8', Bank::Private, Track::Php, 'what is a closure?', ['w-a', 'w-b'], shuffleAnswers: true),
            new PickCandidate(9, 'key-9', Bank::Private, Track::Php, 'what is an enum?', ['x-a', 'x-b'], shuffleAnswers: true),
        ];

        $picked = $this->picker->pick(new PickRequest($candidates, 20, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));
        $reversed = $this->picker->pick(new PickRequest(array_reverse($candidates), 20, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        $ids = $this->ids($picked);
        sort($ids);
        self::assertSame([3, 6, 7, 9], $ids);
        self::assertEquals($picked, $reversed);
    }

    public function testSameTextInsideOneBankIsKept(): void
    {
        $candidates = [
            new PickCandidate(1, 'key-1', Bank::Certificationy, Track::Symfony, 'same?', ['a'], shuffleAnswers: true),
            new PickCandidate(2, 'key-2', Bank::Certificationy, Track::Symfony, 'same?', ['b'], shuffleAnswers: true),
        ];

        $picked = $this->picker->pick(new PickRequest($candidates, 10, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        self::assertCount(2, $picked);
    }

    public function testSameTextInsidePrivateBankKeepsOnlyTheCopyOfTheFirstFolder(): void
    {
        $candidates = [
            new PickCandidate(1, 'private:b-pack:q1', Bank::Private, Track::Symfony, 'same?', ['a'], shuffleAnswers: true),
            new PickCandidate(2, 'private:a-pack:q9', Bank::Private, Track::Symfony, 'same?', ['b'], shuffleAnswers: true),
            new PickCandidate(3, 'private:c-pack:q1', Bank::Private, Track::Symfony, 'same?', ['c'], shuffleAnswers: true),
            new PickCandidate(4, 'private:b-pack:q2', Bank::Private, Track::Symfony, 'other?', ['d'], shuffleAnswers: true),
        ];

        $picked = $this->picker->pick(new PickRequest($candidates, 10, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        $ids = $this->ids($picked);
        sort($ids);
        self::assertSame([2, 4], $ids);
    }

    public function testFolderOrderDecidesThePrivateCopyNotTheKeyBytes(): void
    {
        $candidates = [
            new PickCandidate(1, 'private:pack-2:q1', Bank::Private, Track::Symfony, 'same?', ['a'], shuffleAnswers: true),
            new PickCandidate(2, 'private:pack:q9', Bank::Private, Track::Symfony, 'same?', ['b'], shuffleAnswers: true),
        ];

        $picked = $this->picker->pick(new PickRequest($candidates, 10, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        self::assertSame([2], $this->ids($picked));
    }

    public function testKeptCopyCountsAsSeenWhenTheOwnerAnsweredTheDroppedCopy(): void
    {
        $candidates = [];
        $seen = [];

        foreach (range(1, 5) as $index) {
            $candidates[] = new PickCandidate($index, "private:b:q{$index}", Bank::Private, Track::Symfony, "text {$index}?", ['a'], shuffleAnswers: true);
            $candidates[] = new PickCandidate(10 + $index, "private:a:q{$index}", Bank::Private, Track::Symfony, "text {$index}?", ['b'], shuffleAnswers: true);
            $seen[] = $index;
        }

        $candidates[] = new PickCandidate(99, 'private:a:fresh', Bank::Private, Track::Symfony, 'fresh?', ['c'], shuffleAnswers: true);

        foreach ([1, 2, 3, 4, 5] as $seed) {
            $picked = $this->picker->pick(new PickRequest($candidates, 1, isMixed: false, prefersUnseen: true, seenQuestionIds: $seen, seed: $seed));
            self::assertSame([99], $this->ids($picked));
        }
    }

    public function testAnsweredRepeatInsideAPublicBankLeavesTheOtherRepeatUnseen(): void
    {
        $candidates = [
            new PickCandidate(7, 'sf8:a', Bank::Sf8, Track::Symfony, 'same?', ['a'], shuffleAnswers: true),
            new PickCandidate(8, 'sf8:b', Bank::Sf8, Track::Symfony, 'same?', ['b'], shuffleAnswers: true),
            ...$this->candidates(20, 5, Track::Symfony),
        ];

        foreach ([1, 2, 3, 4, 5] as $seed) {
            $picked = $this->picker->pick(new PickRequest($candidates, 6, isMixed: false, prefersUnseen: true, seenQuestionIds: [7], seed: $seed));
            self::assertContains(8, $this->ids($picked));
        }
    }

    public function testPrivateIdsInOneFolderAreComparedInNaturalOrder(): void
    {
        $candidates = [
            new PickCandidate(1, 'private:a:q10', Bank::Private, Track::Symfony, 'same?', ['a'], shuffleAnswers: true),
            new PickCandidate(2, 'private:a:q9', Bank::Private, Track::Symfony, 'same?', ['b'], shuffleAnswers: true),
        ];

        $picked = $this->picker->pick(new PickRequest($candidates, 10, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        self::assertSame([2], $this->ids($picked));
    }

    public function testPrivateIdsThatAreNaturallyEqualFallBackToByteOrder(): void
    {
        $candidates = [
            new PickCandidate(1, 'private:a:7', Bank::Private, Track::Symfony, 'same?', ['a'], shuffleAnswers: true),
            new PickCandidate(2, 'private:a:007', Bank::Private, Track::Symfony, 'same?', ['b'], shuffleAnswers: true),
        ];

        $picked = $this->picker->pick(new PickRequest($candidates, 10, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: self::SEED));

        self::assertSame([2], $this->ids($picked));
    }

    public function testExamRunTakesUnseenQuestionsFirst(): void
    {
        $candidates = $this->candidates(1, 30, Track::Symfony);
        $seen = range(1, 20);

        $picked = $this->picker->pick(new PickRequest($candidates, 10, isMixed: false, prefersUnseen: true, seenQuestionIds: $seen, seed: self::SEED));

        $ids = $this->ids($picked);
        sort($ids);
        self::assertSame(range(21, 30), $ids);
    }

    public function testUnseenFirstTopsUpWithSeenQuestions(): void
    {
        $candidates = $this->candidates(1, 30, Track::Symfony);
        $seen = range(1, 25);

        $picked = $this->picker->pick(new PickRequest($candidates, 10, isMixed: false, prefersUnseen: true, seenQuestionIds: $seen, seed: self::SEED));

        $ids = $this->ids($picked);
        self::assertCount(10, $ids);
        self::assertSame([], array_diff(range(26, 30), $ids));
    }

    public function testShufflesAnswersOnlyWhenTheQuestionAllowsIt(): void
    {
        $keys = ['k1', 'k2', 'k3', 'k4', 'k5', 'k6'];
        $fixed = new PickCandidate(1, 'key-1', Bank::Simulator, Track::Symfony, 'fixed', $keys, shuffleAnswers: false);
        $shuffledOnes = [];

        for ($seed = 1; $seed <= 5; ++$seed) {
            $picked = $this->picker->pick(new PickRequest([$fixed, new PickCandidate(2, 'key-2', Bank::Simulator, Track::Symfony, 'free', $keys, shuffleAnswers: true)], 2, isMixed: false, prefersUnseen: false, seenQuestionIds: [], seed: $seed));

            foreach ($picked as $pick) {
                if (1 === $pick->questionId) {
                    self::assertSame($keys, $pick->answerOrder);
                }

                if (2 === $pick->questionId) {
                    $sorted = $pick->answerOrder;
                    sort($sorted);
                    self::assertSame($keys, $sorted);
                    $shuffledOnes[] = $pick->answerOrder;
                }
            }
        }

        self::assertNotSame([$keys, $keys, $keys, $keys, $keys], $shuffledOnes);
    }

    /**
     * @return list<PickCandidate>
     */
    private function candidates(int $firstId, int $count, Track $track): array
    {
        $result = [];

        for ($id = $firstId; $id < $firstId + $count; ++$id) {
            $result[] = new PickCandidate($id, "key-{$id}", Bank::Simulator, $track, "question {$id}", ["{$id}-a", "{$id}-b", "{$id}-c"], shuffleAnswers: true);
        }

        return $result;
    }

    /**
     * @param list<PickedQuestion> $picked
     *
     * @return list<int>
     */
    private function ids(array $picked): array
    {
        return array_map(static fn (PickedQuestion $pick): int => $pick->questionId, $picked);
    }

    /**
     * @param list<PickedQuestion> $picked
     * @param list<PickCandidate> $candidates
     */
    private function countOnTrack(array $picked, array $candidates, Track $track): int
    {
        $tracks = [];

        foreach ($candidates as $candidate) {
            $tracks[$candidate->questionId] = $candidate->track;
        }

        $ids = $this->ids($picked);
        $onTrack = array_filter($ids, static fn (int $id): bool => $track === $tracks[$id]);

        return count($onTrack);
    }
}
