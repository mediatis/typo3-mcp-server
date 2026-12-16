<?php

declare(strict_types=1);

namespace Hn\McpServer\Compatibility;

use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Reads the fields of a table and its record types.
 *
 * Uses the TcaSchemaFactory of TYPO3 13+. TYPO3 12 has no schema API, so the same
 * result is built from $GLOBALS['TCA'] there.
 *
 * Field configurations are flattened like in the schema API: the keys of "config" are
 * on the top level, next to "label", "exclude" etc.
 */
final class TableSchema
{
    /**
     * Field types the schema API knows; it leaves out fields of any other type.
     */
    private const FIELD_TYPES = [
        'category', 'check', 'color', 'datetime', 'email', 'file', 'flex', 'folder', 'group',
        'imageManipulation', 'inline', 'input', 'json', 'language', 'link', 'none', 'number',
        'passthrough', 'password', 'radio', 'select', 'slug', 'text', 'user', 'uuid',
    ];

    public static function exists(string $table): bool
    {
        $factory = self::getFactory();

        return $factory !== null ? $factory->has($table) : isset($GLOBALS['TCA'][$table]);
    }

    public static function isWorkspaceAware(string $table): bool
    {
        $factory = self::getFactory();
        if ($factory !== null) {
            return $factory->has($table)
                && $factory->get($table)->hasCapability(TcaSchemaCapability::Workspace);
        }

        return (bool)($GLOBALS['TCA'][$table]['ctrl']['versioningWS'] ?? false);
    }

    /**
     * All fields of a table, regardless of the record type.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getFields(string $table): array
    {
        $factory = self::getFactory();
        if ($factory !== null) {
            return self::convertSchemaFields($factory->get($table)->getFields());
        }

        return self::flattenColumns($GLOBALS['TCA'][$table]['columns'] ?? []);
    }

    /**
     * The fields a record type shows, with its columnsOverrides and labels applied.
     *
     * @return array<string, array<string, mixed>>|null Null if the table has no such record type
     */
    public static function getFieldsOfType(string $table, string $type): ?array
    {
        $factory = self::getFactory();
        if ($factory !== null) {
            $schema = $factory->get($table);

            return $schema->hasSubSchema($type)
                ? self::convertSchemaFields($schema->getSubSchema($type)->getFields())
                : null;
        }

        $tca = $GLOBALS['TCA'][$table] ?? [];
        if (!isset($tca['ctrl']['type'], $tca['types'][$type])) {
            return null;
        }

        return self::flattenColumns(self::collectColumnsOfType($tca, $tca['types'][$type]));
    }

    /**
     * The fields shown by at least one record type. The first type showing a field
     * determines its configuration.
     *
     * @return array<string, array<string, mixed>>|null Null if the table has no record types
     */
    public static function getFieldsOfAllTypes(string $table): ?array
    {
        $factory = self::getFactory();
        if ($factory !== null) {
            $types = [];
            foreach ($factory->get($table)->getSubSchemata() as $subSchema) {
                $types[] = self::convertSchemaFields($subSchema->getFields());
            }
        } else {
            $tca = $GLOBALS['TCA'][$table] ?? [];
            $types = [];
            foreach (isset($tca['ctrl']['type']) ? ($tca['types'] ?? []) : [] as $typeConfiguration) {
                $types[] = self::flattenColumns(self::collectColumnsOfType($tca, $typeConfiguration));
            }
        }
        if ($types === []) {
            return null;
        }

        $fields = [];
        foreach ($types as $fieldsOfType) {
            $fields += $fieldsOfType;
        }

        return $fields;
    }

    private static function getFactory(): ?TcaSchemaFactory
    {
        return class_exists(TcaSchemaFactory::class)
            ? GeneralUtility::makeInstance(TcaSchemaFactory::class)
            : null;
    }

    /**
     * @param iterable<\TYPO3\CMS\Core\Schema\Field\FieldTypeInterface> $schemaFields
     * @return array<string, array<string, mixed>>
     */
    private static function convertSchemaFields(iterable $schemaFields): array
    {
        $fields = [];
        foreach ($schemaFields as $field) {
            $fields[$field->getName()] = $field->getConfiguration();
        }

        return $fields;
    }

    /**
     * Resolves the showitem list of a record type, including palettes.
     */
    private static function collectColumnsOfType(array $tca, array $typeConfiguration): array
    {
        $columns = [];
        foreach (GeneralUtility::trimExplode(',', (string)($typeConfiguration['showitem'] ?? ''), true) as $item) {
            [$fieldName, $label, $paletteName] = GeneralUtility::trimExplode(';', $item . ';;;');
            $shownFields = [[$fieldName, $label]];
            if ($fieldName === '--palette--') {
                $shownFields = [];
                $palette = (string)($tca['palettes'][$paletteName]['showitem'] ?? '');
                foreach (GeneralUtility::trimExplode(',', $palette, true) as $paletteItem) {
                    $shownFields[] = GeneralUtility::trimExplode(';', $paletteItem . ';;');
                }
            }
            foreach ($shownFields as [$shownFieldName, $shownLabel]) {
                if (!isset($tca['columns'][$shownFieldName])) {
                    continue;
                }
                $column = array_replace_recursive(
                    $tca['columns'][$shownFieldName],
                    $typeConfiguration['columnsOverrides'][$shownFieldName] ?? []
                );
                if ($shownLabel !== '') {
                    $column['label'] = $shownLabel;
                }
                $columns[$shownFieldName] = $column;
            }
        }

        return $columns;
    }

    private static function flattenColumns(array $columns): array
    {
        $fields = [];
        foreach ($columns as $fieldName => $column) {
            $configuration = $column['config'] ?? [];
            if (!in_array($configuration['type'] ?? '', self::FIELD_TYPES, true)) {
                continue;
            }
            unset($column['config']);
            $fields[$fieldName] = array_replace_recursive($configuration, $column);
        }

        return $fields;
    }
}
