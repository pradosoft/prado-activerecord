<?php

declare(strict_types=1);

/**
 * TRecordRelation class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

/**
 * TRecordRelation class
 *
 * TRecordRelation is the base of the attributes that declare a relation on a public
 * property of a {@see \Prado\Data\ActiveRecord\TActiveRecord} class: {@see THasMany},
 * {@see THasOne}, {@see TBelongsTo}, and {@see TManyToMany}. Each one states what an
 * entry of `$RELATIONS` states, and {@see toRelationArray()} returns that entry.
 *
 * | Property declaration | Loading |
 * |---|---|
 * | typed, without a default value | on the first read, and by `with<Property>()` |
 * | with a default value, or untyped | by `with<Property>()` and `fetchResultsFor()` only |
 *
 * ```php
 * class TeamRecord extends TActiveRecord
 * {
 *     public ?int $id = null;
 *
 *     #[THasMany(PlayerRecord::class, 'team_id')]
 *     public array $players;
 * }
 * ```
 *
 * A relation attribute replaces a `$RELATIONS` entry of the same property name.
 *
 * `inverse` names the relation of the related class that points back. A load sets
 * it on the related records, so `$player->team` runs no query:
 * ```php
 * #[THasMany(PlayerRecord::class, 'team_id', inverse: 'team')]
 * public array $players;
 * ```
 *
 * `cascade: true` saves the related records of the property with the record:
 * ```php
 * #[THasMany(PlayerRecord::class, 'team_id', cascade: true)]
 * public array $players = [];
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
abstract class TRecordRelation
{
	/**
	 * @param string $recordClass the related record class.
	 * @param ?string $key the foreign key column names, comma delimited, or the association
	 *   table of a MANY_TO_MANY relation; null reads the foreign key from the table metadata.
	 * @param ?string $condition a SQL condition on the related records.
	 * @param array $parameters the parameters of the condition.
	 * @param bool $cascade true to save the related records of the property when the
	 *   record is saved ({@see \Prado\Data\ActiveRecord\TActiveRecord::save()}).
	 * @param ?string $inverse the relation of the related class that points back at this
	 *   record. A load of a `HAS_MANY` or `HAS_ONE` relation sets it on every related
	 *   record to the record that owns them, without a query.
	 */
	public function __construct(
		private readonly string $recordClass,
		private readonly ?string $key = null,
		private readonly ?string $condition = null,
		private readonly array $parameters = [],
		private readonly bool $cascade = false,
		private readonly ?string $inverse = null
	) {
	}

	/**
	 * @return bool true when `save()` of the record saves the related records of the property.
	 */
	public function getCascade(): bool
	{
		return $this->cascade;
	}

	/**
	 * @return ?string the relation of the related class that points back at this record.
	 */
	public function getInverse(): ?string
	{
		return $this->inverse;
	}

	/**
	 * @return string the relation type, one of the `TActiveRecord` relation constants.
	 */
	abstract public function getType(): string;

	/**
	 * @return string the related record class.
	 */
	public function getRecordClass(): string
	{
		return $this->recordClass;
	}

	/**
	 * @return ?string the foreign key column names or the association table.
	 */
	public function getKey(): ?string
	{
		return $this->key;
	}

	/**
	 * @return ?string the SQL condition on the related records.
	 */
	public function getCondition(): ?string
	{
		return $this->condition;
	}

	/**
	 * @return array the parameters of the condition.
	 */
	public function getParameters(): array
	{
		return $this->parameters;
	}

	/**
	 * Returns the relation as an entry of `TActiveRecord::$RELATIONS`.
	 * Trailing elements that are not set are left out, as in a handwritten entry.
	 * @param ?string $recordClass
	 * @return array the type, the record class, then the key, the condition, and the parameters.
	 */
	public function toRelationArray(?string $recordClass = null): array
	{
		if ($this->getInverse() !== null) {
			return [$this->getType(), $this->getRecordClass(), $this->getKey(), $this->getCondition(), $this->getParameters(), $this->getInverse()];
		}
		$relation = [$this->getType(), $this->getRecordClass()];
		if ($this->getCondition() !== null) {
			$relation[] = $this->getKey();
			$relation[] = $this->getCondition();
			$relation[] = $this->getParameters();
		} elseif ($this->getKey() !== null) {
			$relation[] = $this->getKey();
		}
		return $relation;
	}
}
