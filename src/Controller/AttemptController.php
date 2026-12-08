<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Quiz\ExamRules;
use App\Quiz\ItemPresenter;
use App\Repository\AttemptRepository;
use App\Repository\QuestionCheckRepository;
use App\Repository\QuestionFixRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Read-only result pages of the signed-in user: the attempt list and the review of a closed attempt. An active
 * attempt has no review, so that its answers stay hidden until it ends; another user's attempt is not found.
 */
final class AttemptController extends AbstractController
{
    public const string ROUTE_LIST = 'app_attempts';

    public const string ROUTE_SHOW = 'app_attempt_show';

    public const string ID = 'id';

    private const string TEMPLATE_LIST = 'attempts/index.html.twig';

    private const string TEMPLATE_SHOW = 'attempts/show.html.twig';

    /**
     * Takes the repositories, the item presenter and the clock.
     *
     * @param AttemptRepository $attemptRepository
     * @param QuestionFixRepository $questionFixRepository
     * @param QuestionCheckRepository $questionCheckRepository
     * @param ItemPresenter $itemPresenter
     * @param ClockInterface $clock
     */
    public function __construct(
        private readonly AttemptRepository $attemptRepository,
        private readonly QuestionFixRepository $questionFixRepository,
        private readonly QuestionCheckRepository $questionCheckRepository,
        private readonly ItemPresenter $itemPresenter,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Lists the user's attempts, newest first; an open timed exam past its deadline shows as expired, not yet saved.
     *
     * @param User $user
     *
     * @return Response
     */
    #[Route('/attempts', name: self::ROUTE_LIST, methods: [Request::METHOD_GET])]
    public function list(#[CurrentUser] User $user): Response
    {
        $attempts = $this->attemptRepository->findNewestFirst($user);
        $now = $this->clock->now();

        return $this->render(self::TEMPLATE_LIST, ['attempts' => $attempts, 'now' => $now]);
    }

    /**
     * Shows a closed attempt of the user with every item, its verdict, the correct answers it was graded against and
     * the answer check.
     *
     * @param int $id
     * @param User $user
     *
     * @return Response
     */
    #[Route(
        '/attempts/{id}',
        name: self::ROUTE_SHOW,
        requirements: [self::ID => Requirement::POSITIVE_INT],
        methods: [Request::METHOD_GET],
    )]
    public function show(int $id, #[CurrentUser] User $user): Response
    {
        $attempt = $this->attemptRepository->findOwned($id, $user);
        $isReviewable = (null !== $attempt) && (false === $attempt->isActive());

        if (false === $isReviewable) {
            throw $this->createNotFoundException();
        }

        $questionIds = $attempt->getQuestionIds();
        $fixes = $this->questionFixRepository->findByQuestionIds($questionIds);
        $checks = $this->questionCheckRepository->findByQuestionIds($questionIds);
        $items = $attempt->getItems();
        $views = [];

        foreach ($items as $item) {
            $question = $item->getQuestion();
            $questionId = (int)$question->getId();
            $fix = $fixes[$questionId] ?? null;
            $check = $checks[$questionId] ?? null;
            $views[] = $this->itemPresenter->present($item, $fix, $check, revealsAnswers: true);
        }

        return $this->render(
            self::TEMPLATE_SHOW,
            [
                'attempt' => $attempt,
                'items' => $views,
                'pass_mark_percent' => ExamRules::PASS_MARK_PERCENT,
            ],
        );
    }
}
