<?php

declare(strict_types=1);

/**
 * TBelongsTo class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * TBelongsTo class
 *
 * TBelongsTo declares a BELONGS_TO relation: this table holds a foreign key to the related table, and the property is the related record or null.
 *
 * ```php
 * #[TBelongsTo(TeamRecord::class, 'team_id')]
 * public ?TeamRecord $team;
 * ```
 *
 * {@see TRecordRelation} describes the arguments and when the property loads.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TBelongsTo extends TRecordRelation
{
	/**
	 * @return string {@see TActiveRecord::BELONGS_TO}.
	 */
	public function getType(): string
	{
		return TActiveRecord::BELONGS_TO;
	}
}
