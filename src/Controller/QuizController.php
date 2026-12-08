<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Attempt;
use App\Entity\AttemptItem;
use App\Entity\User;
use App\Enum\AttemptMode;
use App\Enum\AttemptScope;
use App\Quiz\ActiveAttempt;
use App\Quiz\CategoryOption;
use App\Quiz\EmptyPoolException;
use App\Quiz\ExamRules;
use App\Quiz\ItemPresenter;
use App\Quiz\QuizRunner;
use App\Quiz\QuizSetup;
use App\Quiz\QuizSetupOptions;
use App\Quiz\QuizSetupParser;
use App\Repository\AttemptRepository;
use App\Repository\QuestionCheckRepository;
use App\Repository\QuestionFixRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;

/**
 * Runs the quiz with Post/Redirect/Get: setup, questions, training feedback, finish, abandon, resume and the timed
 * exam's deadline. The active attempt always comes from the session or the database and belongs to the signed-in
 * user, never from the request.
 */
final class QuizController extends AbstractController
{
    public const string ROUTE_NEW = 'app_quiz_new';

    public const string ROUTE_START = 'app_quiz_start';

    public const string ROUTE_QUESTION = 'app_quiz_question';

    public const string ROUTE_ANSWER = 'app_quiz_answer';

    public const string ROUTE_FEEDBACK = 'app_quiz_feedback';

    public const string ROUTE_FINISH = 'app_quiz_finish';

    public const string ROUTE_ABANDON = 'app_quiz_abandon';

    public const string ROUTE_RESUME = 'app_quiz_resume';

    public const string ROUTE_SAVE_EXPIRED = 'app_quiz_save_expired';

    public const string CSRF_START = 'quiz-start';

    public const string CSRF_ANSWER = 'quiz-answer';

    public const string CSRF_FINISH = 'quiz-finish';

    public const string CSRF_ABANDON = 'quiz-abandon';

    public const string CSRF_RESUME = 'quiz-resume';

    public const string CSRF_SAVE_EXPIRED = 'quiz-save-expired';

    public const string FIELD_ANSWERS = 'answers';

    public const string FIELD_FLAGGED = 'flagged';

    public const string FIELD_GO = 'go';

    /** The attempt id the page showed; a check against the session's attempt, never a choice of the attempt. */
    public const string FIELD_ATTEMPT_ID = 'active_attempt_id';

    public const string GO_PREVIOUS = 'previous';

    public const string GO_NEXT = 'next';

    public const string GO_FINISH = 'finish';

    public const string FLASH_ERROR = 'error';

    public const string FLASH_NOTICE = 'notice';

    private const string POSITION = 'position';

    private const int FIRST_POSITION = 1;

    private const string TEMPLATE_NEW = 'quiz/new.html.twig';

    private const string TEMPLATE_QUESTION = 'quiz/question.html.twig';

    private const string TEMPLATE_FEEDBACK = 'quiz/feedback.html.twig';

    private const string TEMPLATE_EXPIRED = 'quiz/expired.html.twig';

    private const string MESSAGE_NO_ACTIVE = 'There is no active quiz. Start a new one.';

    private const string MESSAGE_PICK_ONE = 'Tick at least one answer.';

    private const string MESSAGE_ABANDONED = 'The quiz was abandoned; it does not count in the stats.';

    private const string MESSAGE_OTHER_ATTEMPT = 'This page belongs to a quiz that is no longer active; nothing was saved.';

    private const string MESSAGE_UNKNOWN_ANSWER = 'An answer key does not belong to this question.';

    private const string MESSAGE_LATE = 'Time ran out: this post came after the deadline and was not saved. The exam closed with the answers saved in time.';

    private const string MESSAGE_EXPIRED_SAVED = 'Time ran out: the exam closed with the answers saved in time.';

    private const string MESSAGE_ABANDON_EXPIRED = 'Time ran out before the abandon: the exam closed with the answers saved in time, and its result counts.';

    private const string MESSAGE_NOT_EXPIRED = 'The exam still has time left; nothing was saved.';

    /**
     * Takes the quiz services.
     *
     * @param ActiveAttempt $activeAttempt
     * @param QuizRunner $quizRunner
     * @param QuizSetupOptions $setupOptions
     * @param QuizSetupParser $setupParser
     * @param ItemPresenter $itemPresenter
     * @param AttemptRepository $attemptRepository
     * @param QuestionFixRepository $questionFixRepository
     * @param QuestionCheckRepository $questionCheckRepository
     * @param ClockInterface $clock
     */
    public function __construct(
        private readonly ActiveAttempt $activeAttempt,
        private readonly QuizRunner $quizRunner,
        private readonly QuizSetupOptions $setupOptions,
        private readonly QuizSetupParser $setupParser,
        private readonly ItemPresenter $itemPresenter,
        private readonly AttemptRepository $attemptRepository,
        private readonly QuestionFixRepository $questionFixRepository,
        private readonly QuestionCheckRepository $questionCheckRepository,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Renders the setup form with the setup of the user's newest training or exam run, else with the defaults.
     *
     * @param User $user
     *
     * @return Response
     */
    #[Route('/quiz/new', name: self::ROUTE_NEW, methods: [Request::METHOD_GET])]
    public function new(#[CurrentUser] User $user): Response
    {
        $categories = $this->setupOptions->categories();

        return $this->renderLastSetup($user, $categories, [], Response::HTTP_OK);
    }

    /**
     * Starts an attempt of the user from the posted setup, or shows the form again with its errors (a valid length that
     * is the setup's default shows as not picked); a timed exam that cannot start shows its error as GET /quiz/new does.
     *
     * @param Request $request
     * @param User $user
     *
     * @return Response
     */
    #[Route('/quiz', name: self::ROUTE_START, methods: [Request::METHOD_POST])]
    #[IsCsrfTokenValid(self::CSRF_START)]
    public function start(Request $request, #[CurrentUser] User $user): Response
    {
        $categories = $this->setupOptions->categories();
        $parsed = $this->setupParser->parse($request->request, $categories);
        $setup = $parsed->setup;
        $errors = $parsed->errors;
        $isTimedExam = (AttemptMode::TimedExam === $setup?->mode);
        $poolErrors = [];
        $attempt = null;

        if (null !== $setup) {
            try {
                $attempt = $this->quizRunner->start($user, $setup);
            } catch (EmptyPoolException $exception) {
                $poolErrors[] = $exception->getMessage();
            }
        }

        if (([] !== $poolErrors) && (false === $isTimedExam)) {
            $errors[QuizSetupParser::FIELD_SETUP] = $poolErrors;
        }

        if (null !== $attempt) {
            $this->activeAttempt->remember($attempt);
        }

        $values = $this->setupOptions->postedValues($parsed->values, $errors);

        return match (true) {
            (null !== $attempt) => $this->redirectToQuestion(self::FIRST_POSITION),
            $isTimedExam => $this->renderLastSetup($user, $categories, $poolErrors, Response::HTTP_UNPROCESSABLE_ENTITY),
            default => $this->renderSetup($user, $categories, $values, $errors, Response::HTTP_UNPROCESSABLE_ENTITY),
        };
    }

    /**
     * Shows one question of the active attempt; an answered training question goes to its feedback, and a timed exam
     * past its deadline shows the "time is up" page without any write.
     *
     * @param int $position
     * @param User $user
     *
     * @return Response
     */
    #[Route(
        '/quiz/q/{position}',
        name: self::ROUTE_QUESTION,
        requirements: [self::POSITION => Requirement::POSITIVE_INT],
        methods: [Request::METHOD_GET],
    )]
    public function question(int $position, #[CurrentUser] User $user): Response
    {
        $attempt = $this->activeAttempt->find($user);
        $item = $attempt?->findItem($position);
        $isExamRun = $this->isExamRun($attempt);
        $showsFeedback = (null !== $item) && (false === $isExamRun) && $item->isAnswered();
        $now = $this->clock->now();
        $isExpired = (null !== $attempt) && $attempt->isExpiredAt($now);

        return match (true) {
            (null === $attempt) => $this->redirectToRoute(self::ROUTE_NEW),
            $isExpired => $this->renderExpired($attempt),
            (null === $item) => throw $this->createNotFoundException(),
            $showsFeedback => $this->redirectToRoute(self::ROUTE_FEEDBACK, [self::POSITION => $position]),
            default => $this->renderQuestion($attempt, $item),
        };
    }

    /**
     * Stores the answer; training goes to the feedback, an exam to the chosen position or the finish. A post later
     * than the deadline plus the grace is refused and closes the timed exam with the answers saved in time.
     *
     * @param Request $request
     * @param int $position
     * @param User $user
     *
     * @return RedirectResponse
     */
    #[Route(
        '/quiz/q/{position}',
        name: self::ROUTE_ANSWER,
        requirements: [self::POSITION => Requirement::POSITIVE_INT],
        methods: [Request::METHOD_POST],
    )]
    #[IsCsrfTokenValid(self::CSRF_ANSWER)]
    public function answer(Request $request, int $position, #[CurrentUser] User $user): RedirectResponse
    {
        $attempt = $this->activeAttempt->find($user);
        $item = $attempt?->findItem($position);
        $isExamRun = $this->isExamRun($attempt);
        $isOtherAttempt = $this->postsOtherAttempt($request, $attempt);
        $now = $this->clock->now();
        $isLate = (null !== $attempt) && $attempt->isLateAt($now);

        return match (true) {
            (null === $attempt) => $this->redirectWithFlash(self::ROUTE_NEW, self::FLASH_ERROR, self::MESSAGE_NO_ACTIVE),
            $isOtherAttempt => $this->refuseOtherAttempt(),
            $isLate => $this->closeLate($attempt),
            (null === $item) => throw $this->createNotFoundException(),
            $isExamRun => $this->answerExam($request, $attempt, $item),
            default => $this->answerTraining($request, $item),
        };
    }

    /**
     * Shows the verdict, the correct answers, the help and the doc link of an answered training question.
     *
     * @param int $position
     * @param User $user
     *
     * @return Response
     */
    #[Route(
        '/quiz/q/{position}/feedback',
        name: self::ROUTE_FEEDBACK,
        requirements: [self::POSITION => Requirement::POSITIVE_INT],
        methods: [Request::METHOD_GET],
    )]
    public function feedback(int $position, #[CurrentUser] User $user): Response
    {
        $attempt = $this->activeAttempt->find($user);
        $item = $attempt?->findItem($position);
        $isExamRun = $this->isExamRun($attempt);
        $hidesFeedback = (null !== $item) && ($isExamRun || (false === $item->isAnswered()));

        return match (true) {
            (null === $attempt) => $this->redirectToRoute(self::ROUTE_NEW),
            (null === $item) => throw $this->createNotFoundException(),
            $hidesFeedback => $this->redirectToQuestion($position),
            default => $this->renderFeedback($attempt, $item),
        };
    }

    /**
     * Finishes the active attempt and opens its review; a form of another attempt changes nothing, and a late post
     * closes the timed exam as expired.
     *
     * @param Request $request
     * @param User $user
     *
     * @return RedirectResponse
     */
    #[Route('/quiz/finish', name: self::ROUTE_FINISH, methods: [Request::METHOD_POST])]
    #[IsCsrfTokenValid(self::CSRF_FINISH)]
    public function finish(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $attempt = $this->activeAttempt->find($user);
        $isOtherAttempt = $this->postsOtherAttempt($request, $attempt);
        $now = $this->clock->now();
        $isLate = (null !== $attempt) && $attempt->isLateAt($now);

        return match (true) {
            (null === $attempt) => $this->redirectWithFlash(DashboardController::ROUTE_DASHBOARD, self::FLASH_ERROR, self::MESSAGE_NO_ACTIVE),
            $isOtherAttempt => $this->refuseOtherAttempt(),
            $isLate => $this->closeLate($attempt),
            default => $this->finishAttempt($attempt),
        };
    }

    /**
     * Abandons the active attempt; a form of another attempt changes nothing. A timed exam past its deadline is not
     * abandoned: it closes as expired, so that its result stays.
     *
     * @param Request $request
     * @param User $user
     *
     * @return RedirectResponse
     */
    #[Route('/quiz/abandon', name: self::ROUTE_ABANDON, methods: [Request::METHOD_POST])]
    #[IsCsrfTokenValid(self::CSRF_ABANDON)]
    public function abandon(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $attempt = $this->activeAttempt->find($user);
        $isOtherAttempt = $this->postsOtherAttempt($request, $attempt);
        $now = $this->clock->now();
        $isExpired = (null !== $attempt) && $attempt->isExpiredAt($now);

        return match (true) {
            (null === $attempt) => $this->redirectWithFlash(DashboardController::ROUTE_DASHBOARD, self::FLASH_ERROR, self::MESSAGE_NO_ACTIVE),
            $isOtherAttempt => $this->refuseOtherAttempt(),
            $isExpired => $this->closeExpired($attempt, self::FLASH_NOTICE, self::MESSAGE_ABANDON_EXPIRED),
            default => $this->abandonAttempt($attempt),
        };
    }

    /**
     * Puts the user's open attempt back into this session (after a new login, for example) and opens its first open
     * question.
     *
     * @param User $user
     *
     * @return RedirectResponse
     */
    #[Route('/quiz/resume', name: self::ROUTE_RESUME, methods: [Request::METHOD_POST])]
    #[IsCsrfTokenValid(self::CSRF_RESUME)]
    public function resume(#[CurrentUser] User $user): RedirectResponse
    {
        $attempt = $this->attemptRepository->findNewestActive($user);
        $result = $this->redirectWithFlash(DashboardController::ROUTE_DASHBOARD, self::FLASH_ERROR, self::MESSAGE_NO_ACTIVE);

        if (null !== $attempt) {
            $this->activeAttempt->remember($attempt);
            $position = $attempt->firstOpenPosition();
            $result = $this->redirectToQuestion($position);
        }

        return $result;
    }

    /**
     * Saves the result of the open timed exam whose deadline has come (the tab closed before its timer posted).
     * The attempt is the user's newest open one; the posted id only has to match it.
     *
     * @param Request $request
     * @param User $user
     *
     * @return RedirectResponse
     */
    #[Route('/quiz/expired', name: self::ROUTE_SAVE_EXPIRED, methods: [Request::METHOD_POST])]
    #[IsCsrfTokenValid(self::CSRF_SAVE_EXPIRED)]
    public function saveExpired(Request $request, #[CurrentUser] User $user): RedirectResponse
    {
        $attempt = $this->attemptRepository->findNewestActive($user);
        $isOtherAttempt = $this->postsOtherAttempt($request, $attempt);
        $now = $this->clock->now();
        $isExpired = (null !== $attempt) && $attempt->isExpiredAt($now);

        return match (true) {
            (null === $attempt) => $this->redirectWithFlash(DashboardController::ROUTE_DASHBOARD, self::FLASH_ERROR, self::MESSAGE_NO_ACTIVE),
            $isOtherAttempt => $this->refuseOtherAttempt(),
            (false === $isExpired) => $this->redirectWithFlash(DashboardController::ROUTE_DASHBOARD, self::FLASH_ERROR, self::MESSAGE_NOT_EXPIRED),
            default => $this->closeExpired($attempt, self::FLASH_NOTICE, self::MESSAGE_EXPIRED_SAVED),
        };
    }

    /**
     * Renders the setup form with the setup of the user's newest training or exam run, else with the defaults.
     *
     * @param User $user
     * @param list<CategoryOption> $categories
     * @param list<string> $timedErrors the errors of the timed exam's own form
     * @param int $status
     *
     * @return Response
     */
    private function renderLastSetup(User $user, array $categories, array $timedErrors, int $status): Response
    {
        $lastAttempt = $this->attemptRepository->findNewestOfModes($user, QuizSetupOptions::MODES);
        $lastValues = null;

        if (null !== $lastAttempt) {
            $lastValues = $this->setupOptions->valuesOf($lastAttempt, $categories);
        }

        $values = $lastValues ?? $this->setupOptions->defaults($categories);
        $isLastSetup = (null !== $lastValues);

        return $this->renderSetup($user, $categories, $values, [], $status, isLastSetup: $isLastSetup, timedErrors: $timedErrors);
    }

    /**
     * Renders the setup form with the given values and errors, and the user's open attempt.
     *
     * @param User $user
     * @param list<CategoryOption> $categories
     * @param array{source: string, scope: string, mode: string, categories: list<string>, length: string} $values
     * @param array<string, list<string>> $errors
     * @param int $status
     * @param bool $isLastSetup the values are the user's last setup: the wizard opens at its summary
     * @param list<string> $timedErrors the errors of the timed exam's own form
     *
     * @return Response
     */
    private function renderSetup(
        User $user,
        array $categories,
        array $values,
        array $errors,
        int $status,
        bool $isLastSetup = false,
        array $timedErrors = [],
    ): Response {
        $openAttempt = $this->attemptRepository->findNewestActive($user);
        $now = $this->clock->now();
        $response = new Response(status: $status);
        $scopes = AttemptScope::cases();
        $longModes = $this->setupOptions->longDefaultModes();
        $longScopes = $this->setupOptions->longDefaultScopes();
        $firstStep = $this->setupOptions->firstStep($errors, $isLastSetup);
        $selectedLength = $this->setupOptions->selectedLength($values);
        $isLengthPicked = (QuizSetupOptions::DEFAULT_LENGTH_VALUE !== $values[QuizSetupParser::FIELD_LENGTH]);

        return $this->render(
            self::TEMPLATE_NEW,
            [
                'categories' => $categories,
                'values' => $values,
                'errors' => $errors,
                'timed_errors' => $timedErrors,
                'first_step' => $firstStep,
                'open_attempt' => $openAttempt,
                'now' => $now,
                'sources' => QuizSetupOptions::SOURCES,
                'scopes' => $scopes,
                'modes' => QuizSetupOptions::MODES,
                'exam_mode' => AttemptMode::Exam->value,
                'long_default_modes' => $longModes,
                'long_default_scopes' => $longScopes,
                'is_last_setup' => $isLastSetup,
                'length_presets' => QuizSetup::LENGTH_PRESETS,
                'selected_length' => $selectedLength,
                'is_length_picked' => $isLengthPicked,
                'default_length' => QuizSetup::DEFAULT_LENGTH,
                'default_long_length' => QuizSetup::DEFAULT_LONG_LENGTH,
                'timed_exam_length' => ExamRules::TIMED_EXAM_LENGTH,
                'timed_exam_minutes' => ExamRules::TIMED_EXAM_MINUTES,
            ],
            $response,
        );
    }

    /**
     * Redirects to a question of the active attempt.
     *
     * @param int $position
     *
     * @return RedirectResponse
     */
    private function redirectToQuestion(int $position): RedirectResponse
    {
        return $this->redirectToRoute(self::ROUTE_QUESTION, [self::POSITION => $position]);
    }

    /**
     * Tells whether the attempt hides its verdicts until the end; false without an attempt.
     *
     * @param Attempt|null $attempt
     *
     * @return bool
     */
    private function isExamRun(?Attempt $attempt): bool
    {
        $mode = $attempt?->getMode() ?? AttemptMode::Training;

        return $mode->isExamRun();
    }

    /**
     * Renders the page of a timed exam whose time is up, with its "Save expired result" form; it writes nothing.
     *
     * @param Attempt $attempt
     *
     * @return Response
     */
    private function renderExpired(Attempt $attempt): Response
    {
        return $this->render(self::TEMPLATE_EXPIRED, ['attempt' => $attempt]);
    }

    /**
     * Renders a question with its checkboxes and, in a timed exam, the time left; the page holds no correct key and
     * no answer count.
     *
     * @param Attempt $attempt
     * @param AttemptItem $item
     *
     * @return Response
     */
    private function renderQuestion(Attempt $attempt, AttemptItem $item): Response
    {
        $view = $this->itemPresenter->present($item, fix: null, check: null, revealsAnswers: false);
        $isExamRun = $this->isExamRun($attempt);
        $now = $this->clock->now();
        $secondsLeft = $attempt->secondsLeftAt($now);

        return $this->render(
            self::TEMPLATE_QUESTION,
            [
                'attempt' => $attempt,
                'item' => $view,
                'is_exam_run' => $isExamRun,
                'seconds_left' => $secondsLeft,
            ],
        );
    }

    /**
     * Adds a flash message and redirects.
     *
     * @param string $route
     * @param string $type
     * @param string $message
     *
     * @return RedirectResponse
     */
    private function redirectWithFlash(string $route, string $type, string $message): RedirectResponse
    {
        $this->addFlash($type, $message);

        return $this->redirectToRoute($route);
    }

    /**
     * Tells whether the posted form belongs to another attempt than the session's active one; false without one.
     *
     * @param Request $request
     * @param Attempt|null $attempt
     *
     * @return bool
     */
    private function postsOtherAttempt(Request $request, ?Attempt $attempt): bool
    {
        $result = false;

        if (null !== $attempt) {
            $postedId = $request->request->getString(self::FIELD_ATTEMPT_ID);
            $attemptId = $attempt->getId();
            $result = ("{$attemptId}" !== $postedId);
        }

        return $result;
    }

    /**
     * Refuses a form of an attempt that is no longer the active one, without any write.
     *
     * @return RedirectResponse
     */
    private function refuseOtherAttempt(): RedirectResponse
    {
        return $this->redirectWithFlash(DashboardController::ROUTE_DASHBOARD, self::FLASH_ERROR, self::MESSAGE_OTHER_ATTEMPT);
    }

    /**
     * Refuses a post that came too late, without its answer, and closes the timed exam as expired.
     *
     * @param Attempt $attempt
     *
     * @return RedirectResponse
     */
    private function closeLate(Attempt $attempt): RedirectResponse
    {
        return $this->closeExpired($attempt, self::FLASH_ERROR, self::MESSAGE_LATE);
    }

    /**
     * Closes the timed exam past its deadline with the answers saved in time, forgets it and opens its review.
     *
     * @param Attempt $attempt
     * @param string $flashType
     * @param string $message
     *
     * @return RedirectResponse
     */
    private function closeExpired(Attempt $attempt, string $flashType, string $message): RedirectResponse
    {
        $this->addFlash($flashType, $message);

        return $this->finishAttempt($attempt);
    }

    /**
     * Stores an exam answer (no ticked box clears it) and the flag, then moves as the pressed button says; a post in
     * the grace after the deadline closes the timed exam.
     *
     * @param Request $request
     * @param Attempt $attempt
     * @param AttemptItem $item
     *
     * @return RedirectResponse
     */
    private function answerExam(Request $request, Attempt $attempt, AttemptItem $item): RedirectResponse
    {
        $selectedKeys = $this->selectedKeys($request, $item);
        $storedKeys = match ($selectedKeys) {
            [] => null,
            default => $selectedKeys,
        };
        $isFlagged = $request->request->getBoolean(self::FIELD_FLAGGED);
        $this->quizRunner->answer($item, $storedKeys, $isFlagged);
        $go = $request->request->getString(self::FIELD_GO);
        $position = $item->getPosition();
        $previous = max(self::FIRST_POSITION, $position - 1);
        $length = $attempt->getLength();
        $next = min($length, $position + 1);
        $now = $this->clock->now();
        $isTimeUp = $attempt->isExpiredAt($now);

        return match (true) {
            $isTimeUp, (self::GO_FINISH === $go) => $this->finishAttempt($attempt),
            (self::GO_PREVIOUS === $go) => $this->redirectToQuestion($previous),
            (self::GO_NEXT === $go) => $this->redirectToQuestion($next),
            default => $this->redirectToQuestion($position),
        };
    }

    /**
     * Returns the ticked answer keys; a key that the item does not show is refused.
     *
     * @param Request $request
     * @param AttemptItem $item
     *
     * @return list<string>
     */
    private function selectedKeys(Request $request, AttemptItem $item): array
    {
        $posted = $request->request->all(self::FIELD_ANSWERS);
        $keys = array_values(array_filter($posted, 'is_string'));
        $answerOrder = $item->getAnswerOrder();
        $unknownKeys = array_diff($keys, $answerOrder);
        $isMalformed = (count($keys) !== count($posted));

        if ($isMalformed || ([] !== $unknownKeys)) {
            throw new BadRequestHttpException(self::MESSAGE_UNKNOWN_ANSWER);
        }

        return array_values(array_unique($keys));
    }

    /**
     * Grades the attempt, closes it, forgets it and opens its review.
     *
     * @param Attempt $attempt
     *
     * @return RedirectResponse
     */
    private function finishAttempt(Attempt $attempt): RedirectResponse
    {
        $this->quizRunner->finish($attempt);
        $this->activeAttempt->forget();
        $attemptId = $attempt->getId();

        return $this->redirectToRoute(AttemptController::ROUTE_SHOW, [AttemptController::ID => $attemptId]);
    }

    /**
     * Stores the first answer of a training question and opens its feedback; an answered question keeps its answer.
     *
     * @param Request $request
     * @param AttemptItem $item
     *
     * @return RedirectResponse
     */
    private function answerTraining(Request $request, AttemptItem $item): RedirectResponse
    {
        $selectedKeys = $this->selectedKeys($request, $item);
        $wasAnswered = $item->isAnswered();
        $position = $item->getPosition();

        if ((false === $wasAnswered) && ([] !== $selectedKeys)) {
            $this->quizRunner->answer($item, $selectedKeys, isFlagged: false);
        }

        if ((false === $wasAnswered) && ([] === $selectedKeys)) {
            $this->addFlash(self::FLASH_ERROR, self::MESSAGE_PICK_ONE);
        }

        $isAnswered = $item->isAnswered();

        return match ($isAnswered) {
            true => $this->redirectToRoute(self::ROUTE_FEEDBACK, [self::POSITION => $position]),
            false => $this->redirectToQuestion($position),
        };
    }

    /**
     * Renders the feedback of an answered training question.
     *
     * @param Attempt $attempt
     * @param AttemptItem $item
     *
     * @return Response
     */
    private function renderFeedback(Attempt $attempt, AttemptItem $item): Response
    {
        $question = $item->getQuestion();
        $questionId = (int)$question->getId();
        $fixes = $this->questionFixRepository->findByQuestionIds([$questionId]);
        $fix = $fixes[$questionId] ?? null;
        $check = $this->questionCheckRepository->findOneByQuestion($question);
        $view = $this->itemPresenter->present($item, $fix, $check, revealsAnswers: true);
        $position = $item->getPosition();
        $isLast = ($attempt->getLength() === $position);

        return $this->render(
            self::TEMPLATE_FEEDBACK,
            [
                'attempt' => $attempt,
                'item' => $view,
                'is_last' => $isLast,
                'next_position' => $position + 1,
            ],
        );
    }

    /**
     * Abandons the attempt, forgets it and returns to the dashboard.
     *
     * @param Attempt $attempt
     *
     * @return RedirectResponse
     */
    private function abandonAttempt(Attempt $attempt): RedirectResponse
    {
        $this->quizRunner->abandon($attempt);
        $this->activeAttempt->forget();

        return $this->redirectWithFlash(DashboardController::ROUTE_DASHBOARD, self::FLASH_NOTICE, self::MESSAGE_ABANDONED);
    }
}
