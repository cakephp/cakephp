<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         5.5.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Database\Schema;

/**
 * Schema generation/reflection features for Mariadb
 *
 * @internal
 */
class MariadbSchemaDialect extends MysqlSchemaDialect
{
    /**
     * Mariadb specifies the spatial reference system with `REF_SYSTEM_ID`.
     *
     * @var string
     */
    protected const SRID_CLAUSE = ' REF_SYSTEM_ID=%d';

    /**
     * `REF_SYSTEM_ID` is only accepted directly after the column type.
     *
     * @var bool
     */
    protected const SRID_FOLLOWS_TYPE = true;

    /**
     * Parse the default value if required.
     *
     * @param string $type The type of column
     * @param array $row a Row of schema reflection data
     * @return ?string The default value of a column.
     */
    protected function parseDefault(string $type, array $row): ?string
    {
        $default = parent::parseDefault($type, $row);
        if ($default === 'current_timestamp()') {
            return 'CURRENT_TIMESTAMP';
        }

        return $default;
    }

    /**
     * Describes geometry-specific column information.
     *
     * @param string $table The table name.
     * @return array<string, array{name: string, srid: int}> The column information.
     */
    protected function describeGeometryColumns(string $table): array
    {
        $sql = <<<SQL
            SELECT
                G_GEOMETRY_COLUMN AS name,
                SRID AS srid
            FROM information_schema.GEOMETRY_COLUMNS
            WHERE G_TABLE_NAME = ? AND G_TABLE_SCHEMA = ?
            SQL;

        $schema = $this->_driver->config()['database'];
        $columns = $this->_driver->execute($sql, [$table, $schema])->fetchAll('assoc');

        // Unconstrained columns are reported with SRID 0 so there is no way to tell them
        // apart from an explicit 0. Only report SRIDs that were actually set.
        $columns = array_filter($columns, fn($column) => (int)$column['srid'] !== 0);

        return array_combine(array_column($columns, 'name'), $columns);
    }
}
