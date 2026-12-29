<?php

declare(strict_types=1);

/**
 * THasOne class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * THasOne class
 *
 * THasOne declares a HAS_ONE relation: the related table holds a foreign key to this table, and the property is one related record or null.
 *
 * ```php
 * #[THasOne(ProfileRecord::class)]
 * public ?ProfileRecord $profile;
 * ```
 *
 * {@see TRecordRelation} describes the arguments and when the property loads.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class THasOne extends TRecordRelation
{
	/**
	 * @return string {@see TActiveRecord::HAS_ONE}.
	 */
	public function getType(): string
	{
		return TActiveRecord::HAS_ONE;
	}
}
