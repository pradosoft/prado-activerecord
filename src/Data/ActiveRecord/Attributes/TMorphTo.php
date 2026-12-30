<?php

declare(strict_types=1);

/**
 * TMorphTo class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * TMorphTo class.
 *
 * Declares a relation to one record of any of several record classes. A type column
 * names the class of the related record and an id column holds its primary key.
 *
 * ```php
 * class CommentRecord extends TActiveRecord
 * {
 *     public ?string $subject_type = null;
 *     public ?int $subject_id = null;
 *
 *     #[TMorphTo('subject', ['post' => PostRecord::class, 'video' => VideoRecord::class])]
 *     public ?TActiveRecord $subject;
 * }
 * ```
 *
 * | Argument | Columns and classes |
 * |---|---|
 * | `'subject'` | the columns `subject_type` and `subject_id` |
 * | `'kind, ref'` | the type column `kind` and the id column `ref` |
 * | a map of types | the type column holds a key of the map |
 * | no map | the type column holds the record class name |
 *
 * The relation is read-only and has no query or join.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TMorphTo extends TRecordRelation
{
	/**
	 * @param string $name the prefix of the `_type` and `_id` columns, or the type column
	 *   and the id column delimited by a comma.
	 * @param array<string, class-string<TActiveRecord>> $types type column value => record class.
	 */
	public function __construct(string $name, private readonly array $types = [])
	{
		parent::__construct(TActiveRecord::class, $name);
	}

	/**
	 * @return array<string, class-string<TActiveRecord>> type column value => record class.
	 */
	public function getTypes(): array
	{
		return $this->types;
	}

	/**
	 * @return string `TActiveRecord::MORPH_TO`.
	 */
	public function getType(): string
	{
		return TActiveRecord::MORPH_TO;
	}

	/**
	 * @param string $name a prefix, or a type column and an id column delimited by a comma.
	 * @return array{0: string, 1: string} the type column and the id column.
	 */
	public static function splitName(string $name): array
	{
		$parts = array_map('trim', explode(',', $name));
		if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
			return [$parts[0], $parts[1]];
		}
		return [$parts[0] . '_type', $parts[0] . '_id'];
	}

	/**
	 * @param ?string $recordClass the record class that declares the property.
	 * @return array the `$RELATIONS` entry: the type, `TActiveRecord`, the name, no condition, the map of types.
	 */
	public function toRelationArray(?string $recordClass = null): array
	{
		return [$this->getType(), $this->getRecordClass(), $this->getKey(), null, $this->getTypes()];
	}
}
