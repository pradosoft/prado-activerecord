<?php

declare(strict_types=1);

/**
 * TEnumCast class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Casts;

use BackedEnum;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;

/**
 * TEnumCast class
 *
 * TEnumCast converts a column between the backing value of a backed enum and its case.
 * A property whose type is a backed enum uses it without an attribute.
 *
 * ```php
 * enum UserStatus: string
 * {
 *     case Active = 'active';
 *     case Banned = 'banned';
 * }
 *
 * class UserRecord extends TActiveRecord
 * {
 *     public UserStatus $status = UserStatus::Active;   // column value 'active'
 * }
 * ```
 *
 * A column value that is not a backing value of the enum throws
 * {@see TActiveRecordException} (`ar_cast_enum_invalid`). An integer backed enum accepts
 * a numeric string, which MySQL returns for an integer column.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TEnumCast implements IRecordCast
{
	/** @var bool whether the enum is backed by integers */
	private bool $_isInt;

	/**
	 * @param class-string<BackedEnum> $enumClass the backed enum class.
	 * @throws TActiveRecordException when the class is not a backed enum.
	 */
	public function __construct(private readonly string $enumClass)
	{
		if (!is_subclass_of($enumClass, BackedEnum::class)) {
			throw new TActiveRecordException('ar_cast_enum_class_invalid', $enumClass);
		}
		$this->_isInt = (string) (new \ReflectionEnum($enumClass))->getBackingType() === 'int';
	}

	/**
	 * @return class-string<BackedEnum> the backed enum class.
	 */
	public function getEnumClass(): string
	{
		return $this->enumClass;
	}

	/**
	 * @param mixed $value a backing value, or a case of the enum.
	 * @throws TActiveRecordException when the value is not a backing value of the enum.
	 * @return BackedEnum the case.
	 */
	public function fromDatabase(mixed $value): mixed
	{
		$class = $this->getEnumClass();
		if ($value instanceof $class) {
			return $value;
		}
		$case = null;
		if ($this->_isInt) {
			if (is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value))) {
				$case = $class::tryFrom((int) $value);
			}
		} elseif (is_string($value) || is_int($value)) {
			$case = $class::tryFrom((string) $value);
		}
		if ($case === null) {
			throw new TActiveRecordException('ar_cast_enum_invalid', is_scalar($value) ? (string) $value : get_debug_type($value), $class);
		}
		return $case;
	}

	/**
	 * @param mixed $value a case of the enum.
	 * @return mixed the backing value of a case; any other value unchanged.
	 */
	public function toDatabase(mixed $value): mixed
	{
		return $value instanceof BackedEnum ? $value->value : $value;
	}
}
