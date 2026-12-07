<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AttemptItem;
use App\Entity\Question;
use SortDirection;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Loads AttemptItem rows.
 *
 * @extends ServiceEntityRepository<AttemptItem>
 */
final class AttemptItemRepository extends ServiceEntityRepository
{
    private const string ANSWERED_COUNT_SQL = 'SELECT COUNT(*) FROM attempt_item WHERE question_id = :questionId AND answered_at IS NOT NULL';

    private const string SEEN_SQL = 'SELECT DISTINCT question_id FROM attempt_item WHERE answered_at IS NOT NULL ORDER BY question_id';

    /**
     * Binds the repository to its entity.
     *
     * @param ManagerRegistry $registry
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AttemptItem::class);
    }

    /**
     * Returns the ids of every question that holds an answer in any attempt; a picked but unanswered item is unseen.
     *
     * @return list<int>
     */
    public function findSeenQuestionIds(): array
    {
        $connection = $this->getEntityManager()->getConnection();
        $ids = $connection->fetchFirstColumn(self::SEEN_SQL);

        return array_map('intval', $ids);
    }

    /**
     * Returns every item of the question, in all attempts, oldest first.
     *
     * @param Question $question
     *
     * @return list<AttemptItem>
     */
    public function findByQuestion(Question $question): array
    {
        return $this->findBy(['question' => $question], ['id' => SortDirection::Ascending]);
    }

    /**
     * Counts the items of the question that hold an answer.
     *
     * @param Question $question
     *
     * @return int
     */
    public function countAnsweredByQuestion(Question $question): int
    {
        $connection = $this->getEntityManager()->getConnection();
        $questionId = $question->getId();
        $count = $connection->fetchOne(self::ANSWERED_COUNT_SQL, ['questionId' => $questionId]);

        return (int)$count;
    }
}
