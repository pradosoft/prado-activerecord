<?php

declare(strict_types=1);

/**
 * TDateTimeCast class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Casts;

use DateTimeImmutable;
use DateTimeInterface;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;

/**
 * TDateTimeCast class
 *
 * TDateTimeCast converts a column between a date-time string and a date-time object.
 * A property whose type is `DateTimeImmutable`, `DateTime`, or `DateTimeInterface` uses
 * it without an attribute; `DateTimeInterface` receives a `DateTimeImmutable`.
 *
 * | Direction | Conversion |
 * |---|---|
 * | from the database | the date-time class parses the string; an integer is a Unix timestamp |
 * | to the database | `format()` with the format of the cast |
 *
 * ```php
 * class EventRecord extends TActiveRecord
 * {
 *     public ?DateTimeImmutable $starts = null;                       // 'Y-m-d H:i:s'
 *
 *     #[TRecordColumn(cast: new TDateTimeCast(format: TDateTimeCast::FORMAT_DATE))]
 *     public ?DateTimeImmutable $day = null;                          // 'Y-m-d'
 *
 *     #[TRecordColumn(cast: new TDateTimeCast(format: 'Y-m-d H:i:s.u'))]
 *     public ?DateTimeImmutable $logged = null;                       // microseconds
 * }
 * ```
 *
 * The default format has no fraction and no time zone, which every supported database
 * accepts for a date-time column. A string without a time zone is read in the default
 * time zone of PHP. A string that the class cannot parse throws
 * {@see TActiveRecordException} (`ar_cast_datetime_invalid`).
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TDateTimeCast implements IRecordCast
{
	/** The format of a date-time column. */
	public const FORMAT_DATETIME = 'Y-m-d H:i:s';
	/** The format of a date column. */
	public const FORMAT_DATE = 'Y-m-d';
	/** The format of a time column. */
	public const FORMAT_TIME = 'H:i:s';

	/**
	 * @var class-string<\DateTime|DateTimeImmutable> the class of the property values. PHP allows no other
	 *   implementation of DateTimeInterface.
	 */
	private string $_dateTimeClass;

	/**
	 * @param string $dateTimeClass the class of the property values: `DateTimeImmutable`,
	 *   `DateTime`, a subclass of either, or `DateTimeInterface` for `DateTimeImmutable`.
	 * @param string $format the `date()` format of the database value.
	 * @throws TActiveRecordException when the class is not a date-time class.
	 */
	public function __construct(string $dateTimeClass = DateTimeImmutable::class, private readonly string $format = self::FORMAT_DATETIME)
	{
		if ($dateTimeClass === DateTimeInterface::class) {
			$dateTimeClass = DateTimeImmutable::class;
		}
		if (!is_a($dateTimeClass, DateTimeInterface::class, true) || !class_exists($dateTimeClass)) {
			throw new TActiveRecordException('ar_cast_datetime_class_invalid', $dateTimeClass);
		}
		$this->_dateTimeClass = $dateTimeClass;
	}

	/**
	 * @return class-string<\DateTime|DateTimeImmutable> the class of the property values.
	 */
	public function getDateTimeClass(): string
	{
		return $this->_dateTimeClass;
	}

	/**
	 * @return string the `date()` format of the database value.
	 */
	public function getFormat(): string
	{
		return $this->format;
	}

	/**
	 * @param mixed $value a date-time string, a Unix timestamp, or a date-time object.
	 * @throws TActiveRecordException when the value cannot be parsed.
	 * @return DateTimeInterface an object of the date-time class.
	 */
	public function fromDatabase(mixed $value): mixed
	{
		$class = $this->getDateTimeClass();
		if ($value instanceof $class) {
			return $value;
		}
		if ($value instanceof DateTimeInterface) {
			return $class::createFromInterface($value);
		}
		try {
			if (is_int($value)) {
				// setTimestamp() keeps the default time zone, which toDatabase() writes in.
				return (new $class())->setTimestamp($value);
			}
			if (is_string($value) && $value !== '') {
				return new $class($value);
			}
		} catch (\Exception $e) {
		}
		throw new TActiveRecordException('ar_cast_datetime_invalid', is_scalar($value) ? (string) $value : get_debug_type($value), $class);
	}

	/**
	 * @param mixed $value a date-time object.
	 * @return mixed the formatted string of a date-time object; any other value unchanged.
	 */
	public function toDatabase(mixed $value): mixed
	{
		return $value instanceof DateTimeInterface ? $value->format($this->getFormat()) : $value;
	}
}
