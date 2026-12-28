<?php

/**
 * TRecordColumn class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordColumn class
 *
 * TRecordColumn maps a public property of a {@see \Prado\Data\ActiveRecord\TActiveRecord}
 * class to a column with another name. A property whose name matches its column,
 * without regard to case, needs no TRecordColumn.
 *
 * ```php
 * #[TRecordTable('users')]
 * class UserRecord extends TActiveRecord
 * {
 *     #[TRecordColumn('email_address')]
 *     public ?string $email = null;
 * }
 * ```
 *
 * A `$COLUMN_MAPPING` entry for the same column takes precedence.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TRecordColumn
{
	/**
	 * @param string $name the physical column name.
	 */
	public function __construct(private readonly string $name)
	{
	}

	/**
	 * @return string the physical column name.
	 */
	public function getName(): string
	{
		return $this->name;
	}
}
