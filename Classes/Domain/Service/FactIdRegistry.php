<?php

declare(strict_types=1);

namespace CmsProvenance\ProvenanceFacts\Domain\Service;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Knows which fact ids are taken. Ids are unique across the installation,
 * which is stricter than the per-site uniqueness the specification asks for
 * (Section 3.3); TYPO3 offers per-site uniqueness only for slug fields.
 */
final readonly class FactIdRegistry
{
    private const TABLE = 'tx_provenancefacts_fact';

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * Whether a fact other than $exceptUid, in any state, already uses the id.
     */
    public function isTaken(string $factId, int $exceptUid = 0): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $expr = $queryBuilder->expr();

        return (int)$queryBuilder
            ->count('uid')
            ->from(self::TABLE)
            ->where(
                $expr->eq('fact_id', $queryBuilder->createNamedParameter(self::normalize($factId))),
                $expr->eq('deleted', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)),
                $expr->neq('uid', $queryBuilder->createNamedParameter($exceptUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne() > 0;
    }

    /** The form the TCA eval "trim,lower" stores. */
    public static function normalize(string $factId): string
    {
        return strtolower(trim($factId));
    }
}
