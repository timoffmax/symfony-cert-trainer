<?php

declare(strict_types=1);

namespace App\Repository;

use App\Doctrine\DbValue;
use App\Entity\Question;
use App\Entity\QuestionFix;
use App\Enum\Bank;
use App\Enum\FixFilter;
use App\Enum\FixStatus;
use App\Enum\Pack;
use App\Enum\Relevance;
use App\Enum\Track;
use App\Fix\QuestionFilter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * Loads Question rows.
 *
 * @extends ServiceEntityRepository<Question>
 */
final class QuestionRepository extends ServiceEntityRepository
{
    private const string ALIAS = 'q';

    private const string FIX_ALIAS = 'f';

    private const string FIX_JOIN = 'f.question = q';

    private const string NOT_RETIRED = 'q.retiredAt IS NULL';

    private const string ORDER_FIELD = self::ALIAS . '.id';

    private const string PARAM_EXCLUDED = 'excluded';

    private const string PARAM_TRACK_BANKS = 'trackBanks';

    private const string PARAM_SIMULATOR_TRACKS = 'simulatorTracks';

    private const string PARAM_SIMULATOR_RELEVANCES = 'simulatorRelevances';

    private const string PARAM_CERTIFICATIONY = 'certificationy';

    private const string PARAM_SEPARATOR = 'separator';

    private const string PARAM_CATEGORY_KEYS = 'categoryKeys';

    private const string PARAM_CERTIFICATIONY_RELEVANCES = 'certificationyRelevances';

    private const string NOT_EXCLUDED = 'f.id IS NULL OR f.status <> :' . self::PARAM_EXCLUDED;

    private const string SIMULATOR_PART = '(q.bank IN (:' . self::PARAM_TRACK_BANKS . ') AND q.track IN (:' . self::PARAM_SIMULATOR_TRACKS . ') AND q.relevance IN (:' . self::PARAM_SIMULATOR_RELEVANCES . '))';

    private const string CERTIFICATIONY_PART = '(q.bank = :' . self::PARAM_CERTIFICATIONY . ' AND CONCAT(q.track, :' . self::PARAM_SEPARATOR . ', q.category) IN (:' . self::PARAM_CATEGORY_KEYS . ') AND q.relevance IN (:' . self::PARAM_CERTIFICATIONY_RELEVANCES . '))';

    private const string PART_JOINER = ' OR ';

    public const string CATEGORY_KEY_SEPARATOR = ':';

    private const string COUNT_SELECT = 'COUNT(q.id)';

    private const string PARAM_BANK = 'bank';

    private const string PARAM_TOPIC = 'topic';

    private const string PARAM_RELEVANCE = 'relevance';

    private const string PARAM_FIX_STATUS = 'fixStatus';

    private const string PARAM_SEARCH = 'search';

    private const string PARAM_IDS = 'ids';

    private const string BY_IDS = 'q.id IN (:' . self::PARAM_IDS . ')';

    private const string BY_BANK = 'q.bank = :' . self::PARAM_BANK;

    private const string BY_TOPIC = 'q.examTopic = :' . self::PARAM_TOPIC;

    private const string BY_RELEVANCE = 'q.relevance = :' . self::PARAM_RELEVANCE;

    private const string WITHOUT_FIX = 'f.id IS NULL';

    private const string WITH_FIX = 'f.id IS NOT NULL';

    private const string BY_FIX_STATUS = 'f.status = :' . self::PARAM_FIX_STATUS;

    private const string WITH_STALE_FIX = 'f.id IS NOT NULL AND f.basedOnHash <> q.contentHash';

    private const string LIKE_ESCAPE = '!';

    /** The search escapes LIKE's wildcards with LIKE_ESCAPE, so that "%" and "_" match themselves. */
    private const string BY_SEARCH = '(q.text LIKE :' . self::PARAM_SEARCH . " ESCAPE '" . self::LIKE_ESCAPE . "' OR q.stableKey LIKE :" . self::PARAM_SEARCH . " ESCAPE '" . self::LIKE_ESCAPE . "')";

    private const string LIKE_ANY = '%';

    private const array LIKE_SPECIALS = ['!', '%', '_'];

    private const string CATEGORY_SQL = 'SELECT track, category, relevance, COUNT(*) AS total FROM question WHERE bank = :bank AND retired_at IS NULL GROUP BY track, category, relevance ORDER BY track DESC, category';

    /**
     * Binds the repository to its entity.
     *
     * @param ManagerRegistry $registry
     */
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Question::class);
    }

    /**
     * Returns every row of the pack's bank and tracks, retired ones included, keyed by stable key.
     *
     * @param Pack $pack
     *
     * @return array<string, Question>
     */
    public function findByPackKeyed(Pack $pack): array
    {
        $result = [];
        $tracks = $pack->tracks();
        $bank = $pack->bank();
        $questions = $this->findBy(['bank' => $bank, 'track' => $tracks]);

        foreach ($questions as $question) {
            $stableKey = $question->getStableKey();
            $result[$stableKey] = $question;
        }

        return $result;
    }

    /**
     * Returns the questions with the given stable keys, retired ones included, keyed by stable key.
     *
     * @param list<string> $stableKeys
     *
     * @return array<string, Question>
     */
    public function findByStableKeysKeyed(array $stableKeys): array
    {
        $result = [];
        $questions = [];

        if ([] !== $stableKeys) {
            $questions = $this->findBy(['stableKey' => $stableKeys]);
        }

        foreach ($questions as $question) {
            $stableKey = $question->getStableKey();
            $result[$stableKey] = $question;
        }

        return $result;
    }

    /**
     * Returns one page of the questions browser, by id.
     *
     * @param QuestionFilter $filter
     * @param int $pageSize
     *
     * @return list<Question>
     */
    public function findBrowserPage(QuestionFilter $filter, int $pageSize): array
    {
        $builder = $this->browserQuery($filter);
        $firstResult = ($filter->page - 1) * $pageSize;
        $builder->orderBy(self::ORDER_FIELD, SortDirection::Ascending);
        $builder->setFirstResult($firstResult);
        $builder->setMaxResults($pageSize);

        return $builder->getQuery()->getResult();
    }

    /**
     * Counts the questions the browser's filters match, on every page.
     *
     * @param QuestionFilter $filter
     *
     * @return int
     */
    public function countBrowser(QuestionFilter $filter): int
    {
        $builder = $this->browserQuery($filter);
        $builder->select(self::COUNT_SELECT);
        $count = $builder->getQuery()->getSingleScalarResult();

        return (int)$count;
    }

    /**
     * Returns the live questions a quiz may draw from, by id; an excluded question never comes back.
     *
     * @param list<Bank> $trackBanks the banks picked by track; none when empty
     * @param list<Track> $simulatorTracks the tracks of those banks; none when empty
     * @param list<Relevance> $simulatorRelevances
     * @param list<string> $categoryKeys certificationy "<track>:<category>" keys; none when empty
     * @param list<Relevance> $certificationyRelevances
     *
     * @return list<Question>
     */
    public function findPool(
        array $trackBanks,
        array $simulatorTracks,
        array $simulatorRelevances,
        array $categoryKeys,
        array $certificationyRelevances,
    ): array {
        $result = [];
        $parts = [];
        $builder = $this->createQueryBuilder(self::ALIAS);
        $builder->leftJoin(QuestionFix::class, self::FIX_ALIAS, Join::ON, self::FIX_JOIN);
        $builder->andWhere(self::NOT_RETIRED);
        $builder->andWhere(self::NOT_EXCLUDED);
        $builder->setParameter(self::PARAM_EXCLUDED, FixStatus::Excluded->value);
        $builder->orderBy(self::ORDER_FIELD, SortDirection::Ascending);

        if (([] !== $trackBanks) && ([] !== $simulatorTracks)) {
            $parts[] = self::SIMULATOR_PART;
            $bankValues = array_map(static fn (Bank $bank): string => $bank->value, $trackBanks);
            $trackValues = array_map(static fn (Track $track): string => $track->value, $simulatorTracks);
            $relevanceValues = array_map(static fn (Relevance $relevance): string => $relevance->value, $simulatorRelevances);
            $builder->setParameter(self::PARAM_TRACK_BANKS, $bankValues);
            $builder->setParameter(self::PARAM_SIMULATOR_TRACKS, $trackValues);
            $builder->setParameter(self::PARAM_SIMULATOR_RELEVANCES, $relevanceValues);
        }

        if ([] !== $categoryKeys) {
            $parts[] = self::CERTIFICATIONY_PART;
            $relevanceValues = array_map(static fn (Relevance $relevance): string => $relevance->value, $certificationyRelevances);
            $builder->setParameter(self::PARAM_CERTIFICATIONY, Bank::Certificationy->value);
            $builder->setParameter(self::PARAM_SEPARATOR, self::CATEGORY_KEY_SEPARATOR);
            $builder->setParameter(self::PARAM_CATEGORY_KEYS, $categoryKeys);
            $builder->setParameter(self::PARAM_CERTIFICATIONY_RELEVANCES, $relevanceValues);
        }

        if ([] !== $parts) {
            $condition = implode(self::PART_JOINER, $parts);
            $result = $builder->andWhere($condition)->getQuery()->getResult();
        }

        return $result;
    }

    /**
     * Returns the live questions with the given ids that a quiz may still ask (no excluded fix), keyed by id.
     *
     * @param list<int> $questionIds
     *
     * @return array<int, Question>
     */
    public function findAskableByIds(array $questionIds): array
    {
        $result = [];
        $questions = [];

        if ([] !== $questionIds) {
            $builder = $this->createQueryBuilder(self::ALIAS);
            $builder->leftJoin(QuestionFix::class, self::FIX_ALIAS, Join::ON, self::FIX_JOIN);
            $builder->andWhere(self::NOT_RETIRED);
            $builder->andWhere(self::NOT_EXCLUDED);
            $builder->andWhere(self::BY_IDS);
            $builder->setParameter(self::PARAM_EXCLUDED, FixStatus::Excluded->value);
            $builder->setParameter(self::PARAM_IDS, $questionIds);
            $builder->orderBy(self::ORDER_FIELD, SortDirection::Ascending);
            $questions = $builder->getQuery()->getResult();
        }

        foreach ($questions as $question) {
            $questionId = (int)$question->getId();
            $result[$questionId] = $question;
        }

        return $result;
    }

    /**
     * Returns each live certificationy category with its track, relevance and question count.
     *
     * @return list<array{track: string, category: string, relevance: string, total: int}>
     */
    public function findCertificationyCategories(): array
    {
        $result = [];
        $connection = $this->getEntityManager()->getConnection();
        $rows = $connection->fetchAllAssociative(self::CATEGORY_SQL, ['bank' => Bank::Certificationy->value]);

        foreach ($rows as $row) {
            $result[] = [
                'track' => DbValue::toString($row['track']),
                'category' => DbValue::toString($row['category']),
                'relevance' => DbValue::toString($row['relevance']),
                'total' => DbValue::toInt($row['total']),
            ];
        }

        return $result;
    }

    /**
     * Builds the browser's query over the questions and their fixes from the filters.
     *
     * @param QuestionFilter $filter
     *
     * @return QueryBuilder
     */
    private function browserQuery(QuestionFilter $filter): QueryBuilder
    {
        $result = $this->createQueryBuilder(self::ALIAS);
        $result->leftJoin(QuestionFix::class, self::FIX_ALIAS, Join::ON, self::FIX_JOIN);

        if (false === $filter->includesRetired) {
            $result->andWhere(self::NOT_RETIRED);
        }

        if (null !== $filter->bank) {
            $result->andWhere(self::BY_BANK)->setParameter(self::PARAM_BANK, $filter->bank->value);
        }

        if (null !== $filter->topic) {
            $result->andWhere(self::BY_TOPIC)->setParameter(self::PARAM_TOPIC, $filter->topic->value);
        }

        if (null !== $filter->relevance) {
            $result->andWhere(self::BY_RELEVANCE)->setParameter(self::PARAM_RELEVANCE, $filter->relevance->value);
        }

        if (null !== $filter->fix) {
            $this->filterByFix($result, $filter->fix);
        }

        if ('' !== $filter->search) {
            $pattern = $this->likePattern($filter->search);
            $result->andWhere(self::BY_SEARCH)->setParameter(self::PARAM_SEARCH, $pattern);
        }

        return $result;
    }

    /**
     * Adds the fix filter: no fix, any fix, one status, or a stale fix.
     *
     * @param QueryBuilder $builder
     * @param FixFilter $fix
     *
     * @return void
     */
    private function filterByFix(QueryBuilder $builder, FixFilter $fix): void
    {
        $status = $fix->status();
        $condition = match ($fix) {
            FixFilter::None => self::WITHOUT_FIX,
            FixFilter::Any => self::WITH_FIX,
            FixFilter::Stale => self::WITH_STALE_FIX,
            FixFilter::Disputed, FixFilter::Overridden, FixFilter::Excluded => self::BY_FIX_STATUS,
        };
        $builder->andWhere($condition);

        if (null !== $status) {
            $builder->setParameter(self::PARAM_FIX_STATUS, $status->value);
        }
    }

    /**
     * Returns the LIKE pattern that finds the search text anywhere, with its wildcards escaped.
     *
     * @param string $search
     *
     * @return string
     */
    private function likePattern(string $search): string
    {
        $escapes = array_map(static fn (string $special): string => self::LIKE_ESCAPE . $special, self::LIKE_SPECIALS);
        $escaped = str_replace(self::LIKE_SPECIALS, $escapes, $search);

        return self::LIKE_ANY . $escaped . self::LIKE_ANY;
    }
}
