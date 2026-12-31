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
 * @since         5.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Database\Enum;

enum DriverFeature: string
{
    /**
     * Common Table Expressions (with clause) support.
     */
    case CTE = 'cte';

    /**
     * Disabling constraints without being in transaction support.
     */
    case DISABLE_CONSTRAINT_WITHOUT_TRANSACTION = 'disable-constraint-without-transaction';

    /**
     * Native JSON data type support.
     */
    case JSON = 'json';

    /**
     * Transaction savepoint support.
     */
    case SAVEPOINT = 'savepoint';

    /**
     * Truncate with foreign keys attached support.
     */
    case TRUNCATE_WITH_CONSTRAINTS = 'truncate-with-constraints';

    /**
     * Window function support (all or partial clauses).
     */
    case WINDOW = 'window';

    /**
     * Intersect feature support
     */
    case INTERSECT = 'intersect';

    /**
     * Intersect all feature support
     */
    case INTERSECT_ALL = 'intersect-all';

    /**
     * Except feature support
     */
    case EXCEPT = 'except';

    /**
     * Except all feature support
     */
    case EXCEPT_ALL = 'except-all';

    /**
     * Support for order by in set operations (union, intersect, except)
     */
    case SET_OPERATIONS_ORDER_BY = 'set-operations-order-by';

    /**
     * Support for optimizer hints in comment form after statement keyword (SELECT <hint>, etc)
     */
    case OPTIMIZER_HINT_COMMENT = 'optimizer-hint-comment';

    /**
     * Support for CHECK constraints.
     */
    case CHECK_CONSTRAINTS = 'check-constraints';

    /**
     * String aggregation via STRING_AGG support.
     */
    case STRING_AGG = 'string-agg';

    /**
     * String aggregation via GROUP_CONCAT support.
     */
    case GROUP_CONCAT = 'group-concat';

    /**
     * Whether or not the driver uses case sensitive quoted identifiers
     *
     * Postgres driver requires uses this.
     */
    case CASE_SENSITIVE_QUOTED_IDENTIFIERS = 'case-sensitive-quoted-identifier';

    /**
     * Whether the driver requires DISTINCT instead of GROUP BY in filtering sub-queries
     *
     * MariaDB needs this to work around an optimization flaw.
     */
    case SUBQUERY_FILTER_DISTINCT = 'subquery-filter-distinct';

    /**
     * Named (advisory) locks held by the database session.
     *
     * Used by `Cake\Lock\Engine\DatabaseLockEngine`. The SQL comes from the
     * schema dialect's `acquireLockSql()`, `releaseLockSql()` and `lockStatusSql()`.
     */
    case NAMED_LOCKS = 'named-locks';
}
