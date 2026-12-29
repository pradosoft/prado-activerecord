<?php

declare(strict_types=1);

/**
 * TRecordDeletedAt class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordDeletedAt class
 *
 * TRecordDeletedAt marks the column property that holds the time a row was deleted,
 * and makes the record class soft-deleting: a delete writes the time and keeps the
 * row, and the finders and queries leave out the rows that have one.
 *
 * | Call | Effect |
 * |---|---|
 * | `delete()`, `deleteByPk()`, `deleteAll()`, `TActiveRecordQuery::delete()` | set the column to the current time |
 * | `forceDelete()`, `TActiveRecordQuery::forceDelete()` | delete the row |
 * | `restore()` | set the column to null |
 * | a finder, a query, a relation load, a join | read the rows whose column is null |
 * | `TActiveRecordQuery::withDeleted()`, `onlyDeleted()` | read every row, or the deleted rows |
 *
 * | Property type | Value |
 * |---|---|
 * | `DateTimeImmutable`, `DateTimeInterface` | a `DateTimeImmutable` of the current second |
 * | `DateTime` | a `DateTime` of the current second |
 * | `int` | the Unix time |
 * | any other | `Y-m-d H:i:s` text in the default time zone |
 *
 * A record class has at most one such property. {@see TRecordColumn} names its
 * column when the column name differs from the property name.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TRecordDeletedAt
{
}
