<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Migrations;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\Migrations\TMigration;
use Prado\Data\ActiveRecord\Migrations\TMigrationManager;
use Prado\Data\TDbConnection;

/**
 * Covers TMigrationManager and TMigration over an in-memory SQLite and a directory
 * under the system temporary directory, which tearDown() removes.
 */
class TMigrationManagerTest extends TestCase
{
	private TDbConnection $_connection;
	private string $_dir;

	/** @var int a number that keeps the class names of one test apart from every other test */
	private static int $_serial = 0;

	protected function setUp(): void
	{
		$this->_connection = new TDbConnection('sqlite::memory:');
		$this->_connection->setActive(true);
		$this->_dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'prado-ar-migrations-' . bin2hex(random_bytes(6));
		mkdir($this->_dir);
		self::$_serial++;
	}

	protected function tearDown(): void
	{
		foreach (scandir($this->_dir) as $file) {
			if ($file !== '.' && $file !== '..') {
				unlink($this->_dir . DIRECTORY_SEPARATOR . $file);
			}
		}
		rmdir($this->_dir);
		$this->_connection->setActive(false);
	}

	private function manager(string $table = TMigrationManager::DEFAULT_TABLE): TMigrationManager
	{
		return new TMigrationManager($this->_connection, $this->_dir, $table);
	}

	/**
	 * Writes a migration file whose class name is unique to this test.
	 * @return string the migration name
	 */
	private function migration(int $second, string $up, ?string $down = null, string $extra = ''): string
	{
		$name = sprintf('m20270101_%06d_t%d', $second, self::$_serial);
		$source = "<?php\nclass {$name} extends \\Prado\\Data\\ActiveRecord\\Migrations\\TMigration\n{\n"
			. "\tpublic function up(): void\n\t{\n\t\t{$up}\n\t}\n"
			. ($down === null ? '' : "\tpublic function down(): void\n\t{\n\t\t{$down}\n\t}\n")
			. $extra . "}\n";
		file_put_contents($this->_dir . DIRECTORY_SEPARATOR . $name . '.php', $source);
		return $name;
	}

	private function scalar(string $sql)
	{
		return $this->_connection->createCommand($sql)->queryScalar();
	}

	public function testConstructor_keepsItsArgumentsAndChecksTheTableName()
	{
		$manager = $this->manager('main.versions');
		$this->assertSame($this->_connection, $manager->getDbConnection());
		$this->assertSame($this->_dir, $manager->getPath());
		$this->assertSame('main.versions', $manager->getTableName());

		foreach (['', 'a b', 'x;DROP TABLE y', '1st', 'a.b.c', 'a-b'] as $name) {
			try {
				$this->manager($name);
				$this->fail("{$name} is no table name.");
			} catch (TActiveRecordException $e) {
				$this->assertSame('ar_migration_table_invalid', $e->getErrorCode());
			}
		}
	}

	public function testGetMigrationNames_readsMigrationFilesOldestFirst()
	{
		$second = $this->migration(2, '');
		$first = $this->migration(1, '');
		file_put_contents($this->_dir . '/notes.php', '<?php');
		file_put_contents($this->_dir . '/m2027_bad.php', '<?php');
		file_put_contents($this->_dir . '/m20270101_000003_text.txt', '');

		$this->assertSame([$first, $second], $this->manager()->getMigrationNames());
		$this->assertSame([], (new TMigrationManager($this->_connection, $this->_dir . '/none'))->getMigrationNames());
	}

	public function testUp_createsTheVersionTableAndAppliesPendingMigrations()
	{
		$create = $this->migration(1, '$this->execute("CREATE TABLE mm_note (id INTEGER PRIMARY KEY, title VARCHAR(20))");', '$this->execute("DROP TABLE mm_note");');
		$fill = $this->migration(2, '$this->execute("INSERT INTO mm_note VALUES (?, ?)", [1, $this->getDriverName()]);', '$this->execute("DELETE FROM mm_note");');
		$manager = $this->manager();

		$this->assertSame([$create, $fill], $manager->getPendingMigrations());
		$this->assertSame([$create], $manager->up(1));
		$this->assertSame([$fill], $manager->getPendingMigrations());
		$this->assertSame([$fill], $manager->up());
		$this->assertSame([], $manager->up());

		$this->assertSame('sqlite', $this->scalar('SELECT title FROM mm_note WHERE id = 1'));
		$this->assertSame(2, (int) $this->scalar('SELECT COUNT(*) FROM ar_migrations'));
		$status = $manager->getStatus();
		$this->assertSame([$create, $fill], array_keys($status));
		$this->assertNotNull($status[$create]['applied']);
		$this->assertTrue($status[$fill]['file']);
	}

	public function testUp_appliesAnOlderFileThatArrivesLater()
	{
		$newer = $this->migration(5, '$this->execute("CREATE TABLE mm_a (id INTEGER)");');
		$manager = $this->manager();
		$manager->up();
		$older = $this->migration(3, '$this->execute("CREATE TABLE mm_b (id INTEGER)");');

		$this->assertSame([$older], $manager->up());
		$this->assertSame([$older, $newer], array_keys($manager->getAppliedMigrations()));
	}

	public function testDown_takesBackTheNewestFirst()
	{
		$create = $this->migration(1, '$this->execute("CREATE TABLE mm_note (id INTEGER PRIMARY KEY)");', '$this->execute("DROP TABLE mm_note");');
		$fill = $this->migration(2, '$this->execute("INSERT INTO mm_note VALUES (1)");', '$this->execute("DELETE FROM mm_note");');
		$manager = $this->manager();
		$manager->up();
		$reported = [];

		$this->assertSame([$fill, $create], $manager->down(2, function ($name) use (&$reported) {
			$reported[] = $name;
		}));
		$this->assertSame([$fill, $create], $reported);
		$this->assertSame(0, (int) $this->scalar("SELECT COUNT(*) FROM sqlite_master WHERE name = 'mm_note'"));
		$this->assertSame([], $manager->getAppliedMigrations());
		$this->assertSame([], $manager->down(0));
	}

	public function testDown_withoutAWayBackThrowsAndKeepsTheRow()
	{
		$name = $this->migration(1, '$this->execute("CREATE TABLE mm_note (id INTEGER)");');
		$manager = $this->manager();
		$manager->up();

		try {
			$manager->down();
			$this->fail('The migration has no down().');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_migration_irreversible', $e->getErrorCode());
		}
		$this->assertSame([$name], array_keys($manager->getAppliedMigrations()));
	}

	public function testDown_ofAMigrationWhoseFileIsGoneThrows()
	{
		$name = $this->migration(1, '');
		$manager = $this->manager();
		$manager->up();
		unlink($this->_dir . DIRECTORY_SEPARATOR . $name . '.php');

		$this->assertFalse($manager->getStatus()[$name]['file']);
		try {
			$manager->down();
			$this->fail('The file is gone.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_migration_file_missing', $e->getErrorCode());
		}
	}

	public function testUp_aFailingMigrationRollsBackAndStopsTheRun()
	{
		$create = $this->migration(1, '$this->execute("CREATE TABLE mm_note (id INTEGER PRIMARY KEY)");');
		$broken = $this->migration(2, '$this->execute("INSERT INTO mm_note VALUES (1)"); $this->execute("INSERT INTO mm_note VALUES (1)");');
		$later = $this->migration(3, '$this->execute("INSERT INTO mm_note VALUES (9)");');
		$manager = $this->manager();

		try {
			$manager->up();
			$this->fail('The second migration writes a duplicate key.');
		} catch (\Throwable $e) {
			$this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
		}

		$this->assertSame([$create], array_keys($manager->getAppliedMigrations()));
		$this->assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM mm_note'));
		$this->assertSame([$broken, $later], $manager->getPendingMigrations());
		$this->assertNotTrue($this->_connection->getCurrentTransaction()?->getActive());
	}

	public function testUp_withoutATransactionKeepsWhatRanBeforeTheFailure()
	{
		$this->migration(1, '$this->execute("CREATE TABLE mm_note (id INTEGER PRIMARY KEY)");');
		$this->migration(
			2,
			'$this->execute("INSERT INTO mm_note VALUES (1)"); $this->execute("INSERT INTO mm_note VALUES (1)");',
			null,
			"\tpublic function getUseTransaction(): ?bool\n\t{\n\t\treturn false;\n\t}\n"
		);
		$manager = $this->manager();

		try {
			$manager->up();
			$this->fail('The second migration writes a duplicate key.');
		} catch (\Throwable $e) {
			$this->assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM mm_note'));
		}
		$this->assertCount(1, $manager->getAppliedMigrations());
	}

	public function testUp_joinsATransactionThatIsOpen()
	{
		$name = $this->migration(1, '$this->execute("CREATE TABLE mm_note (id INTEGER PRIMARY KEY)");');
		$manager = $this->manager();
		$manager->getAppliedMigrations();
		$transaction = $this->_connection->beginTransaction();

		$this->assertSame([$name], $manager->up());
		$this->assertTrue($transaction->getActive());
		$transaction->rollback();

		$this->assertSame([], $manager->getAppliedMigrations());
	}

	public function testCreateMigration_fileMustDeclareTheClass()
	{
		file_put_contents($this->_dir . '/m20270101_000001_empty' . self::$_serial . '.php', '<?php');
		file_put_contents($this->_dir . '/m20270101_000002_plain' . self::$_serial . '.php', '<?php class m20270101_000002_plain' . self::$_serial . ' {}');

		foreach (['m20270101_000001_empty' . self::$_serial, 'm20270101_000002_plain' . self::$_serial] as $name) {
			try {
				$this->manager()->createMigration($name);
				$this->fail("{$name} declares no migration.");
			} catch (TActiveRecordException $e) {
				$this->assertSame('ar_migration_class_invalid', $e->getErrorCode());
			}
		}
		foreach (['../outside', 'm20270101_000009_none'] as $name) {
			try {
				$this->manager()->createMigration($name);
				$this->fail("{$name} has no file.");
			} catch (TActiveRecordException $e) {
				$this->assertSame('ar_migration_file_missing', $e->getErrorCode());
			}
		}
	}

	public function testCreate_writesAMigrationThatRuns()
	{
		$manager = $this->manager();
		$file = $manager->create('create_notes' . self::$_serial);
		$name = basename($file, '.php');

		$this->assertMatchesRegularExpression('/^m\d{8}_\d{6}_create_notes\d+$/', $name);
		$this->assertStringContainsString("class {$name} extends TMigration", file_get_contents($file));
		$this->assertSame([$name], $manager->getMigrationNames());
		$this->assertInstanceOf(TMigration::class, $manager->createMigration($name));
		$this->assertSame([$name], $manager->up());
		$this->assertSame([$name], $manager->down());
	}

	public function testCreate_rejectsABadNameAndAMissingDirectory()
	{
		foreach (['', 'two words', '1st', '../up', 'a-b'] as $name) {
			try {
				$this->manager()->create($name);
				$this->fail("{$name} is no migration name.");
			} catch (TActiveRecordException $e) {
				$this->assertSame('ar_migration_name_invalid', $e->getErrorCode());
			}
		}
		try {
			(new TMigrationManager($this->_connection, $this->_dir . '/none'))->create('notes');
			$this->fail('The directory does not exist.');
		} catch (TActiveRecordException $e) {
			$this->assertSame('ar_migration_file_unwritable', $e->getErrorCode());
		}
	}

	public function testMigration_queryAllAndNamedParameters()
	{
		$this->_connection->createCommand('CREATE TABLE mm_note (id INTEGER PRIMARY KEY, title VARCHAR(20))')->execute();
		$migration = new class () extends TMigration {
			public function up(): void
			{
				$this->execute('INSERT INTO mm_note VALUES (:id, :title)', [':id' => 4, ':title' => 'named']);
			}
		};
		$migration->setDbConnection($this->_connection);
		$migration->up();

		$this->assertSame($this->_connection, $migration->getDbConnection());
		$this->assertNull($migration->getUseTransaction());
		$this->assertSame([['id' => 4, 'title' => 'named']], $migration->queryAll('SELECT id, title FROM mm_note WHERE id = ?', [4]));
		$this->assertSame(1, $migration->execute('UPDATE mm_note SET title = ? WHERE id = ?', ['changed', 4]));
	}

	public function testUpAndDown_takeTheGivenNumberFromTheRightEnd()
	{
		$first = $this->migration(1, '$this->execute("CREATE TABLE mm_a (id INTEGER)");', '$this->execute("DROP TABLE mm_a");');
		$second = $this->migration(2, '$this->execute("CREATE TABLE mm_b (id INTEGER)");', '$this->execute("DROP TABLE mm_b");');
		$third = $this->migration(3, '$this->execute("CREATE TABLE mm_c (id INTEGER)");', '$this->execute("DROP TABLE mm_c");');
		$manager = $this->manager();

		$this->assertSame([], $manager->up(0));
		$this->assertSame([], $manager->up(-1));
		$this->assertSame([$first], $manager->up(1));
		$this->assertSame([$second, $third], $manager->up(2));
		$this->assertSame([], $manager->down(0));
		$this->assertSame([], $manager->down(-1));
		$this->assertSame([$third], $manager->down(1));
		$this->assertSame([$second, $first], $manager->down(2));
	}

	public function testUp_driverNameDecidesTheTransactionWithoutRegardToCase()
	{
		foreach (['MySQL' => 1, 'OCI' => 1, 'pgsql' => 0] as $driver => $kept) {
			$connection = new \Prado\Test\Unit\Data\ActiveRecord\DriverNameConnection($driver);
			$connection->setActive(true);
			$connection->createCommand('CREATE TABLE mm_run (id INTEGER)')->execute();
			self::$_serial++;
			$this->migration(1, '$this->execute("INSERT INTO mm_run VALUES (1)"); $this->execute("INSERT INTO mm_missing VALUES (1)");');
			$manager = new TMigrationManager($connection, $this->_dir, TMigrationManager::DEFAULT_TABLE);
			try {
				$manager->up();
				$this->fail('The second statement fails.');
			} catch (\Throwable $e) {
				$this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
			}
			$this->assertEquals($kept, $connection->createCommand('SELECT COUNT(*) FROM mm_run')->queryScalar(), $driver);
			$this->assertNull($connection->getCurrentTransaction());
			foreach (glob($this->_dir . DIRECTORY_SEPARATOR . '*.php') as $file) {
				unlink($file);
			}
		}
	}

	public function testVersionTable_isCheckedOncePerManagerAndOpensTheConnection()
	{
		$connection = new \Prado\Test\Unit\Data\ActiveRecord\DriverNameConnection('sqlite');
		$manager = new TMigrationManager($connection, $this->_dir, 'mm_versions');

		$this->assertSame([], $manager->getAppliedMigrations());
		$this->assertTrue($connection->getActive());
		$count = count($connection->commands);
		$this->assertSame([], $manager->getAppliedMigrations());
		$this->assertCount($count + 1, $connection->commands, 'The second call reads the rows and does not check the table again.');
	}

	public function testGetStatus_listsEveryNameOnceInOrder()
	{
		$first = $this->migration(1, '$this->execute("CREATE TABLE mm_s1 (id INTEGER)");');
		$second = $this->migration(2, '$this->execute("CREATE TABLE mm_s2 (id INTEGER)");');
		$manager = $this->manager();
		$manager->up(1);
		$this->_connection->createCommand("INSERT INTO ar_migrations (version, applied_at) VALUES ('m20200101_000000_gone', '2020-01-01 00:00:00')")->execute();

		$status = $manager->getStatus();

		$this->assertSame(['m20200101_000000_gone', $first, $second], array_keys($status));
		$this->assertSame(['applied' => '2020-01-01 00:00:00', 'file' => false], $status['m20200101_000000_gone']);
		$this->assertTrue($status[$first]['file']);
		$this->assertIsString($status[$first]['applied']);
		$this->assertSame(['applied' => null, 'file' => true], $status[$second]);
		$this->assertSame(['m20200101_000000_gone', $first], array_keys($manager->getAppliedMigrations()));
	}
}
