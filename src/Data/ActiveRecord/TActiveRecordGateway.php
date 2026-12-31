<?php

/**
 * TActiveRecordGateway class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\Relations\TActiveRecordRelationContext;
use Prado\Data\Common\IDataSchemalessTableInfo;
use Prado\Data\Common\IDataMetaData;
use Prado\Data\Common\TDbTableColumn;
use Prado\Data\Common\TDbTableInfo;
use Prado\Data\DataGateway\TDataGatewayCommand;
use Prado\Data\DataGateway\TSqlCriteria;
use Prado\Data\IDataConnection;
use Prado\Data\TDbConnection;
use Prado\Prado;
use Prado\TComponentReflection;

/**
 * TActiveRecordGateway class
 *
 * TActiveRecordGateway executes SQL command queries and returns the data as arrays for finder methods.
 *
 * This gateway acts as the bridge between TActiveRecord models and the underlying database.
 * It handles all CRUD operations (Create, Read, Update, Delete) and provides methods for
 * finding records by various criteria.
 *
 * Each TActiveRecord subclass has a corresponding gateway instance managed by TActiveRecordManager.
 * The gateway uses TDataGatewayCommand to build and execute database-specific SQL commands.
 *
 * Example:
 * ```php
 * // Get the gateway from a record instance
 * $user = new UserRecord();
 * $gateway = $user->getRecordGateway();
 *
 * // Find a record by primary key
 * $data = $gateway->findRecordByPK($user, ['username' => 'admin']);
 *
 * // Insert a new record
 * $newUser = new UserRecord();
 * $newUser->username = 'newuser';
 * $newUser->email = 'new@example.com';
 * $gateway->insert($newUser);
 *
 * // Update existing record
 * $user->email = 'updated@example.com';
 * $gateway->update($user);
 *
 * // Delete a record
 * $gateway->delete($user);
 * ```
 *
 * {@see insertOrIgnore()} and {@see upsert()} write a record that may conflict with an
 * existing key, through the data gateway command's `insertOrIgnore()` and `upsert()`.
 *
 * A table whose metadata reports itself schemaless, such as a document collection, takes
 * its insert and update values from the record's public properties ({@see getIsSchemaless()}).
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TActiveRecordGateway extends \Prado\TComponent
{
	public const DEFAULT_DATA_GATEWAY_CLASS = \Prado\Data\DataGateway\TDataGatewayCommand::class;

	/**
	 * Defaults to {@see \Prado\Data\ActiveRecord\TActiveRecordGateway::DEFAULT_GATEWAY_CLASS DEFAULT_GATEWAY_CLASS}
	 * @var string
	 */
	private $_dataGatewayClass = self::DEFAULT_DATA_GATEWAY_CLASS;
	private $_manager;
	/**
	 * @var \WeakMap<IDataConnection, array<string, TDbTableInfo>> table information per connection and table name
	 */
	private \WeakMap $_tables;
	/**
	 * @var \WeakMap<IDataConnection, IDataMetaData> meta data reader per connection
	 */
	private \WeakMap $_meta;
	private $_commandBuilders = [];
	private $_currentRecord;

	/**
	 * Constant name for specifying optional table name in TActiveRecord.
	 */
	public const TABLE_CONST = 'TABLE';
	/**
	 * Method name for returning optional table name in in TActiveRecord
	 */
	public const TABLE_METHOD = 'table';

	/**
	 * Record gateway constructor.
	 * @param TActiveRecordManager $manager
	 */
	public function __construct(TActiveRecordManager $manager)
	{
		$this->_manager = $manager;
		$this->_tables = new \WeakMap();
		$this->_meta = new \WeakMap();
		parent::__construct();
	}

	/**
	 * @return TActiveRecordManager record manager.
	 */
	protected function getManager()
	{
		return $this->_manager;
	}

	/**
	 * Gets the table name from the 'TABLE' constant of the active record
	 * class if defined, then from its 'table()' method, otherwise uses the class
	 * name without its namespace, in lower case, as table name.
	 * @param TActiveRecord $record active record instance
	 * @return string table name for the given record class.
	 */
	protected function getRecordTableName(TActiveRecord $record)
	{
		$class = TComponentReflection::getReflectionClassByType($record::class);
		if ($class->hasConstant(self::TABLE_CONST)) {
			$value = $class->getConstant(self::TABLE_CONST);
			if (empty($value)) {
				throw new TActiveRecordException(
					'ar_invalid_tablename_property',
					$record::class,
					self::TABLE_CONST
				);
			}
			return $value;
		} elseif ($class->hasMethod(self::TABLE_METHOD)) {
			// @phpstan-ignore method.notFound
			$value = $record->{self::TABLE_METHOD}();
			if (empty($value)) {
				throw new TActiveRecordException(
					'ar_invalid_tablename_method',
					$record::class,
					self::TABLE_METHOD
				);
			}
			return $value;
		} else {
			return strtolower($class->getShortName());
		}
	}

	/**
	 * Returns table information, trys the application cache first.
	 * @param TActiveRecord $record
	 * @return TDbTableInfo table information.
	 */
	public function getRecordTableInfo(TActiveRecord $record)
	{
		$tableName = $this->getRecordTableName($record);
		return $this->getTableInfo($record->getDbConnection(), $tableName);
	}

	/**
	 * Returns table information for table in the database connection, trys the
	 * application cache first.
	 *
	 * The table information is kept per connection object, and the meta data is
	 * read through that connection. Two connections with the same connection
	 * string, such as two `sqlite::memory:` databases, each read their own tables.
	 * The application cache key is the connection string and the table name.
	 * @param IDataConnection $connection database connection
	 * @param string $tableName table name
	 * @return TDbTableInfo table details.
	 */
	public function getTableInfo(IDataConnection $connection, $tableName)
	{
		$tables = $this->_tables[$connection] ?? [];
		if (!isset($tables[$tableName])) {
			//call this first to ensure that unserializing the cache
			//will find the correct driver dependent classes.
			if (!isset($this->_meta[$connection])) {
				$this->_meta[$connection] = $connection->getDbMetaData();
			}

			$connStr = $connection instanceof TDbConnection
				? $connection->getConnectionString()
				: $connection->getDriverName() . ':' . spl_object_id($connection);
			$key = $connStr . $tableName;
			$tableInfo = null;
			if (($cache = $this->getManager()->getCache()) !== null) {
				$tableInfo = $cache->get($key);
			}
			if (empty($tableInfo)) {
				$tableInfo = $this->_meta[$connection]->getTableInfo($tableName);
				if ($cache !== null) {
					$cache->set($key, $tableInfo);
				}
			}
			$tables[$tableName] = $tableInfo;
			$this->_tables[$connection] = $tables;
		}
		return $tables[$tableName];
	}

	/**
	 * @param TActiveRecord $record
	 * @return TDataGatewayCommand
	 */
	public function getCommand(TActiveRecord $record)
	{
		$conn = $record->getDbConnection();
		$connStr = $conn->getConnectionString();
		$tableInfo = $this->getRecordTableInfo($record);
		if (!isset($this->_commandBuilders[$connStr])) {
			$builder = $tableInfo->createCommandBuilder($record->getDbConnection());
			$command = Prado::createComponent($this->getDataGatewayClass(), $builder);
			$command->attachEventHandler('OnCreateCommand', [$this, 'onCreateCommand']);
			$command->attachEventHandler('OnExecuteCommand', [$this, 'onExecuteCommand']);
			$this->_commandBuilders[$connStr] = $command;
		}
		// Connections with the same connection string share the command. Its builder
		// runs the SQL on the connection of the record it was last prepared for.
		$this->_commandBuilders[$connStr]->getBuilder()->setDbConnection($conn);
		$this->_commandBuilders[$connStr]->getBuilder()->setTableInfo($tableInfo);
		$this->_currentRecord = $record;
		return $this->_commandBuilders[$connStr];
	}

	/**
	 * Set implementation class of DataGatewayCommand
	 * @param string $value
	 */
	public function setDataGatewayClass($value)
	{
		$this->_dataGatewayClass = (string) $value;
	}

	/**
	 * @return string the implementation class of DataGatewayCommand. Defaults to {@see \Prado\Data\ActiveRecord\TActiveRecordGateway::DEFAULT_DATA_GATEWAY_CLASS DEFAULT_DATA_GATEWAY_CLASS}
	 */
	public function getDataGatewayClass()
	{
		return $this->_dataGatewayClass;
	}

	/**
	 * Raised when a command is prepared and parameter binding is completed.
	 * The parameter object is TDataGatewayEventParameter of which the
	 * {@see \Prado\Data\DataGateway\TDataGatewayEventParameter::getCommand Command} property can be
	 * inspected to obtain the sql query to be executed.
	 * This method also raises the OnCreateCommand event on the ActiveRecord
	 * object calling this gateway.
	 * @param TDataGatewayCommand $sender originator
	 * @param \Prado\Data\DataGateway\TDataGatewayEventParameter $param
	 */
	public function onCreateCommand($sender, $param)
	{
		$this->raiseEvent('OnCreateCommand', $this, $param);
		if ($this->_currentRecord !== null) {
			$this->_currentRecord->onCreateCommand($param);
		}
	}

	/**
	 * Raised when a command is executed and the result from the database was returned.
	 * The parameter object is TDataGatewayResultEventParameter of which the
	 * {@see \Prado\Data\DataGateway\TDataGatewayEventParameter::getResult Result} property contains
	 * the data return from the database. The data returned can be changed
	 * by setting the {@see \Prado\Data\DataGateway\TDataGatewayEventParameter::setResult Result} property.
	 * This method also raises the OnCreateCommand event on the ActiveRecord
	 * object calling this gateway.
	 * @param TDataGatewayCommand $sender originator
	 * @param \Prado\Data\DataGateway\TDataGatewayResultEventParameter $param
	 */
	public function onExecuteCommand($sender, $param)
	{
		$this->raiseEvent('OnExecuteCommand', $this, $param);
		if ($this->_currentRecord !== null) {
			$this->_currentRecord->onExecuteCommand($param);
		}
	}

	/**
	 * Returns record data matching the given primary key(s). If the table uses
	 * composite key, specify the name value pairs as an array.
	 * @param TActiveRecord $record active record instance.
	 * @param array $keys primary name value pairs
	 * @return array record data
	 */
	public function findRecordByPK(TActiveRecord $record, $keys)
	{
		$command = $this->getCommand($record);
		return $command->findByPk($keys);
	}

	/**
	 * Returns records matching the list of given primary keys.
	 * @param TActiveRecord $record active record instance.
	 * @param array $keys list of primary name value pairs
	 * @return \Prado\Data\TDbDataReader matching data.
	 */
	public function findRecordsByPks(TActiveRecord $record, $keys)
	{
		return $this->getCommand($record)->findAllByPk($keys);
	}


	/**
	 * Returns record data matching the given critera. If $iterator is true, it will
	 * return multiple rows as TDbDataReader otherwise it returns the <b>first</b> row data.
	 * @param TActiveRecord $record active record finder instance.
	 * @param TActiveRecordCriteria $criteria search criteria.
	 * @param bool $iterator true to return multiple rows as iterator, false returns first row.
	 * @return mixed matching data.
	 */
	public function findRecordsByCriteria(TActiveRecord $record, $criteria, $iterator = false)
	{
		$command = $this->getCommand($record);
		return $iterator ? $command->findAll($criteria) : $command->find($criteria);
	}

	/**
	 * Return record data from sql query.
	 * @param TActiveRecord $record active record finder instance.
	 * @param TActiveRecordCriteria $criteria sql query
	 * @return \Prado\Data\TDbDataReader result.
	 */
	public function findRecordBySql(TActiveRecord $record, $criteria)
	{
		return $this->getCommand($record)->findBySql($criteria);
	}

	/**
	 * Return record data from sql query.
	 * @param TActiveRecord $record active record finder instance.
	 * @param TActiveRecordCriteria $criteria sql query
	 * @return \Prado\Data\TDbDataReader result iterator.
	 */
	public function findRecordsBySql(TActiveRecord $record, $criteria)
	{
		return $this->getCommand($record)->findAllBySql($criteria);
	}

	/**
	 * Returns the number of records matching the given index fields and values.
	 * Uses SQL clause "(fields) IN (values)" for matching.
	 * @param TActiveRecord $record active record finder instance.
	 * @param TActiveRecordCriteria $criteria search criteria.
	 * @param array $fields field names to match.
	 * @param array $values matching field values.
	 * @return int number of records.
	 */
	public function findRecordsByIndex(TActiveRecord $record, $criteria, $fields, $values)
	{
		return $this->getCommand($record)->findAllByIndex($criteria, $fields, $values);
	}

	/**
	 * Returns the number of records that match the given criteria.
	 * @param TActiveRecord $record active record finder instance.
	 * @param TActiveRecordCriteria $criteria search criteria
	 * @return int number of records.
	 */
	public function countRecords(TActiveRecord $record, $criteria)
	{
		return $this->getCommand($record)->count($criteria);
	}

	/**
	 * Insert a new record.
	 * @param TActiveRecord $record new record.
	 * @return int number of rows affected.
	 */
	public function insert(TActiveRecord $record)
	{
		//$this->updateAssociatedRecords($record,true);
		$result = $this->getCommand($record)->insert($this->getInsertValues($record));
		if ($result) {
			$this->updatePostInsert($record);
			$this->updateRecordKeys($record, $this->getCommand($record)->getTableInfo());
		}
		//$this->updateAssociatedRecords($record);
		return $result;
	}

	/**
	 * Sets the last insert ID to the corresponding property of the record if available.
	 * When the driver reports no ID, the conflict columns find the written row.
	 * @param TActiveRecord $record record for insertion
	 * @param ?array $conflictColumns the conflict target columns of an insertOrIgnore() or upsert().
	 */
	protected function updatePostInsert($record, ?array $conflictColumns = null)
	{
		$command = $this->getCommand($record);
		$tableInfo = $command->getTableInfo();
		foreach ($tableInfo->getColumns() as $name => $column) {
			if ($column->hasSequence()) {
				$value = $command->getLastInsertID();
				if (!$value && !empty($conflictColumns)) {
					$value = $this->findConflictRowValue($record, $conflictColumns, $name);
				}
				$record->setColumnValue($name, $value);
			}
		}
	}

	/**
	 * Reads a column of the row that matches the record's conflict columns.
	 * DB2 and Firebird report no identity value after a MERGE statement; the written row supplies it.
	 * @param TActiveRecord $record the written record.
	 * @param array $conflictColumns the conflict target columns.
	 * @param string $name the column to read.
	 * @return mixed the column value, or null when no row matches.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function findConflictRowValue(TActiveRecord $record, array $conflictColumns, string $name): mixed
	{
		$command = $this->getCommand($record);
		$tableInfo = $command->getTableInfo();
		$conditions = [];
		$parameters = [];
		foreach ($conflictColumns as $column) {
			$conditions[] = $tableInfo->getColumn($column)->getColumnName() . ' = ?';
			$parameters[] = $record->getColumnValue($column);
		}
		$row = $command->find(new TSqlCriteria(implode(' AND ', $conditions), $parameters));
		if (!is_array($row)) {
			return null;
		}
		return array_change_key_case($row)[strtolower($name)] ?? null;
	}

	/**
	 * @param TActiveRecord $record
	 * @return array insert values.
	 */
	protected function getInsertValues(TActiveRecord $record)
	{
		$values = [];
		$tableInfo = $this->getCommand($record)->getTableInfo();
		if ($this->getIsSchemaless($tableInfo)) {
			return array_filter($record->getRecordColumnValues(), fn ($value) => $value !== null);
		}
		foreach ($tableInfo->getColumns() as $name => $column) {
			if ($column->getIsExcluded()) {
				continue;
			}
			$value = $record->getColumnValue($name);
			if (!$column->getAllowNull() && $value === null && !$column->hasSequence() && ($column->getDefaultValue() === TDbTableColumn::UNDEFINED_VALUE)) {
				throw new TActiveRecordException(
					'ar_value_must_not_be_null',
					$record::class,
					$tableInfo->getTableFullName(),
					$name
				);
			}
			if ($value !== null) {
				$values[$name] = $value;
			}
		}
		return $values;
	}

	/**
	 * Inserts a new record unless it conflicts with an existing key.
	 * Conflict columns route the insert through `upsert()` with no update data, which targets them.
	 * A result of 0, which DB2 returns after a MERGE, is a written row.
	 * @param TActiveRecord $record new record.
	 * @param ?array $conflictColumns the conflict target columns; null leaves the target to the driver.
	 * @return mixed the last insert ID, true when the table has no sequence, or false when the row conflicts.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function insertOrIgnore(TActiveRecord $record, ?array $conflictColumns = null): mixed
	{
		$command = $this->getCommand($record);
		$values = $this->getInsertValues($record);
		$result = $conflictColumns === null ? $command->insertOrIgnore($values) : $command->upsert($values, [], $conflictColumns);
		if ($result !== false) {
			$this->updatePostInsert($record, $conflictColumns);
			$this->updateRecordKeys($record, $this->getCommand($record)->getTableInfo());
		}
		return $result;
	}

	/**
	 * Inserts a record, or updates the existing row it conflicts with.
	 * @param TActiveRecord $record record to insert or update.
	 * @param ?array $updateData the update data, as {@see TActiveRecord::upsert()} describes it.
	 * @param ?array $conflictColumns the conflict target columns; null targets the primary key.
	 * @return mixed the last insert ID, true when no ID is available, or false when nothing is written.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function upsert(TActiveRecord $record, ?array $updateData = null, ?array $conflictColumns = null): mixed
	{
		$result = $this->getCommand($record)->upsert($this->getInsertValues($record), $updateData, $conflictColumns);
		if ($result !== false) {
			$this->updatePostInsert($record, $conflictColumns);
			$this->updateRecordKeys($record, $this->getCommand($record)->getTableInfo());
		}
		return $result;
	}

	/**
	 * Update the record. The row is selected by the key the record was read with
	 * ({@see TActiveRecord::getRecordKeys()}), and a primary key column whose value
	 * changed since is written. A schemaless table selects the row by the current values.
	 * @param TActiveRecord $record dirty record.
	 * @return int number of rows affected.
	 */
	public function update(TActiveRecord $record)
	{
		//$this->updateAssociatedRecords($record,true);
		[$data, $current] = $this->getUpdateValues($record);
		$command = $this->getCommand($record);
		$tableInfo = $command->getTableInfo();
		[$values, $keys] = $this->applyRecordKeys($record, $data, $current);
		if ($keys === $current || $this->getIsSchemaless($tableInfo)) {
			$result = $command->updateByPk($data, $current);
		} else {
			// The key columns are both written and matched, so the condition binds by position.
			$conditions = [];
			foreach ($keys as $name => $value) {
				$conditions[] = $tableInfo->getColumn($name)->getColumnName() . ' = ?';
			}
			$result = $command->update($values, new TSqlCriteria(implode(' AND ', $conditions), array_values($keys)));
		}
		if ($result) {
			$record->setRecordKeys($current);
		}
		//$this->updateAssociatedRecords($record);
		return $result;
	}

	/**
	 * Stores the record's current primary key values as the key of its row.
	 * @param TActiveRecord $record a record read from or written to the database.
	 * @param ?\Prado\Data\Common\IDataTableInfo $tableInfo the record's table; null reads it from the record.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function updateRecordKeys(TActiveRecord $record, $tableInfo = null): void
	{
		$tableInfo ??= $this->getRecordTableInfo($record);
		$keys = [];
		foreach ($tableInfo->getPrimaryKeys() as $name) {
			$keys[$name] = $record->getColumnValue($name);
		}
		$record->setRecordKeys($keys);
	}

	/**
	 * Selects the row to update by the key the record was read with.
	 * A primary key column whose value changed since moves to the update values,
	 * and the key the record was read with takes its place in the row selection.
	 * A record without stored keys, or with keys for other columns, is unchanged.
	 * @param TActiveRecord $record the record to update.
	 * @param array $values column name => value to write.
	 * @param array $primary primary key column name => current value.
	 * @return array{0: array, 1: array} the update values and the row selection.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function applyRecordKeys(TActiveRecord $record, array $values, array $primary): array
	{
		$loaded = $record->getRecordKeys();
		if ($loaded === null || array_keys($loaded) !== array_keys($primary)) {
			return [$values, $primary];
		}
		foreach ($primary as $name => $value) {
			if (!$this->isSameKeyValue($loaded[$name], $value)) {
				$values[$name] = $value;
				$primary[$name] = $loaded[$name];
			}
		}
		return [$values, $primary];
	}

	/**
	 * Compares two primary key values. Scalars compare as strings, because a driver
	 * may return an integer key as a string.
	 * @param mixed $a the first value.
	 * @param mixed $b the second value.
	 * @return bool true when both name the same key value.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function isSameKeyValue($a, $b): bool
	{
		if (is_scalar($a) && is_scalar($b)) {
			return (string) $a === (string) $b;
		}
		return $a === $b;
	}

	protected function getUpdateValues(TActiveRecord $record)
	{
		$values = [];
		$tableInfo = $this->getCommand($record)->getTableInfo();
		$primary = [];
		if ($this->getIsSchemaless($tableInfo)) {
			$primaryKeys = $tableInfo->getPrimaryKeys();
			foreach ($record->getRecordColumnValues() as $name => $value) {
				if (in_array($name, $primaryKeys, true)) {
					$primary[$name] = $value;
				} else {
					$values[$name] = $value;
				}
			}
			return [$values, $primary];
		}
		foreach ($tableInfo->getColumns() as $name => $column) {
			if ($column->getIsExcluded()) {
				continue;
			}
			$value = $record->getColumnValue($name);
			if (!$column->getAllowNull() && $value === null && ($column->getDefaultValue() === TDbTableColumn::UNDEFINED_VALUE)) {
				throw new TActiveRecordException(
					'ar_value_must_not_be_null',
					$record::class,
					$tableInfo->getTableFullName(),
					$name
				);
			}
			if ($column->getIsPrimaryKey()) {
				$primary[$name] = $value;
			} else {
				$values[$name] = $value;
			}
		}
		return [$values, $primary];
	}

	/**
	 * Returns whether a table is schemaless: its metadata implements
	 * {@see IDataSchemalessTableInfo} and reports `isSchemaless()`, as a
	 * document collection without a validator does.
	 *
	 * | Table | Insert values | Update values |
	 * |---|---|---|
	 * | schemaless | {@see TActiveRecord::getRecordColumnValues()} without nulls | the same, with nulls; the metadata's primary keys select the row |
	 * | any other | the metadata's columns | the metadata's columns |
	 * @param \Prado\Data\Common\IDataTableInfo $tableInfo the table or collection metadata.
	 * @return bool true when the values come from the record's properties.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function getIsSchemaless($tableInfo): bool
	{
		return $tableInfo instanceof IDataSchemalessTableInfo && $tableInfo->isSchemaless();
	}

	protected function updateAssociatedRecords(TActiveRecord $record, $updateBelongsTo = false)
	{
		$context = new TActiveRecordRelationContext($record);
		return $context->updateAssociatedRecords($updateBelongsTo);
	}

	/**
	 * Delete the record. The row is selected by the key the record was read with
	 * ({@see TActiveRecord::getRecordKeys()}), else by its current primary key values.
	 * @param TActiveRecord $record record to be deleted.
	 * @return int number of rows affected.
	 */
	public function delete(TActiveRecord $record)
	{
		$primary = $this->getPrimaryKeyValues($record);
		$loaded = $record->getRecordKeys();
		if ($loaded !== null && array_keys($loaded) === array_keys($primary)) {
			$primary = $loaded;
		}
		return $this->getCommand($record)->deleteByPk($primary);
	}

	protected function getPrimaryKeyValues(TActiveRecord $record)
	{
		$tableInfo = $this->getCommand($record)->getTableInfo();
		$primary = [];
		foreach ($tableInfo->getColumns() as $name => $column) {
			if ($column->getIsPrimaryKey()) {
				$primary[$name] = $record->getColumnValue($name);
			}
		}
		return $primary;
	}

	/**
	 * Delete multiple records using primary keys.
	 * @param TActiveRecord $record finder instance.
	 * @param mixed $keys
	 * @return int number of rows deleted.
	 */
	public function deleteRecordsByPk(TActiveRecord $record, $keys)
	{
		return $this->getCommand($record)->deleteByPk($keys);
	}

	/**
	 * Delete multiple records by criteria.
	 * @param TActiveRecord $record active record finder instance.
	 * @param TActiveRecordCriteria $criteria search criteria
	 * @return int number of records.
	 */
	public function deleteRecordsByCriteria(TActiveRecord $record, $criteria)
	{
		return $this->getCommand($record)->delete($criteria);
	}
}
