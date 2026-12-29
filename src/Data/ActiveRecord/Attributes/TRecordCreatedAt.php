<?php

declare(strict_types=1);

/**
 * TRecordCreatedAt class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordCreatedAt class
 *
 * TRecordCreatedAt marks the column property that holds the time a row was inserted.
 * An insert by `save()`, `insertOrIgnore()`, or `upsert()` sets the property to the
 * current time when it is null. `TActiveRecordQuery::insert()` adds the column to
 * rows that do not name it.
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
final class TRecordCreatedAt
{
}
