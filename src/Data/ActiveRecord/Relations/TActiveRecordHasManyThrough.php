<?php

declare(strict_types=1);

/**
 * TActiveRecordHasManyThrough class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Relations;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordQuery;

/**
 * TActiveRecordHasManyThrough class.
 *
 * Loads the records that a path of relations reaches, for a relation declared with
 * {@see \Prado\Data\ActiveRecord\Attributes\THasManyThrough} or as
 * ```php
 * public static $RELATIONS = [
 *     'posts' => [self::HAS_MANY_THROUGH, PostRecord::class, 'users.posts'],
 * ];
 * ```
 *
 * Each relation of the path loads with one query for all the records of its step, so
 * a path of two relations runs two queries for any number of source records.
 *
 * | Behavior | Detail |
 * |---|---|
 * | Path | two or more relation names; each one is a relation of the class the one before reaches |
 * | Records on the path | a relation that a record holds is used as it is; one that is not loaded is loaded into the record, as is an empty property that has a default value |
 * | Result | a list without duplicates: a row reached twice appears once, in the order it is first reached |
 * | Writes | none; `save()`, cascade, and `linkRelation()` do not apply |
 * | Queries | `getRelationQuery()`, `join()`, and `withCount()` throw `ar_relation_through_query` |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TActiveRecordHasManyThrough extends TActiveRecordRelation
{
	/**
	 * @throws TActiveRecordException when the path names fewer than two relations (`ar_relation_through_path`).
	 * @return string[] the relation names of the path.
	 */
	public function getPath(): array
	{
		$path = array_values(array_filter(array_map('trim', explode('.', $this->getContext()->hasFkField() ? (string) $this->getContext()->getFkField() : '')), fn ($name) => $name !== ''));
		if (count($path) < 2) {
			throw new TActiveRecordException('ar_relation_through_path', $this->getContext()->getProperty(), $this->getSourceRecord()::class);
		}
		return $path;
	}

	/**
	 * Loads the relations of the path and sets the property of each source record to
	 * the records at its end.
	 * @param array|TActiveRecord $results the source records, or one of them.
	 */
	protected function collectForeignObjects(&$results)
	{
		$sources = [];
		foreach ($results instanceof TActiveRecord ? [$results] : $results as $source) {
			if ($source instanceof TActiveRecord) {
				$sources[] = $source;
			}
		}
		// Each entry is the list of records one source reaches at the current step.
		$reached = array_map(fn ($source) => [$source], $sources);
		foreach ($this->getPath() as $name) {
			$level = [];
			foreach ($reached as $records) {
				foreach ($records as $record) {
					$level[spl_object_id($record)] = $record;
				}
			}
			$this->loadRelation(array_values($level), $name);
			foreach ($reached as $index => $records) {
				$next = [];
				foreach ($records as $record) {
					foreach ($this->getRelatedRecords($record, $name) as $related) {
						$next[$this->getRecordHash($related)] ??= $related;
					}
				}
				$reached[$index] = array_values($next);
			}
		}
		$property = $this->getContext()->getProperty();
		foreach ($sources as $index => $source) {
			$source->$property = $reached[$index];
		}
	}

	/**
	 * Loads a relation into the records that have not loaded it.
	 * @param TActiveRecord[] $records records of one class.
	 * @param string $name the relation name.
	 * @throws TActiveRecordException when the class declares no such relation (`ar_relation_through_unknown`).
	 */
	protected function loadRelation(array $records, string $name): void
	{
		if (count($records) === 0) {
			return;
		}
		$definition = $records[0]->getRecordRelation($name);
		if ($definition === null) {
			throw new TActiveRecordException(
				'ar_relation_through_unknown',
				$this->getContext()->getProperty(),
				$this->getSourceRecord()::class,
				$name,
				$records[0]::class
			);
		}
		// A property with a default value does not record that it was loaded; an empty one is loaded.
		$pending = array_values(array_filter(
			$records,
			fn ($record) => $record->getIsLazyRelation($definition[0])
				? !$record->getIsRelationLoaded($definition[0])
				: in_array($record->{$definition[0]}, [null, []], true)
		));
		if (count($pending) > 0) {
			$context = new TActiveRecordRelationContext($records[0], $definition[0], $definition[1]);
			$context->getRelationHandler()->fetchResultsInto($pending);
		}
	}

	/**
	 * @param TActiveRecord $record a record with the relation loaded.
	 * @param string $name the relation name.
	 * @return TActiveRecord[] the related records of the relation.
	 */
	protected function getRelatedRecords(TActiveRecord $record, string $name): array
	{
		$definition = $record->getRecordRelation($name);
		$value = $record->{$definition[0]};
		if ($value instanceof TActiveRecord) {
			return [$value];
		}
		$related = [];
		foreach (is_iterable($value) ? $value : [] as $item) {
			if ($item instanceof TActiveRecord) {
				$related[] = $item;
			}
		}
		return $related;
	}

	/**
	 * @param TActiveRecord $record a record.
	 * @return string a key that two objects of the same row share: the class and the
	 *   primary key values, or the object when the record has no key.
	 */
	protected function getRecordHash(TActiveRecord $record): string
	{
		$keys = $record->getRecordKeys();
		if ($keys === null || count($keys) === 0 || in_array(null, $keys, true)) {
			return 'object:' . spl_object_id($record);
		}
		return $record::class . '|' . serialize(array_map('strval', array_values($keys)));
	}

	/**
	 * Throws always. The relation has no keys of its own.
	 * @throws TActiveRecordException always (`ar_relation_through_query`).
	 */
	public function getRelationForeignKeys()
	{
		throw $this->createQueryException();
	}

	/**
	 * Throws always. The relation cannot be read as one query.
	 * @throws TActiveRecordException always (`ar_relation_through_query`).
	 */
	public function createQuery(): TActiveRecordQuery
	{
		throw $this->createQueryException();
	}

	/**
	 * Throws always. The relation cannot be joined.
	 * @param string $type the join type.
	 * @throws TActiveRecordException always (`ar_relation_through_query`).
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
		return new TActiveRecordException('ar_relation_through_query', $this->getContext()->getProperty(), $this->getSourceRecord()::class);
	}
}
