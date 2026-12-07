<?php

declare(strict_types=1);

namespace App\Controller;

use App\Quiz\ExamRules;
use App\Quiz\ItemPresenter;
use App\Repository\AttemptRepository;
use App\Repository\QuestionFixRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Read-only result pages: the attempt list and the review of a closed attempt. An active attempt has no review, so
 * that its answers stay hidden until it ends.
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
     * @param ItemPresenter $itemPresenter
     * @param ClockInterface $clock
     */
    public function __construct(
        private readonly AttemptRepository $attemptRepository,
        private readonly QuestionFixRepository $questionFixRepository,
        private readonly ItemPresenter $itemPresenter,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Lists every attempt, newest first; an open timed exam past its deadline shows as expired, not yet saved.
     *
     * @return Response
     */
    #[Route('/attempts', name: self::ROUTE_LIST, methods: [Request::METHOD_GET])]
    public function list(): Response
    {
        $attempts = $this->attemptRepository->findNewestFirst();
        $now = $this->clock->now();

        return $this->render(self::TEMPLATE_LIST, ['attempts' => $attempts, 'now' => $now]);
    }

    /**
     * Shows a closed attempt with every item, its verdict and the correct answers it was graded against.
     *
     * @param int $id
     *
     * @return Response
     */
    #[Route(
        '/attempts/{id}',
        name: self::ROUTE_SHOW,
        requirements: [self::ID => Requirement::POSITIVE_INT],
        methods: [Request::METHOD_GET],
    )]
    public function show(int $id): Response
    {
        $attempt = $this->attemptRepository->find($id);
        $isReviewable = (null !== $attempt) && (false === $attempt->isActive());

        if (false === $isReviewable) {
            throw $this->createNotFoundException();
        }

        $questionIds = $attempt->getQuestionIds();
        $fixes = $this->questionFixRepository->findByQuestionIds($questionIds);
        $items = $attempt->getItems();
        $views = [];

        foreach ($items as $item) {
            $question = $item->getQuestion();
            $questionId = (int)$question->getId();
            $fix = $fixes[$questionId] ?? null;
            $views[] = $this->itemPresenter->present($item, $fix, revealsAnswers: true);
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
