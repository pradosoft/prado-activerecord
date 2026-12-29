<?php

declare(strict_types=1);

/**
 * IRecordCast class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Casts;

/**
 * IRecordCast interface
 *
 * IRecordCast converts one column between its database value and the value of the
 * record property. {@see \Prado\Data\ActiveRecord\TActiveRecord::setColumnValue()}
 * calls {@see fromDatabase()}, and `getColumnValue()` calls {@see toDatabase()}.
 * Neither method receives null; a null passes through unchanged.
 *
 * | Property type | Cast |
 * |---|---|
 * | a backed enum | {@see TEnumCast}, selected from the type |
 * | `DateTimeImmutable`, `DateTime`, `DateTimeInterface` | {@see TDateTimeCast}, selected from the type |
 * | any type, with `#[TRecordColumn(cast: ...)]` | the cast the attribute names |
 *
 * ```php
 * final class TMoneyCast implements IRecordCast
 * {
 *     public function fromDatabase(mixed $value): mixed
 *     {
 *         return $value instanceof Money ? $value : new Money((string) $value);
 *     }
 *
 *     public function toDatabase(mixed $value): mixed
 *     {
 *         return $value instanceof Money ? $value->getAmount() : $value;
 *     }
 * }
 * ```
 *
 * A cast is created once per property per process, so it holds no record state.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
interface IRecordCast
{
	/**
	 * Converts a value to the property value. The value is a database value, or a
	 * value that application code assigns through `setColumnValue()`, the record
	 * constructor, `copyFrom()`, or `setViewData()`. A value that already has the
	 * property form is returned unchanged.
	 * @param mixed $value the value, never null.
	 * @return mixed the property value.
	 */
	public function fromDatabase(mixed $value): mixed;

	/**
	 * Converts a property value to the value that is bound to the column.
	 * A value that is not in the property form is returned unchanged.
	 * @param mixed $value the property value, never null.
	 * @return mixed the database value.
	 */
	public function toDatabase(mixed $value): mixed;
}
