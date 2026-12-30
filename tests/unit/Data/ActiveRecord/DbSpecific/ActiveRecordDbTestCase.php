<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific;

use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;
use Prado\Test\Unit\Data\ActiveRecord\Records\Blogs;
use Prado\Test\Unit\Data\ActiveRecord\Records\DepSections;
use Prado\Test\Unit\Data\ActiveRecord\Records\DepartmentRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\SimpleUser;
use Prado\Test\Unit\Data\ActiveRecord\Records\UserRecord;
use Prado\Test\Unit\Harness\Traits\PradoUnitActiveRecordConnectionTrait;

/**
 * Base class of the database test cases in Cases/.
 *
 * Each driver directory pairs every case with that driver's connection trait. The
 * trait names the PradoUnit::setup*Connection() helper, the database, the connection
 * settings, and the features the driver lacks. The first test of a class opens the
 * connection through PradoUnitActiveRecordConnectionTrait, which hands it to the
 * TActiveRecordManager and fails that test, then skips the rest, when the server or a
 * table is missing. The connection is shared by the tests of the class and closed in
 * tearDownAfterClass(). setUp() also binds the cached finder of every fixture record
 * to it: TActiveRecord::finder() keeps one instance per class for the whole process,
 * and that instance keeps the first connection it saw, so without the rebinding a
 * process that runs two driver suites would query the first driver from the second.
 */
abstract class ActiveRecordDbTestCase extends \PHPUnit\Framework\TestCase
{
	use PradoUnitActiveRecordConnectionTrait;

	/**
	 * @var ?TDbConnection the connection shared by the tests of one class. A static
	 * property is shared by every subclass, so setUpBeforeClass() resets it.
	 */
	protected static ?TDbConnection $connection = null;

	protected function getTestTables(): array
	{
		return [DepartmentRecord::TABLE];
	}

	/**
	 * @return string[] record classes whose finder is bound to the test connection
	 */
	protected function getRecordClasses(): array
	{
		return [Blogs::class, DepSections::class, DepartmentRecord::class, SimpleUser::class, UserRecord::class];
	}

	/**
	 * Features the driver lacks. A test that needs one calls {@see requireFeature()}.
	 * - `composite_pk_in`: the `(a, b) IN ((1, 2), (3, 4))` form the gateway builds for a composite primary key
	 * - `identity`: an auto-increment primary key that the metadata reports and the gateway reads back after an insert
	 * - `null_parameters`: a NULL bound as PDO::PARAM_NULL
	 * - `foreign_key_metadata`: foreign keys in the table metadata with the table and columns they reference, which a relation reads
	 * - `row_lock_timeout`: a row lock that makes a second connection wait and then fail after a set time; SQLite locks the whole database and the Firebird driver has no wait limit to set
	 * - `deadlock`: row locks that two connections can take in opposite order, so the server ends one transaction as a deadlock victim; SQLite locks the whole database
	 * - `default_text`: a column default that the metadata reports as text; DB2 reports a stream whose statement is closed
	 * - `boolean_column`: a column type of the schema builder's `boolean()` that the metadata tells from an integer; Oracle gets NUMBER(1) and DB2 SMALLINT
	 * - `date_only`: a date column without a time of day; an Oracle DATE holds one
	 * - `decimal_metadata`: a decimal column that the metadata reports as a decimal type with its scale; Firebird reports the integer storage type
	 * - `merge_transaction`: insertOrIgnore() and upsert() outside a transaction; the driver builds a MERGE statement, which needs one
	 * @return string[]
	 */
	protected function getUnsupportedFeatures(): array
	{
		return [];
	}

	/**
	 * Driver settings applied to the connection once it is open. A driver trait overrides
	 * this for settings such as a session format; the column case stays as the driver
	 * returns it, because the Firebird and DB2 metadata classes read their own result
	 * rows by upper case keys. The fixture records map upper case column names instead.
	 * @param TDbConnection $connection the open test connection
	 */
	protected function configureConnection(TDbConnection $connection): void
	{
	}

	public static function setUpBeforeClass(): void
	{
		static::closeConnection();
	}

	public static function tearDownAfterClass(): void
	{
		static::closeConnection();
	}

	protected static function closeConnection(): void
	{
		if (static::$connection !== null) {
			static::$connection->setActive(false);
			static::$connection = null;
		}
	}

	protected function setUp(): void
	{
		if (static::$connection === null) {
			$connection = $this->setUpConnection();
			if ($connection === null) {
				return;
			}
			$this->configureConnection($connection);
			static::$connection = $connection;
		} else {
			TActiveRecordManager::getInstance()->setDbConnection(static::$connection);
		}
		foreach ($this->getRecordClasses() as $class) {
			$class::finder()->setDbConnection(static::$connection);
		}
	}

	/**
	 * Skips the test when the driver lacks the feature.
	 * @param string $feature a key of {@see getUnsupportedFeatures()}
	 * @param string $reason the skip message
	 */
	protected function requireFeature(string $feature, string $reason): void
	{
		if (in_array($feature, $this->getUnsupportedFeatures(), true)) {
			$this->markTestSkipped($reason);
		}
	}
}
