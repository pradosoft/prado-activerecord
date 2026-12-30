<?php

declare(strict_types=1);

/**
 * TRecordGenerated class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordGenerated class.
 *
 * Marks a property whose column the database sets: a default, a computed column, or
 * a trigger. The record reads the value back after an insert, and after an update
 * with `update: true`.
 *
 * ```php
 * class OrderRecord extends TActiveRecord
 * {
 *     #[TRecordGenerated]
 *     public ?string $created_at = null;      // DEFAULT CURRENT_TIMESTAMP
 *
 *     #[TRecordGenerated(update: true)]
 *     public ?float $total = null;            // set by a trigger on every write
 * }
 * ```
 *
 * | Driver | How the value is read after an insert |
 * |---|---|
 * | PostgreSQL, SQLite 3.35 and later | the insert ends with `RETURNING` |
 * | any other | a SELECT by primary key |
 *
 * An update reads with a SELECT by primary key.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TRecordGenerated
{
	/**
	 * @param bool $update true to read the value after an update too.
	 */
	public function __construct(private readonly bool $update = false)
	{
	}

	/**
	 * @return bool true when the value is read after an update too.
	 */
	public function getUpdate(): bool
	{
		return $this->update;
	}
}
