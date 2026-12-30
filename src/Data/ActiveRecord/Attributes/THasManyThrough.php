<?php

declare(strict_types=1);

/**
 * THasManyThrough class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * THasManyThrough class.
 *
 * Declares a relation to the records that a path of other relations reaches. The
 * path names a relation of this class, then a relation of each record class it
 * reaches. The property holds every record at the end of the path once.
 *
 * ```php
 * class CountryRecord extends TActiveRecord
 * {
 *     #[THasMany(UserRecord::class, 'country_id')]
 *     public array $users;
 *
 *     // UserRecord declares the relation `posts`.
 *     #[THasManyThrough(PostRecord::class, 'users.posts')]
 *     public array $posts;
 * }
 * ```
 *
 * The relation is read-only. `save()` does not write the property.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class THasManyThrough extends TRecordRelation
{
	/**
	 * @param string $recordClass the record class at the end of the path.
	 * @param string $path relation names delimited by dots, from a relation of this class
	 *   to the relation that reaches `$recordClass`.
	 */
	public function __construct(string $recordClass, string $path)
	{
		parent::__construct($recordClass, $path);
	}

	/**
	 * @return string `TActiveRecord::HAS_MANY_THROUGH`.
	 */
	public function getType(): string
	{
		return TActiveRecord::HAS_MANY_THROUGH;
	}
}
