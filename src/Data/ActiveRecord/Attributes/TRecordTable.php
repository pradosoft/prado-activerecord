<?php

declare(strict_types=1);

/**
 * TRecordTable class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordTable class
 *
 * TRecordTable names the table of a {@see \Prado\Data\ActiveRecord\TActiveRecord} class.
 * A subclass without its own TRecordTable uses the attribute of its nearest parent.
 *
 * ```php
 * #[TRecordTable('users')]
 * class UserRecord extends TActiveRecord
 * {
 *     public ?int $id = null;
 *     public string $username;
 * }
 * ```
 *
 * The table name resolves in this order: TRecordTable, the `TABLE` constant, the `table()`
 * method, the lower case class name without its namespace.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class TRecordTable
{
	/**
	 * @param string $name the table or view name, with its schema when it has one.
	 */
	public function __construct(private readonly string $name)
	{
	}

	/**
	 * @return string the table or view name.
	 */
	public function getName(): string
	{
		return $this->name;
	}
}
