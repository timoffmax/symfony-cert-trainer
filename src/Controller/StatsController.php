<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Question;
use App\Entity\User;
use App\Enum\ExamTopic;
use App\Quiz\ActiveAttempt;
use App\Quiz\ExamRules;
use App\Quiz\QuizRunner;
use App\Quiz\QuizSetup;
use App\Repository\AttemptRepository;
use App\Stats\DrillRules;
use App\Stats\StatsBuilder;
use App\Stats\WeakQuestions;
use App\Stats\WeekGrouper;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * The read-only stats page and weak list of the signed-in user, and the POST that starts a drill over the user's weak
 * questions.
 */
final class StatsController extends AbstractController
{
    public const string ROUTE_STATS = 'app_stats';

    public const string ROUTE_WEAK = 'app_weak';

    public const string ROUTE_DRILL = 'app_drill';

    public const string CSRF_DRILL = 'drill-start';

    public const string FIELD_TOPIC = 'topic';

    public const string FIELD_LENGTH = 'length';

    private const string TEMPLATE_STATS = 'stats/index.html.twig';

    private const string TEMPLATE_WEAK = 'stats/weak.html.twig';

    private const string ANY_TOPIC = '';

    private const string DEFAULT_LENGTH_VALUE = '';

    /** One to three digits; the range check follows. */
    private const string LENGTH_PATTERN = '/^\d{1,3}$/';

    private const int FIRST_POSITION = 1;

    private const string POSITION = 'position';

    private const string MESSAGE_BAD_TOPIC = 'Pick an exam topic from the list.';

    private const string MESSAGE_BAD_LENGTH = 'The length must be a whole number from %d to %d.';

    private const string MESSAGE_NO_WEAK = 'There is no weak question to drill.';

    /**
     * Takes the stats services, the quiz runner and the session's attempt holder.
     *
     * @param StatsBuilder $statsBuilder
     * @param WeakQuestions $weakQuestions
     * @param WeekGrouper $weekGrouper
     * @param QuizRunner $quizRunner
     * @param ActiveAttempt $activeAttempt
     * @param AttemptRepository $attemptRepository
     * @param ClockInterface $clock
     */
    public function __construct(
        private readonly StatsBuilder $statsBuilder,
        private readonly WeakQuestions $weakQuestions,
        private readonly WeekGrouper $weekGrouper,
        private readonly QuizRunner $quizRunner,
        private readonly ActiveAttempt $activeAttempt,
        private readonly AttemptRepository $attemptRepository,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Shows the stats of the scored items of the user's closed attempts; it writes nothing.
     *
     * @param User $user
     *
     * @return Response
     */
    #[Route('/stats', name: self::ROUTE_STATS, methods: [Request::METHOD_GET])]
    public function stats(#[CurrentUser] User $user): Response
    {
        $report = $this->statsBuilder->build($user);
        $timezone = $this->weekGrouper->getTimezone();
        $timezoneName = $timezone->getName();

        return $this->render(
            self::TEMPLATE_STATS,
            [
                'report' => $report,
                'pass_mark' => ExamRules::PASS_MARK_PERCENT,
                'timezone' => $timezoneName,
                'recent_days' => StatsBuilder::RECENT_DAYS,
            ],
        );
    }

    /**
     * Lists the user's weak questions, optionally of one topic, with the drill form; it writes nothing.
     *
     * @param Request $request
     * @param User $user
     *
     * @return Response
     */
    #[Route('/weak', name: self::ROUTE_WEAK, methods: [Request::METHOD_GET])]
    public function weak(Request $request, #[CurrentUser] User $user): Response
    {
        $topicValue = $request->query->getString(self::FIELD_TOPIC);
        $topic = ExamTopic::tryFrom($topicValue);
        $weakQuestions = $this->weakQuestions->find($user, $topic);
        $openAttempt = $this->attemptRepository->findNewestActive($user);
        $now = $this->clock->now();
        $topics = ExamTopic::cases();

        return $this->render(
            self::TEMPLATE_WEAK,
            [
                'weak_questions' => $weakQuestions,
                'topic' => $topic,
                'topics' => $topics,
                'exit_streak' => DrillRules::DRILL_EXIT_STREAK,
                'default_length' => DrillRules::DEFAULT_DRILL_LENGTH,
                'min_length' => QuizSetup::MIN_LENGTH,
                'max_length' => QuizSetup::MAX_LENGTH,
                'open_attempt' => $openAttempt,
                'now' => $now,
            ],
        );
    }

    /**
     * Starts a training-style drill over the user's weak questions (an optional topic, 20 by default) and opens its
     * first question; it closes the user's open attempt first, as every start does.
     *
     * @param Request $request
     * @param User $user
     *
     * @return RedirectResponse
     */
    #[Route('/drill', name: self::ROUTE_DRILL, methods: [Request::METHOD_POST])]
    #[IsCsrfTokenValid(self::CSRF_DRILL)]
    public function drill(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $topicValue = $request->request->getString(self::FIELD_TOPIC);
        $topic = ExamTopic::tryFrom($topicValue);
        $isBadTopic = (self::ANY_TOPIC !== $topicValue) && (null === $topic);
        $lengthValue = $request->request->getString(self::FIELD_LENGTH);
        $length = $this->parseLength($lengthValue);
        $badLengthMessage = sprintf(self::MESSAGE_BAD_LENGTH, QuizSetup::MIN_LENGTH, QuizSetup::MAX_LENGTH);

        return match (true) {
            $isBadTopic => $this->refuseDrill(self::MESSAGE_BAD_TOPIC),
            (null === $length) => $this->refuseDrill($badLengthMessage),
            default => $this->startDrill($user, $topic, $length),
        };
    }

    /**
     * Returns the posted length, the default for an empty field, or null when it is not a whole number in range.
     *
     * @param string $lengthValue
     *
     * @return int|null
     */
    private function parseLength(string $lengthValue): ?int
    {
        $result = null;
        $trimmed = trim($lengthValue);
        $isNumber = (1 === preg_match(self::LENGTH_PATTERN, $trimmed));
        $length = (int)$trimmed;
        $isInRange = $isNumber && (QuizSetup::MIN_LENGTH <= $length) && (QuizSetup::MAX_LENGTH >= $length);

        if (self::DEFAULT_LENGTH_VALUE === $trimmed) {
            $result = DrillRules::DEFAULT_DRILL_LENGTH;
        }

        if ($isInRange) {
            $result = $length;
        }

        return $result;
    }

    /**
     * Refuses the drill with a message, without any write.
     *
     * @param string $message
     *
     * @return RedirectResponse
     */
    private function refuseDrill(string $message): RedirectResponse
    {
        $this->addFlash(QuizController::FLASH_ERROR, $message);

        return $this->redirectToRoute(self::ROUTE_WEAK);
    }

    /**
     * Starts the drill over the user's weak questions of the topic, or refuses it when there is none.
     *
     * @param User $user
     * @param ExamTopic|null $topic
     * @param int $length
     *
     * @return RedirectResponse
     */
    private function startDrill(User $user, ?ExamTopic $topic, int $length): RedirectResponse
    {
        $weakQuestions = $this->weakQuestions->find($user, $topic);
        $questions = [];

        foreach ($weakQuestions as $weakQuestion) {
            $questionId = (int)$weakQuestion->question->getId();
            $questions[$questionId] = $weakQuestion->question;
        }

        return match ([] === $questions) {
            true => $this->refuseDrill(self::MESSAGE_NO_WEAK),
            false => $this->openDrill($user, $questions, $length),
        };
    }

    /**
     * Starts the user's drill, makes it the session's attempt and opens its first question.
     *
     * @param User $user
     * @param array<int, Question> $questions
     * @param int $length
     *
     * @return RedirectResponse
     */
    private function openDrill(User $user, array $questions, int $length): RedirectResponse
    {
        $setup = QuizSetup::drill($length);
        $attempt = $this->quizRunner->startWith($user, $setup, $questions);
        $this->activeAttempt->remember($attempt);

        return $this->redirectToRoute(QuizController::ROUTE_QUESTION, [self::POSITION => self::FIRST_POSITION]);
    }
}
