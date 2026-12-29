<?php

declare(strict_types=1);

/**
 * TJsonCast class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Casts;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;

/**
 * TJsonCast class
 *
 * TJsonCast converts a column between JSON text and a PHP value. The property names
 * it with {@see \Prado\Data\ActiveRecord\Attributes\TRecordColumn}; no property type
 * selects it.
 *
 * ```php
 * class UserRecord extends TActiveRecord
 * {
 *     #[TRecordColumn(cast: TJsonCast::class)]
 *     public array $settings = [];
 *
 *     #[TRecordColumn(cast: new TJsonCast(associative: false))]
 *     public ?object $profile = null;
 * }
 * ```
 *
 * | Direction | Conversion |
 * |---|---|
 * | from the database | a string is decoded; any other value is the property value already |
 * | to the database | every value is encoded, a string included |
 *
 * A string assigned through the record constructor, `copyFrom()`, `setColumnValue()`,
 * or `setViewData()` is therefore decoded as JSON text. Assign the property itself to
 * store a PHP string as a JSON string. Text that is not JSON, and a value that cannot
 * be encoded, throw {@see TActiveRecordException} (`ar_cast_json_invalid`).
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TJsonCast implements IRecordCast
{
	/**
	 * @param bool $associative true decodes a JSON object to an array, false to a `stdClass`.
	 * @param int $encodeFlags the `json_encode()` flags; `JSON_THROW_ON_ERROR` is added.
	 */
	public function __construct(
		private readonly bool $associative = true,
		private readonly int $encodeFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
	) {
	}

	/**
	 * @return bool true when a JSON object decodes to an array.
	 */
	public function getAssociative(): bool
	{
		return $this->associative;
	}

	/**
	 * @return int the `json_encode()` flags.
	 */
	public function getEncodeFlags(): int
	{
		return $this->encodeFlags;
	}

	/**
	 * @param mixed $value JSON text, or a decoded value.
	 * @throws TActiveRecordException when a string is not JSON text.
	 * @return mixed the decoded value of a string; any other value unchanged.
	 */
	public function fromDatabase(mixed $value): mixed
	{
		if (!is_string($value)) {
			return $value;
		}
		try {
			return json_decode($value, $this->getAssociative(), 512, JSON_THROW_ON_ERROR);
		} catch (\JsonException $e) {
			throw new TActiveRecordException('ar_cast_json_invalid', $e->getMessage());
		}
	}

	/**
	 * @param mixed $value the property value.
	 * @throws TActiveRecordException when the value cannot be encoded.
	 * @return string the JSON text.
	 */
	public function toDatabase(mixed $value): mixed
	{
		try {
			return json_encode($value, $this->getEncodeFlags() | JSON_THROW_ON_ERROR);
		} catch (\JsonException $e) {
			throw new TActiveRecordException('ar_cast_json_invalid', $e->getMessage());
		}
	}
}
