<?php

declare(strict_types=1);

namespace CmsProvenance\ProvenanceFacts\Hook;

use CmsProvenance\ProvenanceFacts\Domain\Service\FactIdRegistry;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\SysLog\Action\Database as SystemLogDatabaseAction;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Refuses to save a fact whose id another fact already uses. Without this, the
 * TCA eval "unique" renames the id (revenue-2025 becomes revenue-20250), which
 * silently changes the Fact URI the editor chose and breaks links to it. The
 * editor sees an error message instead and keeps the form to pick another id.
 */
final readonly class RefuseTakenFactId
{
    private const TABLE = 'tx_provenancefacts_fact';

    public function __construct(
        private FactIdRegistry $factIdRegistry,
    ) {}

    public function processDatamap_beforeStart(DataHandler $dataHandler): void
    {
        foreach ($dataHandler->datamap[self::TABLE] ?? [] as $id => $fields) {
            if (!is_array($fields) || !isset($fields['fact_id']) || FactIdRegistry::normalize((string)$fields['fact_id']) === '') {
                continue;
            }
            $isUpdate = MathUtility::canBeInterpretedAsInteger($id);
            if (!$this->factIdRegistry->isTaken((string)$fields['fact_id'], $isUpdate ? (int)$id : 0)) {
                continue;
            }
            unset($dataHandler->datamap[self::TABLE][$id]);
            $dataHandler->log(
                self::TABLE,
                $isUpdate ? (int)$id : 0,
                $isUpdate ? SystemLogDatabaseAction::UPDATE : SystemLogDatabaseAction::INSERT,
                null,
                SystemLogErrorClassification::USER_ERROR,
                sprintf('The fact id "%s" is already used. Choose another one; the fact was not saved.', FactIdRegistry::normalize((string)$fields['fact_id']))
            );
        }
    }
}
