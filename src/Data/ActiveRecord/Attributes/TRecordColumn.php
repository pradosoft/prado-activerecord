<?php

declare(strict_types=1);

/**
 * TRecordColumn class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;
use Prado\Data\ActiveRecord\Casts\IRecordCast;

/**
 * TRecordColumn class
 *
 * TRecordColumn states how a public property of a {@see \Prado\Data\ActiveRecord\TActiveRecord}
 * class maps to its column: the column name when it differs from the property name, and
 * the {@see IRecordCast} that converts the value. A property whose name matches its
 * column, without regard to case, and whose type selects its cast needs no TRecordColumn.
 *
 * ```php
 * #[TRecordTable('users')]
 * class UserRecord extends TActiveRecord
 * {
 *     #[TRecordColumn('email_address')]
 *     public ?string $email = null;
 *
 *     #[TRecordColumn(cast: TJsonCast::class)]
 *     public array $settings = [];
 *
 *     #[TRecordColumn('born', cast: new TDateTimeCast(format: TDateTimeCast::FORMAT_DATE))]
 *     public ?DateTimeImmutable $birthday = null;
 * }
 * ```
 *
 * A `$COLUMN_MAPPING` entry for the same column takes precedence.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TRecordColumn
{
	/**
	 * @param ?string $name the physical column name; null uses the property name.
	 * @param null|IRecordCast|string $cast the cast, or the name of a cast class that
	 *   takes no constructor arguments; null selects the cast from the property type.
	 */
	public function __construct(private readonly ?string $name = null, private readonly null|IRecordCast|string $cast = null)
	{
	}

	/**
	 * @return ?string the physical column name; null when the property name is the column name.
	 */
	public function getName(): ?string
	{
		return $this->name;
	}

	/**
	 * @return null|IRecordCast|string the cast or cast class name; null when the property type selects it.
	 */
	public function getCast(): null|IRecordCast|string
	{
		return $this->cast;
	}
}
