<?php

declare(strict_types=1);

namespace App\Controller;

use App\Check\CheckPresenter;
use App\Entity\Question;
use App\Entity\User;
use App\Enum\Bank;
use App\Enum\ExamTopic;
use App\Enum\FixFilter;
use App\Enum\FixStatus;
use App\Enum\Relevance;
use App\Fix\FixFormParser;
use App\Fix\FixSaver;
use App\Fix\QuestionFilter;
use App\Quiz\ExplanationFormatter;
use App\Repository\AttemptItemRepository;
use App\Repository\QuestionCheckRepository;
use App\Repository\QuestionFixRepository;
use App\Repository\QuestionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The shared fixes: the questions browser with its "Needs review" list, one question with its fix form, and the
 * fix save, which regrades every past answer of the question (of every user) at once, so only ROLE_ADMIN may save.
 */
final class QuestionController extends AbstractController
{
    public const string ROUTE_LIST = 'app_questions';

    public const string ROUTE_SHOW = 'app_question_show';

    public const string ROUTE_FIX = 'app_question_fix';

    public const string CSRF_FIX = 'question-fix';

    public const int PAGE_SIZE = 50;

    private const string ID = 'id';

    private const string ANSWER_KEY = 'key';

    private const string ANSWER_LABEL = 'label';

    private const string TEMPLATE_LIST = 'questions/index.html.twig';

    private const string TEMPLATE_SHOW = 'questions/show.html.twig';

    private const string FLASH_NOTICE = 'notice';

    private const string MESSAGE_SAVED = 'The fix was saved and every past answer of this question was graded again.';

    private const string MESSAGE_REMOVED = 'The fix was removed and every past answer of this question was graded again.';

    /**
     * Takes the repositories, the form parser, the fix saver, the explanation formatter and the check presenter.
     *
     * @param QuestionRepository $questionRepository
     * @param QuestionFixRepository $questionFixRepository
     * @param AttemptItemRepository $attemptItemRepository
     * @param QuestionCheckRepository $questionCheckRepository
     * @param FixFormParser $fixFormParser
     * @param FixSaver $fixSaver
     * @param ExplanationFormatter $explanationFormatter
     * @param CheckPresenter $checkPresenter
     */
    public function __construct(
        private readonly QuestionRepository $questionRepository,
        private readonly QuestionFixRepository $questionFixRepository,
        private readonly AttemptItemRepository $attemptItemRepository,
        private readonly QuestionCheckRepository $questionCheckRepository,
        private readonly FixFormParser $fixFormParser,
        private readonly FixSaver $fixSaver,
        private readonly ExplanationFormatter $explanationFormatter,
        private readonly CheckPresenter $checkPresenter,
    ) {
    }

    /**
     * Lists the questions the filters match, a page at a time, under the fixes that need the owner's review
     * (stale, or of a retired question).
     *
     * @param Request $request
     *
     * @return Response
     */
    #[Route('/questions', name: self::ROUTE_LIST, methods: [Request::METHOD_GET])]
    public function list(Request $request): Response
    {
        $requested = QuestionFilter::fromQuery($request->query);
        $total = $this->questionRepository->countBrowser($requested);
        $fullPages = (int)ceil($total / self::PAGE_SIZE);
        $pageCount = max(QuestionFilter::FIRST_PAGE, $fullPages);
        $page = min($requested->page, $pageCount);
        $filter = $requested->onPage($page);
        $questions = $this->questionRepository->findBrowserPage($filter, self::PAGE_SIZE);
        $questionIds = $this->idsOf($questions);
        $fixes = $this->questionFixRepository->findByQuestionIds($questionIds);
        $reviewFixes = $this->questionFixRepository->findNeedsReview();
        $banks = Bank::cases();
        $topics = ExamTopic::cases();
        $relevances = Relevance::cases();
        $fixFilters = FixFilter::cases();

        return $this->render(
            self::TEMPLATE_LIST,
            [
                'filter' => $filter,
                'questions' => $questions,
                'fixes' => $fixes,
                'review_fixes' => $reviewFixes,
                'total' => $total,
                'page_count' => $pageCount,
                'banks' => $banks,
                'topics' => $topics,
                'relevances' => $relevances,
                'fix_filters' => $fixFilters,
                'search_max_length' => QuestionFilter::SEARCH_MAX_LENGTH,
            ],
        );
    }

    /**
     * Shows one question with the bank's answers, its fix, the fix form and the user's past answer count.
     *
     * @param int $id
     * @param User $user
     *
     * @return Response
     */
    #[Route(
        '/questions/{id}',
        name: self::ROUTE_SHOW,
        requirements: [self::ID => Requirement::POSITIVE_INT],
        methods: [Request::METHOD_GET],
    )]
    public function show(int $id, #[CurrentUser] User $user): Response
    {
        $question = $this->findQuestion($id);
        $fix = $this->questionFixRepository->findOneBy(['question' => $question]);
        $values = $this->fixFormParser->defaults($question, $fix);

        return $this->renderQuestion($user, $question, $values, [], Response::HTTP_OK);
    }

    /**
     * Saves or removes the fix and regrades the question's past answers in the same transaction, or shows the form
     * again with its errors; any user without ROLE_ADMIN gets 403.
     *
     * @param Request $request
     * @param int $id
     * @param User $user
     *
     * @return Response
     */
    #[Route(
        '/questions/{id}/fix',
        name: self::ROUTE_FIX,
        requirements: [self::ID => Requirement::POSITIVE_INT],
        methods: [Request::METHOD_POST],
    )]
    #[IsGranted(User::ROLE_ADMIN)]
    #[IsCsrfTokenValid(self::CSRF_FIX)]
    public function saveFix(Request $request, int $id, #[CurrentUser] User $user): Response
    {
        $question = $this->findQuestion($id);
        $parsed = $this->fixFormParser->parse($request->request, $question);
        $input = $parsed->input;
        $result = $this->redirectToRoute(self::ROUTE_SHOW, [self::ID => $id]);

        if (null === $input) {
            $result = $this->renderQuestion($user, $question, $parsed->values, $parsed->errors, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (null !== $input) {
            $this->fixSaver->save($question, $input);
            $message = match (null === $input->status) {
                true => self::MESSAGE_REMOVED,
                false => self::MESSAGE_SAVED,
            };
            $this->addFlash(self::FLASH_NOTICE, $message);
        }

        return $result;
    }

    /**
     * Returns the ids of the questions.
     *
     * @param list<Question> $questions
     *
     * @return list<int>
     */
    private function idsOf(array $questions): array
    {
        $result = [];

        foreach ($questions as $question) {
            $result[] = (int)$question->getId();
        }

        return $result;
    }

    /**
     * Returns the question, or throws a 404.
     *
     * @param int $id
     *
     * @return Question
     */
    private function findQuestion(int $id): Question
    {
        $result = $this->questionRepository->find($id);

        if (null === $result) {
            throw $this->createNotFoundException();
        }

        return $result;
    }

    /**
     * Renders the question page with the form values and errors, and the user's past answer count.
     *
     * @param User $user
     * @param Question $question
     * @param array{status: string, correct_keys: list<string>, note: string, doc_url: string} $values
     * @param list<string> $errors
     * @param int $status
     *
     * @return Response
     */
    private function renderQuestion(User $user, Question $question, array $values, array $errors, int $status): Response
    {
        $fix = $this->questionFixRepository->findOneBy(['question' => $question]);
        $answeredCount = $this->attemptItemRepository->countAnsweredByQuestion($question, $user);
        $response = new Response(status: $status);
        $statuses = FixStatus::cases();
        $explanationText = $question->getExplanation();
        $explanation = $this->explanationFormatter->format($explanationText);
        $check = $this->questionCheckRepository->findOneByQuestion($question);
        $lettersByKey = $this->lettersByKey($question);
        $isAboutBankAnswers = (true === $fix?->replacesBankAnswers());
        $checkView = $this->checkPresenter->present($check, $lettersByKey, $isAboutBankAnswers);

        return $this->render(
            self::TEMPLATE_SHOW,
            [
                'question' => $question,
                'fix' => $fix,
                'explanation' => $explanation,
                'check' => $checkView,
                'values' => $values,
                'errors' => $errors,
                'answered_count' => $answeredCount,
                'statuses' => $statuses,
                'csrf_fix' => self::CSRF_FIX,
                'status_none' => FixFormParser::STATUS_NONE,
                'note_max_length' => FixFormParser::NOTE_MAX_LENGTH,
                'url_max_length' => Question::URL_LENGTH,
            ],
            $response,
        );
    }

    /**
     * Returns the bank letter of each answer by its key, as the question page shows them.
     *
     * @param Question $question
     *
     * @return array<string, string>
     */
    private function lettersByKey(Question $question): array
    {
        $answers = $question->getAnswers();

        return array_column($answers, self::ANSWER_LABEL, self::ANSWER_KEY);
    }
}
