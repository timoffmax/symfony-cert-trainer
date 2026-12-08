<?php

declare(strict_types=1);

namespace App\Quiz;

use App\Enum\Bank;
use App\Enum\Pack;
use App\Enum\Track;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * Picks the questions of an attempt and shuffles their answers; pure and seeded, so one seed gives one pick.
 */
final readonly class QuestionPicker
{
    /** A mixed run takes this many PHP questions per MIXED_BASE_LENGTH questions. */
    public const int MIXED_PHP_SHARE = 10;

    public const int MIXED_BASE_LENGTH = 75;

    /**
     * Returns the picked questions in the order the attempt shows them; fewer when the pool is smaller.
     *
     * @param PickRequest $request
     *
     * @return list<PickedQuestion>
     */
    public function pick(PickRequest $request): array
    {
        $result = [];
        $engine = new Xoshiro256StarStar($request->seed);
        $randomizer = new Randomizer($engine);
        $candidates = $this->withoutCrossBankDuplicates($request->candidates);
        $seen = array_fill_keys($request->seenQuestionIds, value: true);

        $chosen = match ($request->isMixed) {
            true => $this->pickMixed($candidates, $request, $seen, $randomizer),
            false => $this->pickFrom($candidates, $request->length, $request->prefersUnseen, $seen, $randomizer),
        };

        $shuffled = $randomizer->shuffleArray($chosen);

        foreach ($shuffled as $candidate) {
            $result[] = $this->toPicked($candidate, $randomizer);
        }

        return $result;
    }

    /**
     * Returns how many PHP questions a mixed run of that length takes: round(n * 10 / 75).
     *
     * @param int $length
     *
     * @return int
     */
    public function mixedPhpCount(int $length): int
    {
        $share = ($length * self::MIXED_PHP_SHARE) / self::MIXED_BASE_LENGTH;

        return (int)round($share);
    }

    /**
     * Sorts the pool by id and keeps a normalised text only in the first bank of pack order that holds it; a
     * certificationy copy of a track-picked text goes, and repeats inside one bank stay.
     *
     * @param list<PickCandidate> $candidates
     *
     * @return list<PickCandidate>
     */
    private function withoutCrossBankDuplicates(array $candidates): array
    {
        $result = [];
        $sorted = $candidates;
        $byId = $this->compareIds(...);
        usort($sorted, $byId);
        $firstBanks = $this->firstTrackPickedBanks($sorted);

        foreach ($sorted as $candidate) {
            $firstBank = $firstBanks[$candidate->textKey] ?? null;
            $isKept = ((null === $firstBank) || ($firstBank === $candidate->bank));

            if ($isKept) {
                $result[] = $candidate;
            }
        }

        return $result;
    }

    /**
     * Returns, per normalised text, the earliest track-picked bank in pack order that holds it.
     *
     * @param list<PickCandidate> $candidates
     *
     * @return array<string, Bank>
     */
    private function firstTrackPickedBanks(array $candidates): array
    {
        $result = [];
        $packOrder = $this->bankPackOrder();

        foreach ($candidates as $candidate) {
            $known = $result[$candidate->textKey] ?? null;
            $isEarlier = ((null === $known) || ($packOrder[$candidate->bank->value] < $packOrder[$known->value]));

            if ($candidate->bank->isTrackPicked() && $isEarlier) {
                $result[$candidate->textKey] = $candidate->bank;
            }
        }

        return $result;
    }

    /**
     * Returns the position of each bank in the import order of the packs (Pack case order), keyed by bank value.
     *
     * @return array<string, int>
     */
    private function bankPackOrder(): array
    {
        $result = [];
        $packs = Pack::cases();

        foreach ($packs as $pack) {
            $bank = $pack->bank();
            $result[$bank->value] ??= count($result);
        }

        return $result;
    }

    /**
     * Orders two candidates by question id.
     *
     * @param PickCandidate $left
     * @param PickCandidate $right
     *
     * @return int
     */
    private function compareIds(PickCandidate $left, PickCandidate $right): int
    {
        return ($left->questionId <=> $right->questionId);
    }

    /**
     * Takes the PHP share from the PHP track and the rest from the Symfony track; a short track leaves its
     * places to the other one.
     *
     * @param list<PickCandidate> $candidates
     * @param PickRequest $request
     * @param array<int, true> $seen
     * @param Randomizer $randomizer
     *
     * @return list<PickCandidate>
     */
    private function pickMixed(array $candidates, PickRequest $request, array $seen, Randomizer $randomizer): array
    {
        $phpPool = $this->onTrack($candidates, Track::Php);
        $symfonyPool = $this->onTrack($candidates, Track::Symfony);
        $phpOrdered = $this->ordered($phpPool, $request->prefersUnseen, $seen, $randomizer);
        $symfonyOrdered = $this->ordered($symfonyPool, $request->prefersUnseen, $seen, $randomizer);
        $phpAvailable = count($phpOrdered);
        $symfonyAvailable = count($symfonyOrdered);
        $phpWanted = $this->mixedPhpCount($request->length);
        $phpFirstPass = min($phpWanted, $phpAvailable);
        $symfonyCount = min($request->length - $phpFirstPass, $symfonyAvailable);
        $phpCount = min($request->length - $symfonyCount, $phpAvailable);
        $phpChosen = array_slice($phpOrdered, 0, $phpCount);
        $symfonyChosen = array_slice($symfonyOrdered, 0, $symfonyCount);

        return array_merge($phpChosen, $symfonyChosen);
    }

    /**
     * Returns the candidates of one track.
     *
     * @param list<PickCandidate> $candidates
     * @param Track $track
     *
     * @return list<PickCandidate>
     */
    private function onTrack(array $candidates, Track $track): array
    {
        $result = [];

        foreach ($candidates as $candidate) {
            if ($track === $candidate->track) {
                $result[] = $candidate;
            }
        }

        return $result;
    }

    /**
     * Shuffles the pool; with unseen-first, the shuffled unseen questions come before the shuffled seen ones.
     *
     * @param list<PickCandidate> $candidates
     * @param bool $prefersUnseen
     * @param array<int, true> $seen
     * @param Randomizer $randomizer
     *
     * @return list<PickCandidate>
     */
    private function ordered(array $candidates, bool $prefersUnseen, array $seen, Randomizer $randomizer): array
    {
        return match ($prefersUnseen) {
            true => $this->unseenFirst($candidates, $seen, $randomizer),
            false => $randomizer->shuffleArray($candidates),
        };
    }

    /**
     * Shuffles the unseen and the seen questions apart and puts the unseen ones first.
     *
     * @param list<PickCandidate> $candidates
     * @param array<int, true> $seen
     * @param Randomizer $randomizer
     *
     * @return list<PickCandidate>
     */
    private function unseenFirst(array $candidates, array $seen, Randomizer $randomizer): array
    {
        $unseen = [];
        $alreadySeen = [];

        foreach ($candidates as $candidate) {
            if (isset($seen[$candidate->questionId])) {
                $alreadySeen[] = $candidate;
            }

            if (false === isset($seen[$candidate->questionId])) {
                $unseen[] = $candidate;
            }
        }

        $unseenShuffled = $randomizer->shuffleArray($unseen);
        $seenShuffled = $randomizer->shuffleArray($alreadySeen);

        return array_merge($unseenShuffled, $seenShuffled);
    }

    /**
     * Takes up to that many questions from the pool, unseen ones first when asked.
     *
     * @param list<PickCandidate> $candidates
     * @param int $count
     * @param bool $prefersUnseen
     * @param array<int, true> $seen
     * @param Randomizer $randomizer
     *
     * @return list<PickCandidate>
     */
    private function pickFrom(
        array $candidates,
        int $count,
        bool $prefersUnseen,
        array $seen,
        Randomizer $randomizer,
    ): array {
        $ordered = $this->ordered($candidates, $prefersUnseen, $seen, $randomizer);

        return array_slice($ordered, 0, $count);
    }

    /**
     * Fixes the shown answer order: shuffled, unless the bank keeps the source order for this question.
     *
     * @param PickCandidate $candidate
     * @param Randomizer $randomizer
     *
     * @return PickedQuestion
     */
    private function toPicked(PickCandidate $candidate, Randomizer $randomizer): PickedQuestion
    {
        $answerOrder = $candidate->answerKeys;

        if ($candidate->shuffleAnswers) {
            $answerOrder = $randomizer->shuffleArray($candidate->answerKeys);
        }

        return new PickedQuestion($candidate->questionId, $answerOrder);
    }
}
