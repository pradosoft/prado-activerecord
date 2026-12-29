<?php

declare(strict_types=1);

/**
 * TRecordUuid class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordUuid class.
 *
 * Marks the string property that an insert sets to a new UUID when it is null. Version 4 is random; version 7 starts with the time in milliseconds, so new values sort after older ones.
 *
 * ```php
 * class ArticleRecord extends TActiveRecord
 * {
 *     #[TRecordUuid]
 *     public ?string $id = null;
 *
 *     #[TRecordUuid(version: 7)]
 *     public ?string $public_id = null;
 * }
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TRecordUuid
{
	/**
	 * @param int $version the UUID version, 4 or 7.
	 */
	public function __construct(private readonly int $version = 4)
	{
	}

	/**
	 * @return int the UUID version.
	 */
	public function getVersion(): int
	{
		return $this->version;
	}
}
