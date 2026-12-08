<?php

declare(strict_types=1);

namespace App\Quiz;

use App\Bank\TextNormalizer;
use App\Entity\Question;
use App\Enum\Relevance;
use App\Repository\QuestionRepository;

/**
 * Loads the questions a setup may draw from: live, not excluded, and current only in exam runs.
 */
final readonly class QuestionPool
{
    /** Training runs keep the legacy questions of the banks picked by track; exam runs keep only current ones. */
    private const array TRAINING_SIMULATOR_RELEVANCES = [Relevance::Current, Relevance::Legacy];

    private const array EXAM_RELEVANCES = [Relevance::Current];

    /** In training, the ticked certificationy categories decide alone, outdated ones included. */
    private const array TRAINING_CERTIFICATIONY_RELEVANCES = [Relevance::Current, Relevance::Legacy, Relevance::Outdated];

    /**
     * Takes the repository and the normaliser that makes the duplicate-text keys.
     *
     * @param QuestionRepository $questionRepository
     * @param TextNormalizer $textNormalizer
     */
    public function __construct(
        private QuestionRepository $questionRepository,
        private TextNormalizer $textNormalizer,
    ) {
    }

    /**
     * Returns the pool's questions keyed by id.
     *
     * @param QuizSetup $setup
     *
     * @return array<int, Question>
     */
    public function questions(QuizSetup $setup): array
    {
        $result = [];
        $isExamRun = $setup->mode->isExamRun();
        $trackBanks = $setup->source->trackBanks();
        $simulatorTracks = $setup->scope?->tracks() ?? [];
        $simulatorRelevances = match ($isExamRun) {
            true => self::EXAM_RELEVANCES,
            false => self::TRAINING_SIMULATOR_RELEVANCES,
        };
        $certificationyRelevances = match ($isExamRun) {
            true => self::EXAM_RELEVANCES,
            false => self::TRAINING_CERTIFICATIONY_RELEVANCES,
        };
        $questions = $this->questionRepository->findPool(
            $trackBanks,
            $simulatorTracks,
            $simulatorRelevances,
            $setup->categoryKeys,
            $certificationyRelevances,
        );

        foreach ($questions as $question) {
            $questionId = (int)$question->getId();
            $result[$questionId] = $question;
        }

        return $result;
    }

    /**
     * Turns the pool's questions into picker candidates.
     *
     * @param array<int, Question> $questions
     *
     * @return list<PickCandidate>
     */
    public function candidates(array $questions): array
    {
        $result = [];

        foreach ($questions as $questionId => $question) {
            $stableKey = $question->getStableKey();
            $text = $question->getText();
            $textKey = $this->textNormalizer->normalize($text);
            $answers = $question->getAnswers();
            $answerKeys = array_column($answers, 'key');
            $bank = $question->getBank();
            $track = $question->getTrack();
            $shuffleAnswers = $question->isShuffleAnswers();
            $result[] = new PickCandidate($questionId, $stableKey, $bank, $track, $textKey, $answerKeys, $shuffleAnswers);
        }

        return $result;
    }
}
