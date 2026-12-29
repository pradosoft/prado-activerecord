<?php

declare(strict_types=1);

/**
 * TManyToMany class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * TManyToMany class
 *
 * TManyToMany declares a MANY_TO_MANY relation through an association table, which the second argument names. The property is an array of related records.
 *
 * ```php
 * #[TManyToMany(SkillRecord::class, 'player_skills')]
 * public array $skills;
 * ```
 *
 * {@see TRecordRelation} describes the arguments and when the property loads.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TManyToMany extends TRecordRelation
{
	/**
	 * @return string {@see TActiveRecord::MANY_TO_MANY}.
	 */
	public function getType(): string
	{
		return TActiveRecord::MANY_TO_MANY;
	}
}
