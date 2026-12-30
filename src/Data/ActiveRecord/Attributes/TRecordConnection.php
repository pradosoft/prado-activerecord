<?php

declare(strict_types=1);

/**
 * TRecordConnection class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordConnection class.
 *
 * Names the connection of a record class. The record manager holds the connections
 * by name ({@see \Prado\Data\ActiveRecord\TActiveRecordManager::addConnection()}).
 * A subclass inherits the attribute.
 *
 * ```php
 * #[TRecordConnection('reporting')]
 * class SalesFigureRecord extends TActiveRecord
 * {
 * }
 * ```
 *
 * A class without the attribute uses the default connection of the manager.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class TRecordConnection
{
	/**
	 * @param string $name the name of the connection.
	 */
	public function __construct(private readonly string $name)
	{
	}

	/**
	 * @return string the name of the connection.
	 */
	public function getName(): string
	{
		return $this->name;
	}
}
