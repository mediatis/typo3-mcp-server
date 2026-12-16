<?php

declare(strict_types=1);

namespace Hn\McpServer\Compatibility;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Configuration\Tca\TcaFactory;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\ReferenceIndex;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Core methods that are missing or have another signature in TYPO3 12.
 */
final class CoreApi
{
    public static function loadTca(): void
    {
        if (class_exists(TcaFactory::class)) {
            $GLOBALS['TCA'] = GeneralUtility::getContainer()->get(TcaFactory::class)->get();
            return;
        }
        if (empty($GLOBALS['TCA'])) {
            ExtensionManagementUtility::loadBaseTca();
        }
    }

    /**
     * Extensions for TYPO3 12 may allow their tables on pages in ext_tables.php. Core loads
     * it for every backend user, but after the point where the MCP endpoints answer.
     */
    public static function loadExtTables(): void
    {
        if (!class_exists(TcaFactory::class)) {
            Bootstrap::loadExtTables();
        }
    }

    /**
     * @param array $baseRecord Record with at least "uid" and "t3ver_oid"
     */
    public static function initializeRelationHandler(
        RelationHandler $relationHandler,
        string $table,
        array $config,
        array $baseRecord,
        ?string $currentValue
    ): void {
        if (method_exists($relationHandler, 'initializeForField')) {
            $relationHandler->initializeForField($table, $config, $baseRecord, $currentValue);
            return;
        }

        // MM relations belong to the version, all others to the live record
        $uid = (int)($baseRecord['uid'] ?? 0);
        $liveUid = (int)($baseRecord['t3ver_oid'] ?? 0);
        if (empty($config['MM']) && $liveUid > 0 && BackendUtility::isTableWorkspaceEnabled($table)) {
            $uid = $liveUid;
        }
        // type=file has "allowed" as well, but there it lists file extensions
        $relatedTables = ($config['type'] ?? '') === 'file'
            ? $config['foreign_table']
            : ($config['allowed'] ?? $config['foreign_table'] ?? '');

        $relationHandler->registerNonTableValues = (bool)($config['allowNonIdValues'] ?? false);
        $relationHandler->start((string)$currentValue, $relatedTables, $config['MM'] ?? '', $uid, $table, $config);
    }

    public static function updateReferenceIndex(string $table, int $uid, int $workspaceId): void
    {
        $referenceIndex = GeneralUtility::makeInstance(ReferenceIndex::class);
        if (method_exists($referenceIndex, 'setWorkspaceId')) {
            $referenceIndex->setWorkspaceId($workspaceId);
            $referenceIndex->updateRefIndexTable($table, $uid);
            return;
        }
        $referenceIndex->updateRefIndexTable($table, $uid, false, $workspaceId);
    }

    public static function resetOrderBy(QueryBuilder $queryBuilder): QueryBuilder
    {
        return method_exists($queryBuilder, 'resetOrderBy')
            ? $queryBuilder->resetOrderBy()
            : $queryBuilder->resetQueryPart('orderBy');
    }

    /**
     * The TYPO3 12 wrapper has no nullable parameter, the Doctrine query builder below does.
     */
    public static function removeLimit(QueryBuilder $queryBuilder): QueryBuilder
    {
        $queryBuilder->getConcreteQueryBuilder()->setFirstResult(0)->setMaxResults(null);
        return $queryBuilder;
    }
}
