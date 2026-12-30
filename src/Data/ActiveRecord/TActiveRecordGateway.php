<?php

declare(strict_types=1);

/**
 * TActiveRecordGateway class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordStaleException;
use Prado\Data\ActiveRecord\Relations\TActiveRecordRelationContext;
use Prado\Data\Common\IDataSchemalessTableInfo;
use Prado\Data\Common\IDataCriteriaBuilder;
use Prado\Data\Common\IDataMetaData;
use Prado\Data\Common\TDbTableColumn;
use Prado\Data\Common\IDataTableInfo;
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
	/**
	 * The command builder class the gateway creates for a table when `DataGatewayClass` is not set.
	 */
	public const DEFAULT_DATA_GATEWAY_CLASS = \Prado\Data\DataGateway\TDataGatewayCommand::class;

	/**
	 * Defaults to {@see \Prado\Data\ActiveRecord\TActiveRecordGateway::DEFAULT_GATEWAY_CLASS DEFAULT_GATEWAY_CLASS}
	 * @var string
	 */
	private $_dataGatewayClass = self::DEFAULT_DATA_GATEWAY_CLASS;
	private $_manager;
	/**
	 * @var \WeakMap<IDataConnection, array<string, IDataTableInfo>> table information per connection and table name
	 */
	private \WeakMap $_tables;
	/**
	 * @var \WeakMap<IDataConnection, IDataMetaData> meta data reader per connection
	 */
	private \WeakMap $_meta;
	private $_commandBuilders = [];
	private $_currentRecord;
	/**
	 * @var array<int, array{0: bool, 1: mixed}> one entry per insert in progress, innermost
	 *   last: whether the generated key was read, and the key.
	 */
	private $_insertIds = [];

	/**
	 * Constant name for specifying optional table name in TActiveRecord.
	 */
	public const TABLE_CONST = 'TABLE';
	/**
	 * Method name for returning optional table name in in TActiveRecord
	 */
	public const TABLE_METHOD = 'table';

	/**
	 * @var ?\WeakMap<object, int> the number of savepoints {@see transaction()} holds per connection.
	 */
	private ?\WeakMap $_savepoints = null;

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
	 * Runs a function inside a transaction on a connection. Without an active
	 * transaction it begins one, commits it when the function returns, and rolls it
	 * back when the function throws. Inside an active transaction it sets a savepoint,
	 * releases it when the function returns, and rolls back to it when the function
	 * throws. The exception is thrown again in both cases.
	 *
	 * A transaction that the function ends itself is left as it is.
	 *
	 * With `$retries`, a transaction this call began runs again after a rollback
	 * when the database reported a deadlock or a serialization failure
	 * ({@see isRetryableException()}), up to that many more times. A call inside an
	 * active transaction does not retry, because the database has ended or doomed
	 * the outer transaction.
	 * @param TDbConnection $connection the connection.
	 * @param callable $work the function; it receives the connection.
	 * @param int $retries the number of times to run the function again after a deadlock.
	 * @return mixed the value the function returns.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function transaction(TDbConnection $connection, callable $work, int $retries = 0): mixed
	{
		$connection->setActive(true);
		if ($connection->getCurrentTransaction() === null) {
			for ($attempt = 1; ; $attempt++) {
				$transaction = $connection->beginTransaction();
				try {
					$result = $work($connection);
					if ($transaction->getActive()) {
						$transaction->commit();
					}
					return $result;
				} catch (\Throwable $e) {
					if ($transaction->getActive()) {
						try {
							$transaction->rollback();
						} catch (\Throwable) {
							// The exception of the function is the one to report.
						}
					}
					if ($attempt > $retries || !$this->isRetryableException($e)) {
						throw $e;
					}
					$this->waitBeforeRetry($attempt);
				}
			}
		}
		$this->_savepoints ??= new \WeakMap();
		$depth = ($this->_savepoints[$connection] ?? 0) + 1;
		$this->_savepoints[$connection] = $depth;
		$name = 'arsp' . $depth;
		try {
			$this->createSavepoint($connection, $name);
			$result = $work($connection);
		} catch (\Throwable $e) {
			if ($connection->getCurrentTransaction() !== null) {
				try {
					$this->rollbackSavepoint($connection, $name);
				} catch (\Throwable) {
					// The exception of the function is the one to report.
				}
			}
			throw $e;
		} finally {
			$this->_savepoints[$connection] = $depth - 1;
		}
		if ($connection->getCurrentTransaction() !== null) {
			$this->releaseSavepoint($connection, $name);
		}
		return $result;
	}

	/**
	 * Decides whether an exception reports a deadlock, a serialization failure, or a
	 * lock timeout, after which the same transaction can succeed when it runs again.
	 * The framework wraps a driver error in a `TDbException` that keeps its message,
	 * so the messages of the exception and of its previous exceptions are read.
	 *
	 * | Match | Reported by |
	 * |---|---|
	 * | `SQLSTATE[40001]` | every driver, for a serialization failure; MySQL, SQL Server, DB2, and Firebird for a deadlock |
	 * | `SQLSTATE[40P01]` | PostgreSQL, for a deadlock |
	 * | `ORA-00060`, `ORA-08177` | Oracle, for a deadlock and a serialization failure |
	 * | the word `deadlock` | drivers that report it without the state |
	 * | `Lock wait timeout` | MySQL |
	 * | `database is locked`, `database table is locked` | SQLite |
	 * @param \Throwable $exception the exception the function or the commit threw.
	 * @return bool true when {@see transaction()} may run the function again.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function isRetryableException(\Throwable $exception): bool
	{
		for ($e = $exception; $e !== null; $e = $e->getPrevious()) {
			if ($e instanceof \PDOException && in_array($e->errorInfo[0] ?? null, ['40001', '40P01'], true)) {
				return true;
			}
			if (preg_match('/SQLSTATE\[(?:40001|40P01)\]|ORA-00060|ORA-08177|deadlock|lock wait timeout|database (?:table )?is locked/i', $e->getMessage()) === 1) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Waits before {@see transaction()} runs the function again: a random time of up
	 * to 50 milliseconds times the attempt number, so two transactions that met in a
	 * deadlock do not start again together.
	 * @param int $attempt the number of the attempt that failed, from 1.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function waitBeforeRetry(int $attempt): void
	{
		usleep(random_int(1000, 50000) * $attempt);
	}

	/**
	 * Sets a savepoint in the active transaction.
	 *
	 * | Driver | Statement |
	 * |---|---|
	 * | SQL Server | `SAVE TRANSACTION name` |
	 * | DB2 | `SAVEPOINT name ON ROLLBACK RETAIN CURSORS` |
	 * | any other | `SAVEPOINT name` |
	 * @param TDbConnection $connection the connection.
	 * @param string $name the savepoint name.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function createSavepoint(TDbConnection $connection, string $name): void
	{
		$sql = match ($this->getSavepointDialect($connection)) {
			'sqlsrv' => 'SAVE TRANSACTION ' . $name,
			'ibm' => 'SAVEPOINT ' . $name . ' ON ROLLBACK RETAIN CURSORS',
			default => 'SAVEPOINT ' . $name,
		};
		$connection->getPdoInstance()->exec($sql);
	}

	/**
	 * Releases a savepoint. SQL Server and Oracle have no statement for it and keep
	 * the savepoint until the transaction ends.
	 * @param TDbConnection $connection the connection.
	 * @param string $name the savepoint name.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function releaseSavepoint(TDbConnection $connection, string $name): void
	{
		if (!in_array($this->getSavepointDialect($connection), ['sqlsrv', 'oci'], true)) {
			$connection->getPdoInstance()->exec('RELEASE SAVEPOINT ' . $name);
		}
	}

	/**
	 * Rolls the active transaction back to a savepoint. The transaction stays open.
	 * @param TDbConnection $connection the connection.
	 * @param string $name the savepoint name.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function rollbackSavepoint(TDbConnection $connection, string $name): void
	{
		$sql = $this->getSavepointDialect($connection) === 'sqlsrv'
			? 'ROLLBACK TRANSACTION ' . $name
			: 'ROLLBACK TO SAVEPOINT ' . $name;
		$connection->getPdoInstance()->exec($sql);
	}

	/**
	 * @param TDbConnection $connection the connection.
	 * @return string `sqlsrv` for the SQL Server drivers, `oci`, `ibm`, or an empty string for the standard syntax.
	 */
	private function getSavepointDialect(TDbConnection $connection): string
	{
		$driver = strtolower((string) $connection->getDriverName());
		return match ($driver) {
			'sqlsrv', 'mssql', 'dblib' => 'sqlsrv',
			'oci', 'ibm' => $driver,
			default => '',
		};
	}

	/**
	 * @return TActiveRecordManager record manager.
	 */
	protected function getManager()
	{
		return $this->_manager;
	}

	/**
	 * Gets the table name from the {@see \Prado\Data\ActiveRecord\Attributes\TRecordTable}
	 * attribute of the active record class or a parent, then from the 'TABLE' constant
	 * if defined, then from its 'table()' method, otherwise uses the class
	 * name without its namespace, in lower case, as table name.
	 * @param TActiveRecord $record active record instance
	 * @return string table name for the given record class.
	 */
	protected function getRecordTableName(TActiveRecord $record)
	{
		if (($value = $record::getRecordDefinition()->getTableName()) !== null) {
			if ($value === '') {
				throw new TActiveRecordException('ar_invalid_tablename_attribute', $record::class);
			}
			return $value;
		}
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
	 * @return IDataTableInfo|TDbTableInfo table information.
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
	 * @return IDataTableInfo|TDbTableInfo table details: a TDbTableInfo for a SQL driver.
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
			if (!$tableInfo instanceof IDataTableInfo) {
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
	 * Returns the command builder for the table of a record on the record's connection.
	 * The gateway keeps one per connection and table.
	 * @param TActiveRecord $record the record.
	 * @return TDataGatewayCommand the command builder.
	 */
	public function getCommand(TActiveRecord $record)
	{
		$conn = $record->getDbConnection();
		if (!$conn instanceof \Prado\Data\IDataConnection) {
			throw new TActiveRecordException('ar_invalid_db_connection', $record::class);
		}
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
	 * The generated key of an insert is read before the event is raised, so a handler
	 * that inserts another row leaves the key of the first insert unchanged.
	 * @param TDataGatewayCommand $sender originator
	 * @param \Prado\Data\DataGateway\TDataGatewayResultEventParameter $param
	 */
	public function onExecuteCommand($sender, $param)
	{
		$this->captureInsertId($sender, $param);
		$this->raiseEvent('OnExecuteCommand', $this, $param);
		if ($this->_currentRecord !== null) {
			$this->_currentRecord->onExecuteCommand($param);
		}
	}

	/**
	 * Starts an insert. The next executed command is the insert statement, and
	 * {@see captureInsertId()} reads its generated key.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function beginInsert(): void
	{
		$this->_insertIds[] = [false, null];
	}

	/**
	 * Ends the insert that {@see beginInsert()} started.
	 * @return array{0: bool, 1: mixed} whether the generated key was read, and the key.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function endInsert(): array
	{
		return array_pop($this->_insertIds) ?? [false, null];
	}

	/**
	 * Reads the generated key of the innermost insert when its statement wrote a row.
	 * The key is read once per insert, from the command that executed the statement.
	 * @param TDataGatewayCommand $sender the command that executed the statement.
	 * @param \Prado\Data\DataGateway\TDataGatewayResultEventParameter $param the execution result.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function captureInsertId($sender, $param): void
	{
		$last = count($this->_insertIds) - 1;
		if ($last < 0 || $this->_insertIds[$last][0]) {
			return;
		}
		$result = $param->getResult();
		if (is_int($result) && $result > 0) {
			$this->_insertIds[$last] = [true, $sender->getLastInsertID()];
		} else {
			// No row was written or the result is not a row count; the key is read after the command returns.
			$this->_insertIds[$last] = [true, null];
		}
	}

	/**
	 * Checks the shape of primary key values against the key of the table. A table
	 * without a primary key and an empty value list pass; the command reports them.
	 *
	 * | Key | Values | Result |
	 * |---|---|---|
	 * | composite | a set whose count differs from the key | `ar_pk_value_count_mismatch` |
	 * | one column | several values for one row | `ar_primary_key_is_scalar` |
	 *
	 * @param \Prado\Data\Common\TDbTableInfo $tableInfo the table of the record.
	 * @param array $keys the values of one row, or of several rows when $many is true.
	 * @param bool $many true when $keys may hold one set of values per row.
	 * @throws TActiveRecordException if the values do not fit the key.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function checkPrimaryKeyValues($tableInfo, array $keys, bool $many): void
	{
		$primary = $tableInfo->getPrimaryKeys();
		$count = count($primary);
		if ($count === 0 || $keys === []) {
			return;
		}
		$isList = is_array(reset($keys));
		if ($count === 1) {
			if (!$many && !$isList && count($keys) > 1) {
				throw new TActiveRecordException('ar_primary_key_is_scalar', $tableInfo->getTableFullName(), $primary[0], implode(', ', array_map('strval', $keys)));
			}
			return;
		}
		if ($isList && !$many) {
			return;
		}
		foreach ($isList ? $keys : [$keys] as $values) {
			if (!is_array($values) || count($values) !== $count) {
				throw new TActiveRecordException('ar_pk_value_count_mismatch', $tableInfo->getTableFullName());
			}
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
		$builder = $command->getBuilder();
		if ($keys !== null) {
			$this->checkPrimaryKeyValues($command->getTableInfo(), is_array($keys) ? $keys : [$keys], false);
		}
		$select = $this->getSelectColumns($record, $command->getTableInfo());
		if ($keys === null || $select === null || !$builder instanceof IDataCriteriaBuilder) {
			return $command->findByPk($keys);
		}
		$criteria = $builder->createPrimaryKeyCriteria($keys);
		if (!$criteria instanceof TSqlCriteria) {
			return $command->findByPk($keys);
		}
		$criteria->setSelect($select);
		return $command->find($this->applyDeletedRows($record, $criteria));
	}

	/**
	 * Returns records matching the list of given primary keys.
	 * @param TActiveRecord $record active record instance.
	 * @param array $keys list of primary name value pairs
	 * @return \Prado\Data\TDbDataReader matching data.
	 */
	public function findRecordsByPks(TActiveRecord $record, $keys)
	{
		$command = $this->getCommand($record);
		$builder = $command->getBuilder();
		$tableInfo = $command->getTableInfo();
		$select = $this->getSelectColumns($record, $tableInfo);
		$primary = $tableInfo->getPrimaryKeys();
		$keys = (array) $keys;
		$this->checkPrimaryKeyValues($tableInfo, $keys, true);
		// The command reports a missing key and no values.
		$isComposite = count($primary) > 1;
		$isList = !$isComposite || (isset($keys[0]) && is_array($keys[0]));
		$isValid = count($primary) > 0 && count($keys) > 0
			&& (!$isComposite || count($isList ? $keys[0] : $keys) === count($primary));
		if ($select === null || !$isValid || !$builder instanceof IDataCriteriaBuilder) {
			return $command->findAllByPk($keys);
		}
		$criteria = $builder->createIndexCriteria($primary, $isList ? $keys : [$keys]);
		if (!$criteria instanceof TSqlCriteria) {
			return $command->findAllByPk($keys);
		}
		$criteria->setSelect($select);
		return $command->findAll($this->applyDeletedRows($record, $criteria));
	}

	/**
	 * Returns the select list of a finder query: the table columns that the record
	 * class declares ({@see TActiveRecord::hasRecordColumn()}), in table order.
	 * A finder names its columns, so a column that is added to the table reaches no
	 * record class that has no property for it, also while cached table metadata is
	 * older than the table.
	 *
	 * | Table | Select list |
	 * |---|---|
	 * | schemaless, or without column metadata | null; the store returns every field |
	 * | the class declares none of the columns | null; the query selects `*` |
	 * | any other | the declared columns |
	 * @param TActiveRecord $record the finder.
	 * @param \Prado\Data\Common\IDataTableInfo $tableInfo the metadata of its table.
	 * @return ?array column name => null, the form `TSqlCriteria::setSelect()` reads as a
	 *   list of columns; null to select every column.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getSelectColumns(TActiveRecord $record, $tableInfo): ?array
	{
		if ($this->getIsSchemaless($tableInfo)) {
			return null;
		}
		$select = [];
		foreach ($tableInfo->getColumns() as $name => $column) {
			if ($record->hasRecordColumn($name)) {
				$select[$name] = null;
			}
		}
		return count($select) > 0 ? $select : null;
	}

	/**
	 * Sets the select list of a criteria to the columns the record class declares.
	 * A criteria that states its own select list keeps it, and a criteria that is
	 * not a {@see TSqlCriteria} is unchanged.
	 * @param TActiveRecord $record the finder.
	 * @param mixed $criteria the search criteria, or null.
	 * @return mixed the criteria; a new {@see TSqlCriteria} with the select list for null.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function applySelectColumns(TActiveRecord $record, $criteria)
	{
		if ($criteria !== null && !$criteria instanceof TSqlCriteria) {
			return $criteria;
		}
		if ($criteria !== null && $criteria->getSelect() !== '*') {
			return $criteria;
		}
		$select = $this->getSelectColumns($record, $this->getRecordTableInfo($record));
		if ($select === null) {
			return $criteria;
		}
		$criteria ??= new TSqlCriteria();
		$criteria->setSelect($select);
		return $criteria;
	}


	/**
	 * Returns record data matching the given critera. If $iterator is true, it will
	 * return multiple rows as TDbDataReader otherwise it returns the <b>first</b> row data.
	 * @param TActiveRecord $record active record finder instance.
	 * @param ?\Prado\Data\DataGateway\TSqlCriteria $criteria search criteria.
	 * @param bool $iterator true to return multiple rows as iterator, false returns first row.
	 * @return mixed matching data.
	 */
	public function findRecordsByCriteria(TActiveRecord $record, $criteria, $iterator = false)
	{
		$criteria = $this->applySelectColumns($record, $this->applyDeletedRows($record, $criteria));
		$command = $this->getCommand($record);
		return $iterator ? $command->findAll($criteria) : $command->find($criteria);
	}

	/**
	 * Return record data from sql query.
	 * @param TActiveRecord $record active record finder instance.
	 * @param ?\Prado\Data\DataGateway\TSqlCriteria $criteria sql query
	 * @return mixed the first row, column name => value; false when no row matches.
	 */
	public function findRecordBySql(TActiveRecord $record, $criteria)
	{
		return $this->getCommand($record)->findBySql($criteria);
	}

	/**
	 * Return record data from sql query.
	 * @param TActiveRecord $record active record finder instance.
	 * @param ?\Prado\Data\DataGateway\TSqlCriteria $criteria sql query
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
	 * @param ?\Prado\Data\DataGateway\TSqlCriteria $criteria search criteria.
	 * @param array $fields field names to match.
	 * @param array $values matching field values.
	 * @return \Prado\Data\TDbDataReader the matching rows.
	 */
	public function findRecordsByIndex(TActiveRecord $record, $criteria, $fields, $values)
	{
		$criteria = $this->applySelectColumns($record, $this->applyDeletedRows($record, $criteria));
		return $this->getCommand($record)->findAllByIndex($criteria, $fields, $values);
	}

	/**
	 * Returns the number of records that match the given criteria.
	 * @param TActiveRecord $record active record finder instance.
	 * @param ?\Prado\Data\DataGateway\TSqlCriteria $criteria search criteria
	 * @return int number of records.
	 */
	public function countRecords(TActiveRecord $record, $criteria)
	{
		return $this->getCommand($record)->count($this->applyDeletedRows($record, $criteria));
	}

	/**
	 * Insert a new record.
	 * @param TActiveRecord $record new record.
	 * @return int number of rows affected.
	 */
	public function insert(TActiveRecord $record)
	{
		$command = $this->getCommand($record);
		$values = $this->getInsertValues($record);
		$generated = $this->getGeneratedColumns($record, false);
		if (count($generated) > 0 && $this->getSupportsReturning($record)) {
			return $this->insertReturning($record, $values, $generated);
		}
		$this->beginInsert();
		try {
			$result = $command->insert($values);
		} finally {
			[, $insertId] = $this->endInsert();
		}
		if ($result) {
			$this->updatePostInsert($record, null, $insertId);
			if (count($generated) > 0) {
				$this->readGeneratedValues($record, $generated);
			}
			$this->updateRecordKeys($record, $this->getCommand($record)->getTableInfo());
			$record->acceptRecordChanges();
		}
		return $result;
	}

	/**
	 * @param TActiveRecord $record a record.
	 * @param bool $update true for the columns an update reads back, false for those an insert reads back.
	 * @return string[] the columns of the properties with {@see Attributes\TRecordGenerated}.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getGeneratedColumns(TActiveRecord $record, bool $update): array
	{
		$properties = $record::getRecordDefinition()->getGeneratedProperties();
		if (count($properties) === 0) {
			return [];
		}
		$mapping = array_change_key_case($record::getRecordDefinition()->getColumnMapping());
		$columns = [];
		foreach ($this->getCommand($record)->getTableInfo()->getColumns() as $name => $column) {
			$property = $mapping[strtolower((string) $name)] ?? (string) $name;
			foreach ($properties as $generated => $onUpdate) {
				if (strcasecmp($generated, $property) === 0 && (!$update || $onUpdate)) {
					$columns[] = (string) $name;
				}
			}
		}
		return $columns;
	}

	/**
	 * @param TActiveRecord $record a record.
	 * @return bool true when an INSERT of the record's connection takes a `RETURNING`
	 *   clause: PostgreSQL, and SQLite from version 3.35.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getSupportsReturning(TActiveRecord $record): bool
	{
		$connection = $record->getDbConnection();
		if (!$connection instanceof TDbConnection) {
			return false;
		}
		return match ($connection->getDriverName()) {
			'pgsql' => true,
			'sqlite' => version_compare((string) $connection->getServerVersion(), '3.35.0', '>='),
			default => false,
		};
	}

	/**
	 * Inserts a record with a statement that ends with `RETURNING`, and sets the
	 * generated columns and the sequence columns from the row it returns.
	 * @param TActiveRecord $record the new record.
	 * @param array $values column => value to insert.
	 * @param string[] $generated the generated columns.
	 * @return int the number of rows written.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function insertReturning(TActiveRecord $record, array $values, array $generated): int
	{
		$command = $this->getCommand($record);
		$tableInfo = $command->getTableInfo();
		$returning = [];
		foreach ($tableInfo->getColumns() as $name => $column) {
			if ($column->hasSequence() || in_array((string) $name, $generated, true)) {
				$returning[(string) $name] = $column->getColumnName();
			}
		}
		$builder = $command->getBuilder();
		$insert = $builder->createCommand($builder->createInsertCommand($values)->getText() . ' RETURNING ' . implode(', ', $returning));
		$builder->bindColumnValues($insert, $values);
		$command->onCreateCommand($insert, new TSqlCriteria(null, $values));
		$row = $insert->queryRow();
		$command->onExecuteCommand($insert, is_array($row) ? 1 : 0);
		if (!is_array($row)) {
			return 0;
		}
		$row = array_change_key_case($row);
		foreach (array_keys($returning) as $name) {
			$record->setColumnValue($name, $row[strtolower($name)] ?? null);
		}
		$this->updateRecordKeys($record, $tableInfo);
		$record->acceptRecordChanges();
		return 1;
	}

	/**
	 * Reads generated columns of the record's row with a SELECT by primary key.
	 * @param TActiveRecord $record the written record.
	 * @param string[] $columns the columns to read.
	 * @throws TActiveRecordException when the table has no primary key (`ar_generated_key`).
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function readGeneratedValues(TActiveRecord $record, array $columns): void
	{
		$command = $this->getCommand($record);
		$tableInfo = $command->getTableInfo();
		$keys = $this->getPrimaryKeyValues($record);
		if (count($keys) === 0) {
			throw new TActiveRecordException('ar_generated_key', $record::class, $columns[0]);
		}
		$row = $command->find($this->createRowCriteria($tableInfo, $keys));
		if (!is_array($row)) {
			return;
		}
		$row = array_change_key_case($row);
		foreach ($columns as $name) {
			$record->setColumnValue($name, $row[strtolower($name)] ?? null);
		}
	}

	/**
	 * Sets the last insert ID to the corresponding property of the record if available.
	 * When the driver reports no ID, the conflict columns find the written row.
	 * @param TActiveRecord $record record for insertion
	 * @param ?array $conflictColumns the conflict target columns of an insertOrIgnore() or upsert().
	 * @param mixed $insertId the generated key read when the statement executed; null reads it
	 *   from the connection. Parameter available since 1.1.0 of prado-activerecord.
	 */
	protected function updatePostInsert($record, ?array $conflictColumns = null, $insertId = null)
	{
		$command = $this->getCommand($record);
		$tableInfo = $command->getTableInfo();
		foreach ($tableInfo->getColumns() as $name => $column) {
			if ($column->hasSequence()) {
				$value = $insertId ?? $command->getLastInsertID();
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
	 * Returns the values of the columns to insert. A column that is excluded, that the
	 * record class does not declare ({@see TActiveRecord::hasRecordColumn()}), or whose
	 * value is null is left out.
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
		$versionColumn = $this->getVersionColumn($record, $tableInfo);
		$generated = $this->getGeneratedColumns($record, false);
		foreach ($tableInfo->getColumns() as $name => $column) {
			if ($column->getIsExcluded() || !$record->hasRecordColumn($name)) {
				continue;
			}
			$value = $record->getColumnValue($name);
			if ($value === null && in_array((string) $name, $generated, true)) {
				// The database sets the column.
				continue;
			}
			if ($value === null && $name === $versionColumn) {
				$record->setColumnValue($name, 1);
				$value = 1;
			}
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
		$this->beginInsert();
		try {
			$result = $conflictColumns === null ? $command->insertOrIgnore($values) : $command->upsert($values, [], $conflictColumns);
		} finally {
			[, $insertId] = $this->endInsert();
		}
		if ($result !== false) {
			$this->updatePostInsert($record, $conflictColumns, $insertId);
			$this->updateRecordKeys($record, $this->getCommand($record)->getTableInfo());
			// The row may hold values of an existing row, which the record does not know.
			$record->setRecordSnapshot(null);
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
		$command = $this->getCommand($record);
		$values = $this->getInsertValues($record);
		$this->beginInsert();
		try {
			$result = $command->upsert($values, $updateData, $conflictColumns);
		} finally {
			[, $insertId] = $this->endInsert();
		}
		if ($result !== false) {
			$this->updatePostInsert($record, $conflictColumns, $insertId);
			$this->updateRecordKeys($record, $this->getCommand($record)->getTableInfo());
			// The row may hold values of an existing row, which the record does not know.
			$record->setRecordSnapshot(null);
		}
		return $result;
	}

	/**
	 * Update the record. The row is selected by the key the record was read with
	 * ({@see TActiveRecord::getRecordKeys()}), and a primary key column whose value
	 * changed since is written. A schemaless table selects the row by the current values.
	 * The columns that differ from the row the record was read from are written
	 * ({@see TActiveRecord::getIsColumnModified()}); a record without a snapshot writes
	 * every column. No statement runs when no column differs.
	 * A record with a version property ({@see \Prado\Data\ActiveRecord\Attributes\TRecordVersion})
	 * also matches the version it read and writes the version one higher.
	 * @param TActiveRecord $record dirty record.
	 * @throws TActiveRecordStaleException when the record has a version property and no row
	 *   has its key and the version it read.
	 * @return bool|int number of rows affected, or true when no column differs or the row
	 *   already holds every written value.
	 */
	public function update(TActiveRecord $record)
	{
		[$data, $current] = $this->getUpdateValues($record);
		$command = $this->getCommand($record);
		$tableInfo = $command->getTableInfo();
		[$values, $keys] = $this->applyRecordKeys($record, $data, $current);
		$keysChanged = $keys !== $current && !$this->getIsSchemaless($tableInfo);
		$values = $this->getModifiedValues($record, $keysChanged ? $values : $data);
		$versionColumn = $this->getVersionColumn($record, $tableInfo);
		if ($versionColumn !== null) {
			// The gateway writes the version; a value the application assigned is not a change.
			unset($values[$versionColumn]);
		}
		if (count($values) === 0) {
			return true;
		}
		if ($versionColumn !== null) {
			$version = $this->getLoadedVersion($record, $versionColumn);
			$values[$versionColumn] = (int) $version + 1;
			$result = $command->update($values, $this->createRowCriteria($tableInfo, $keys, $versionColumn, $version));
			if (!$result) {
				throw new TActiveRecordStaleException('ar_record_stale', $record::class, $version ?? 'NULL');
			}
			$record->setColumnValue($versionColumn, $values[$versionColumn]);
		} elseif ($keysChanged) {
			// The key columns are both written and matched, so the condition binds by position.
			$result = $command->update($values, $this->createRowCriteria($tableInfo, $keys));
		} else {
			$result = $command->updateByPk($values, $current);
		}
		if ($result === 0 && $this->getIsUnchangedRowUnreported($record) && $command->count($this->createRowCriteria($tableInfo, $keys)) > 0) {
			// The row exists and already holds every value, as '1.50' holds 1.5.
			$result = true;
		}
		if ($result) {
			$record->setRecordKeys($current);
			if (count($generated = $this->getGeneratedColumns($record, true)) > 0) {
				$this->readGeneratedValues($record, $generated);
			}
			$record->acceptRecordChanges();
		}
		return $result;
	}

	/**
	 * @param TActiveRecord $record the record that was updated.
	 * @return bool true when the driver counts only the rows an UPDATE changed, so a row
	 *   that already holds the written values reports zero. MySQL does so unless the
	 *   connection sets `PDO::MYSQL_ATTR_FOUND_ROWS`.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getIsUnchangedRowUnreported(TActiveRecord $record): bool
	{
		return in_array($record->getDbConnection()->getDriverName(), ['mysql', 'mysqli'], true);
	}

	/**
	 * Returns the update values of the columns that differ from the record's snapshot.
	 * @param TActiveRecord $record the record to update.
	 * @param array $values column name => value of every column that can be written.
	 * @return array column name => value of the modified columns.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getModifiedValues(TActiveRecord $record, array $values): array
	{
		if ($record->getRecordSnapshot() === null) {
			return $values;
		}
		return array_filter($values, fn ($name) => $record->getIsColumnModified((string) $name), ARRAY_FILTER_USE_KEY);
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

	/**
	 * Returns the values to update and the primary key values. A column that is excluded,
	 * or that the record class does not declare, is left out of the update values.
	 * @param TActiveRecord $record the record to update.
	 * @return array{0: array, 1: array} column name => value to write, and primary key column name => value.
	 */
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
			if ($column->getIsExcluded() || (!$column->getIsPrimaryKey() && !$record->hasRecordColumn($name))) {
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
	 *
	 * {@see update()} then keeps the update values that differ from the record's snapshot.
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
		$command = $this->getCommand($record);
		$tableInfo = $command->getTableInfo();
		if ($primary === [] && count($tableInfo->getColumns()) > 0) {
			throw new TActiveRecordException('ar_no_primary_key_found', $tableInfo->getTableFullName());
		}
		if (($versionColumn = $this->getVersionColumn($record, $tableInfo)) === null) {
			return $command->deleteByPk($primary);
		}
		$version = $this->getLoadedVersion($record, $versionColumn);
		$result = $command->delete($this->createRowCriteria($tableInfo, $primary, $versionColumn, $version));
		if (!$result) {
			throw new TActiveRecordStaleException('ar_record_stale', $record::class, $version ?? 'NULL');
		}
		return $result;
	}

	/**
	 * Returns the table column of the record's version property
	 * ({@see \Prado\Data\ActiveRecord\Attributes\TRecordVersion}).
	 * @param TActiveRecord $record the record.
	 * @param \Prado\Data\Common\IDataTableInfo $tableInfo the metadata of its table.
	 * @return ?string the column name; null when the class has no version property, the
	 *   table has no column for it, or the table is schemaless.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getVersionColumn(TActiveRecord $record, $tableInfo): ?string
	{
		$definition = $record::getRecordDefinition();
		if (($property = $definition->getVersionProperty()) === null || $this->getIsSchemaless($tableInfo)) {
			return null;
		}
		$mapping = $definition->getColumnMapping();
		foreach ($tableInfo->getColumns() as $name => $column) {
			if (($mapping[strtolower((string) $name)] ?? $name) === $property) {
				return (string) $name;
			}
		}
		return null;
	}

	/**
	 * Returns the version the record read from its row: the value in its snapshot, or
	 * the current value of a record without a snapshot.
	 * @param TActiveRecord $record the record.
	 * @param string $versionColumn the version column name.
	 * @return mixed the version, or null when the row has none.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getLoadedVersion(TActiveRecord $record, string $versionColumn)
	{
		$property = $record::getRecordDefinition()->getVersionProperty();
		$snapshot = $record->getRecordSnapshot();
		if ($snapshot !== null && array_key_exists($property, $snapshot)) {
			return $snapshot[$property];
		}
		return $record->getColumnValue($versionColumn);
	}

	/**
	 * Builds the criteria that selects one row by its key values and, for a record with
	 * optimistic locking, by its version. The parameters bind by position, so a column
	 * can be both written and matched.
	 * @param \Prado\Data\Common\IDataTableInfo $tableInfo the table metadata.
	 * @param array $keys primary key column name => value.
	 * @param ?string $versionColumn the version column name, or null for no version condition.
	 * @param mixed $version the version to match; null matches a row without a version.
	 * @return TSqlCriteria the row selection.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function createRowCriteria($tableInfo, array $keys, ?string $versionColumn = null, $version = null): TSqlCriteria
	{
		$conditions = [];
		foreach ($keys as $name => $value) {
			$conditions[] = $tableInfo->getColumn($name)->getColumnName() . ' = ?';
		}
		$parameters = array_values($keys);
		if ($versionColumn !== null) {
			$column = $tableInfo->getColumn($versionColumn)->getColumnName();
			if ($version === null) {
				$conditions[] = $column . ' IS NULL';
			} else {
				$conditions[] = $column . ' = ?';
				$parameters[] = $version;
			}
		}
		return new TSqlCriteria(implode(' AND ', $conditions), $parameters);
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
	 * @param TActiveRecord $record a record or finder.
	 * @return ?string the table column of the {@see Attributes\TRecordDeletedAt}
	 *   property, as the metadata names it; null when the class does not soft-delete
	 *   or the table is schemaless.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getDeletedAtColumn(TActiveRecord $record): ?string
	{
		$definition = $record::getRecordDefinition();
		if (($property = $definition->getDeletedAtProperty()) === null) {
			return null;
		}
		$tableInfo = $this->getRecordTableInfo($record);
		if ($this->getIsSchemaless($tableInfo)) {
			return null;
		}
		$mapping = $definition->getColumnMapping();
		foreach ($tableInfo->getColumns() as $name => $column) {
			if (($mapping[strtolower((string) $name)] ?? $name) === $property) {
				return (string) $name;
			}
		}
		return null;
	}

	/**
	 * Limits a criteria of a soft-deleting record class to the rows its
	 * {@see TActiveRecordCriteria::getDeletedRows DeletedRows} states. A criteria of
	 * another class reads the rows that are not deleted.
	 * @param TActiveRecord $record the finder.
	 * @param mixed $criteria the search criteria, or null.
	 * @return mixed the criteria; a copy with the condition for a soft-deleting class.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function applyDeletedRows(TActiveRecord $record, $criteria)
	{
		if (($criteria !== null && !$criteria instanceof TSqlCriteria) || ($column = $this->getDeletedAtColumn($record)) === null) {
			return $criteria;
		}
		$rows = $criteria instanceof TActiveRecordCriteria ? $criteria->getDeletedRows() : TActiveRecordDeletedRows::Exclude;
		if ($rows === TActiveRecordDeletedRows::Include) {
			return $criteria;
		}
		$criteria = $criteria === null ? new TSqlCriteria() : clone $criteria;
		$scope = $this->getRecordTableInfo($record)->getColumn($column)->getColumnName()
			. ($rows === TActiveRecordDeletedRows::Only ? ' IS NOT NULL' : ' IS NULL');
		$condition = trim((string) $criteria->getCondition());
		$criteria->setCondition($condition === '' ? $scope : '(' . $condition . ') AND ' . $scope);
		return $criteria;
	}

	/**
	 * Delete records by primary key. A soft-deleting class sets its
	 * {@see Attributes\TRecordDeletedAt} column on the rows that are not deleted.
	 * @param TActiveRecord $record active record finder instance.
	 * @param array $keys primary key values.
	 * @return int number of records deleted.
	 */
	public function deleteRecordsByPk(TActiveRecord $record, $keys)
	{
		$command = $this->getCommand($record);
		$this->checkPrimaryKeyValues($command->getTableInfo(), (array) $keys, true);
		if (($column = $this->getDeletedAtColumn($record)) !== null) {
			$builder = $command->getBuilder();
			$primary = $command->getTableInfo()->getPrimaryKeys();
			$keys = (array) $keys;
			$isComposite = count($primary) > 1;
			$isList = !$isComposite || (isset($keys[0]) && is_array($keys[0]));
			if (count($primary) > 0 && count($keys) > 0 && $builder instanceof IDataCriteriaBuilder) {
				$criteria = $builder->createIndexCriteria($primary, $isList ? $keys : [$keys]);
				if ($criteria instanceof TSqlCriteria) {
					return $this->softDeleteRecords($record, $criteria, $column);
				}
			}
		}
		return $command->deleteByPk($keys);
	}

	/**
	 * Delete multiple records by criteria. A soft-deleting class sets its
	 * {@see Attributes\TRecordDeletedAt} column on the matching rows that are not deleted.
	 * @param TActiveRecord $record active record finder instance.
	 * @param ?\Prado\Data\DataGateway\TSqlCriteria $criteria search criteria
	 * @return int number of records.
	 */
	public function deleteRecordsByCriteria(TActiveRecord $record, $criteria)
	{
		if ($criteria instanceof TSqlCriteria && ($column = $this->getDeletedAtColumn($record)) !== null) {
			return $this->softDeleteRecords($record, $criteria, $column);
		}
		return $this->getCommand($record)->delete($criteria);
	}

	/**
	 * Deletes the matching rows with a DELETE statement, also in a soft-deleting
	 * class. The `DeletedRows` of the criteria states which of its rows match.
	 * @param TActiveRecord $record active record finder instance.
	 * @param ?\Prado\Data\DataGateway\TSqlCriteria $criteria search criteria
	 * @return int number of records.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function forceDeleteRecordsByCriteria(TActiveRecord $record, $criteria)
	{
		return $this->getCommand($record)->delete($this->applyDeletedRows($record, $criteria));
	}

	/**
	 * Writes the current time to the deleted-at column of the matching rows that are not deleted.
	 * @param TActiveRecord $record the finder.
	 * @param TSqlCriteria $criteria the rows.
	 * @param string $column the deleted-at column.
	 * @return int the number of rows.
	 */
	private function softDeleteRecords(TActiveRecord $record, TSqlCriteria $criteria, string $column): int
	{
		$criteria = clone $criteria;
		if ($criteria instanceof TActiveRecordCriteria) {
			if ($criteria->getDeletedRows() === TActiveRecordDeletedRows::Only) {
				// The criteria matches deleted rows alone, and a deleted row keeps its time.
				return 0;
			}
			$criteria->setDeletedRows(TActiveRecordDeletedRows::Exclude);
		}
		$value = $record->createRecordTimestamp($record::getRecordDefinition()->getDeletedAtProperty(), true);
		return (int) $this->getCommand($record)->update([$column => $value], $this->applyDeletedRows($record, $criteria));
	}
}
