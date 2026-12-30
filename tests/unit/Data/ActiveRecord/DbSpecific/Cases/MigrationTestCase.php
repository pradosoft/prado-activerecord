<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\Migrations\TMigrationManager;
use Prado\Data\ActiveRecord\Migrations\TSchemaBuilder;
use Prado\Data\ActiveRecord\Migrations\TSchemaTable;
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
		foreach (['mig_sb_item', 'mig_sb_owner', 'mig_probe', self::TABLE] as $table) {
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

	public function test_schema_builder_creates_changes_and_drops_tables()
	{
		$connection = $this->connection();
		$schema = new TSchemaBuilder($connection);
		$this->assertFalse($schema->hasTable('mig_sb_item'));

		$schema->createTable('mig_sb_owner', function (TSchemaTable $table) {
			$table->id('owner_id');
			$table->string('owner_name', 40)->unique();
		});
		$schema->createTable('mig_sb_item', function (TSchemaTable $table) {
			$table->id('item_id');
			$table->integer('owner_id');
			$table->bigInteger('visits')->default(0);
			$table->string('title', 60);
			$table->text('body')->nullable();
			$table->boolean('pinned')->default(false);
			$table->decimal('price', 8, 2)->default(1.5);
			$table->float('ratio')->nullable();
			$table->date('due_on')->nullable();
			$table->dateTime('seen_at')->nullable();
			$table->binary('picture')->nullable();
			$table->string('status_code', 10)->default('new');
			$table->index(['owner_id', 'title']);
			$table->foreign('owner_id', 'mig_sb_owner', 'owner_id', 'cascade');
		});
		$this->assertTrue($schema->hasTable('mig_sb_item'));
		$this->assertTrue($schema->hasColumn('mig_sb_item', 'title'));
		$this->assertFalse($schema->hasColumn('mig_sb_item', 'rating'));

		$connection->createCommand("INSERT INTO mig_sb_owner (owner_name) VALUES ('ann')")->execute();
		$owner = (int) $connection->createCommand('SELECT owner_id FROM mig_sb_owner')->queryScalar();
		$this->assertGreaterThan(0, $owner, 'The database numbers the id column.');
		$connection->createCommand("INSERT INTO mig_sb_item (owner_id, title) VALUES ({$owner}, 'first')")->execute();
		$row = array_change_key_case($connection->createCommand('SELECT * FROM mig_sb_item')->queryRow());
		$this->assertGreaterThan(0, (int) $row['item_id']);
		$this->assertEquals(0, $row['visits']);
		$this->assertEquals(0, (int) $row['pinned']);
		$this->assertEquals(1.5, (float) $row['price']);
		$this->assertSame('new', $row['status_code']);
		$this->assertNull($row['seen_at']);

		$schema->addColumn('mig_sb_item', 'rating', 'integer', modify: fn ($column) => $column->default(4));
		$schema->addColumn('mig_sb_item', 'summary', 'string', 20, modify: fn ($column) => $column->nullable());
		$this->assertTrue($schema->hasColumn('mig_sb_item', 'rating'));
		$this->assertEquals(4, $connection->createCommand('SELECT rating FROM mig_sb_item')->queryScalar());

		$schema->createIndex('mig_sb_item', 'rating');
		$schema->dropIndex('mig_sb_item', 'mig_sb_item_rating_idx');
		$schema->renameColumn('mig_sb_item', 'summary', 'short_text');
		$this->assertTrue($schema->hasColumn('mig_sb_item', 'short_text'));
		$this->assertFalse($schema->hasColumn('mig_sb_item', 'summary'));
		$schema->dropColumn('mig_sb_item', 'short_text');
		$this->assertFalse($schema->hasColumn('mig_sb_item', 'short_text'));
		$this->assertEquals(1, $connection->createCommand('SELECT COUNT(*) FROM mig_sb_item')->queryScalar(), 'The table is usable after the changes.');

		if ($connection->getDriverName() !== 'sqlite') {
			$schema->dropForeignKey('mig_sb_item', 'mig_sb_item_owner_id_fk');
			$schema->addForeignKey('mig_sb_item', 'owner_id', 'mig_sb_owner', 'owner_id');
		}

		$this->assertTrue($schema->dropTableIfExists('mig_sb_item'));
		$this->assertFalse($schema->dropTableIfExists('mig_sb_item'));
		$schema->dropTable('mig_sb_owner');
		$this->assertFalse($schema->hasTable('mig_sb_owner'));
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
