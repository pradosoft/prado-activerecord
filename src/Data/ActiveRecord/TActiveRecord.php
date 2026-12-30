<?php

declare(strict_types=1);

/**
 * TActiveRecord class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use Prado\Data\TDbConnection;
use Prado\Data\Common\TDbTableInfo;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\Relations\TActiveRecordHasManyAssociation;
use Prado\Data\ActiveRecord\Relations\TActiveRecordRelationContext;
use Prado\Data\DataGateway\IDataCriteria;
use Prado\Data\DataGateway\TSqlCriteria;
use Prado\Prado;
use Prado\TPropertyValue;
use Prado\Web\UI\IViewDataModel;
use Prado\Util\Traits\TReflectionClassTrait;
use ReflectionProperty;

/**
 * TActiveRecord class
 *
 * Base class for active records.
 *
 * An active record creates an object that wraps a row in a database table
 * or view, encapsulates the database access, and adds domain logic on that data.
 *
 * Active record objects are stateful, this is main difference between the
 * TActiveRecord implementation and the TTableGateway implementation.
 *
 * The essence of an Active Record is an object model of the
 * domain (e.g. products, items) that incorporates both behavior and
 * data in which the classes match very closely the record structure of an
 * underlying database. Each Active Record is responsible for saving and
 * loading to the database and also for any domain logic that acts on the data.
 *
 * The Active Record provides methods that do the following:
 *  1. Construct an instance of the Active Record from a SQL result set row.
 *  2. Construct a new instance for later insertion into the table.
 *  3. Finder methods to wrap commonly used SQL queries and return Active Record objects.
 *  4. Update the database and insert into it the data in the Active Record.
 *
 * Example:
 * ```php
 * class UserRecord extends TActiveRecord
 * {
 *     const TABLE='users'; //optional table name.
 *
 *     public $username; //corresponds to the fieldname in the table
 *     public $email;
 *
 *     //returns active record finder instance
 *     public static function finder($className=__CLASS__)
 *     {
 *         return parent::finder($className);
 *     }
 * }
 *
 * //create a connection and give it to the ActiveRecord manager.
 * $dsn = 'pgsql:host=localhost;dbname=test';
 * $conn = new TDbConnection($dsn, 'dbuser','dbpass');
 * TActiveRecordManager::getInstance()->setDbConnection($conn);
 *
 * //load the user record with username (primary key) 'admin'.
 * $user = UserRecord::finder()->findByPk('admin');
 * $user->email = 'admin@example.org';
 * $user->save(); //update the 'admin' record.
 * ```
 *
 * Since v3.1.1, TActiveRecord starts to support column mapping. The physical
 * column names (defined in database) can be mapped to logical column names
 * (defined in active classes as public properties.) To use this feature, declare
 * a static class variable COLUMN_MAPPING like the following:
 * ```php
 * class UserRecord extends TActiveRecord
 * {
 *     const TABLE='users';
 *     public static $COLUMN_MAPPING=array
 *     (
 *         'user_id'=>'username',
 *         'email_address'=>'email',
 *     );
 *     public $username;
 *     public $email;
 * }
 * ```
 * In the above, the 'users' table consists of 'user_id' and 'email_address' columns,
 * while the UserRecord class declares 'username' and 'email' properties.
 * By using column mapping, we can regularize the naming convention of column names
 * in active record.
 *
 * Since v3.1.2, TActiveRecord enhanced its support to access of foreign objects.
 * By declaring a public static variable RELATIONS like the following, one can access
 * the corresponding foreign objects easily:
 * ```php
 * class UserRecord extends TActiveRecord
 * {
 *     const TABLE='users';
 *     public static $RELATIONS=array
 *     (
 *         'department'=>array(self::BELONGS_TO, 'DepartmentRecord', 'department_id'),
 *         'contacts'=>array(self::HAS_MANY, 'ContactRecord', 'user_id'),
 *     );
 * }
 * ```
 * In the above, the users table is related with departments table (represented by
 * DepartmentRecord) and contacts table (represented by ContactRecord). Now, given a UserRecord
 * instance $user, one can access its department and contacts simply by: $user->department and
 * $user->contacts. No explicit data fetching is needed. Internally, the foreign objects are
 * fetched in a lazy way, which avoids unnecessary overhead if the foreign objects are not accessed
 * at all.
 *
 * {@see transaction()} runs a function in a transaction, or in a savepoint of the
 * active one. The events OnSaving, OnInserted, OnUpdated, OnSaved, OnDeleted, and
 * OnLoaded follow the life of a record; a record event is raised on the record and
 * on the finder of its class.
 *
 * Since v3.1.2, new events OnInsert, OnUpdate and OnDelete are available.
 * The event OnInsert, OnUpdate and OnDelete methods are executed before
 * inserting, updating, and deleting the current record, respectively. You may override
 * these methods; a TActiveRecordChangeEventParameter parameter is passed to these methods.
 * The property {@see \Prado\Data\ActiveRecord\TActiveRecordChangeEventParameter::setIsValid IsValid} of the parameter
 * can be set to false to prevent the change action to be executed. This can be used,
 * for example, to validate the record before the action is executed. For example,
 * in the following the password property is hashed before a new record is inserted.
 * ```php
 * class UserRecord extends TActiveRecord
 * {
 *      function OnInsert($param)
 *      {
 *          //parent method should be called to raise the event
 *          parent::OnInsert($param);
 *          $this->nounce = sha1(time());
 *          $this->password = sha1($this->password . $this->nounce);
 *      }
 * }
 * ```
 *
 * Since v3.1.3 you can also define a method that returns the table name.
 * ```php
 * class UserRecord extends TActiveRecord
 * {
 *     public function table()
 *     {
 *          return 'users';
 *     }
 *
 * }
 * ```
 *
 * {@see insertOrIgnore()} inserts the record unless the row conflicts with an
 * existing key, and {@see upsert()} inserts the record or updates the conflicting row.
 * Both raise OnInsert, return what the data gateway's `insert()` returns, and mark the
 * record loaded when a row is written.
 * ```php
 * $user = new UserRecord(['username' => 'admin', 'email' => 'admin@example.com']);
 * $user->insertOrIgnore();                            // false when 'admin' exists
 * $user->insertOrIgnore(['email']);                   // false when the email exists
 * $user->upsert();                                    // updates every other column on conflict
 * $user->upsert(['email']);                           // updates email from the record
 * $user->upsert(['email' => 'x@example.com']);        // updates email to the given value
 * $user->upsert(['email', 'status' => 'active']);     // both forms together
 * $user->upsert(null, ['username']);                  // conflicts on username, not the primary key
 * ```
 * A record class sets the defaults of {@see insertOrIgnore()} and {@see upsert()} with two constants:
 * ```php
 * class UserRecord extends TActiveRecord
 * {
 *     const TABLE = 'users';
 *     const CONFLICT_COLUMNS = ['email'];           // conflict target in place of the primary key
 *     const UPSERT_UPDATE_DATA = ['last_login'];    // columns a conflict updates
 *     public $id;
 *     public $email;
 *     public $last_login;
 *     public $status;
 * }
 * $user->upsert();                                  // conflicts on email, updates last_login
 * $user->upsert(['status' => 'active']);            // updates last_login and status
 * $user->upsert(null, ['id']);                      // conflicts on the primary key
 * $user->insertOrIgnore();                          // false when the email exists
 * ```
 * SQL Server, Oracle, DB2, and Firebird build a MERGE statement and require an active
 * transaction.
 *
 * Column names match properties without regard to case, so a driver that returns
 * upper case column names, such as Firebird, Oracle, and DB2, fills lower case
 * properties. `$COLUMN_MAPPING` entries take precedence.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
abstract class TActiveRecord extends \Prado\TComponent implements IViewDataModel
{
	use TReflectionClassTrait;

	/**
	 * A relation to the one record that this record's foreign key names.
	 */
	public const BELONGS_TO = 'BELONGS_TO';
	/**
	 * A relation to the one record whose foreign key names this record.
	 */
	public const HAS_ONE = 'HAS_ONE';
	/**
	 * A relation to the records whose foreign key names this record.
	 */
	public const HAS_MANY = 'HAS_MANY';
	/**
	 * A relation to the records that an association table links to this record.
	 */
	public const MANY_TO_MANY = 'MANY_TO_MANY';
	/**
	 * A relation to the records at the end of a chain of this record's other relations.
	 * @since 2.0.0 of prado-activerecord
	 */
	public const HAS_MANY_THROUGH = 'HAS_MANY_THROUGH';

	/**
	 * A relation to one record of any of several classes: a type column names the
	 * class and an id column holds the primary key.
	 * @since 2.0.0 of prado-activerecord
	 */
	public const MORPH_TO = 'MORPH_TO';

	/**
	 * The record state of a record that has no row yet. `save()` inserts it.
	 */
	public const STATE_NEW = 0;
	/**
	 * The record state of a record that a finder read or a write stored. `save()` updates its row.
	 */
	public const STATE_LOADED = 1;
	/**
	 * The record state after `delete()` removed the row.
	 */
	public const STATE_DELETED = 2;

	/**
	 * Default conflict target of {@see insertOrIgnore()} and {@see upsert()}; null targets the primary key.
	 * A record class overrides it to target another unique constraint.
	 * A non-null `$conflictColumns` argument replaces it.
	 * @since 1.1.0 of prado-activerecord
	 */
	public const CONFLICT_COLUMNS = null;

	/**
	 * Default update data of {@see upsert()}; null updates every non-conflict column from the record.
	 * A non-null `$updateData` argument is merged over it with `array_merge()`: the
	 * argument's string keys replace the constant's, and the constant's column names stay.
	 * @since 1.1.0 of prado-activerecord
	 */
	public const UPSERT_UPDATE_DATA = null;

	/**
	 * @var int record state: 0 = new, 1 = loaded, 2 = deleted.
	 * @since 3.1.2
	 */
	protected $_recordState = 0; // use protected so that serialization is fine

	/**
	 * @var ?array<string, mixed> primary key column name => value of the row this record
	 *   was last read from or written to; null when unknown.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected $_recordKeys; // use protected so that serialization is fine

	/**
	 * This static variable defines the column mapping.
	 * The keys are physical column names as defined in database,
	 * and the values are logical column names as defined as public variable/property names
	 * for the corresponding active record class.
	 * @var array column mapping. Keys: physical column names, values: logical column names.
	 * @since 3.1.1
	 */
	public static $COLUMN_MAPPING = [];
	/**
	 * @var array<string, array<string, string>> per class, the property name of each
	 *   lower case column name: every public instance property, then the
	 *   {@see $COLUMN_MAPPING} entries, which take precedence.
	 */
	private static $_columnMapping = [];
	/**
	 * @var array<class-string, array<string, true>> record class => the names data can assign.
	 */
	private static array $_assignableNames = [];

	/**
	 * This static variable defines the relationships.
	 * The keys are public variable/property names defined in the AR class.
	 * Each value is an array, e.g. array(self::HAS_MANY, 'PlayerRecord').
	 * @var array relationship.
	 * @since 3.1.1
	 */
	public static $RELATIONS = [];
	private static $_relations = [];

	/**
	 * @var array<string, array<string, \Prado\Data\ActiveRecord\Casts\IRecordCast>> per class, the cast of
	 *   each property whose value is converted.
	 */
	private static $_casts = [];

	/** @var array<string, array<string, string>> record class => property name => declared scalar type. */
	private static array $_scalarTypes = [];

	/** @var array<string, array<string, string[]>> record class => lower case event name => handler methods. */
	private static array $_eventMethods = [];

	/** @var array<string, int> lower case relation name => number of related rows, set by a query with withCount(). */
	private array $_relationCounts = [];

	/** @var array<string, string[]> record class => the names of its column properties. */
	private static array $_viewColumnNames = [];

	/** @var array<string, bool> record class => whether it overrides {@see onLoaded()}. */
	private static array $_onLoadedOverride = [];

	/**
	 * @var ?array<string, mixed> property name => database value of each column property when
	 *   the record was last read from or written to the database; null when unknown.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected $_recordSnapshot; // use protected so that serialization is fine

	/**
	 * @var array holding relation objects for non explicitly defined properties
	 */
	protected $_relationsObjs = [];

	/**
	 * @var ?TActiveRecordResultSet the records this record was read with; null when it was read alone.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected $_recordSet;

	/**
	 * @var ?\Prado\Data\IDataConnection the connection of this record; null uses the manager's.
	 */
	protected $_connection; // use protected so that serialization is fine


	/**
	 * Defaults to 'null'
	 *
	 * @var null|string|TActiveRecordInvalidFinderResult
	 * @since 3.1.5
	 */
	protected $_invalidFinderResult; // use protected so that serialization is fine

	/**
	 * Excludes the database connection and the result set from serialization.
	 * @param array $exprops by reference, the properties to exclude.
	 */
	protected function _getZappableSleepProps(&$exprops)
	{
		parent::_getZappableSleepProps($exprops);
		$exprops[] = "\0*\0_connection";
		$exprops[] = "\0*\0_recordSet";
	}

	/**
	 * Prevent __call() method creating __wakeup() when unserializing.
	 */
	public function __wakeup()
	{
		$this->setupColumnMapping();
		$this->setupRelations();
		$this->setupLazyRelations();
		parent::__wakeup();
	}

	/**
	 * Create a new instance of an active record with given $data. The record
	 * can be saved to the database specified by the $connection object.
	 *
	 * @param array $data optional name value pair record data.
	 * @param null|\Prado\Data\IDataConnection $connection optional database connection this object record use.
	 */
	public function __construct($data = [], $connection = null)
	{
		if ($connection !== null) {
			$this->setDbConnection($connection);
		}
		$this->setupColumnMapping();
		$this->setupRelations();
		$this->setupLazyRelations();
		if (!empty($data)) { //$data may be an object
			$this->copyFrom($data);
		}
		parent::__construct();
	}

	/**
	 * Magic method for reading properties.
	 * This method is overriden to provide read access to the foreign objects via
	 * the key names declared in the RELATIONS array. The first read of a relation
	 * that the class does not declare as a property fetches the foreign objects.
	 * Later reads return the fetched or assigned value without a query. Relation
	 * names are case-insensitive, and the value is kept under the declared key.
	 * A record that was read with other records fetches for them as well
	 * ({@see loadLazyRelation()}).
	 * @param string $name property name
	 * @return mixed property value.
	 * @since 3.1.2
	 */
	public function __get($name)
	{
		if ($this->hasRecordRelation($name) && !$this->canGetProperty($name)) {
			$key = $this->getRecordRelation($name)[0];
			if (!array_key_exists($key, $this->_relationsObjs)) {
				$this->loadLazyRelation($key);
			}
			return $this->_relationsObjs[$key] ?? null;
		}
		return parent::__get($name);
	}

	/**
	 * Magic method for writing properties.
	 * This method is overridden to provide write access to the foreign objects via
	 * the key names declared in the RELATIONS array.
	 * @param string $name property name
	 * @param mixed $value property value.
	 * @since 3.1.2
	 */
	public function __set($name, $value)
	{
		if ($this->hasRecordRelation($name) && !$this->canSetProperty($name)) {
			$this->_relationsObjs[$this->getRecordRelation($name)[0]] = $value;
		} else {
			parent::__set($name, $value);
		}
	}

	/**
	 * Magic method for checking properties.
	 * A relation that the class does not declare as a property is set when it is
	 * fetched or assigned and its value is not null. The check does not fetch it.
	 * @param string $name property name
	 * @return bool whether the property is set
	 * @since 1.0.0 of prado-activerecord
	 */
	public function __isset($name)
	{
		if ($this->hasRecordRelation($name) && !$this->canGetProperty($name)) {
			return isset($this->_relationsObjs[$this->getRecordRelation($name)[0]]);
		}
		return parent::__isset($name);
	}

	/**
	 * Magic method for unsetting properties.
	 * Unsetting a relation that the class does not declare as a property discards
	 * its value, so the next read fetches it again.
	 * @param string $name property name
	 * @since 1.0.0 of prado-activerecord
	 */
	public function __unset($name)
	{
		if ($this->hasRecordRelation($name) && !$this->canSetProperty($name)) {
			unset($this->_relationsObjs[$this->getRecordRelation($name)[0]]);
		} else {
			parent::__unset($name);
		}
	}

	/**
	 * Fetches a relation on the first read of its property.
	 *
	 * A record that a finder or a relation query read with other records holds their
	 * {@see TActiveRecordResultSet}. When other records of the set have not loaded the
	 * relation either, {@see TActiveRecordManager::getLazyLoading() LazyLoading} selects the result:
	 *
	 * | LazyLoading | Result |
	 * |---|---|
	 * | Batch | one query loads the relation for this record and those records |
	 * | Single | the relation loads for this record |
	 * | Log | as Batch, and a warning is logged |
	 * | Exception | `ar_lazy_load_guard` is thrown |
	 *
	 * A record without a set, and a record whose set holds no other record that
	 * waits for the relation, loads the relation for itself through {@see fetchResultsFor()}.
	 * @param string $name the relation name as the class declares it.
	 * @throws TActiveRecordException in Exception mode, when several records of the set wait for the relation.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function loadLazyRelation(string $name): void
	{
		$mode = self::getRecordManager()->getLazyLoading();
		$set = $this->getRecordSet();
		if ($set === null || $mode == TActiveRecordLazyLoading::Single) {
			$this->fetchResultsFor($name);
			return;
		}
		$records = [$this];
		foreach ($set->getRecords() as $record) {
			if ($record !== $this && $record instanceof static && !$record->getIsRelationLoaded($name)) {
				$records[] = $record;
			}
		}
		if (count($records) === 1) {
			$this->fetchResultsFor($name);
			return;
		}
		if ($mode == TActiveRecordLazyLoading::Exception) {
			throw new TActiveRecordException('ar_lazy_load_guard', $name, $this::class, count($records));
		}
		if ($mode == TActiveRecordLazyLoading::Log) {
			Prado::warning(
				'Lazy read of relation \'' . $name . '\' of ' . $this::class . ' loaded it for ' . count($records)
					. ' records of one result. Load it with with() in the query.',
				self::class
			);
		}
		$this->createRelationContext($name)->getRelationHandler()->fetchResultsInto($records);
	}

	/**
	 * Returns whether a relation holds a value that needs no query.
	 *
	 * | Relation property | Loaded |
	 * |---|---|
	 * | not declared, or typed without a default value | after the first read, an eager load, or an assignment |
	 * | any other declared property | always; the property holds its value and never loads on a read |
	 * @param string $name the relation name.
	 * @return bool true when a read of the relation runs no query.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getIsRelationLoaded(string $name): bool
	{
		if (($relation = $this->getRecordRelation($name)) === null || !$this->getIsLazyRelation($relation[0])) {
			return true;
		}
		return array_key_exists($relation[0], $this->_relationsObjs);
	}

	/**
	 * @param string $name the relation name as the class declares it.
	 * @return bool true when the relation loads on the first read of its property: the
	 *   class has no getter for it, and declares no property for it or a typed property
	 *   without a default value.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getIsLazyRelation(string $name): bool
	{
		if ($this->canGetProperty($name)) {
			return false;
		}
		$definition = static::getRecordDefinition();
		return !in_array($name, $definition->getPropertyNames(), true)
			|| in_array($name, $definition->getLazyRelationProperties(), true);
	}

	/**
	 * @param string $name the relation name as the class declares it.
	 * @return mixed the related record or records the record holds; null when the
	 *   relation is not loaded. The read runs no query.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getLoadedRelationValue(string $name)
	{
		if ($this->getIsLazyRelation($name)) {
			return $this->_relationsObjs[$name] ?? null;
		}
		return $this->canGetProperty($name) ? $this->getColumnValue($name) : ($this->$name ?? null);
	}

	/**
	 * @return ?TActiveRecordResultSet the records this record was read with; null for a
	 *   new record, a record that was read alone, and an unserialized record.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getRecordSet(): ?TActiveRecordResultSet
	{
		return $this->_recordSet;
	}

	/**
	 * @param ?TActiveRecordResultSet $value the records this record was read with; null
	 *   takes the record out of batch lazy loading.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setRecordSet(?TActiveRecordResultSet $value): void
	{
		$this->_recordSet = $value;
	}

	/**
	 * @return TActiveRecordDefinition the table, column mapping, and relations this record class states.
	 * @since 2.0.0 of prado-activerecord
	 */
	public static function getRecordDefinition(): TActiveRecordDefinition
	{
		return TActiveRecordDefinition::of(static::class);
	}

	/**
	 * @since 3.1.1
	 */
	private function setupColumnMapping()
	{
		$className = $this::class;
		if (!isset(self::$_columnMapping[$className])) {
			self::$_columnMapping[$className] = static::getRecordDefinition()->getColumnMapping();
			self::$_casts[$className] = static::getRecordDefinition()->getCasts();
			self::$_scalarTypes[$className] = static::getRecordDefinition()->getScalarPropertyTypes();
			self::$_eventMethods[$className] = static::getRecordDefinition()->getEventHandlers();
		}
	}

	/**
	 * @since 3.1.2
	 */
	private function setupRelations()
	{
		$className = $this::class;
		if (!isset(self::$_relations[$className])) {
			self::$_relations[$className] = static::getRecordDefinition()->getRelations();
		}
	}

	/**
	 * Unsets the relation properties that load on the first read
	 * ({@see TActiveRecordDefinition::getLazyRelationProperties()}). PHP calls
	 * {@see __get()} for an unset declared property, which fetches the relation.
	 * @since 2.0.0 of prado-activerecord
	 */
	private function setupLazyRelations()
	{
		foreach (static::getRecordDefinition()->getLazyRelationProperties() as $name) {
			unset($this->$name);
		}
	}

	/**
	 * Copies data from an array or another object into the record.
	 * If $data is an object, its initialized public instance properties are extracted;
	 * protected and private properties, such as another record's state and connection,
	 * are not.
	 * Each key-value pair is set using {@see setColumnValue()}, so a key is a column
	 * or a name that {@see getIsColumnAssignable()} accepts.
	 * @param mixed $data associative array or object with public properties.
	 * @throws TActiveRecordException if data is not array or object (`ar_data_invalid`),
	 *   or a key is not assignable (`ar_property_not_assignable`).
	 */
	public function copyFrom($data)
	{
		if (is_object($data)) {
			$data = $this->getPublicObjectValues($data);
		}
		if (!is_array($data)) {
			throw new TActiveRecordException('ar_data_invalid', $this::class);
		}
		foreach ($data as $name => $value) {
			$this->setColumnValue($name, $value);
		}
	}

	/**
	 * Returns the initialized public instance properties of an object, keyed by name.
	 * get_object_vars() is not used: called in this class, which is a TComponent, it also
	 * returns the protected properties of a TComponent source.
	 * @param object $object the source object.
	 * @return array property name => value.
	 * @since 1.1.0 of prado-activerecord
	 */
	private function getPublicObjectValues(object $object): array
	{
		$values = [];
		foreach ((new \ReflectionObject($object))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
			if (!$property->isStatic() && $property->isInitialized($object)) {
				$values[$property->getName()] = $property->getValue($object);
			}
		}
		return $values;
	}

	/**
	 * Returns the default connection of the TActiveRecordManager.
	 * @throws TActiveRecordException when the manager has no connection.
	 * @return \Prado\Data\IDataConnection current db connection.
	 */
	public static function getActiveDbConnection()
	{
		if (($db = self::getRecordManager()->getDbConnection()) !== null) {
			$db->setActive(true);
		}
		return $db;
	}

	/**
	 * Gets the current Db connection.
	 *
	 * | Record | Connection |
	 * |---|---|
	 * | {@see setDbConnection()} gave it one | that connection |
	 * | its class has {@see Attributes\TRecordConnection} | the connection of that name in the manager |
	 * | any other | the default connection of the manager, so a finder follows a change of it |
	 * @return \Prado\Data\IDataConnection current db connection for this object.
	 */
	public function getDbConnection()
	{
		if ($this->_connection !== null) {
			return $this->_connection;
		}
		if (($name = static::getRecordDefinition()->getConnectionName()) !== null) {
			return self::getRecordManager()->getConnection($name);
		}
		return self::getActiveDbConnection();
	}

	/**
	 * @param \Prado\Data\IDataConnection $connection db connection object for this record.
	 */
	public function setDbConnection($connection)
	{
		$this->_connection = $connection;
	}

	/**
	 * @return \Prado\Data\Common\IDataTableInfo|TDbTableInfo the meta information of the table associated with this AR class.
	 */
	public function getRecordTableInfo()
	{
		return $this->getRecordGateway()->getRecordTableInfo($this);
	}

	/**
	 * Compare two records using their primary key values (all column values if
	 * table does not defined primary keys). The default uses simple == for
	 * comparison of their values. Set $strict=true for identity comparison (===).
	 * @param TActiveRecord $record another record to compare with.
	 * @param bool $strict true to perform strict identity comparison
	 * @return bool true if $record equals, false otherwise.
	 */
	public function equals(TActiveRecord $record, $strict = false)
	{
		if ($this::class !== $record::class) {
			return false;
		}
		$tableInfo = $this->getRecordTableInfo();
		$pks = $tableInfo->getPrimaryKeys();
		$properties = count($pks) > 0 ? $pks : $tableInfo->getColumns()->getKeys();
		foreach ($properties as $prop) {
			if ($strict) {
				$equals = $this->getColumnValue($prop) === $record->getColumnValue($prop);
			} else {
				$equals = $this->getColumnValue($prop) == $record->getColumnValue($prop);
			}
			if (!$equals) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Returns the instance of a active record finder for a particular class.
	 * The finder objects are static instances for each ActiveRecord class.
	 * This means that event handlers bound to these finder instances are class wide.
	 * Create a new instance of the ActiveRecord class if you wish to bound the
	 * event handlers to object instance.
	 * A record class that does not override this method gets its own finder from
	 * `RecordClass::finder()`, because the default class name resolves to the
	 * called class.
	 * @template T of TActiveRecord
	 * @param class-string<T> $className active record class name.
	 * @return T active record finder instance.
	 */
	public static function finder($className = __CLASS__)
	{
		static $finders = [];
		if ($className === __CLASS__) {
			$className = static::class;
		}
		if ($className === self::class) {
			throw new TActiveRecordException('ar_invalid_finder_class_name');
		}
		if (!isset($finders[$className])) {
			$f = Prado::createComponent($className);
			$finders[$className] = $f;
		}
		return $finders[$className];
	}

	/**
	 * Returns a query over the table of the called record class. The query runs on
	 * the finder of the class ({@see finder()}).
	 * ```php
	 * $admins = UserRecord::query()->where('level', '>=', 5)->orderBy('username')->all();
	 * ```
	 * @return TActiveRecordQuery<static> the query.
	 * @since 2.0.0 of prado-activerecord
	 */
	public static function query(): TActiveRecordQuery
	{
		return new TActiveRecordQuery(static::finder(static::class));
	}

	/**
	 * Returns the related rows of this record as a query, which adds conditions, an
	 * ordering, and a limit before it runs. A call of a method named as the relation
	 * returns the same query.
	 * ```php
	 * $recent = $user->getRelationQuery('orders')->where('placed', '>', $since)->all();
	 * $recent = $user->orders()->where('placed', '>', $since)->all();
	 * ```
	 * The query holds the condition the relation declares. It reads the database on
	 * every run and does not assign the relation property.
	 * @param string $name the relation name.
	 * @throws TActiveRecordException when the class declares no such relation.
	 * @return TActiveRecordQuery<TActiveRecord> the query over the related record class.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getRelationQuery(string $name): TActiveRecordQuery
	{
		$definition = $this->getRecordRelation($name);
		$context = new TActiveRecordRelationContext($this, $definition[0] ?? $name, $definition[1] ?? null);
		return $context->getRelationHandler()->createQuery();
	}

	/**
	 * Adds association rows between this record and records of a `MANY_TO_MANY` relation.
	 * A pair that the association table already holds is left as it is.
	 * ```php
	 * $player->linkRelation('skills', $skill);
	 * $player->linkRelation('skills', [3, 4]);
	 * ```
	 * The related records are not saved, and no OnInsert event is raised for the
	 * association rows. A relation value that loads on a read is discarded, so the
	 * next read loads it again; a declared relation property keeps its value.
	 * @param string $name the relation name.
	 * @param mixed $targets a record of the related class, a key value, or a list of them.
	 * @throws TActiveRecordException when the relation is not `MANY_TO_MANY`
	 *   (`ar_relation_write_type`) or a record has no key value (`ar_relation_write_no_key`).
	 * @return int the number of association rows added.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function linkRelation(string $name, mixed $targets): int
	{
		$result = $this->getAssociationHandler($name)->linkRecords($this->getRelationTargets($targets));
		$this->resetLazyRelation($name);
		return $result;
	}

	/**
	 * Deletes association rows between this record and records of a `MANY_TO_MANY`
	 * relation. The related records stay in their table.
	 * ```php
	 * $player->unlinkRelation('skills', $skill);
	 * $player->unlinkRelation('skills');           // every skill of the player
	 * ```
	 * @param string $name the relation name.
	 * @param mixed $targets a record of the related class, a key value, or a list of
	 *   them; null deletes every association row of this record.
	 * @throws TActiveRecordException when the relation is not `MANY_TO_MANY`
	 *   (`ar_relation_write_type`) or a record has no key value (`ar_relation_write_no_key`).
	 * @return int the number of association rows deleted.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function unlinkRelation(string $name, mixed $targets = null): int
	{
		$handler = $this->getAssociationHandler($name);
		$result = $handler->unlinkRecords($targets === null ? null : $this->getRelationTargets($targets));
		$this->resetLazyRelation($name);
		return $result;
	}

	/**
	 * Makes the association rows of this record in a `MANY_TO_MANY` relation match a
	 * list: adds the pairs that are missing and deletes the pairs the list leaves out.
	 * ```php
	 * $changes = $player->syncRelation('skills', [1, 4]);
	 * // ['linked' => [['skill_id' => 4]], 'unlinked' => [['skill_id' => 2]]]
	 * ```
	 * The statements run in one transaction.
	 * @param string $name the relation name.
	 * @param iterable<mixed> $targets records of the related class or key values. An empty
	 *   list deletes every association row of this record.
	 * @throws TActiveRecordException when the relation is not `MANY_TO_MANY`
	 *   (`ar_relation_write_type`) or a record has no key value (`ar_relation_write_no_key`).
	 * @return array{linked: array<int, array<string, mixed>>, unlinked: array<int, array<string, mixed>>}
	 *   the added and the deleted pairs, each as association column => key value.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function syncRelation(string $name, iterable $targets): array
	{
		$result = $this->getAssociationHandler($name)->syncRecords($targets);
		$this->resetLazyRelation($name);
		return $result;
	}

	/**
	 * @param string $name the relation name.
	 * @throws TActiveRecordException when the class declares no such relation, or the relation is not `MANY_TO_MANY`.
	 * @return TActiveRecordHasManyAssociation the handler of the relation for this record.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getAssociationHandler(string $name): TActiveRecordHasManyAssociation
	{
		$definition = $this->getRecordRelation($name);
		$context = new TActiveRecordRelationContext($this, $definition[0] ?? $name, $definition[1] ?? null);
		$handler = $context->getRelationHandler();
		if (!$handler instanceof TActiveRecordHasManyAssociation) {
			throw new TActiveRecordException('ar_relation_write_type', $context->getProperty(), $this::class, $context->getRelationType());
		}
		return $handler;
	}

	/**
	 * @param mixed $targets one target or a list of targets of a relation write.
	 * @return iterable<mixed> the list. A record and a scalar become a list of one.
	 */
	private function getRelationTargets(mixed $targets): iterable
	{
		return is_iterable($targets) ? $targets : [$targets];
	}

	/**
	 * Discards the value of a relation that loads on a read, so the next read loads it again.
	 * @param string $name the relation name.
	 */
	private function resetLazyRelation(string $name): void
	{
		$name = $this->getRecordRelation($name)[0];
		if ($this->getIsLazyRelation($name)) {
			unset($this->_relationsObjs[$name]);
		}
	}

	/**
	 * Gets the record manager for this object, the default is to call
	 * TActiveRecordManager::getInstance().
	 * @return TActiveRecordManager default active record manager.
	 */
	public static function getRecordManager()
	{
		return TActiveRecordManager::getInstance();
	}

	/**
	 * @return TActiveRecordGateway record table gateway.
	 */
	public function getRecordGateway()
	{
		return TActiveRecordManager::getInstance()->getRecordGateway();
	}

	/**
	 * Returns the primary key of the row this record was last read from or written to.
	 * {@see save()} and {@see delete()} select the row by these values, so a record
	 * whose primary key properties changed updates or deletes the row it came from.
	 * @return ?array<string, mixed> primary key column name => value; null for a new record
	 *   and for a record that {@see createRecord()} built without a finder.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function getRecordKeys(): ?array
	{
		return $this->_recordKeys;
	}

	/**
	 * Sets the primary key of the row this record represents. The gateway sets it
	 * for each record a finder reads and after each row it writes.
	 * @param ?array<string, mixed> $value primary key column name => value; null when unknown.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function setRecordKeys(?array $value): void
	{
		$this->_recordKeys = $value;
	}

	/**
	 * Runs a function inside a transaction on the connection of the record class.
	 * ```php
	 * $order = OrderRecord::transaction(function () use ($data) {
	 *     $order = new OrderRecord($data);
	 *     $order->save();
	 *     StockRecord::transaction(fn () => $order->reserveStock());   // a savepoint
	 *     return $order;
	 * });
	 * ```
	 *
	 * | Connection state | Start | Function returns | Function throws |
	 * |---|---|---|---|
	 * | no transaction | begins one | commit | rollback, then the exception is thrown again |
	 * | a transaction is active | sets a savepoint | releases the savepoint | rollback to the savepoint, then the exception is thrown again |
	 *
	 * A return value never rolls back, so a function throws to undo its writes. A
	 * caller that catches the exception of a nested call keeps the outer transaction.
	 * `TActiveRecord::transaction()` uses the connection of the record manager.
	 *
	 * `$retries` runs the function again after the database rolled the transaction
	 * back for a deadlock or a serialization failure. The function then starts from
	 * the beginning, so it reads the records it changes inside itself. A call inside
	 * an active transaction does not retry.
	 * ```php
	 * AccountRecord::transaction(function () use ($from, $to, $amount) {
	 *     $a = AccountRecord::query()->where('id', $from)->lockForUpdate()->one();
	 *     $b = AccountRecord::query()->where('id', $to)->lockForUpdate()->one();
	 *     ...
	 * }, retries: 3);
	 * ```
	 * @param callable $work the function; it receives the connection.
	 * @param int $retries the number of times to run the function again after a deadlock.
	 * @return mixed the value the function returns.
	 * @since 2.0.0 of prado-activerecord
	 */
	public static function transaction(callable $work, int $retries = 0): mixed
	{
		$connection = static::class === self::class ? self::getActiveDbConnection() : static::finder()->getDbConnection();
		if (!$connection instanceof TDbConnection) {
			throw new TActiveRecordException('ar_transaction_connection', static::class);
		}
		return self::getRecordManager()->getRecordGateway()->transaction($connection, $work, $retries);
	}

	/**
	 * Saves the record and throws when it is not saved. {@see save()} returns false
	 * when a handler of `OnSaving`, `OnInsert`, or `OnUpdate` stops the write, or when
	 * the statement changes no row.
	 * ```php
	 * $order->saveOrFail();
	 * ```
	 * @throws TActiveRecordException when `save()` returns false (`ar_save_failed`).
	 * @return $this
	 * @since 2.0.0 of prado-activerecord
	 */
	public function saveOrFail(): static
	{
		if (!$this->save()) {
			throw new TActiveRecordException('ar_save_failed', $this::class);
		}
		return $this;
	}

	/**
	 * Returns the number of related rows that a query counted for this record.
	 * ```php
	 * $teams = TeamRecord::query()->withCount('players')->all();
	 * $teams[0]->getRelationCount('players');
	 * ```
	 * @param string $name the relation name, without regard to case.
	 * @return ?int the count; null when no query counted the relation for this record.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getRelationCount(string $name): ?int
	{
		return $this->_relationCounts[strtolower($name)] ?? null;
	}

	/**
	 * @param string $name the relation name, without regard to case.
	 * @param ?int $count the number of related rows; null forgets the count.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setRelationCount(string $name, ?int $count): void
	{
		if ($count === null) {
			unset($this->_relationCounts[strtolower($name)]);
		} else {
			$this->_relationCounts[strtolower($name)] = $count;
		}
	}

	/**
	 * Saves the current record to the database, insert or update is automatically determined.
	 * An update selects the row by {@see getRecordKeys()} and writes the primary key
	 * columns whose values changed.
	 *
	 * A relation whose attribute states `cascade: true` is saved with the record
	 * ({@see saveWith()}).
	 * @return bool true if record was saved successfully, false otherwise.
	 */
	public function save()
	{
		$cascade = static::getRecordDefinition()->getCascadeRelations();
		return count($cascade) > 0 ? $this->saveCascade($cascade) : $this->saveRecord();
	}

	/**
	 * Saves the record and the related records it holds for the named relations, in
	 * one transaction. The relations whose attribute states `cascade: true` are
	 * included.
	 * ```php
	 * $team->players[] = new PlayerRecord(['name' => 'Ann']);
	 * $team->saveWith('players');
	 * ```
	 *
	 * | Relation | Order | Write |
	 * |---|---|---|
	 * | `BELONGS_TO` | before the record | saves the related record, then copies its key to the foreign key of this record |
	 * | `HAS_ONE`, `HAS_MANY` | after the record | copies the key of this record to the foreign key of each related record, then saves it |
	 * | `MANY_TO_MANY` | after the record | saves each related record, then adds the association rows that are missing |
	 *
	 * - A relation that is not loaded, or holds null or an empty list, is skipped. The save runs no query to load it.
	 * - A related record is saved with its own `save()`, so it raises its events, writes its modified columns, and cascades its own `cascade: true` relations. A record that is being saved further up is not saved again.
	 * - A record that was removed from a relation list keeps its row and its association row.
	 * - A transaction that is active on the connection is used and left open. Otherwise the save begins one, commits it when every save returns true, and rolls it back when one returns false or throws. The records keep the values and states the saves gave them.
	 * @param string ...$relations the relation names.
	 * @throws TActiveRecordException when the class declares no such relation.
	 * @return bool true when the record and every related record were saved.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function saveWith(string ...$relations): bool
	{
		$names = static::getRecordDefinition()->getCascadeRelations();
		foreach ($relations as $relation) {
			$definition = $this->getRecordRelation($relation);
			if ($definition === null) {
				throw new TActiveRecordException('ar_undefined_relation_prop', $relation, $this::class, 'RELATIONS');
			}
			$names[] = $definition[0];
		}
		return $this->saveCascade(array_values(array_unique($names)));
	}

	/**
	 * Saves the record with the related records of the given relations ({@see saveWith()}).
	 * @param string[] $names the relation names as the class declares them.
	 * @return bool true when the record and every related record were saved.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function saveCascade(array $names): bool
	{
		static $saving = [];
		$id = spl_object_id($this);
		if (isset($saving[$id])) {
			return true;
		}
		$before = [];
		$after = [];
		foreach ($names as $name) {
			$value = $this->getLoadedRelationValue($name);
			if ($value === null || (is_countable($value) && count($value) === 0)) {
				continue;
			}
			$context = $this->createRelationContext($name);
			if ($context->getRelationType() === self::BELONGS_TO) {
				$before[] = $context;
			} else {
				$after[] = $context;
			}
		}
		$connection = $this->getDbConnection();
		$connection->setActive(true);
		$current = $connection->getCurrentTransaction();
		$transaction = $current !== null && $current->getActive() ? null : $connection->beginTransaction();
		// The guard is set once nothing before the try block can throw, so it is always removed.
		$saving[$id] = true;
		try {
			$saved = true;
			foreach ($before as $context) {
				$saved = $saved && $context->getRelationHandler()->updateAssociatedRecords();
			}
			$saved = $saved && $this->saveRecord();
			foreach ($after as $context) {
				$saved = $saved && $context->getRelationHandler()->updateAssociatedRecords();
			}
			if ($saved) {
				$transaction?->commit();
			} else {
				$transaction?->rollback();
			}
			return $saved;
		} catch (\Throwable $e) {
			$transaction?->rollback();
			throw $e;
		} finally {
			unset($saving[$id]);
		}
	}

	/**
	 * Inserts or updates the row of this record. {@see save()} calls it, after the
	 * `BELONGS_TO` records of a cascade and before the others.
	 * @return bool true if record was saved successfully, false otherwise.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function saveRecord(): bool
	{
		$gateway = $this->getRecordGateway();
		$param = new TActiveRecordChangeEventParameter();
		if ($this->_recordState === self::STATE_NEW) {
			$this->onSaving($param);
			if ($param->getIsValid()) {
				$this->onInsert($param);
			}
			if ($param->getIsValid()) {
				$this->applyRecordTimestamps(true);
				$modified = $this->getModifiedPropertyNames();
				if ($gateway->insert($this)) {
					$this->_recordState = self::STATE_LOADED;
					$this->raiseSavedEvents(TActiveRecordSavedEventParameter::INSERT, $modified);
					return true;
				}
			}
		} elseif ($this->_recordState === self::STATE_LOADED) {
			$this->onSaving($param);
			if ($param->getIsValid()) {
				$this->onUpdate($param);
			}
			if ($param->getIsValid()) {
				$this->applyRecordTimestamps(false);
				$modified = $this->getModifiedPropertyNames();
				if ($gateway->update($this)) {
					$this->raiseSavedEvents(TActiveRecordSavedEventParameter::UPDATE, $modified);
					return true;
				}
			}
		} else {
			throw new TActiveRecordException('ar_save_invalid', $this::class);
		}

		return false;
	}

	/**
	 * Deletes the current record from the database. Once deleted, this object
	 * can not be saved again in the same instance. The row is selected by
	 * {@see getRecordKeys()}.
	 *
	 * A class with a {@see Attributes\TRecordDeletedAt} property soft-deletes: the
	 * call writes the current time to that column with an UPDATE and keeps the row.
	 * The record stays loaded, and {@see restore()} clears the column.
	 *
	 * | Soft-deleting record | Result |
	 * |---|---|
	 * | not deleted | OnDelete, the UPDATE, OnDeleted; other modified columns are written with it |
	 * | already deleted | no statement; returns true |
	 * | a deleted-at time that was assigned and not saved | the UPDATE writes that time |
	 *
	 * An exception from the UPDATE leaves the property as it was.
	 * @return bool true if the record was deleted successfully, false otherwise.
	 */
	public function delete()
	{
		if ($this->_recordState !== self::STATE_LOADED) {
			throw new TActiveRecordException('ar_delete_invalid', $this::class);
		}
		$property = static::getRecordDefinition()->getDeletedAtProperty();
		if ($property === null) {
			return $this->forceDelete();
		}
		$previous = $this->getRecordPropertyValue($property);
		if ($previous !== null && !in_array($property, $this->getModifiedPropertyNames(), true)) {
			// The row holds the time already. A time that was assigned and not saved is written below.
			return true;
		}
		$param = new TActiveRecordChangeEventParameter();
		$this->onDelete($param);
		if (!$param->getIsValid()) {
			return false;
		}
		$this->$property = $previous ?? $this->createRecordTimestamp($property);
		try {
			$deleted = (bool) $this->getRecordGateway()->update($this);
		} catch (\Throwable $e) {
			$this->$property = $previous;
			throw $e;
		}
		if ($deleted) {
			$this->onDeleted(new \Prado\TEventParameter());
			return true;
		}
		$this->$property = $previous;
		return false;
	}

	/**
	 * Deletes the row of the record with a DELETE statement, also in a soft-deleting
	 * class. OnDelete is raised first and can stop it; OnDeleted follows. The record
	 * can not be saved again.
	 * @return bool true if the row was deleted, false otherwise.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function forceDelete(): bool
	{
		if ($this->_recordState === self::STATE_LOADED) {
			$gateway = $this->getRecordGateway();
			$param = new TActiveRecordChangeEventParameter();
			$this->onDelete($param);
			if ($param->getIsValid() && $gateway->delete($this)) {
				$this->_recordState = self::STATE_DELETED;
				self::getRecordManager()->getSession()?->remove($this);
				$this->onDeleted(new \Prado\TEventParameter());
				return true;
			}
		} else {
			throw new TActiveRecordException('ar_delete_invalid', $this::class);
		}

		return false;
	}

	/**
	 * Clears the {@see Attributes\TRecordDeletedAt} column of a soft-deleted record
	 * with {@see save()}, which raises the update events and sets the
	 * {@see Attributes\TRecordUpdatedAt} column.
	 * @throws TActiveRecordException when the class has no TRecordDeletedAt property (`ar_soft_delete_undefined`).
	 * @return bool true when the record is not deleted after the call.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function restore(): bool
	{
		$property = static::getRecordDefinition()->getDeletedAtProperty();
		if ($property === null) {
			throw new TActiveRecordException('ar_soft_delete_undefined', $this::class);
		}
		if ($this->getRecordPropertyValue($property) === null) {
			return true;
		}
		$deleted = $this->$property;
		$this->$property = null;
		try {
			$restored = $this->save();
		} catch (\Throwable $e) {
			$this->$property = $deleted;
			throw $e;
		}
		if ($restored) {
			return true;
		}
		$this->$property = $deleted;
		return false;
	}

	/**
	 * @return bool true when the class soft-deletes and the
	 *   {@see Attributes\TRecordDeletedAt} property of the record holds a time.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getIsSoftDeleted(): bool
	{
		$property = static::getRecordDefinition()->getDeletedAtProperty();
		return $property !== null && $this->getRecordPropertyValue($property) !== null;
	}

	/**
	 * Creates the current time for a {@see Attributes\TRecordCreatedAt},
	 * {@see Attributes\TRecordUpdatedAt}, or {@see Attributes\TRecordDeletedAt}
	 * property. A record class overrides it to change the clock or the form.
	 *
	 * | Property type | Value |
	 * |---|---|
	 * | `DateTimeImmutable`, `DateTimeInterface` | a `DateTimeImmutable` of the current second |
	 * | `DateTime` | a `DateTime` of the current second |
	 * | `int` | the Unix time |
	 * | any other | `Y-m-d H:i:s` text in the default time zone |
	 * @param string $property the property name.
	 * @param bool $database true to return the value as the column stores it, through the cast of the property.
	 * @return mixed the time.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function createRecordTimestamp(string $property, bool $database = false): mixed
	{
		$type = (new ReflectionProperty($this, $property))->getType();
		$name = $type instanceof \ReflectionNamedType ? $type->getName() : '';
		$time = time();
		if ($name === 'int') {
			$value = $time;
		} elseif ($name === \DateTime::class) {
			$value = (new \DateTime())->setTimestamp($time);
		} elseif ($name !== '' && is_a($name, \DateTimeInterface::class, true)) {
			$value = (new \DateTimeImmutable())->setTimestamp($time);
		} else {
			$value = date('Y-m-d H:i:s', $time);
		}
		if ($database && ($cast = static::getRecordDefinition()->getCasts()[$property] ?? null) !== null) {
			return $cast->toDatabase($value);
		}
		return $value;
	}

	/**
	 * Sets the time properties before a write.
	 *
	 * | Write | Property | Set when |
	 * |---|---|---|
	 * | insert | TRecordCreatedAt, TRecordUpdatedAt | it is null |
	 * | update | TRecordUpdatedAt | another column property is modified and this one is not |
	 * | insert | TRecordUuid, TRecordCreatedBy, TRecordUpdatedBy | it is null |
	 * | update | TRecordUpdatedBy | as TRecordUpdatedAt |
	 * @param bool $insert true before an insert, false before an update.
	 */
	private function applyRecordTimestamps(bool $insert): void
	{
		$definition = static::getRecordDefinition();
		$updated = $definition->getUpdatedAtProperty();
		if ($insert) {
			foreach ([$definition->getCreatedAtProperty(), $updated] as $property) {
				if ($property !== null && $this->getRecordPropertyValue($property) === null) {
					$this->$property = $this->createRecordTimestamp($property);
				}
			}
			foreach ($definition->getUuidProperties() as $property => $version) {
				if ($this->getRecordPropertyValue($property) === null) {
					$this->$property = $this->createRecordUuid($property);
				}
			}
			foreach ([$definition->getCreatedByProperty(), $definition->getUpdatedByProperty()] as $property) {
				if ($property !== null && $this->getRecordPropertyValue($property) === null) {
					$this->setRecordUser($property);
				}
			}
			return;
		}
		$updatedBy = $definition->getUpdatedByProperty();
		$modified = $this->getRecordSnapshot() !== null ? $this->getModifiedPropertyNames() : null;
		// The time and the user are not a reason to write: one of the other columns is modified.
		$written = $modified === null ? null : array_diff($modified, [$updated, $updatedBy]);
		if ($written !== null && count($written) === 0) {
			return;
		}
		if ($updated !== null && ($modified === null || !in_array($updated, $modified, true))) {
			$this->$updated = $this->createRecordTimestamp($updated);
		}
		if ($updatedBy !== null && ($modified === null || !in_array($updatedBy, $modified, true))) {
			$this->setRecordUser($updatedBy);
		}
	}

	/**
	 * Returns a new value for a property with {@see Attributes\TRecordUuid}. A record
	 * class overrides it to change the form.
	 * @param string $property the property name.
	 * @return string the UUID in lower case, as 36 characters.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function createRecordUuid(string $property): string
	{
		return self::generateUuid(static::getRecordDefinition()->getUuidProperties()[$property] ?? 4);
	}

	/**
	 * Generates a UUID as RFC 9562 defines it.
	 *
	 * | Version | Content |
	 * |---|---|
	 * | 4 | 122 random bits |
	 * | 7 | the Unix time in milliseconds in the first 48 bits, then 74 random bits |
	 * @param int $version 4 or 7.
	 * @return string the UUID in lower case, as 36 characters.
	 * @since 2.0.0 of prado-activerecord
	 */
	public static function generateUuid(int $version = 4): string
	{
		$bytes = random_bytes(16);
		if ($version === 7) {
			$time = (int) floor(microtime(true) * 1000);
			for ($i = 5; $i >= 0; $i--) {
				$bytes[$i] = chr($time & 0xff);
				$time >>= 8;
			}
		}
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | ($version === 7 ? 0x70 : 0x40));
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		$hex = bin2hex($bytes);
		return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
	}

	/**
	 * Returns the identity that the properties with {@see Attributes\TRecordCreatedBy}
	 * and {@see Attributes\TRecordUpdatedBy} take. A record class overrides it to name
	 * the user in another way.
	 * @return mixed the identity of the current user, or null when there is none.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getRecordUserId(): mixed
	{
		return self::getRecordManager()->getCurrentUserId();
	}

	/**
	 * Sets a property to the identity of the current user, in the declared scalar
	 * type of the property. Without a user the property keeps its value.
	 * @param string $property the property name.
	 */
	private function setRecordUser(string $property): void
	{
		if (($user = $this->getRecordUserId()) === null) {
			return;
		}
		if (isset(self::$_scalarTypes[$this::class][$property])) {
			$user = self::convertScalarValue($user, self::$_scalarTypes[$this::class][$property]);
		}
		$this->$property = $user;
	}

	/**
	 * Inserts the current record unless it conflicts with an existing key.
	 * OnInsert is raised first and can cancel the insert. A written row marks the record loaded.
	 *
	 * Conflict columns are required on SQL Server, Oracle, DB2, and Firebird when the primary
	 * key is an identity column: their MERGE statement matches on columns the record supplies.
	 *
	 * @param ?array $conflictColumns the conflict target; null uses {@see CONFLICT_COLUMNS},
	 *   then any key the driver checks.
	 * @return mixed the last insert ID, true when the table has no sequence, or false when
	 *   the row conflicts or OnInsert cancels it.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function insertOrIgnore(?array $conflictColumns = null): mixed
	{
		$conflictColumns ??= static::CONFLICT_COLUMNS;
		$param = new TActiveRecordChangeEventParameter();
		$this->onSaving($param);
		if ($param->getIsValid()) {
			$this->onInsert($param);
		}
		if ($param->getIsValid()) {
			$this->applyRecordTimestamps(true);
			$modified = $this->getModifiedPropertyNames();
			$result = $this->getRecordGateway()->insertOrIgnore($this, $conflictColumns);
			if ($result !== false) {
				$this->_recordState = self::STATE_LOADED;
				$this->raiseSavedEvents(TActiveRecordSavedEventParameter::INSERT, $modified);
				return $result;
			}
		}
		return false;
	}

	/**
	 * Inserts the current record, or updates the existing row it conflicts with.
	 * OnInsert is raised on both paths and can cancel the write. A written row marks the record loaded.
	 *
	 * `$updateData` selects what a conflict updates:
	 * - null → every non-conflict column, from the record
	 * - list of column names → those columns, from the record
	 * - column => value map → those columns, to the given values
	 * - both forms in one array → each entry as above
	 * - `[]` → nothing; the call behaves as {@see insertOrIgnore()}
	 *
	 * @param ?array $updateData the update data, merged over {@see UPSERT_UPDATE_DATA}.
	 * @param ?array $conflictColumns the conflict target; null uses {@see CONFLICT_COLUMNS},
	 *   then the primary key.
	 * @return mixed the last insert ID, true when no ID is available, or false when nothing
	 *   is written or OnInsert cancels it.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function upsert(?array $updateData = null, ?array $conflictColumns = null): mixed
	{
		$conflictColumns ??= static::CONFLICT_COLUMNS;
		if (static::UPSERT_UPDATE_DATA !== null) {
			$updateData = $updateData === null ? static::UPSERT_UPDATE_DATA : array_merge(static::UPSERT_UPDATE_DATA, $updateData);
		}
		$param = new TActiveRecordChangeEventParameter();
		$this->onSaving($param);
		if ($param->getIsValid()) {
			$this->onInsert($param);
		}
		if ($param->getIsValid()) {
			$this->applyRecordTimestamps(true);
			$modified = $this->getModifiedPropertyNames();
			$result = $this->getRecordGateway()->upsert($this, $updateData, $conflictColumns);
			if ($result !== false) {
				$this->_recordState = self::STATE_LOADED;
				$this->raiseSavedEvents(TActiveRecordSavedEventParameter::UPSERT, $modified);
				return $result;
			}
		}
		return false;
	}

	/**
	 * Delete records by primary key. Usage:
	 *
	 * ```php
	 * $finder->deleteByPk($primaryKey); //delete 1 record
	 * $finder->deleteByPk($key1,$key2,...); //delete multiple records
	 * $finder->deleteByPk(array($key1,$key2,...)); //delete multiple records
	 * ```
	 *
	 * For composite primary keys (determined from the table definitions):
	 * ```php
	 * $finder->deleteByPk(array($key1,$key2)); //delete 1 record
	 *
	 * //delete multiple records
	 * $finder->deleteByPk(array($key1,$key2), array($key3,$key4),...);
	 *
	 * //delete multiple records
	 * $finder->deleteByPk(array( array($key1,$key2), array($key3,$key4), .. ));
	 * ```
	 *
	 * @param mixed $keys primary key values.
	 * @return int number of records deleted.
	 */
	public function deleteByPk($keys)
	{
		if (func_num_args() > 1) {
			$keys = func_get_args();
		}
		return $this->getRecordGateway()->deleteRecordsByPk($this, (array) $keys);
	}

	/**
	 * Alias for deleteByPk()
	 * @param mixed $keys
	 */
	public function deleteAllByPks($keys)
	{
		if (func_num_args() > 1) {
			$keys = func_get_args();
		}
		return $this->deleteByPk($keys);
	}
	/**
	 * Delete multiple records using a criteria.
	 * The criteria needs a condition. A call without one, which would delete every row
	 * of the table, throws; {@see deleteAllRecords()} deletes every row.
	 * A criteria that is not a {@see TSqlCriteria}, such as a document store's, is not checked.
	 * @param string|TSqlCriteria $criteria SQL condition or criteria object, such as a TActiveRecordCriteria.
	 * @param mixed $parameters parameter values.
	 * @throws TActiveRecordException when the SQL condition is empty.
	 * @return int number of records deleted.
	 */
	public function deleteAll($criteria = null, $parameters = [])
	{
		$args = func_num_args() > 1 ? array_slice(func_get_args(), 1) : null;
		$criteria = $this->getRecordCriteria($criteria, $parameters, $args);
		if ($criteria instanceof TSqlCriteria && trim((string) $criteria->getCondition()) === '') {
			throw new TActiveRecordException('ar_delete_all_unconditional', $this::class);
		}
		return $this->getRecordGateway()->deleteRecordsByCriteria($this, $criteria);
	}

	/**
	 * Deletes every row of the record's table. No OnDelete event is raised.
	 * @return int number of records deleted.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function deleteAllRecords()
	{
		return $this->getRecordGateway()->deleteRecordsByCriteria($this, new TActiveRecordCriteria());
	}

	/**
	 * Populates a new record with the query result.
	 * This is a wrapper of {@see createRecord}. The new record uses the connection
	 * of this finder, so it saves to the database it was read from.
	 * A result column the record class does not declare is left out
	 * ({@see getDeclaredColumnData()}), so a column added to the table does not
	 * affect a record class that has no property for it.
	 * @param array $data name value pair of record data
	 * @return ?TActiveRecord object record, null if data is empty.
	 */
	protected function populateObject($data)
	{
		if (is_array($data)) {
			$data = $this->getDeclaredColumnData($data);
		}
		$record = self::createRecord($this::class, $data);
		if ($record !== null) {
			$record->setDbConnection($this->getDbConnection());
			$record->acceptRecordChanges();
			$this->getRecordGateway()->updateRecordKeys($record);
			return $record->resolveSessionRecord(is_array($data) ? array_keys($data) : []);
		}
		return $record;
	}

	/**
	 * Gives the record a finder built to the session of the record manager, and
	 * raises {@see onLoaded OnLoaded} on a record the session did not know.
	 * @param array<int, int|string> $columns the column names of the row.
	 * @return TActiveRecord this record, or the record the session keeps for its row.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function resolveSessionRecord(array $columns): TActiveRecord
	{
		$record = $this;
		if (($session = self::getRecordManager()->getSession()) !== null) {
			$mapping = static::getRecordDefinition()->getColumnMapping();
			$properties = [];
			foreach ($columns as $column) {
				$property = $mapping[strtolower((string) $column)] ?? (string) $column;
				if (property_exists($this, $property)) {
					$properties[] = $property;
				}
			}
			$record = $session->resolve($this, $properties);
		}
		if ($record === $this) {
			// A record class that does not override onLoaded() and has no handler skips the event.
			$overrides = self::$_onLoadedOverride[$this::class]
				??= (new \ReflectionMethod($this, 'onLoaded'))->getDeclaringClass()->getName() !== self::class;
			if ($overrides || isset(self::$_eventMethods[$this::class]['onloaded']) || $this->hasEventHandler('OnLoaded') || self::finder(static::class)->hasEventHandler('OnLoaded')) {
				$this->onLoaded(new \Prado\TEventParameter());
			}
		}
		return $record;
	}

	/**
	 * Runs a function with an identity map session: inside it, a row that is read
	 * again gives the record object that was built for it before.
	 * ```php
	 * TActiveRecord::session(function (TActiveRecordSession $session) {
	 *     $user = UserRecord::finder()->findByPk(7);
	 *     $post = PostRecord::finder()->findByPk(1);
	 *     // $post->author === $user when the author of the post is user 7
	 * });
	 * ```
	 * A call inside a session uses that session. Otherwise the call creates one and
	 * removes it when the function ends. See {@see TActiveRecordSession} for what a
	 * session keeps.
	 * @param callable $work the function; it receives the session.
	 * @return mixed the value the function returns.
	 * @since 2.0.0 of prado-activerecord
	 */
	public static function session(callable $work): mixed
	{
		$manager = self::getRecordManager();
		if (($session = $manager->getSession()) !== null) {
			return $work($session);
		}
		$session = new TActiveRecordSession();
		$manager->setSession($session);
		try {
			return $work($session);
		} finally {
			if ($manager->getSession() === $session) {
				$manager->setSession(null);
			}
		}
	}

	/**
	 * Populates one record per row. Two or more records share a
	 * {@see TActiveRecordResultSet}, so the first lazy read of a relation on one of
	 * them loads it for all ({@see loadLazyRelation()}).
	 * @param \Prado\Data\TDbDataReader $reader data reader
	 * @return array the AR objects populated by the query result
	 * @since 3.1.2
	 */
	protected function populateObjects($reader)
	{
		$result = [];
		foreach ($reader as $data) {
			$result[] = $this->populateObject($data);
		}
		if (count($result) > 1) {
			$set = new TActiveRecordResultSet($result);
			foreach ($set->getRecords() as $record) {
				$record->setRecordSet($set);
			}
		}
		return $result;
	}

	/**
	 * Populates records of this class from result rows, as the finders do: undeclared
	 * columns are left out, each record takes the finder's connection, and two or more
	 * records share a {@see TActiveRecordResultSet}.
	 * @param iterable<array<string, mixed>> $rows the rows, column name => value.
	 * @return static[] the records.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function populateRecords(iterable $rows): array
	{
		return $this->populateObjects($rows);
	}

	/**
	 * Create an AR instance specified by the AR class name and initial data.
	 * If the initial data is empty, the AR object will not be created and null will be returned.
	 * (You should use the "new" operator to create the AR instance in that case.)
	 * @param string $type the AR class name
	 * @param array $data initial data to be populated into the AR object.
	 * @return null|TActiveRecord the initialized AR object. Null if the initial data is empty.
	 * @since 3.1.2
	 */
	public static function createRecord($type, $data)
	{
		if (empty($data)) {
			return null;
		}
		$record = new $type($data);
		$record->_recordState = self::STATE_LOADED;
		return $record;
	}

	/**
	 * Find one single record that matches the criteria.
	 *
	 * Usage:
	 * ```php
	 * $finder->find('username = :name AND password = :pass',
	 * 					array(':name'=>$name, ':pass'=>$pass));
	 * $finder->find('username = ? AND password = ?', array($name, $pass));
	 * $finder->find('username = ? AND password = ?', $name, $pass);
	 * //$criteria is of TActiveRecordCriteria
	 * $finder->find($criteria); //the 2nd parameter for find() is ignored.
	 * ```
	 *
	 * @param string|TSqlCriteria $criteria SQL condition or criteria object, such as a TActiveRecordCriteria.
	 * @param mixed $parameters parameter values; passing `null` sets the first SQL parameter to null, not an empty list; use `[]` or omit to pass no parameters.
	 * @return TActiveRecord matching record object. Null if no result is found.
	 */
	public function find($criteria, $parameters = [])
	{
		$args = func_num_args() > 1 ? array_slice(func_get_args(), 1) : null;
		$criteria = $this->getRecordCriteria($criteria, $parameters, $args);
		$criteria->setLimit(1);
		$data = $this->getRecordGateway()->findRecordsByCriteria($this, $criteria);
		return $this->populateObject($data);
	}

	/**
	 * Same as find() but returns an array of objects.
	 *
	 * @param string|TSqlCriteria $criteria SQL condition or criteria object, such as a TActiveRecordCriteria.
	 * @param mixed $parameters parameter values; passing `null` sets the first SQL parameter to null, not an empty list; use `[]` or omit to pass no parameters.
	 * @return array matching record objects. Empty array if no result is found.
	 */
	public function findAll($criteria = null, $parameters = [])
	{
		$args = func_num_args() > 1 ? array_slice(func_get_args(), 1) : null;
		if ($criteria !== null) {
			$criteria = $this->getRecordCriteria($criteria, $parameters, $args);
		}
		$result = $this->getRecordGateway()->findRecordsByCriteria($this, $criteria, true);
		return $this->populateObjects($result);
	}

	/**
	 * Find one record using only the primary key or composite primary keys. Usage:
	 *
	 * ```php
	 * $finder->findByPk($primaryKey);
	 * $finder->findByPk($key1, $key2, ...);
	 * $finder->findByPk(array($key1,$key2,...));
	 * ```
	 *
	 * @param mixed $keys primary keys
	 * @return null|TActiveRecord Null if no result is found.
	 */
	public function findByPk($keys)
	{
		if ($keys === null) {
			return null;
		}
		if (func_num_args() > 1) {
			$keys = func_get_args();
		}
		$data = $this->getRecordGateway()->findRecordByPK($this, $keys);
		return $this->populateObject($data);
	}

	/**
	 * Find multiple records matching a list of primary or composite keys.
	 *
	 * For scalar primary keys:
	 * ```php
	 * $finder->findAllByPk($key1, $key2, ...);
	 * $finder->findAllByPk(array($key1, $key2, ...));
	 * ```
	 *
	 * For composite keys:
	 * ```php
	 * $finder->findAllByPk(array($key1, $key2), array($key3, $key4), ...);
	 * $finder->findAllByPk(array(array($key1, $key2), array($key3, $key4), ...));
	 * ```
	 * @param mixed $keys primary keys
	 * @return array matching ActiveRecords. Empty array is returned if no result is found.
	 */
	public function findAllByPks($keys)
	{
		if (func_num_args() > 1) {
			$keys = func_get_args();
		}
		$result = $this->getRecordGateway()->findRecordsByPks($this, (array) $keys);
		return $this->populateObjects($result);
	}

	/**
	 * Find records using full SQL, returns corresponding record object.
	 * A retrieved column that the Active Record class does not declare is ignored.
	 * @param string $sql select SQL
	 * @param array $parameters
	 * @return TActiveRecord null if no result is returned.
	 */
	public function findBySql($sql, $parameters = [])
	{
		$args = func_num_args() > 1 ? array_slice(func_get_args(), 1) : null;
		$criteria = $this->getRecordCriteria($sql, $parameters, $args);
		$criteria->setLimit(1);
		$data = $this->getRecordGateway()->findRecordBySql($this, $criteria);
		return $this->populateObject($data);
	}

	/**
	 * Find records using full SQL, returns corresponding record object.
	 * A retrieved column that the Active Record class does not declare is ignored.
	 * @param string $sql select SQL
	 * @param array $parameters
	 * @return array matching active records. Empty array is returned if no result is found.
	 */
	public function findAllBySql($sql, $parameters = [])
	{
		$args = func_num_args() > 1 ? array_slice(func_get_args(), 1) : null;
		$criteria = $this->getRecordCriteria($sql, $parameters, $args);
		$result = $this->getRecordGateway()->findRecordsBySql($this, $criteria);
		return $this->populateObjects($result);
	}

	/**
	 * Fetches records using the sql clause "(fields) IN (values)", where
	 * fields is an array of column names and values is an array of values that
	 * the columns must have.
	 *
	 * This method is to be used by the relationship handler.
	 *
	 * @param TActiveRecordCriteria $criteria additional criteria
	 * @param array $fields field names to match with "(fields) IN (values)" sql clause.
	 * @param array $values matching field values.
	 * @return array matching active records. Empty array is returned if no result is found.
	 */
	public function findAllByIndex($criteria, $fields, $values)
	{
		$result = $this->getRecordGateway()->findRecordsByIndex($this, $criteria, $fields, $values);
		return $this->populateObjects($result);
	}

	/**
	 * Find the number of records.
	 * @param string|TSqlCriteria $criteria SQL condition or criteria object, such as a TActiveRecordCriteria.
	 * @param mixed $parameters parameter values; passing `null` sets the first SQL parameter to null, not an empty list; use `[]` or omit to pass no parameters.
	 * @return int number of records.
	 */
	public function count($criteria = null, $parameters = [])
	{
		$args = func_num_args() > 1 ? array_slice(func_get_args(), 1) : null;
		if ($criteria !== null) {
			$criteria = $this->getRecordCriteria($criteria, $parameters, $args);
		}
		return $this->getRecordGateway()->countRecords($this, $criteria);
	}

	/**
	 * Returns the active record relationship handler for $RELATION with key
	 * value equal to the $property value. Without arguments the handler uses the
	 * condition and parameters the relation declares; a criteria argument replaces them.
	 * @param string $name relationship/property name corresponding to keys in $RELATION array.
	 * @param array $args method call arguments.
	 * @return null|\Prado\Data\ActiveRecord\Relations\TActiveRecordRelation null if the context or the handler doesn't exist
	 */
	protected function getRelationHandler($name, $args = [])
	{
		if (($context = $this->createRelationContext($name)) !== null) {
			if (count($args) === 0) {
				// The condition and parameters the relation declares apply.
				return $context->getRelationHandler();
			}
			$criteria = $this->getRecordCriteria($args[0], array_slice($args, 1));
			return $context->getRelationHandler($criteria);
		} else {
			return null;
		}
	}

	/**
	 * Gets a static copy of the relationship context for given property (a key
	 * in $RELATIONS), returns null if invalid relationship. Keeps a null
	 * reference to all invalid relations called.
	 * @param string $name relationship/property name corresponding to keys in $RELATION array.
	 * @return null|TActiveRecordRelationContext object containing information on
	 * the active record relationships for given property, null if invalid relationship
	 * @since 3.1.2
	 */
	protected function createRelationContext($name)
	{
		if (($definition = $this->getRecordRelation($name)) !== null) {
			[$property, $relation] = $definition;
			return new TActiveRecordRelationContext($this, $property, $relation);
		} else {
			return null;
		}
	}

	/**
	 * Tries to load the relationship results for the given property. The $property
	 * value should correspond to an entry key in the $RELATION array.
	 * This method can be used to lazy load relationships.
	 * ```php
	 * class TeamRecord extends TActiveRecord
	 * {
	 *     ...
	 *
	 *     private $_players;
	 *     public static $RELATION=array
	 *     (
	 *         'players' => array(self::HAS_MANY, 'PlayerRecord'),
	 *     );
	 *
	 *     public function setPlayers($array)
	 *     {
	 *         $this->_players=$array;
	 *     }
	 *
	 *     public function getPlayers()
	 *     {
	 *         if($this->_players===null)
	 *             $this->fetchResultsFor('players');
	 *         return $this->_players;
	 *     }
	 * }
	 * Usage example:
	 * $team = TeamRecord::finder()->findByPk(1);
	 * var_dump($team->players); //uses lazy load to fetch 'players' relation
	 * ```
	 * @param string $property relationship/property name corresponding to keys in $RELATION array.
	 * @return bool true if relationship exists, false otherwise.
	 * @since 3.1.2
	 */
	protected function fetchResultsFor($property)
	{
		if (($context = $this->createRelationContext($property)) !== null) {
			return $context->getRelationHandler()->fetchResultsInto($this);
		} else {
			return false;
		}
	}

	/**
	 * Dynamic find method using parts of method name as search criteria.
	 * Method name starting with "findBy" only returns 1 record.
	 * Method name starting with "findAllBy" returns 0 or more records.
	 * Method name starting with "deleteBy" deletes records by the trail criteria.
	 * The condition is taken as part of the method name after "findBy", "findAllBy"
	 * or "deleteBy".
	 *
	 * The following are equivalent:
	 * ```php
	 * $finder->findByName($name)
	 * $finder->find('Name = ?', $name);
	 * ```
	 * ```php
	 * $finder->findByUsernameAndPassword($name,$pass); // OR may be used
	 * $finder->findBy_Username_And_Password($name,$pass); // _OR_ may be used
	 * $finder->find('Username = ? AND Password = ?', $name, $pass);
	 * ```
	 * ```php
	 * $finder->findAllByAge($age);
	 * $finder->findAll('Age = ?', $age);
	 * ```
	 * ```php
	 * $finder->deleteAll('Name = ?', $name);
	 * $finder->deleteByName($name);
	 * ```
	 * A method named as a relation returns the related rows as a query
	 * ({@see getRelationQuery()}).
	 * @param mixed $method
	 * @param mixed $args
	 * @return mixed single record if method name starts with "findBy", 0 or more records
	 * if method name starts with "findAllBy"
	 */
	public function __call($method, $args)
	{
		$delete = false;
		if (strncasecmp($method, 'with', 4) === 0) {
			$property = ($method[4] ?? '') === '_' ? substr($method, 5) : substr($method, 4);
			$handler = $this->getRelationHandler($property, $args);
			if ($handler === null && $this->getInvalidFinderResult() == TActiveRecordInvalidFinderResult::Exception) {
				throw new TActiveRecordException('ar_invalid_relation_method', $property, $this::class, $method);
			}
			return $handler;
		} elseif ($findOne = strncasecmp($method, 'findby', 6) === 0) {
			$condition = ($method[6] ?? '') === '_' ? substr($method, 7) : substr($method, 6);
		} elseif (strncasecmp($method, 'findallby', 9) === 0) {
			$condition = ($method[9] ?? '') === '_' ? substr($method, 10) : substr($method, 9);
		} elseif ($delete = strncasecmp($method, 'deleteby', 8) === 0) {
			$condition = ($method[8] ?? '') === '_' ? substr($method, 9) : substr($method, 8);
		} elseif ($delete = strncasecmp($method, 'deleteallby', 11) === 0) {
			$condition = ($method[11] ?? '') === '_' ? substr($method, 12) : substr($method, 11);
		} elseif (strncasecmp($method, 'dy', 2) === 0 || strncasecmp($method, 'fx', 2) === 0) {
			return parent::__call($method, $args);
		} elseif ($this->hasRecordRelation($method)) {
			return $this->getRelationQuery($method);
		} else {
			if ($this->getInvalidFinderResult() == TActiveRecordInvalidFinderResult::Exception) {
				throw new TActiveRecordException('ar_invalid_finder_method', $method);
			} else {
				return null;
			}
		}

		$criteria = $this->getRecordGateway()->getCommand($this)->createCriteriaFromString($method, $condition, $args);
		if ($delete) {
			return $this->deleteAll($criteria);
		} else {
			return $findOne ? $this->find($criteria) : $this->findAll($criteria);
		}
	}

	/**
	 * @return string|TActiveRecordInvalidFinderResult Defaults to the manager's setting, which is
	 *   '{@see \Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult::Exception Exception}' unless configured.
	 * @see TActiveRecordManager::getInvalidFinderResult
	 * @since 3.1.5
	 */
	public function getInvalidFinderResult()
	{
		if ($this->_invalidFinderResult !== null) {
			return $this->_invalidFinderResult;
		}

		return self::getRecordManager()->getInvalidFinderResult();
	}

	/**
	 * Define the way an active record finder react if an invalid magic-finder invoked
	 *
	 * @param null|TActiveRecordInvalidFinderResult $value
	 * @see TActiveRecordManager::setInvalidFinderResult
	 * @since 3.1.5
	 */
	public function setInvalidFinderResult($value)
	{
		if ($value === null) {
			$this->_invalidFinderResult = null;
		} else {
			$this->_invalidFinderResult = TPropertyValue::ensureEnum($value, \Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult::class);
		}
	}

	/**
	 * Create a new TActiveRecordCriteria object from a string $criteria. The $args
	 * are additional parameters and are used in place of the $parameters
	 * if $parameters is not an array and $args is an arrary.
	 * A criteria object is copied, so the finder methods that set its limit or
	 * condition leave the caller's object unchanged.
	 * @param IDataCriteria|string $criteria sql criteria, or another driver's criteria
	 * @param mixed $parameters parameters passed by the user.
	 * @param array $args additional parameters obtained from function_get_args().
	 * @return TSqlCriteria criteria object.
	 */
	protected function getRecordCriteria($criteria, $parameters, $args = [])
	{
		if (is_string($criteria)) {
			$useArgs = !is_array($parameters) && is_array($args);
			return new TActiveRecordCriteria($criteria, $useArgs ? $args : $parameters);
		} elseif ($criteria instanceof IDataCriteria) {
			// Any driver's criteria passes through: TSqlCriteria for SQL, a document
			// store's own criteria class for its driver. The copy leaves the caller's unchanged.
			return clone $criteria;
		} else {
			return new TActiveRecordCriteria();
		}
	}

	/**
	 * Raised when a command is prepared and parameter binding is completed.
	 * The parameter object is TDataGatewayEventParameter of which the
	 * {@see \Prado\Data\DataGateway\TDataGatewayEventParameter::getCommand Command} property can be
	 * inspected to obtain the sql query to be executed.
	 *
	 * Note well that the finder objects obtained from ActiveRecord::finder()
	 * method are static objects. This means that the event handlers are
	 * bound to a static finder object and not to each distinct active record object.
	 * @param \Prado\Data\DataGateway\TDataGatewayEventParameter $param
	 */
	public function onCreateCommand($param)
	{
		$this->raiseEvent('OnCreateCommand', $this, $param);
	}

	/**
	 * Raised when a command is executed and the result from the database was returned.
	 * The parameter object is TDataGatewayResultEventParameter of which the
	 * {@see \Prado\Data\DataGateway\TDataGatewayEventParameter::getResult Result} property contains
	 * the data return from the database. The data returned can be changed
	 * by setting the {@see \Prado\Data\DataGateway\TDataGatewayEventParameter::setResult Result} property.
	 *
	 * Note well that the finder objects obtained from ActiveRecord::finder()
	 * method are static objects. This means that the event handlers are
	 * bound to a static finder object and not to each distinct active record object.
	 * @param \Prado\Data\DataGateway\TDataGatewayResultEventParameter $param
	 */
	public function onExecuteCommand($param)
	{
		$this->raiseEvent('OnExecuteCommand', $this, $param);
	}

	/**
	 * Raised before the record inserts its row: by {@see save()} on a new record,
	 * {@see insertOrIgnore()}, and {@see upsert()}, after {@see onSaving OnSaving}.
	 * A handler stops the insert by setting `IsValid` of the parameter to false.
	 * @param TActiveRecordChangeEventParameter $param event parameter to be passed to the event handlers
	 */
	public function onInsert($param)
	{
		$this->raiseRecordEvent('OnInsert', $param);
	}

	/**
	 * Raised before the record deletes its row. A handler stops the delete by
	 * setting `IsValid` of the parameter to false.
	 * @param TActiveRecordChangeEventParameter $param event parameter to be passed to the event handlers
	 */
	public function onDelete($param)
	{
		$this->raiseRecordEvent('OnDelete', $param);
	}

	/**
	 * Raised before the record updates its row, after {@see onSaving OnSaving}. A
	 * handler stops the update by setting `IsValid` of the parameter to false.
	 * @param TActiveRecordChangeEventParameter $param event parameter to be passed to the event handlers
	 */
	public function onUpdate($param)
	{
		$this->raiseRecordEvent('OnUpdate', $param);
	}

	/**
	 * Raised before an insert or an update, ahead of {@see onInsert OnInsert} or
	 * {@see onUpdate OnUpdate}. A handler stops the write by setting `IsValid` of the
	 * parameter to false; the other event is then not raised.
	 * @param TActiveRecordChangeEventParameter $param event parameter to be passed to the event handlers
	 * @since 2.0.0 of prado-activerecord
	 */
	public function onSaving($param)
	{
		$this->raiseRecordEvent('OnSaving', $param);
	}

	/**
	 * Raised after the record inserted its row, before {@see onSaved OnSaved}. The
	 * record is loaded and holds the generated key.
	 * @param TActiveRecordSavedEventParameter $param event parameter to be passed to the event handlers
	 * @since 2.0.0 of prado-activerecord
	 */
	public function onInserted($param)
	{
		$this->raiseRecordEvent('OnInserted', $param);
	}

	/**
	 * Raised after the record updated its row, before {@see onSaved OnSaved}.
	 * @param TActiveRecordSavedEventParameter $param event parameter to be passed to the event handlers
	 * @since 2.0.0 of prado-activerecord
	 */
	public function onUpdated($param)
	{
		$this->raiseRecordEvent('OnUpdated', $param);
	}

	/**
	 * Raised after the record wrote its row with an insert, an update, or an upsert.
	 * The transaction of the write, when there is one, is still open.
	 * @param TActiveRecordSavedEventParameter $param event parameter to be passed to the event handlers
	 * @since 2.0.0 of prado-activerecord
	 */
	public function onSaved($param)
	{
		$this->raiseRecordEvent('OnSaved', $param);
	}

	/**
	 * Raised after {@see delete()} deleted the row of the record.
	 * @param \Prado\TEventParameter $param event parameter to be passed to the event handlers
	 * @since 2.0.0 of prado-activerecord
	 */
	public function onDeleted($param)
	{
		$this->raiseRecordEvent('OnDeleted', $param);
	}

	/**
	 * Raised after a finder or a query built the record from a row. A new record has
	 * no handlers of its own, so a handler attaches to the finder of the class.
	 * @param \Prado\TEventParameter $param event parameter to be passed to the event handlers
	 * @since 2.0.0 of prado-activerecord
	 */
	public function onLoaded($param)
	{
		$this->raiseRecordEvent('OnLoaded', $param);
	}

	/**
	 * Calls the methods of the record that {@see Attributes\TRecordEventHandler} marks
	 * for the event, then raises the event on the record, then on the finder of its
	 * class. The record is the sender both times, so a handler on
	 * `RecordClass::finder()` serves every record of the class.
	 * @param string $name the event name.
	 * @param \Prado\TEventParameter $param the event parameter.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function raiseRecordEvent(string $name, $param): void
	{
		foreach (self::$_eventMethods[$this::class][strtolower($name)] ?? [] as $method) {
			$this->$method($param);
		}
		if ($this->hasEventHandler($name)) {
			$this->raiseEvent($name, $this, $param);
		}
		$finder = self::finder(static::class);
		if ($finder !== $this && $finder->hasEventHandler($name)) {
			$finder->raiseEvent($name, $this, $param);
		}
	}

	/**
	 * Raises the events that follow a write: {@see onInserted OnInserted} or
	 * {@see onUpdated OnUpdated}, then {@see onSaved OnSaved}.
	 * @param string $operation an operation of {@see TActiveRecordSavedEventParameter}.
	 * @param string[] $modified the column properties that were modified before the write.
	 */
	private function raiseSavedEvents(string $operation, array $modified): void
	{
		self::getRecordManager()->getSession()?->add($this);
		$param = new TActiveRecordSavedEventParameter($operation, $modified);
		if ($operation === TActiveRecordSavedEventParameter::INSERT) {
			$this->onInserted($param);
		} elseif ($operation === TActiveRecordSavedEventParameter::UPDATE) {
			$this->onUpdated($param);
		}
		$this->onSaved($param);
	}

	/**
	 * Retrieves the column value according to column name.
	 * This method is used internally.
	 * @param string $columnName the column name (as defined in database schema)
	 * @return mixed the corresponding column value
	 * @since 3.1.1
	 */
	public function getColumnValue($columnName)
	{
		$className = $this::class;
		if (isset(self::$_columnMapping[$className][$lower = strtolower($columnName)])) {
			$columnName = self::$_columnMapping[$className][$lower];
		}
		return $this->getPropertyDatabaseValue($columnName);
	}

	/**
	 * Reads a property as the value its column stores: the property value, converted
	 * by the cast of the property when it has one and the value is not null.
	 * @param string $name the property name.
	 * @return mixed the database value.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getPropertyDatabaseValue(string $name)
	{
		$value = $this->getRecordPropertyValue($name);
		if ($value !== null && isset(self::$_casts[$this::class][$name])) {
			$value = self::$_casts[$this::class][$name]->toDatabase($value);
		}
		return $value;
	}

	/**
	 * Assigns a property from a database or application value, converted by the cast of
	 * the property when it has one and the value is not null.
	 * @param string $name the property name.
	 * @param mixed $value the value.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function setPropertyDatabaseValue(string $name, $value): void
	{
		if ($value !== null && isset(self::$_casts[$this::class][$name])) {
			$value = self::$_casts[$this::class][$name]->fromDatabase($value);
		} elseif ($value !== null && isset(self::$_scalarTypes[$this::class][$name])) {
			$value = self::convertScalarValue($value, self::$_scalarTypes[$this::class][$name]);
		}
		$this->$name = $value;
	}

	/**
	 * Converts a scalar value to the declared type of a property, as PHP does for an
	 * assignment outside strict mode. A driver returns a number as a string or a
	 * boolean as an integer, and this file declares strict types.
	 *
	 * | Declared type | Converted | Left as it is |
	 * |---|---|---|
	 * | `int` | a boolean, a float or numeric string with a whole value | any other value |
	 * | `float` | an integer, a boolean, a numeric string | any other value |
	 * | `bool` | an integer, a float, a string | a value that is no scalar |
	 * | `string` | an integer, a float, a boolean | a value that is no scalar |
	 *
	 * A value left as it is fails the assignment with a TypeError when it does not
	 * fit the property.
	 * @param mixed $value the value; not null.
	 * @param string $type `int`, `float`, `bool`, or `string`.
	 * @return mixed the value in the declared type, or the value as given.
	 * @since 2.0.0 of prado-activerecord
	 */
	public static function convertScalarValue(mixed $value, string $type): mixed
	{
		switch ($type) {
			case 'int':
				if (is_bool($value)) {
					return (int) $value;
				}
				if (is_string($value) && is_numeric($value)) {
					$value += 0;
				}
				return is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < PHP_INT_MAX ? (int) $value : $value;
			case 'float':
				return is_int($value) || is_bool($value) || (is_string($value) && is_numeric($value)) ? (float) $value : $value;
			case 'bool':
				return is_scalar($value) ? (bool) $value : $value;
			default:
				return is_scalar($value) ? (string) $value : $value;
		}
	}

	/**
	 * Reads a property of the record. A typed property without a default value
	 * that is not assigned yet reads as null.
	 * @param string $name the property name.
	 * @return mixed the property value.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getRecordPropertyValue(string $name)
	{
		if (static::getRecordDefinition()->getIsUninitializedProperty($name) && !$this->hasRecordRelation($name)) {
			return $this->$name ?? null;
		}
		return $this->$name;
	}

	/**
	 * Sets the column value according to column name. The name is a column that
	 * `$COLUMN_MAPPING` or `TRecordColumn` maps, or a name that
	 * {@see getIsColumnAssignable()} accepts.
	 * @param string $columnName the column name (as defined in database schema)
	 * @param mixed $value the corresponding column value
	 * @throws TActiveRecordException if the name is not assignable (`ar_property_not_assignable`).
	 * @since 3.1.1
	 */
	public function setColumnValue($columnName, $value)
	{
		$className = $this::class;
		$columnName = (string) $columnName;
		if (isset(self::$_columnMapping[$className][$lower = strtolower($columnName)])) {
			$columnName = self::$_columnMapping[$className][$lower];
		}
		if (!$this->getIsColumnAssignable($columnName)) {
			throw new TActiveRecordException('ar_property_not_assignable', $className, $columnName);
		}
		$this->setPropertyDatabaseValue($columnName, $value);
	}

	/**
	 * Returns whether {@see setColumnValue()}, {@see copyFrom()}, and the constructor
	 * assign a name. Data sets the columns and relations the record class declares.
	 * It does not set the state of the record, its connection, or an event handler.
	 *
	 * | Name | Result |
	 * |---|---|
	 * | a public property of the record class | true |
	 * | a relation of the record class | true |
	 * | a property with a public setter that a record class declares, such as `setFullName()` | true |
	 * | a setter of `TActiveRecord` or `TComponent`, such as `DbConnection` | false |
	 * | an event, such as `OnSaving` | false |
	 * | a private or protected member, such as `_recordState` | false |
	 * | any other name | false |
	 * @param string $name a property name.
	 * @return bool true when data can set the name.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getIsColumnAssignable(string $name): bool
	{
		$className = $this::class;
		if (isset(self::$_assignableNames[$className][$name])) {
			return true;
		}
		$assignable = in_array($name, $this->getPublicPropertyNames(), true) || $this->hasRecordRelation($name);
		if (!$assignable && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) === 1 && method_exists($this, $setter = 'set' . $name)) {
			$method = new \ReflectionMethod($this, $setter);
			$assignable = $method->isPublic() && !$method->isStatic() && is_subclass_of($method->getDeclaringClass()->getName(), self::class);
		}
		if ($assignable) {
			// Only the names of the class are kept, so data cannot grow the list.
			self::$_assignableNames[$className][$name] = true;
		}
		return $assignable;
	}

	/**
	 * Stores the current column values as the values of the row. {@see getIsColumnModified()}
	 * compares against them, and {@see save()} updates the columns that differ. The
	 * finders call this for each record they read, and the gateway calls it after an
	 * insert or update.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function acceptRecordChanges(): void
	{
		$snapshot = [];
		foreach ($this->getViewColumnNames() as $name) {
			$snapshot[$name] = $this->getPropertyDatabaseValue($name);
		}
		$this->_recordSnapshot = $snapshot;
	}

	/**
	 * @return ?array<string, mixed> property name => database value of each column property
	 *   when the record was last read or written; null for a new record and for a record
	 *   whose row values are unknown.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getRecordSnapshot(): ?array
	{
		return $this->_recordSnapshot;
	}

	/**
	 * Sets the row values that change tracking compares the properties with.
	 * @param ?array<string, mixed> $value property name => database value; null marks the row
	 *   values unknown, so every column counts as modified.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setRecordSnapshot(?array $value): void
	{
		$this->_recordSnapshot = $value;
	}

	/**
	 * Returns whether a column differs from the row the record was read from or written to.
	 *
	 * | Record or column | Result |
	 * |---|---|
	 * | no snapshot: a new record, or one built by {@see createRecord()} alone | true |
	 * | a property with a getter and setter, which the snapshot does not hold | true |
	 * | scalar values | true when their string forms differ |
	 * | any other values | true when they are not identical |
	 *
	 * The comparison uses database values, so a date-time object or a JSON array that was
	 * changed in place is modified.
	 * @param string $columnName the column name (as defined in database schema)
	 * @return bool true when {@see save()} writes the column.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getIsColumnModified(string $columnName): bool
	{
		$name = self::$_columnMapping[$this::class][strtolower($columnName)] ?? $columnName;
		$snapshot = $this->getRecordSnapshot();
		if ($snapshot === null || !array_key_exists($name, $snapshot)) {
			return true;
		}
		$original = $snapshot[$name];
		$current = $this->getPropertyDatabaseValue($name);
		if (is_scalar($original) && is_scalar($current)) {
			return (string) $original !== (string) $current;
		}
		return $original !== $current;
	}

	/**
	 * @return string[] the names of the column properties that differ from the snapshot;
	 *   every column property when there is no snapshot.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getModifiedPropertyNames(): array
	{
		return array_values(array_filter($this->getViewColumnNames(), fn ($name) => $this->getIsColumnModified($name)));
	}

	/**
	 * @return bool true when a column property differs from the snapshot, or there is no snapshot.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getIsModified(): bool
	{
		return $this->getRecordSnapshot() === null || count($this->getModifiedPropertyNames()) > 0;
	}

	/**
	 * Returns the database value a column had when the record was last read or written.
	 * @param string $columnName the column name (as defined in database schema)
	 * @return mixed the database value; null when there is no snapshot or it does not hold the column.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getOriginalColumnValue(string $columnName)
	{
		$name = self::$_columnMapping[$this::class][strtolower($columnName)] ?? $columnName;
		return $this->getRecordSnapshot()[$name] ?? null;
	}

	/**
	 * Returns whether the record class declares a column: a public property, a
	 * {@see $COLUMN_MAPPING} entry, a property with a getter, or a relation.
	 * A getter that TActiveRecord or a class above it declares, such as
	 * `getRecordState()` or `getDbConnection()`, names no column.
	 * Column names match without regard to case.
	 * @param string $columnName the column name (as defined in database schema)
	 * @return bool true when {@see getColumnValue()} and {@see setColumnValue()} accept the column.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function hasRecordColumn(string $columnName): bool
	{
		return isset(self::$_columnMapping[$this::class][strtolower($columnName)])
			|| $this->hasRecordRelation($columnName)
			|| ($this->canGetProperty($columnName) && !$this->getIsBaseClassGetter($columnName));
	}

	/**
	 * @param string $name a property name.
	 * @return bool true when the getter of the property is a method of TActiveRecord
	 *   or of a class above it. A record class that overrides the method keeps it one.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getIsBaseClassGetter(string $name): bool
	{
		return method_exists(self::class, 'get' . $name);
	}

	/**
	 * Returns the entries of a result row whose columns the record class declares.
	 * @param array $data column name => value.
	 * @return array the entries for which {@see hasRecordColumn()} is true.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function getDeclaredColumnData(array $data): array
	{
		$mapping = self::$_columnMapping[$this::class];
		foreach ($data as $name => $value) {
			if (!isset($mapping[strtolower((string) $name)]) && !$this->getIsColumnAssignable((string) $name)) {
				unset($data[$name]);
			}
		}
		return $data;
	}

	/**
	 * @param string $property relation property name
	 * @return array relation definition for the specified property
	 * @since 3.1.2
	 */
	public function getRecordRelation($property)
	{
		$className = $this::class;
		$property = strtolower($property);
		return self::$_relations[$className][$property] ?? null;
	}

	/**
	 * @return array all relation definitions declared in the AR class
	 * @since 3.1.2
	 */
	public function getRecordRelations()
	{
		return self::$_relations[$this::class];
	}

	/**
	 * @param string $property AR property name
	 * @return bool whether a relation is declared for the specified AR property
	 * @since 3.1.2
	 */
	public function hasRecordRelation($property)
	{
		return isset(self::$_relations[$this::class][strtolower($property)]);
	}

	/**
	 * Returns the record's public instance properties that are not relations, keyed by
	 * property name. A schemaless table, which has no authoritative column list, stores
	 * these values ({@see TActiveRecordGateway::getIsSchemaless()}). `$COLUMN_MAPPING` does
	 * not apply, because such a table has no physical column names.
	 * @return array property name => value, nulls included.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function getRecordColumnValues(): array
	{
		$values = [];
		foreach ($this->getViewColumnNames() as $name) {
			$values[$name] = $this->getPropertyDatabaseValue($name);
		}
		return $values;
	}

	/**
	 * Returns record data as an associative array of column name => column value.
	 * A table column the record class does not declare is left out.
	 * @return array associative array of column name => column value.
	 * @since 3.2.4
	 */
	public function toArray()
	{
		$result = [];
		foreach ($this->getRecordTableInfo()->getLowerCaseColumnNames() as $columnName) {
			if ($this->hasRecordColumn($columnName)) {
				$result[$columnName] = $this->getColumnValue($columnName);
			}
		}

		return $result;
	}

	/**
	 * Returns record data as a JSON string.
	 * @return false|string JSON string, or false on failure.
	 * @since 3.2.4
	 */
	public function toJSON()
	{
		return json_encode($this->toArray());
	}

	/**
	 * Returns the record data for a view, keyed by property name.
	 *
	 * The columns come first, under their property names (the names after
	 * {@see $COLUMN_MAPPING}): every public non-static property of the record class
	 * that is not a relation. Then comes one entry per {@see $RELATIONS} key, under
	 * the declared key: a `BELONGS_TO` or `HAS_ONE` relation gives the related record
	 * or null, a `HAS_MANY` or `MANY_TO_MANY` relation gives the related records as a
	 * list. A relation that is not loaded loads on this call, as `$record->relation`
	 * does.
	 *
	 * `TTemplateControl::tryToUpdateView()` binds this array to the controls whose IDs
	 * match the keys. This method and {@see setViewData()} implement {@see IViewDataModel}.
	 *
	 * @return array<string, mixed> columns and relations keyed by property name
	 * @since 1.0.0 of prado-activerecord
	 */
	public function getViewData(): array
	{
		$data = [];
		foreach ($this->getViewColumnNames() as $name) {
			$data[$name] = $this->getRecordPropertyValue($name);
		}
		foreach ($this->getRecordRelations() as [$name]) {
			$data[$name] = $this->{$name};
		}
		return $data;
	}

	/**
	 * Sets the record columns from view data.
	 *
	 * Each key that names a column property, as {@see getViewData()} lists them, is
	 * assigned its value. Relation keys and keys that are not record properties are
	 * ignored, so the values of every input control of a view can be passed as they
	 * are. `TTemplateControl::tryToUpdateModel()` does this.
	 *
	 * @param array<string, mixed> $data values keyed by property name
	 * @since 1.0.0 of prado-activerecord
	 */
	public function setViewData(array $data): void
	{
		foreach ($this->getViewColumnNames() as $name) {
			if (array_key_exists($name, $data)) {
				$this->setPropertyDatabaseValue($name, $data[$name]);
			}
		}
	}

	/**
	 * Returns the names of the column properties: the public non-static properties
	 * of the record class that are not {@see $RELATIONS} keys.
	 * @return string[] property names in declaration order
	 * @since 1.0.0 of prado-activerecord
	 */
	protected function getViewColumnNames(): array
	{
		return self::$_viewColumnNames[$this::class]
			??= array_values(array_filter($this->getPublicPropertyNames(), fn ($name) => !$this->hasRecordRelation($name)));
	}

	/**
	 * Returns the public instance properties of the record class, read once per class
	 * from the cached {@see \Prado\TComponentReflection} class reflection.
	 * @return string[] property names in declaration order
	 * @since 1.1.0 of prado-activerecord
	 */
	private function getPublicPropertyNames(): array
	{
		return static::getRecordDefinition()->getPropertyNames();
	}
}
