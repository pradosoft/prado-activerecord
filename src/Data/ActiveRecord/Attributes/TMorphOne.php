<?php

declare(strict_types=1);

/**
 * TMorphOne class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * TMorphOne class.
 *
 * Declares a relation to the one record of a class whose {@see TMorphTo} relation points at
 * this record. It is a `HAS_ONE` relation on the id column with a condition on the
 * type column.
 *
 * ```php
 * class PostRecord extends TActiveRecord
 * {
 *     #[TMorphOne(CommentRecord::class, 'subject', 'post')]
 *     public ?CommentRecord $comment;
 * }
 * ```
 *
 * `save()` with cascade does not apply: a related record takes its type and id
 * columns from the application.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TMorphOne extends TRecordRelation
{
	/**
	 * @param string $recordClass the related record class, which holds the type and id columns.
	 * @param string $name the prefix of the `_type` and `_id` columns, or the type column
	 *   and the id column delimited by a comma.
	 * @param ?string $type the value of the type column for this class; null is the class name.
	 * @param ?string $inverse the {@see TMorphTo} relation of the related class.
	 */
	public function __construct(string $recordClass, private readonly string $name, private readonly ?string $type = null, ?string $inverse = null)
	{
		parent::__construct($recordClass, $name, null, [], false, $inverse);
	}

	/**
	 * @return string `TActiveRecord::HAS_ONE`.
	 */
	public function getType(): string
	{
		return TActiveRecord::HAS_ONE;
	}

	/**
	 * @param ?string $recordClass the record class that declares the property.
	 * @return array the `$RELATIONS` entry of a `HAS_ONE` relation.
	 */
	public function toRelationArray(?string $recordClass = null): array
	{
		[$typeColumn, $idColumn] = TMorphTo::splitName($this->name);
		$relation = [$this->getType(), $this->getRecordClass(), $idColumn, $typeColumn . ' = ?', [$this->type ?? (string) $recordClass]];
		if ($this->getInverse() !== null) {
			$relation[] = $this->getInverse();
		}
		return $relation;
	}
}
