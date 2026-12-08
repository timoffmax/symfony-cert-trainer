<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Quiz\ActiveAttempt;
use App\Quiz\ExamRules;
use App\Repository\AttemptRepository;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * The start page behind the login: the active quiz (continue, resume, abandon, or save an expired timed exam) and the
 * way to a new one.
 */
final class DashboardController extends AbstractController
{
    public const string ROUTE_DASHBOARD = 'app_dashboard';

    private const string TEMPLATE_DASHBOARD = 'dashboard/index.html.twig';

    /**
     * Takes the session's attempt holder, the attempt repository and the clock.
     *
     * @param ActiveAttempt $activeAttempt
     * @param AttemptRepository $attemptRepository
     * @param ClockInterface $clock
     */
    public function __construct(
        private readonly ActiveAttempt $activeAttempt,
        private readonly AttemptRepository $attemptRepository,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Renders the dashboard; an open attempt that this session does not hold gets a Resume button, and a timed exam
     * past its deadline a "Save expired result" button instead. Only the user's own attempts count. It writes nothing.
     *
     * @param User $user
     *
     * @return Response
     */
    #[Route('/', name: self::ROUTE_DASHBOARD, methods: [Request::METHOD_GET])]
    public function index(#[CurrentUser] User $user): Response
    {
        $sessionAttempt = $this->activeAttempt->find($user);
        $openAttempt = $this->attemptRepository->findNewestActive($user);
        $now = $this->clock->now();

        return $this->render(
            self::TEMPLATE_DASHBOARD,
            [
                'session_attempt' => $sessionAttempt,
                'open_attempt' => $openAttempt,
                'now' => $now,
                'timed_exam_length' => ExamRules::TIMED_EXAM_LENGTH,
                'timed_exam_minutes' => ExamRules::TIMED_EXAM_MINUTES,
            ],
        );
    }
}
