<?php

declare(strict_types=1);

/**
 * TRecordUpdatedAt class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordUpdatedAt class
 *
 * TRecordUpdatedAt marks the column property that holds the time a row was last
 * written. An insert sets the property to the current time when it is null. An
 * update by `save()` that writes another column sets it to the current time, unless
 * the application assigned the property itself. `TActiveRecordQuery::update()` and
 * `insert()` add the column when the values do not name it.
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
final class TRecordUpdatedAt
{
}
