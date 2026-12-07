<?php

declare(strict_types=1);

namespace App\Quiz;

use App\Entity\Attempt;
use App\Repository\AttemptRepository;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Keeps the id of the active attempt in the session; a request never names the attempt it changes.
 */
final readonly class ActiveAttempt
{
    private const string SESSION_KEY = 'quiz.active_attempt_id';

    /**
     * Takes the request stack for the session and the attempt repository.
     *
     * @param RequestStack $requestStack
     * @param AttemptRepository $attemptRepository
     */
    public function __construct(
        private RequestStack $requestStack,
        private AttemptRepository $attemptRepository,
    ) {
    }

    /**
     * Returns the session's attempt while it is still active, else null.
     *
     * @return Attempt|null
     */
    public function find(): ?Attempt
    {
        $result = null;
        $session = $this->requestStack->getSession();
        $attemptId = $session->get(self::SESSION_KEY);
        $attempt = null;

        if (is_int($attemptId)) {
            $attempt = $this->attemptRepository->find($attemptId);
        }

        if ((null !== $attempt) && $attempt->isActive()) {
            $result = $attempt;
        }

        return $result;
    }

    /**
     * Makes the attempt the session's active one.
     *
     * @param Attempt $attempt
     *
     * @return void
     */
    public function remember(Attempt $attempt): void
    {
        $session = $this->requestStack->getSession();
        $attemptId = $attempt->getId();
        $session->set(self::SESSION_KEY, $attemptId);
    }

    /**
     * Drops the session's active attempt.
     *
     * @return void
     */
    public function forget(): void
    {
        $session = $this->requestStack->getSession();
        $session->remove(self::SESSION_KEY);
    }
}
