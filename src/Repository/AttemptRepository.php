<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Attempt;
use App\Enum\AttemptStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * Loads Attempt rows.
 *
 * @extends ServiceEntityRepository<Attempt>
 */
final class AttemptRepository extends ServiceEntityRepository
{
    /**
     * Binds the repository to its entity.
     *
     * @param ManagerRegistry $registry
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Attempt::class);
    }

    /**
     * Returns every active attempt; a start closes them all first.
     *
     * @return list<Attempt>
     */
    public function findActive(): array
    {
        // @phpstan-ignore argument.type (phpstan-doctrine's repository stub predates SortDirection, which the ORM's findBy/findOneBy accept)
        return $this->findBy(['status' => AttemptStatus::Active], ['id' => SortDirection::Ascending]);
    }

    /**
     * Returns the newest active attempt, or null when none is open.
     *
     * @return Attempt|null
     */
    public function findNewestActive(): ?Attempt
    {
        // @phpstan-ignore argument.type (phpstan-doctrine's repository stub predates SortDirection, which the ORM's findBy/findOneBy accept)
        return $this->findOneBy(['status' => AttemptStatus::Active], ['id' => SortDirection::Descending]);
    }

    /**
     * Returns every attempt, newest first.
     *
     * @return list<Attempt>
     */
    public function findNewestFirst(): array
    {
        // @phpstan-ignore argument.type (phpstan-doctrine's repository stub predates SortDirection, which the ORM's findBy/findOneBy accept)
        return $this->findBy([], ['id' => SortDirection::Descending]);
    }
}
