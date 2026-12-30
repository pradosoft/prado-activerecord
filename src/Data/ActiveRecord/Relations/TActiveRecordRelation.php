<?php

declare(strict_types=1);

/**
 * TActiveRecordRelation class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Relations;

/**
 * Load active record relationship context.
 */
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordQuery;
use Prado\Data\DataGateway\TSqlCriteria;
use Prado\Prado;

/**
 * TActiveRecordRelation class
 *
 * Abstract base class for all Active Record relationship handlers.
 *
 * Active Record relationships are declared via the static `$RELATIONS` array on
 * each {@see TActiveRecord} subclass. Each entry maps a property name to an
 * array whose first element is one of the four relationship constants and whose
 * second element is the foreign record class name:
 *
 * ```php
 * public static $RELATIONS = [
 *     'profile'    => [self::HAS_ONE,              'ProfileRecord'],
 *     'orders'     => [self::HAS_MANY,             'OrderRecord'],
 *     'team'       => [self::BELONGS_TO,           'TeamRecord'],
 *     'categories' => [self::MANY_TO_MANY,         'CategoryRecord', 'Article_Category'],
 * ];
 * ```
 *
 * The four relationship types are:
 *
 * - **HAS_ONE** ({@see TActiveRecordHasOne}) — the foreign table carries a foreign key
 *   that points back to this record's primary key. The related property is a single
 *   object (or `null`).
 * - **HAS_MANY** ({@see TActiveRecordHasMany}) — same foreign-key direction as HAS_ONE,
 *   but the related property is a collection (array) of foreign objects.
 * - **BELONGS_TO** ({@see TActiveRecordBelongsTo}) — this record's table carries the
 *   foreign key that points to the related record's primary key. The related
 *   property is a single object (or `null`).
 * - **MANY_TO_MANY** ({@see TActiveRecordHasManyAssociation}) — a many-to-many
 *   relationship resolved through an intermediate association table. A third
 *   element in the `$RELATIONS` entry names the association table.
 *
 * ## Fetching related objects
 *
 * Related objects are fetched lazily by chaining a relationship call onto a
 * finder method call:
 *
 * ```php
 * // Fetch all teams with their players eagerly loaded.
 * $teams = TeamRecord::finder()->withPlayers()->findAll();
 *
 * // Chain multiple relationships.
 * $articles = ArticleRecord::finder()->withCategories()->withAuthor()->findAll();
 * ```
 *
 * The {@see __call()} method intercepts `with<Property>()` calls, delegates the
 * underlying finder call to the source record, then calls
 * {@see collectForeignObjects()} to populate each result's relationship property.
 * Each relation of a chain of `with*()` calls holds the relations before it, and the
 * last one applies all of them to the result set. A chain can be kept and run later,
 * and run more than once.
 *
 * ## Implementing a new relationship type
 *
 * Subclasses must implement:
 * - {@see collectForeignObjects()} — given the source results, fetch and assign
 *   the corresponding foreign objects to each source record's relationship
 *   property.
 * - {@see getRelationForeignKeys()} — return the foreign key mapping (FK field
 *   names as keys, source property names as values) used by this relationship.
 * - {@see updateAssociatedRecords()} — persist any changes to the associated
 *   foreign objects (e.g. insert/delete rows in an association table).
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
abstract class TActiveRecordRelation
{
	/**
	 * The number of key tuples in one query for the foreign objects. Oracle accepts
	 * at most 1000 items in an IN list.
	 * @since 1.1.0 of prado-activerecord
	 */
	public const KEY_LIST_SIZE = 1000;

	private $_context;
	private $_criteria;
	/**
	 * @var TActiveRecordRelation[] the relations of the earlier `with<Property>()` calls of this chain.
	 */
	private $_chained = [];

	/**
	 * @param TActiveRecordRelationContext $context the source record, the property, and the relation declaration.
	 * @param \Prado\Data\DataGateway\TSqlCriteria $criteria the criteria of the query that reads the source records.
	 */
	public function __construct(TActiveRecordRelationContext $context, $criteria)
	{
		$this->_context = $context;
		$this->_criteria = $criteria;
	}

	/**
	 * @return TActiveRecordRelationContext
	 */
	protected function getContext()
	{
		return $this->_context;
	}

	/**
	 * @return \Prado\Data\ActiveRecord\TActiveRecordCriteria
	 */
	protected function getCriteria()
	{
		return $this->_criteria;
	}

	/**
	 * @return TActiveRecord
	 */
	protected function getSourceRecord()
	{
		return $this->getContext()->getSourceRecord();
	}

	abstract protected function collectForeignObjects(&$results);

	/**
	 * Dispatch the method calls to the source record finder object. When
	 * an instance of TActiveRecord or an array of TActiveRecord is returned
	 * the corresponding foreign objects are also fetched and assigned.
	 *
	 * Multiple relationship calls can be chain together. The chain keeps its
	 * relations in its own objects, so a chain that is built and not yet run does
	 * not affect another finder call.
	 *
	 * @param string $method method name called
	 * @param array $args method arguments
	 * @return mixed TActiveRecord or array of TActiveRecord results depending on the method called.
	 */
	public function __call($method, $args)
	{
		$results = call_user_func_array([$this->getSourceRecord(), $method], $args);
		$validArray = is_array($results) && count($results) > 0;
		if ($validArray || $results instanceof \ArrayAccess || $results instanceof TActiveRecord) {
			$this->collectForeignObjects($results);
			foreach (array_reverse($this->getChainedRelations()) as $relation) {
				$relation->collectForeignObjects($results);
			}
		} elseif ($results instanceof TActiveRecordRelation) {
			// The next relation of the chain collects for this one and for those before it.
			$results->setChainedRelations([...$this->getChainedRelations(), $this]);
		}
		return $results;
	}

	/**
	 * @return TActiveRecordRelation[] the relations of the earlier `with<Property>()` calls of
	 *   this chain, in call order.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function getChainedRelations(): array
	{
		return $this->_chained;
	}

	/**
	 * @param TActiveRecordRelation[] $value the relations of the earlier `with<Property>()`
	 *   calls of this chain, in call order.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function setChainedRelations(array $value): void
	{
		$this->_chained = $value;
	}

	/**
	 * Fetch results for current relationship.
	 * @param mixed $obj
	 * @return bool always true.
	 */
	public function fetchResultsInto($obj)
	{
		$this->collectForeignObjects($obj);
		return true;
	}

	/**
	 * Returns the related rows of the source record as a query. The query selects
	 * the rows of the related class whose key matches the source record, with the
	 * condition, ordering, limit, and offset of this relation's criteria. A source
	 * record whose key holds a null selects no row.
	 * ```php
	 * $open = $team->getRelationQuery('players')->where('active', true)->orderBy('name')->all();
	 * ```
	 * @return TActiveRecordQuery the query over the related record class.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function createQuery(): TActiveRecordQuery
	{
		$query = new TActiveRecordQuery($this->getContext()->getForeignRecordFinder());
		$this->applyQueryKeys($query);
		$criteria = $this->getCriteria();
		if ($criteria instanceof TSqlCriteria) {
			$query->whereRaw((string) $criteria->getCondition(), $criteria->getParameters()->toArray());
			$query->orderBy($criteria->getOrdersBy()->toArray());
			$limit = $criteria->getLimit();
			$offset = $criteria->getOffset();
			$query->limit($limit !== null && (int) $limit >= 0 ? (int) $limit : null);
			$query->offset($offset !== null && (int) $offset >= 0 ? (int) $offset : null);
		}
		return $query;
	}

	/**
	 * Builds the JOIN clause that joins the related table to the table of the source record.
	 * {@see TActiveRecordQuery::join()} uses it.
	 * @param string $type the join type, `INNER` or `LEFT`.
	 * @throws TActiveRecordException when the relation refers to the table of the source record (`ar_query_join_self`).
	 * @return array{0: string, 1: ?string, 2: array} the clause, which ends with its ON
	 *   condition, then the condition the relation declares and its parameters.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function createJoin(string $type): array
	{
		$source = $this->getSourceRecord()->getRecordTableInfo();
		$foreign = $this->getContext()->getForeignRecordFinder()->getRecordTableInfo();
		$sourceTable = $source->getTableFullName();
		$foreignTable = $foreign->getTableFullName();
		if ($sourceTable === $foreignTable) {
			throw new TActiveRecordException('ar_query_join_self', $this->getContext()->getProperty(), $this->getSourceRecord()::class);
		}
		$on = [];
		foreach ($this->getQueryKeys() as $field => $sourceColumn) {
			$on[] = $foreignTable . '.' . $foreign->getColumn($field)->getColumnName()
				. ' = ' . $sourceTable . '.' . $source->getColumn($sourceColumn)->getColumnName();
		}
		return [$type . ' JOIN ' . $foreignTable . ' ON ' . implode(' AND ', $on), ...$this->getJoinCondition()];
	}

	/**
	 * @return array{0: ?string, 1: array} the condition of the relation's criteria and its parameters.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getJoinCondition(): array
	{
		$criteria = $this->getCriteria();
		if ($criteria instanceof TSqlCriteria) {
			return [$criteria->getCondition(), $criteria->getParameters()->toArray()];
		}
		return [null, []];
	}

	/**
	 * @return array<string, string> column of the related table => column of the source
	 *   record that holds its value.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getQueryKeys(): array
	{
		return $this->getRelationForeignKeys();
	}

	/**
	 * Adds the condition that selects the related rows of the source record.
	 * @param TActiveRecordQuery $query the query over the related record class.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function applyQueryKeys(TActiveRecordQuery $query): void
	{
		$source = $this->getSourceRecord();
		$values = [];
		foreach ($this->getQueryKeys() as $field => $sourceColumn) {
			if (($value = $source->getColumnValue($sourceColumn)) === null) {
				$query->whereRaw('1=0');
				return;
			}
			$values[$field] = $value;
		}
		$query->where($values);
	}

	/**
	 * Returns foreign keys in $from with source column names as key
	 * and foreign column names in the corresponding $matchesRecord as value.
	 * The method returns the first matching foreign key between these 2 records.
	 * Columns listed in $exclude are removed from each candidate foreign key, and
	 * a candidate left with no columns is skipped. A table with two foreign keys to
	 * the same table, such as the association table of a self-referencing
	 * MANY_TO_MANY relation, uses $exclude to pick the second key after the first.
	 * When the metadata holds no matching key, as in a document store, the foreign key
	 * fields the relation declares map to the primary key of $matchesRecord
	 * ({@see buildDeclaredForeignKeys()}).
	 * @param \Prado\Data\ActiveRecord\TActiveRecord|\Prado\Data\Common\TDbTableInfo $from
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $matchesRecord
	 * @param bool $loose
	 * @param string[] $exclude column names of $from to leave out of the result.
	 *   Default is none. Parameter available since 1.0.0 of prado-activerecord.
	 * @return array foreign keys with source column names as key and foreign column names as value.
	 */
	protected function findForeignKeys($from, $matchesRecord, $loose = false, $exclude = [])
	{
		$gateway = $matchesRecord->getRecordGateway();
		$recordTableInfo = $gateway->getRecordTableInfo($matchesRecord);
		$matchingTableName = strtolower($recordTableInfo->getTableName());
		$matchingFullTableName = strtolower($recordTableInfo->getTableFullName());
		$tableInfo = $from;
		if ($from instanceof TActiveRecord) {
			$tableInfo = $gateway->getRecordTableInfo($from);
		}
		$exclude = array_flip($exclude);
		//find first non-empty FK
		foreach ($tableInfo->getForeignKeys() as $fkeys) {
			$fkTable = strtolower($fkeys['table']);
			if ($fkTable === $matchingTableName || $fkTable === $matchingFullTableName) {
				foreach ($this->splitForeignKeys($fkeys['keys']) as $keys) {
					$hasFkField = !$loose && $this->getContext()->hasFkField();
					$key = $hasFkField ? $this->getFkFields($keys) : $keys;
					$key = array_diff_key($key, $exclude);
					if (!empty($key)) {
						return $key;
					}
				}
			}
		}

		// Fallback for stores with no foreign-key constraint metadata (e.g. a
		// document store): when the relation explicitly declares its foreign-key
		// field(s), map them positionally onto the referenced record's primary
		// key.  This lets relations work without schema-introspected FK metadata,
		// mirroring the column fallback in TActiveRecordGateway.
		if (!$loose && $this->getContext()->hasFkField()) {
			$key = array_diff_key($this->buildDeclaredForeignKeys($recordTableInfo), $exclude);
			if (!empty($key)) {
				return $key;
			}
		}

		//none found
		$matching = $gateway->getRecordTableInfo($matchesRecord)->getTableFullName();
		throw new TActiveRecordException(
			'ar_relations_missing_fk',
			$tableInfo->getTableFullName(),
			$matching
		);
	}

	/**
	 * Splits one foreign key entry of the table metadata into its constraints.
	 * A single constraint references each foreign column once. The SQLite metadata
	 * groups every constraint to the same table into one entry, so a repeated foreign
	 * column starts the next constraint.
	 * @param array $keys source column names as key and foreign column names as value.
	 * @return array[] one array of keys per constraint, in metadata order.
	 * @since 1.0.0 of prado-activerecord
	 */
	private function splitForeignKeys($keys)
	{
		$constraints = [];
		$current = [];
		foreach ($keys as $column => $foreignColumn) {
			if (in_array($foreignColumn, $current, true)) {
				$constraints[] = $current;
				$current = [];
			}
			$current[$column] = $foreignColumn;
		}
		$constraints[] = $current;
		return $constraints;
	}

	/**
	 * Builds the foreign-key map from the FK field(s) declared in the relation,
	 * mapping each declared field onto the referenced table's primary key(s) by
	 * position.  Used as a fallback when no schema FK metadata is available.
	 *
	 * @param \Prado\Data\Common\IDataTableInfo $referencedTableInfo metadata of
	 *   the table the foreign key references.
	 * @return array foreign-key field => referenced primary-key field pairs.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function buildDeclaredForeignKeys($referencedTableInfo): array
	{
		preg_match_all('/\s*(\S+\.)?([\w-]+)\s*/', $this->getContext()->getFkField(), $matching);
		$fkFields = $matching[2];
		$primary = array_values($referencedTableInfo->getPrimaryKeys());
		if (count($fkFields) === 0 || count($fkFields) !== count($primary)) {
			return [];
		}
		$keys = [];
		foreach ($fkFields as $i => $fkField) {
			$keys[$fkField] = $primary[$i];
		}
		return $keys;
	}

	/**
	 * @return array foreign key field names as key and object properties as value.
	 * @since 3.1.2
	 */
	abstract public function getRelationForeignKeys();

	/**
	 * Find matching foreign key fields from the 3rd element of an entry in TActiveRecord::$RELATION.
	 * Assume field names consist of [\w-] character sets. Prefix to the field names ending with a dot
	 * are ignored.
	 * @param mixed $fkeys
	 */
	private function getFkFields($fkeys)
	{
		$matching = [];
		preg_match_all('/\s*(\S+\.)?([\w-]+)\s*/', $this->getContext()->getFkField(), $matching);
		$fields = [];
		foreach ($fkeys as $fkName => $field) {
			if (in_array($fkName, $matching[2])) {
				$fields[$fkName] = $field;
			}
		}
		return $fields;
	}

	/**
	 * @param mixed $obj object or array to be hashed
	 * @param array $properties name of property for hashing the properties.
	 * @return string object hash using crc32 and serialize.
	 */
	protected function getObjectHash($obj, $properties)
	{
		$ids = [];
		foreach ($properties as $property) {
			$ids[] = is_object($obj) ? (string) $obj->getColumnValue($property) : (string) $obj[$property];
		}
		return serialize($ids);
	}

	/**
	 * Fetches the foreign objects using TActiveRecord::findAllByIndex()
	 * Repeated key tuples are sent once. More than {@see KEY_LIST_SIZE} tuples are
	 * fetched with one query per {@see KEY_LIST_SIZE} tuples when the criteria allows
	 * it ({@see getCanSplitKeyList()}).
	 * Each call passes a copy of the relation criteria, because findAllByIndex() adds
	 * the key condition to the criteria it receives. Key tuples that hold a null are
	 * skipped, and no query runs when none remain.
	 * @param array $fields field names
	 * @param array $indexValues foreign key index values.
	 * @return TActiveRecord[] foreign objects.
	 */
	protected function findForeignObjects($fields, $indexValues)
	{
		$indexValues = $this->getDistinctIndexValues($this->getNonNullIndexValues($indexValues));
		if (count($indexValues) === 0) {
			return [];
		}
		$finder = $this->getContext()->getForeignRecordFinder();
		if (count($indexValues) <= self::KEY_LIST_SIZE || !$this->getCanSplitKeyList()) {
			return $finder->findAllByIndex(clone $this->getCriteria(), $fields, $indexValues);
		}
		$objects = [];
		foreach (array_chunk($indexValues, self::KEY_LIST_SIZE) as $chunk) {
			foreach ($finder->findAllByIndex(clone $this->getCriteria(), $fields, $chunk) as $object) {
				$objects[] = $object;
			}
		}
		return $objects;
	}

	/**
	 * Removes repeated key tuples. Records that share a key, such as the tracks
	 * of one album in a BELONGS_TO relation, contribute one tuple.
	 * @param array $indexValues key tuples, one array of values per record
	 * @return array the distinct tuples, reindexed
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function getDistinctIndexValues($indexValues)
	{
		$distinct = [];
		foreach ($indexValues as $tuple) {
			$distinct[serialize(array_map('strval', $tuple))] = $tuple;
		}
		return array_values($distinct);
	}

	/**
	 * Returns whether the foreign objects can be fetched with one query per
	 * {@see KEY_LIST_SIZE} key tuples. A criteria with an ordering, a limit, or an
	 * offset applies to the whole result, so it runs as one query. A criteria that
	 * is not a {@see TSqlCriteria} runs as one query.
	 * @return bool true when the relation criteria has no ordering, limit, or offset.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function getCanSplitKeyList(): bool
	{
		$criteria = $this->getCriteria();
		return $criteria instanceof TSqlCriteria
			&& count($criteria->getOrdersBy()) === 0
			&& $criteria->getLimit() === null
			&& $criteria->getOffset() === null;
	}

	/**
	 * Removes the key tuples that hold a null. A null key matches no row, so a
	 * record whose key is null has no foreign objects.
	 * @param array $indexValues key tuples, one array of values per record
	 * @return array the tuples without a null value, reindexed
	 * @since 1.0.0 of prado-activerecord
	 */
	protected function getNonNullIndexValues($indexValues)
	{
		return array_values(array_filter($indexValues, fn ($tuple) => !in_array(null, $tuple, true)));
	}

	/**
	 * Obtain the foreign key index values from the results.
	 * @param array $keys property names
	 * @param array $results TActiveRecord results
	 * @return array foreign key index values.
	 */
	protected function getIndexValues($keys, $results)
	{
		if (!is_array($results) && !$results instanceof \ArrayAccess) {
			$results = [$results];
		}
		$values = [];
		foreach ($results as $result) {
			$value = [];
			foreach ($keys as $name) {
				$value[] = $result->getColumnValue($name);
			}
			$values[] = $value;
		}
		return $values;
	}

	/**
	 * Populate the results with the foreign objects found.
	 * @param array $results by reference, source results
	 * @param array $properties source property names
	 * @param array $fkObjects by reference, foreign objects
	 * @param array $fields foreign object field names.
	 */
	protected function populateResult(&$results, $properties, &$fkObjects, $fields)
	{
		$collections = [];
		foreach ($fkObjects as $fkObject) {
			$collections[$this->getObjectHash($fkObject, $fields)][] = $fkObject;
		}
		$this->setResultCollection($results, $collections, $properties);
	}

	/**
	 * Populates the result array with foreign objects (matched using foreign key hashed property values).
	 * @param array $results by reference
	 * @param array $collections by reference
	 * @param array $properties property names
	 */
	protected function setResultCollection(&$results, &$collections, $properties)
	{
		if (is_array($results) || $results instanceof \ArrayAccess) {
			for ($i = 0, $k = count($results); $i < $k; $i++) {
				$this->setObjectProperty($results[$i], $properties, $collections);
			}
		} else {
			$this->setObjectProperty($results, $properties, $collections);
		}
	}

	/**
	 * Sets the foreign objects to the given property on the source object.
	 * @param \Prado\Data\ActiveRecord\TActiveRecord $source source object.
	 * @param array $properties source properties
	 * @param array $collections by reference, foreign objects.
	 */
	protected function setObjectProperty($source, $properties, &$collections)
	{
		$hash = $this->getObjectHash($source, $properties);
		$prop = $this->getContext()->getProperty();
		$source->$prop = $collections[$hash] ?? [];
		$this->setInverseRecord($source, $collections[$hash] ?? []);
	}

	/**
	 * Sets the inverse relation of loaded related records to the record that owns
	 * them ({@see TActiveRecordRelationContext::getInverse()}).
	 * @param TActiveRecord $source the record whose relation was loaded.
	 * @param iterable $related the related records.
	 * @throws TActiveRecordException when the related class declares no such relation (`ar_relation_inverse_unknown`).
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function setInverseRecord($source, iterable $related): void
	{
		if (($inverse = $this->getContext()->getInverse()) === null) {
			return;
		}
		foreach ($related as $record) {
			if (!$record instanceof TActiveRecord) {
				continue;
			}
			if (($definition = $record->getRecordRelation($inverse)) === null) {
				throw new TActiveRecordException('ar_relation_inverse_unknown', $this->getContext()->getProperty(), $this->getSourceRecord()::class, $inverse, $record::class);
			}
			$record->{$definition[0]} = $source;
		}
	}

	/**
	 * Updates the associated foreign objects.
	 * @return bool true if all update are success (including if no update was required), false otherwise .
	 */
	abstract public function updateAssociatedRecords();
}
