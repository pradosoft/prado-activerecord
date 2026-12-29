<?php

declare(strict_types=1);

/**
 * THasMany class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * THasMany class
 *
 * THasMany declares a HAS_MANY relation: the related table holds a foreign key to this table, and the property is an array of related records.
 *
 * ```php
 * #[THasMany(PlayerRecord::class, 'team_id')]
 * public array $players;
 * ```
 *
 * {@see TRecordRelation} describes the arguments and when the property loads.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class THasMany extends TRecordRelation
{
	/**
	 * @return string {@see TActiveRecord::HAS_MANY}.
	 */
	public function getType(): string
	{
		return TActiveRecord::HAS_MANY;
	}
}
