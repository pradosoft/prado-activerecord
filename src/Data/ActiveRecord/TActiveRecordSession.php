<?php

declare(strict_types=1);

/**
 * TActiveRecordSession class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use WeakMap;
use WeakReference;

/**
 * TActiveRecordSession class
 *
 * TActiveRecordSession is an identity map: while it is the session of the
 * {@see TActiveRecordManager}, a row that is read again gives the record object that
 * was built for it before. {@see TActiveRecord::session()} runs a function with one.
 *
 * ```php
 * TActiveRecord::session(function () {
 *     $a = UserRecord::finder()->findByPk(7);
 *     $b = UserRecord::query()->where('name', 'ann')->one();   // the row with key 7
 *     // $a === $b
 * });
 * ```
 *
 * A record is known by its class, its connection, and the values of its primary key.
 * A record of a table without a primary key is not kept.
 *
 * | Event | Session |
 * |---|---|
 * | a finder, a query, or a relation load builds a record of an unknown row | keeps the record |
 * | it builds a record of a known row, and the kept record is not modified | sets the column values of the row on the kept record and returns it |
 * | it builds a record of a known row, and the kept record is modified | returns the kept record as it is |
 * | `save()`, `insertOrIgnore()`, or `upsert()` writes a record | keeps it under its key |
 * | `forceDelete()`, or `delete()` in a class that does not soft-delete | drops the record |
 *
 * The session holds weak references, so a record that the application no longer
 * holds is freed and its row builds a new object the next time.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TActiveRecordSession
{
	/** @var array<string, WeakReference<TActiveRecord>> identity key => the record. */
	private array $_records = [];
	/** @var WeakMap<TActiveRecord, string> record => the identity key it is kept under. */
	private WeakMap $_keys;

	/**
	 * Creates an empty session.
	 */
	public function __construct()
	{
		$this->_keys = new WeakMap();
	}

	/**
	 * Returns the record of the session for the row a new record was built from.
	 * @param TActiveRecord $record a record that a finder built, with its record keys set.
	 * @param string[] $properties the column properties the row carried.
	 * @return TActiveRecord the kept record of the row, with the row's values when it
	 *   was not modified; `$record` when the row is unknown or has no primary key.
	 */
	public function resolve(TActiveRecord $record, array $properties): TActiveRecord
	{
		if (($key = $this->getRecordKey($record)) === null) {
			return $record;
		}
		$kept = isset($this->_records[$key]) ? $this->_records[$key]->get() : null;
		if ($kept === null) {
			$this->keep($record, $key);
			return $record;
		}
		if ($kept !== $record && !$kept->getIsModified()) {
			$definition = $record::getRecordDefinition();
			foreach ($properties as $property) {
				$isSet = isset($record->$property);
				if ($isSet || !$definition->getIsUninitializedProperty($property)) {
					$kept->$property = $isSet ? $record->$property : null;
				}
			}
			$kept->acceptRecordChanges();
		}
		return $kept;
	}

	/**
	 * Keeps a record under its current primary key. A record that was kept under
	 * another key moves to the new one.
	 * @param TActiveRecord $record a loaded record.
	 */
	public function add(TActiveRecord $record): void
	{
		$this->remove($record);
		if (($key = $this->getRecordKey($record)) !== null) {
			$this->keep($record, $key);
		}
	}

	/**
	 * @param TActiveRecord $record the record to drop from the session.
	 */
	public function remove(TActiveRecord $record): void
	{
		if (isset($this->_keys[$record])) {
			$key = $this->_keys[$record];
			if (isset($this->_records[$key]) && $this->_records[$key]->get() === $record) {
				unset($this->_records[$key]);
			}
			unset($this->_keys[$record]);
		}
	}

	/**
	 * @param TActiveRecord $record a record.
	 * @return bool true when the session keeps this object.
	 */
	public function contains(TActiveRecord $record): bool
	{
		return isset($this->_keys[$record]);
	}

	/**
	 * Returns the kept record of a row without a query.
	 * @param TActiveRecord $finder the finder of the record class; its class and connection name the record.
	 * @param mixed $keys the primary key value, or the values of a composite key in key order.
	 * @return ?TActiveRecord the kept record; null when the session has none for the key.
	 */
	public function get(TActiveRecord $finder, mixed $keys): ?TActiveRecord
	{
		$key = $this->createKey($finder, array_values((array) $keys));
		return isset($this->_records[$key]) ? $this->_records[$key]->get() : null;
	}

	/**
	 * Drops every record. The rows build new objects afterwards.
	 */
	public function clear(): void
	{
		$this->_records = [];
		$this->_keys = new WeakMap();
	}

	/**
	 * @return int the number of records the session keeps that are still in use.
	 */
	public function getCount(): int
	{
		return count($this->_keys);
	}

	/**
	 * @param TActiveRecord $record the record.
	 * @param string $key its identity key.
	 */
	private function keep(TActiveRecord $record, string $key): void
	{
		if (count($this->_records) >= 1024 && count($this->_records) > 2 * count($this->_keys)) {
			// The references of freed records are dropped once they outnumber the live ones.
			$this->_records = array_filter($this->_records, fn (WeakReference $reference) => $reference->get() !== null);
		}
		$this->_records[$key] = WeakReference::create($record);
		$this->_keys[$record] = $key;
	}

	/**
	 * @param TActiveRecord $record a record.
	 * @return ?string its identity key; null when it has no primary key or a key value is null.
	 */
	private function getRecordKey(TActiveRecord $record): ?string
	{
		$keys = $record->getRecordKeys();
		if ($keys === null || count($keys) === 0 || in_array(null, $keys, true)) {
			return null;
		}
		return $this->createKey($record, array_values($keys));
	}

	/**
	 * @param TActiveRecord $record a record or finder.
	 * @param array<int, mixed> $values the primary key values in key order.
	 * @return string the identity key.
	 */
	private function createKey(TActiveRecord $record, array $values): string
	{
		$values = array_map(fn ($value) => $value instanceof \BackedEnum ? (string) $value->value : (string) $value, $values);
		// serialize() keeps binary key values apart; json_encode() fails on them.
		return $record::class . '|' . spl_object_id($record->getDbConnection()) . '|' . serialize($values);
	}
}
