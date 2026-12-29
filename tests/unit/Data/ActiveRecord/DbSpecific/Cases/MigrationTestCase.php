<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\Migrations\TMigrationManager;
use Prado\Data\TDbConnection;
use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\DepartmentRecord;

/**
 * Runs the migrations of DbSpecific/migrations on the driver's server: the version
 * table, a schema migration, a data migration, the way back, and a migration that fails.
 */
abstract class MigrationTestCase extends ActiveRecordDbTestCase
{
	private const TABLE = 'ar_migrations_test';
	private const CREATE = 'm20270101_000001_create_mig_probe';
	private const FILL = 'm20270101_000002_fill_mig_probe';
	private const FAIL = 'm20270101_000003_fail_mig_probe';

	protected function setUp(): void
	{
		parent::setUp();
		$this->dropTables();
		require_once dirname(__DIR__) . '/migrations/' . self::FAIL . '.php';
		\m20270101_000003_fail_mig_probe::$fail = true;
	}

	protected function tearDown(): void
	{
		$this->dropTables();
		parent::tearDown();
	}

	private function connection(): TDbConnection
	{
		return DepartmentRecord::finder()->getDbConnection();
	}

	private function dropTables(): void
	{
		foreach (['mig_probe', self::TABLE] as $table) {
			try {
				$this->connection()->createCommand('DROP TABLE ' . $table)->execute();
			} catch (\Throwable $e) {
				// The table does not exist.
			}
		}
	}

	private function manager(): TMigrationManager
	{
		return new TMigrationManager($this->connection(), dirname(__DIR__) . '/migrations', self::TABLE);
	}

	private function probeCount(): int
	{
		return (int) $this->connection()->createCommand('SELECT COUNT(*) FROM mig_probe')->queryScalar();
	}

	public function test_status_creates_the_version_table_and_lists_every_file_as_pending()
	{
		$status = $this->manager()->getStatus();

		$this->assertSame([self::CREATE, self::FILL, self::FAIL], array_keys($status));
		foreach ($status as $state) {
			$this->assertNull($state['applied']);
			$this->assertTrue($state['file']);
		}
		$this->assertSame(0, (int) $this->connection()->createCommand('SELECT COUNT(*) FROM ' . self::TABLE)->queryScalar());
	}

	public function test_up_applies_in_order_and_down_takes_back_the_newest()
	{
		$manager = $this->manager();
		$reported = [];

		$this->assertSame([self::CREATE, self::FILL], $manager->up(2, function ($name) use (&$reported) {
			$reported[] = $name;
		}));
		$this->assertSame([self::CREATE, self::FILL], $reported);
		$this->assertSame(2, $this->probeCount());
		$this->assertSame([self::CREATE, self::FILL], array_keys($manager->getAppliedMigrations()));
		$this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $manager->getAppliedMigrations()[self::FILL]);
		$this->assertSame([self::FAIL], $manager->getPendingMigrations());
		$this->assertNotTrue($this->connection()->getCurrentTransaction()?->getActive());

		$this->assertSame([self::FILL], $manager->down());
		$this->assertSame(0, $this->probeCount());
		$this->assertSame([self::CREATE], array_keys($manager->getAppliedMigrations()));

		$this->assertSame([self::CREATE], $manager->down(5));
		$this->assertSame([], array_keys($manager->getAppliedMigrations()));
		$this->assertSame([], $manager->down());
	}

	public function test_a_migration_that_fails_stops_the_run_and_is_not_recorded()
	{
		$manager = $this->manager();
		try {
			$manager->up();
			$this->fail('The third migration writes a duplicate key.');
		} catch (\Throwable $e) {
			$this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
		}

		$this->assertSame([self::CREATE, self::FILL], array_keys($manager->getAppliedMigrations()));
		$implicitCommit = in_array($this->connection()->getDriverName(), ['mysql', 'oci'], true);
		$this->assertSame($implicitCommit ? 3 : 2, $this->probeCount(), 'A transaction takes the first row of the failed migration back.');

		$this->connection()->createCommand('DELETE FROM mig_probe WHERE probe_id = 3')->execute();
		\m20270101_000003_fail_mig_probe::$fail = false;
		$this->assertSame([self::FAIL], $manager->up());
		$this->assertSame(3, $this->probeCount());

		try {
			$manager->down();
			$this->fail('The third migration has no down().');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_migration_irreversible', $e->getErrorCode());
		}
		$this->assertCount(3, $manager->getAppliedMigrations());
	}
}
