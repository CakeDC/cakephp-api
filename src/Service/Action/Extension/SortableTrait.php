<?php
declare(strict_types=1);

/**
 * Copyright 2016 - 2026, Cake Development Corporation (https://cakedc.com)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright 2016 - 2026, Cake Development Corporation (https://cakedc.com)
 * @license MIT License (https://www.opensource.org/licenses/mit-license.php)
 */

namespace CakeDC\Api\Service\Action\Extension;

use Cake\Log\Log;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use CakeDC\Api\Service\Action\Action;
use CakeDC\Api\Service\Action\CrudAction;

/**
 * Shared sort field validation and default order handling for sort extensions.
 *
 * Uses the `order` and `sortableFields` config keys of the extension.
 * Actions without a table (not a CrudAction) accept only `sortableFields` entries.
 *
 * @method mixed getConfig(?string $key = null, mixed $default = null) From `InstanceConfigTrait`.
 */
trait SortableTrait
{
    /**
     * Describes a rejected sort field for the debug log.
     *
     * @param mixed $field Requested sort field.
     * @return string
     */
    protected function ignoredSortField(mixed $field): string
    {
        return sprintf('sort field %s', $this->logValue($field));
    }

    /**
     * Logs what a request asked for but did not get, as one line per request, so a client
     * whose sort has no effect can be diagnosed. Logged at debug level with the `api` scope.
     *
     * @param array<string> $ignored Descriptions of the ignored parts.
     * @param bool $fieldHint Whether to point at the `sortableFields` setting.
     * @return void
     */
    protected function logIgnoredSort(array $ignored, bool $fieldHint = true): void
    {
        if ($ignored === []) {
            return;
        }
        $count = count($ignored);
        if ($count > 10) {
            $ignored = array_slice($ignored, 0, 10);
            $ignored[] = sprintf('%d more', $count - 10);
        }
        Log::debug(
            sprintf(
                '%s ignored %s.%s',
                static::class,
                implode(', ', $ignored),
                $fieldHint ? ' Allowed fields can be listed in sortableFields.' : '',
            ),
            ['scope' => ['api']],
        );
    }

    /**
     * Encodes a request value for a log line: JSON keeps control characters out of the log.
     *
     * @param mixed $value Request value.
     * @return string
     */
    protected function logValue(mixed $value): string
    {
        $flags = JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;
        $encoded = (string)json_encode($value, $flags);

        return mb_strlen($encoded) > 200 ? mb_substr($encoded, 0, 200) . '...' : $encoded;
    }

    /**
     * Returns a safe sort field, or null if the field is not allowed.
     *
     * When `sortableFields` is set, only listed fields are allowed. Otherwise only
     * columns of the action table that the entity does not hide are allowed. Columns of
     * the action table are prefixed with the table alias.
     *
     * @param \CakeDC\Api\Service\Action\Action|null $action Action instance.
     * @param mixed $field Requested sort field.
     * @return string|null
     */
    protected function sortField(?Action $action, mixed $field): ?string
    {
        if (!is_string($field) || $field === '') {
            return null;
        }
        $table = $action instanceof CrudAction ? $action->getTable() : null;
        $alias = $table?->getAlias();

        $sortableFields = (array)$this->getConfig('sortableFields');
        if ($sortableFields !== []) {
            $candidates = [$field];
            if ($alias !== null) {
                if (!str_contains($field, '.')) {
                    $candidates[] = $alias . '.' . $field;
                } elseif (str_starts_with($field, $alias . '.')) {
                    $candidates[] = substr($field, strlen($alias) + 1);
                }
            }
            foreach ($candidates as $candidate) {
                if (in_array($candidate, $sortableFields, true)) {
                    return $this->qualifyField($table, $candidate);
                }
            }

            return null;
        }

        if (!$table instanceof Table) {
            return null;
        }
        $column = $field;
        if (str_contains($field, '.')) {
            [$prefix, $column] = explode('.', $field, 2);
            if ($prefix !== $alias) {
                return null;
            }
        }
        if (!$table->getSchema()->hasColumn($column)) {
            return null;
        }
        // a column the entity hides from output is not sortable by default: the row order
        // would reveal its values; sortableFields can still allow it explicitly
        if (in_array($column, $table->newEmptyEntity()->getHidden(), true)) {
            return null;
        }

        return $alias . '.' . $column;
    }

    /**
     * Prefixes an unqualified column of the table with the table alias.
     * Other fields, like computed select aliases, are returned as is.
     *
     * @param \Cake\ORM\Table|null $table Table instance.
     * @param string $field Field name.
     * @return string
     */
    protected function qualifyField(?Table $table, string $field): string
    {
        if ($table instanceof Table && !str_contains($field, '.') && $table->getSchema()->hasColumn($field)) {
            return $table->getAlias() . '.' . $field;
        }

        return $field;
    }

    /**
     * Returns a normalized sort direction. Invalid values fall back to `asc`.
     *
     * @param mixed $direction Requested direction.
     * @return string
     */
    protected function sortDirection(mixed $direction): string
    {
        if (is_string($direction) && in_array(strtolower($direction), ['asc', 'desc'], true)) {
            return strtolower($direction);
        }

        return 'asc';
    }

    /**
     * Applies the request order to the query, followed by the configured default order.
     *
     * Default order entries for fields already in the request order are skipped.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Query instance.
     * @param array $order Validated request order.
     * @param \CakeDC\Api\Service\Action\Action|null $action Action instance.
     * @return void
     */
    protected function order(SelectQuery $query, array $order, ?Action $action): void
    {
        $table = $action instanceof CrudAction ? $action->getTable() : null;
        foreach ((array)$this->getConfig('order') as $field => $direction) {
            if (!is_string($field)) {
                $order[] = $direction;
            } else {
                $field = $this->qualifyField($table, $field);
                if (!array_key_exists($field, $order)) {
                    $order[$field] = $direction;
                }
            }
        }
        if ($order !== []) {
            $query->orderBy($order);
        }
    }
}
