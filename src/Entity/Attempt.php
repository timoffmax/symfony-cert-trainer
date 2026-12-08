<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\AttemptMode;
use App\Enum\AttemptScope;
use App\Enum\AttemptSource;
use App\Enum\AttemptStatus;
use App\Quiz\ExamRules;
use App\Repository\AttemptRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;

/**
 * Stores one quiz run of one user: its setup, the picked questions and the totals of its scored items.
 */
#[ORM\Entity(repositoryClass: AttemptRepository::class)]
#[ORM\Table(name: 'attempt')]
#[ORM\Index(name: 'idx_attempt_status', columns: ['status'])]
#[ORM\Index(name: 'idx_attempt_finished_at', columns: ['finished_at'])]
#[ORM\Index(name: 'idx_attempt_user', columns: ['user_id'])]
class Attempt
{
    private const int PERCENT = 100;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column(length: Question::ENUM_LENGTH, enumType: AttemptMode::class)]
    private AttemptMode $mode;

    #[ORM\Column(length: Question::ENUM_LENGTH, enumType: AttemptSource::class)]
    private AttemptSource $source;

    #[ORM\Column(length: Question::ENUM_LENGTH, nullable: true, enumType: AttemptScope::class)]
    private ?AttemptScope $scope;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $categoryKeys;

    #[ORM\Column]
    private int $length;

    /** @var list<int> */
    #[ORM\Column(type: Types::JSON)]
    private array $questionIds;

    #[ORM\Column]
    private int $seed;

    #[ORM\Column(length: Question::ENUM_LENGTH, enumType: AttemptStatus::class)]
    private AttemptStatus $status = AttemptStatus::Active;

    #[ORM\Column]
    private DateTimeImmutable $startedAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $deadlineAt;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    #[ORM\Column]
    private int $scoredCount = 0;

    #[ORM\Column]
    private int $correctCount = 0;

    /** @var Collection<int, AttemptItem> */
    #[ORM\OneToMany(targetEntity: AttemptItem::class, mappedBy: 'attempt', cascade: ['persist'])]
    #[ORM\OrderBy(['position' => SortDirection::Ascending])]
    private Collection $items;

    /**
     * Creates an active attempt of the user with its setup and picked questions.
     *
     * @param User $user
     * @param AttemptMode $mode
     * @param AttemptSource $source
     * @param AttemptScope|null $scope
     * @param list<string> $categoryKeys
     * @param list<int> $questionIds
     * @param int $seed
     * @param DateTimeImmutable $startedAt
     * @param DateTimeImmutable|null $deadlineAt
     */
    public function __construct(
        User $user,
        AttemptMode $mode,
        AttemptSource $source,
        ?AttemptScope $scope,
        array $categoryKeys,
        array $questionIds,
        int $seed,
        DateTimeImmutable $startedAt,
        ?DateTimeImmutable $deadlineAt,
    ) {
        $this->user = $user;
        $this->mode = $mode;
        $this->source = $source;
        $this->scope = $scope;
        $this->categoryKeys = $categoryKeys;
        $this->questionIds = $questionIds;
        $this->length = count($questionIds);
        $this->seed = $seed;
        $this->startedAt = $startedAt;
        $this->deadlineAt = $deadlineAt;
        $this->items = new ArrayCollection();
    }

    /**
     * Adds an item to the collection; the AttemptItem constructor calls it.
     *
     * @param AttemptItem $item
     *
     * @return void
     */
    public function addItem(AttemptItem $item): void
    {
        $this->items->add($item);
    }

    /**
     * Closes the attempt with its final status.
     *
     * @param AttemptStatus $status
     * @param DateTimeImmutable $now
     *
     * @return void
     */
    public function close(AttemptStatus $status, DateTimeImmutable $now): void
    {
        $this->status = $status;
        $this->finishedAt = $now;
    }

    /**
     * Stores the totals of the scored items, as the scorer or the regrader counts them.
     *
     * @param int $scoredCount
     * @param int $correctCount
     *
     * @return void
     */
    public function setTotals(int $scoredCount, int $correctCount): void
    {
        $this->scoredCount = $scoredCount;
        $this->correctCount = $correctCount;
    }

    /**
     * Counts the scored items and the correct ones among them, then stores both totals.
     *
     * @return void
     */
    public function recountTotals(): void
    {
        $scoredCount = 0;
        $correctCount = 0;

        foreach ($this->items as $item) {
            $isScored = $item->wasScored();
            $isCorrectScore = $isScored && (true === $item->isCorrect());
            $scoredCount += (int)$isScored;
            $correctCount += (int)$isCorrectScore;
        }

        $this->setTotals($scoredCount, $correctCount);
    }

    /**
     * Returns the item at the 1-based position, or null when the attempt has no such position.
     *
     * @param int $position
     *
     * @return AttemptItem|null
     */
    public function findItem(int $position): ?AttemptItem
    {
        $result = null;

        foreach ($this->items as $item) {
            if ($position === $item->getPosition()) {
                $result = $item;
            }
        }

        return $result;
    }

    /**
     * Returns the position of the first unanswered item, or the last position when every item has an answer.
     *
     * @return int
     */
    public function firstOpenPosition(): int
    {
        $result = $this->length;
        $hasOpen = false;

        foreach ($this->items as $item) {
            $isFirstOpen = (false === $hasOpen) && (false === $item->isAnswered());

            if ($isFirstOpen) {
                $result = $item->getPosition();
                $hasOpen = true;
            }
        }

        return $result;
    }

    /**
     * Tells whether the attempt is still open (not finished, expired or abandoned).
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return (AttemptStatus::Active === $this->status);
    }

    /**
     * Tells whether the attempt is still open although its deadline has come; pages derive it, nothing stores it.
     *
     * @param DateTimeImmutable $now
     *
     * @return bool
     */
    public function isExpiredAt(DateTimeImmutable $now): bool
    {
        $result = false;

        if ($this->isActive() && (null !== $this->deadlineAt)) {
            $result = ($now >= $this->deadlineAt);
        }

        return $result;
    }

    /**
     * Tells whether a post at this time comes later than the deadline plus the grace; such a post is refused.
     *
     * @param DateTimeImmutable $now
     *
     * @return bool
     */
    public function isLateAt(DateTimeImmutable $now): bool
    {
        $result = false;

        if (null !== $this->deadlineAt) {
            $graceSeconds = ExamRules::LATE_POST_GRACE_SECONDS;
            $grace = new DateInterval("PT{$graceSeconds}S");
            $lastPostAt = $this->deadlineAt->add($grace);
            $result = ($now > $lastPostAt);
        }

        return $result;
    }

    /**
     * Returns the whole seconds left until the deadline (0 once it has come), or null without a deadline.
     *
     * @param DateTimeImmutable $now
     *
     * @return int|null
     */
    public function secondsLeftAt(DateTimeImmutable $now): ?int
    {
        $result = null;

        if (null !== $this->deadlineAt) {
            $deadlineSeconds = $this->deadlineAt->getTimestamp();
            $nowSeconds = $now->getTimestamp();
            $result = max(0, $deadlineSeconds - $nowSeconds);
        }

        return $result;
    }

    /**
     * Tells whether its unanswered items count as wrong: an exam run that closed with grading (finished or expired).
     *
     * @return bool
     */
    public function countsUnansweredItems(): bool
    {
        $isGradedClose = match ($this->status) {
            AttemptStatus::Finished, AttemptStatus::Expired => true,
            AttemptStatus::Active, AttemptStatus::Abandoned => false,
        };

        return $isGradedClose && $this->mode->isExamRun();
    }

    /**
     * Returns the share of correct answers among the scored items, rounded down, or null when nothing was scored.
     *
     * @return int|null
     */
    public function getPercent(): ?int
    {
        $result = null;

        if (0 < $this->scoredCount) {
            $share = intdiv($this->correctCount * self::PERCENT, $this->scoredCount);
            $result = $share;
        }

        return $result;
    }

    /**
     * @return int|null
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * Returns the user who runs the attempt.
     *
     * @return User
     */
    public function getUser(): User
    {
        return $this->user;
    }

    /**
     * @return AttemptMode
     */
    public function getMode(): AttemptMode
    {
        return $this->mode;
    }

    /**
     * @return AttemptSource
     */
    public function getSource(): AttemptSource
    {
        return $this->source;
    }

    /**
     * @return AttemptScope|null
     */
    public function getScope(): ?AttemptScope
    {
        return $this->scope;
    }

    /**
     * @return list<string>
     */
    public function getCategoryKeys(): array
    {
        return $this->categoryKeys;
    }

    /**
     * @return int
     */
    public function getLength(): int
    {
        return $this->length;
    }

    /**
     * @return list<int>
     */
    public function getQuestionIds(): array
    {
        return $this->questionIds;
    }

    /**
     * @return int
     */
    public function getSeed(): int
    {
        return $this->seed;
    }

    /**
     * @return AttemptStatus
     */
    public function getStatus(): AttemptStatus
    {
        return $this->status;
    }

    /**
     * @return DateTimeImmutable
     */
    public function getStartedAt(): DateTimeImmutable
    {
        return $this->startedAt;
    }

    /**
     * @return DateTimeImmutable|null
     */
    public function getDeadlineAt(): ?DateTimeImmutable
    {
        return $this->deadlineAt;
    }

    /**
     * @return DateTimeImmutable|null
     */
    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    /**
     * @return int
     */
    public function getScoredCount(): int
    {
        return $this->scoredCount;
    }

    /**
     * @return int
     */
    public function getCorrectCount(): int
    {
        return $this->correctCount;
    }

    /**
     * @return Collection<int, AttemptItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }
}
