<?php

declare(strict_types=1);

/**
 * TActiveRecordMorphTo class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Relations;

use Prado\Data\ActiveRecord\Attributes\TMorphTo;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordQuery;

/**
 * TActiveRecordMorphTo class.
 *
 * Loads a `MORPH_TO` relation: one related record whose class a type column names
 * and whose primary key an id column holds. A load runs one query for each class
 * among the source records.
 *
 * | Type column value | Related class |
 * |---|---|
 * | a key of the relation's map of types | the class of the key |
 * | any value, when the relation has no map | the value, which names a record class |
 * | null, or an id column that is null | none; the property is null |
 * | any other | `ar_relation_morph_type` |
 *
 * The related class has one primary key column. The relation has no query or join,
 * and `save()` does not write it.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TActiveRecordMorphTo extends TActiveRecordRelation
{
	/**
	 * @return array{0: string, 1: string} the type column and the id column of the source record.
	 */
	public function getMorphColumns(): array
	{
		return TMorphTo::splitName($this->getContext()->hasFkField() ? (string) $this->getContext()->getFkField() : (string) $this->getContext()->getProperty());
	}

	/**
	 * @return array<string, string> type column value => record class.
	 */
	public function getMorphTypes(): array
	{
		$types = $this->getContext()->getParameters();
		return is_array($types) ? array_map('strval', $types) : [];
	}

	/**
	 * @param string $type a value of the type column.
	 * @throws TActiveRecordException when the value names no record class (`ar_relation_morph_type`).
	 * @return class-string<TActiveRecord> the record class of the value.
	 */
	public function getMorphClass(string $type): string
	{
		$types = $this->getMorphTypes();
		$class = count($types) > 0 ? ($types[$type] ?? null) : $type;
		if ($class === null || !is_subclass_of($class, TActiveRecord::class)) {
			throw new TActiveRecordException('ar_relation_morph_type', $this->getContext()->getProperty(), $this->getSourceRecord()::class, $type);
		}
		return $class;
	}

	/**
	 * Sets the property of each source record to the record its type and id columns name.
	 * @param array|TActiveRecord $results the source records, or one of them.
	 */
	protected function collectForeignObjects(&$results)
	{
		[$typeColumn, $idColumn] = $this->getMorphColumns();
		$property = $this->getContext()->getProperty();
		$groups = [];
		$sources = [];
		foreach ($results instanceof TActiveRecord ? [$results] : $results as $source) {
			if (!$source instanceof TActiveRecord) {
				continue;
			}
			$type = $source->getColumnValue($typeColumn);
			$id = $source->getColumnValue($idColumn);
			if ($type === null || $id === null) {
				$source->$property = null;
				continue;
			}
			$type = $type instanceof \BackedEnum ? (string) $type->value : (string) $type;
			$groups[$type][(string) $id] = $id;
			$sources[] = [$source, $type, (string) $id];
		}
		$found = [];
		foreach ($groups as $type => $ids) {
			$finder = TActiveRecord::finder($this->getMorphClass((string) $type));
			$primary = $finder->getRecordTableInfo()->getPrimaryKeys();
			if (count($primary) !== 1) {
				throw new TActiveRecordException('ar_relation_morph_key', $property, $this->getSourceRecord()::class, $finder::class);
			}
			foreach ($finder->findAllByPks(array_values($ids)) as $record) {
				$found[$type][(string) $record->getColumnValue($primary[0])] = $record;
			}
		}
		foreach ($sources as [$source, $type, $id]) {
			$source->$property = $found[$type][$id] ?? null;
		}
	}

	/**
	 * Throws always. The related table depends on the row.
	 * @throws TActiveRecordException always (`ar_relation_morph_query`).
	 */
	public function getRelationForeignKeys()
	{
		throw $this->createQueryException();
	}

	/**
	 * Throws always. The relation cannot be read as one query.
	 * @throws TActiveRecordException always (`ar_relation_morph_query`).
	 */
	public function createQuery(): TActiveRecordQuery
	{
		throw $this->createQueryException();
	}

	/**
	 * Throws always. The relation cannot be joined.
	 * @param string $type the join type.
	 * @throws TActiveRecordException always (`ar_relation_morph_query`).
	 */
	public function createJoin(string $type): array
	{
		throw $this->createQueryException();
	}

	/**
	 * @return bool true; the relation writes nothing.
	 */
	public function updateAssociatedRecords()
	{
		return true;
	}

	/**
	 * @return TActiveRecordException the exception of a query over the relation.
	 */
	private function createQueryException(): TActiveRecordException
	{
		return new TActiveRecordException('ar_relation_morph_query', $this->getContext()->getProperty(), $this->getSourceRecord()::class);
	}
}
