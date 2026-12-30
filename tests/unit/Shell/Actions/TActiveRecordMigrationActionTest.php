<?php

namespace Prado\Test\Unit\Shell\Actions;

use Prado\Data\ActiveRecord\TActiveRecordConfig;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;
use Prado\IO\TTextWriter;
use Prado\Prado;
use Prado\Shell\Actions\TActiveRecordMigrationAction;
use Prado\Shell\TShellWriter;
use Prado\Test\Unit\PradoUnit;

/**
 * Covers the `migrate` command over an in-memory SQLite. The application base path
 * is a directory under the system temporary directory, which tearDown() removes.
 */
class TActiveRecordMigrationActionTest extends \PHPUnit\Framework\TestCase
{
	private TTextWriter $_out;
	private int $_exitStatus = 0;
	private ?TActiveRecordManager $_previousManager = null;
	private array $_aliases = [];
	private ?string $_basePath = null;
	private array $_modules = [];
	private string $_app;
	private TDbConnection $_connection;
	private static int $_serial = 0;

	protected function setUp(): void
	{
		$this->_previousManager = TActiveRecordManager::getInstance();
		TActiveRecordManager::getInstance(new TActiveRecordManager());
		$app = Prado::getApplication();
		$this->_aliases = PradoUnit::getStaticProp(Prado::class, '_aliases');
		$this->_basePath = $app->getBasePath();
		$this->_modules = PradoUnit::getProp($app, '_modules');

		$this->_app = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'prado-ar-migrate-' . bin2hex(random_bytes(6));
		mkdir($this->_app);
		$this->_app = realpath($this->_app);
		$app->setBasePath($this->_app);
		Prado::setPathOfAlias('Application', $this->_app);
		$this->_connection = new TDbConnection('sqlite::memory:');
		$this->_connection->setActive(true);
		TActiveRecordManager::getInstance()->setDbConnection($this->_connection);
		self::$_serial++;
	}

	protected function tearDown(): void
	{
		$app = Prado::getApplication();
		PradoUnit::setProp($app, '_modules', $this->_modules);
		$app->setBasePath($this->_basePath);
		PradoUnit::setStaticProp(Prado::class, '_aliases', $this->_aliases);
		TActiveRecordManager::getInstance($this->_previousManager);
		$this->removeDirectory($this->_app);
	}

	private function removeDirectory(string $dir): void
	{
		foreach (scandir($dir) as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}
			$path = $dir . DIRECTORY_SEPARATOR . $entry;
			is_dir($path) ? $this->removeDirectory($path) : unlink($path);
		}
		rmdir($dir);
	}

	/**
	 * Calls an action method as the shell application does: an exit exception ends
	 * the command, and its status is kept in `$_exitStatus`.
	 */
	private function call(TActiveRecordMigrationAction $action, string $method, array $args): bool
	{
		$this->_exitStatus = 0;
		try {
			return $action->$method($args);
		} catch (\Prado\Exceptions\TExitException $e) {
			$this->_exitStatus = $e->getExitCode();
			return true;
		}
	}

	private function newAction(): TActiveRecordMigrationAction
	{
		$this->_out = new TTextWriter();
		$writer = new TShellWriter($this->_out);
		$writer->setColorSupported(false);
		$action = new TActiveRecordMigrationAction();
		$action->setWriter($writer);
		return $action;
	}

	/**
	 * @return string the text of the error boxes in the captured output, one space between wrapped lines
	 */
	private function errorText(): string
	{
		$text = [];
		foreach (explode("\n", $this->_out->flush()) as $line) {
			if (preg_match('/^\*  (.*)  \*$/', $line, $match)) {
				$text[] = trim($match[1]);
			}
		}
		return implode(' ', $text);
	}

	private function migration(string $dir, int $second, string $up, string $down): string
	{
		$name = sprintf('m20270202_%06d_a%d', $second, self::$_serial);
		file_put_contents(
			$dir . DIRECTORY_SEPARATOR . $name . '.php',
			"<?php\nclass {$name} extends \\Prado\\Data\\ActiveRecord\\Migrations\\TMigration\n{\n"
			. "\tpublic function up(): void\n\t{\n\t\t\$this->execute(\"{$up}\");\n\t}\n"
			. "\tpublic function down(): void\n\t{\n\t\t\$this->execute(\"{$down}\");\n\t}\n}\n"
		);
		return $name;
	}

	private function tables(): array
	{
		return $this->_connection->createCommand("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->queryColumn();
	}

	public function testOptionsAndMethods()
	{
		$action = $this->newAction();

		$this->assertSame('migrate', $action->getAction());
		$this->assertSame(['path', 'table', 'connection'], $action->options('up'));
		$this->assertSame(['p' => 'path', 't' => 'table', 'c' => 'connection'], $action->optionAliases());
		$this->assertSame('status', $action->isValidAction(['migrate']));
		$this->assertSame('up', $action->isValidAction(['migrate/up']));
		$this->assertSame('down', $action->isValidAction(['migrate/down', '2']));
		$this->assertSame('create', $action->isValidAction(['migrate/create', 'notes']));
		$this->assertNull($action->isValidAction(['migrate/create']));
		$action->path = ' Application.db ';
		$action->table = 'versions';
		$this->assertSame('Application.db', $action->getPath());
		$this->assertSame('versions', $action->getTable());
	}

	public function testCreateStatusUpAndDown_inTheDefaultDirectory()
	{
		$action = $this->newAction();
		$this->assertTrue($this->call($action, 'actionCreate', ['migrate/create', 'first' . self::$_serial]));
		$dir = $this->_app . DIRECTORY_SEPARATOR . 'migrations';
		$this->assertDirectoryExists($dir);
		$this->assertMatchesRegularExpression('#Created ' . preg_quote($dir, '#') . '.m\d{8}_\d{6}_first\d+\.php#', $this->_out->flush());
		$create = $this->migration($dir, 1, 'CREATE TABLE ma_note (id INTEGER PRIMARY KEY)', 'DROP TABLE ma_note');
		$fill = $this->migration($dir, 2, 'INSERT INTO ma_note VALUES (1)', 'DELETE FROM ma_note');

		$this->call($action, 'actionStatus', ['migrate/status']);
		$out = $this->_out->flush();
		$this->assertMatchesRegularExpression('/pending\s+' . $create . '/', $out);
		$this->assertStringContainsString('0 applied, 3 pending', $out);

		$this->call($action, 'actionUp', ['migrate/up', '2']);
		$out = $this->_out->flush();
		// The created file carries the current time, so it sorts before the two of 2027.
		$this->assertStringContainsString('Applied ' . $create, $out);
		$this->assertStringNotContainsString('Applied ' . $fill, $out);
		$this->assertStringContainsString('2 applied', $out);
		$this->assertSame(0, (int) $this->_connection->createCommand('SELECT COUNT(*) FROM ma_note')->queryScalar());

		$this->call($action, 'actionUp', ['migrate/up']);
		$out = $this->_out->flush();
		$this->assertStringContainsString('Applied ' . $fill, $out);
		$this->assertStringContainsString('1 applied', $out);
		$this->assertSame(1, (int) $this->_connection->createCommand('SELECT COUNT(*) FROM ma_note')->queryScalar());
		$this->call($action, 'actionUp', ['migrate/up']);
		$this->assertStringContainsString('Nothing to apply.', $this->_out->flush());

		$this->call($action, 'actionStatus', ['migrate/status']);
		$out = $this->_out->flush();
		$this->assertMatchesRegularExpression('/\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\s+' . $fill . '/', $out);
		$this->assertStringContainsString('3 applied, 0 pending', $out);

		$this->call($action, 'actionDown', ['migrate/down']);
		$this->assertStringContainsString('1 taken back', $this->_out->flush());
		$this->call($action, 'actionDown', ['migrate/down', '2']);
		$out = $this->_out->flush();
		$this->assertStringContainsString('Took back ' . $create, $out);
		$this->assertSame(['ar_migrations'], $this->tables());
		$this->call($action, 'actionDown', ['migrate/down']);
		$this->assertStringContainsString('Nothing to take back.', $this->_out->flush());
	}

	public function testPathAndTable_comeFromTheOptionsThenTheModule()
	{
		$config = new TActiveRecordConfig();
		$this->assertSame('Application.migrations', $config->getMigrationPath());
		$this->assertSame('ar_migrations', $config->getMigrationTable());
		$config->setMigrationPath('Application.db');
		$config->setMigrationTable('module_versions');
		Prado::getApplication()->setModule('ar-migrate-test', $config);
		mkdir($this->_app . '/db');
		mkdir($this->_app . '/other');
		$this->migration($this->_app . '/db', 1, 'CREATE TABLE ma_module (id INTEGER)', 'DROP TABLE ma_module');

		$action = $this->newAction();
		$this->call($action, 'actionUp', ['migrate/up']);
		$this->assertSame(['ma_module', 'module_versions'], $this->tables());

		$action = $this->newAction();
		$action->setPath($this->_app . '/other');
		$action->setTable('option_versions');
		$this->call($action, 'actionStatus', ['migrate/status']);
		$this->assertStringContainsString('No migrations in', $this->_out->flush());
		$this->assertContains('option_versions', $this->tables());
	}

	public function testConnection_optionRunsOnANamedConnection()
	{
		$other = new TDbConnection('sqlite::memory:');
		$other->setActive(true);
		TActiveRecordManager::getInstance()->addConnection('reporting', $other);
		mkdir($this->_app . '/migrations');
		$this->migration($this->_app . '/migrations', 1, 'CREATE TABLE ma_named (id INTEGER)', 'DROP TABLE ma_named');

		$action = $this->newAction();
		$this->assertSame('', $action->getConnection());
		$action->setConnection(' reporting ');
		$this->assertSame('reporting', $action->getConnection());
		$this->call($action, 'actionUp', ['migrate/up']);

		$this->assertSame([], $this->tables(), 'The default connection is left as it is.');
		$this->assertSame(['ar_migrations', 'ma_named'], $other->createCommand("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->queryColumn());

		$action = $this->newAction();
		$action->setConnection('nowhere');
		$this->call($action, 'actionUp', ['migrate/up']);
		$this->assertStringContainsString('noconnectionnamed"nowhere"', preg_replace('/[\s*]+/', '', $this->_out->flush()));
		$this->assertSame([], $this->tables());

		TActiveRecordManager::getInstance()->addConnection('broken', fn () => null);
		$action = $this->newAction();
		$action->setConnection('broken');
		$this->call($action, 'actionUp', ['migrate/up']);
		$this->assertStringContainsString('broken', $this->_out->flush());
	}

	public function testExitStatus_isOneAfterAnErrorAndZeroOtherwise()
	{
		mkdir($this->_app . '/migrations');
		$action = $this->newAction();
		$this->call($action, 'actionStatus', ['migrate/status']);
		$this->assertSame(0, $this->_exitStatus);

		$this->migration($this->_app . '/migrations', 1, 'CREATE TABLE ma_exit (id INTEGER)', 'DROP TABLE ma_exit');
		$this->migration($this->_app . '/migrations', 2, 'INSERT INTO ma_nothing VALUES (1)', 'SELECT 1');
		$action = $this->newAction();
		$this->call($action, 'actionUp', ['migrate/up']);
		$this->assertSame(TActiveRecordMigrationAction::EXIT_FAILURE, $this->_exitStatus, 'A migration that fails ends the process with a failure status.');
		$this->assertSame(1, TActiveRecordMigrationAction::EXIT_FAILURE);
		$this->assertContains('ma_exit', $this->tables(), 'The migrations before the failure stay applied.');

		$action = $this->newAction();
		$this->call($action, 'actionStatus', ['migrate/status']);
		$this->assertSame(0, $this->_exitStatus, 'A later command starts without the failure.');
		$this->call($action, 'actionUp', ['migrate/up']);
		$this->assertSame(1, $this->_exitStatus);
		$this->call($action, 'actionDown', ['migrate/down']);
		$this->assertSame(0, $this->_exitStatus);

		$action = $this->newAction();
		$action->setConnection('nowhere');
		$this->expectException(\Prado\Exceptions\TExitException::class);
		$action->actionStatus(['migrate/status']);
	}

	public function testErrors_areWrittenAndNothingRuns()
	{
		$action = $this->newAction();
		$this->call($action, 'actionUp', ['migrate/up']);
		$this->assertStringContainsString('does not exist', $this->errorText());

		$action = $this->newAction();
		$action->setPath(sys_get_temp_dir());
		$this->call($action, 'actionCreate', ['migrate/create', 'outside']);
		$this->assertStringContainsString('must be within directory', $this->errorText());

		$action = $this->newAction();
		$this->call($action, 'actionCreate', ['migrate/create', 'two words']);
		$this->assertStringContainsString('not a valid migration name', $this->errorText());

		$action = $this->newAction();
		$action->setTable('bad name');
		$this->call($action, 'actionStatus', ['migrate/status']);
		$this->assertStringContainsString('not a valid name', $this->errorText());

		TActiveRecordManager::getInstance(new TActiveRecordManager());
		$action = $this->newAction();
		$this->call($action, 'actionStatus', ['migrate/status']);
		$this->assertStringContainsString('no database connection', $this->errorText());
		$this->assertSame([], $this->tables());
	}

	public function testStatus_writesOneLinePerMigrationAndTheCounts()
	{
		$dir = $this->_app . DIRECTORY_SEPARATOR . 'migrations';
		mkdir($dir);
		$action = $this->newAction();

		$this->assertTrue($this->call($action, 'actionStatus', ['migrate/status']));
		$this->assertSame("  No migrations in {$dir}\n  0 applied, 0 pending\n", str_replace("\r", '', $this->_out->flush()));

		$first = $this->migration($dir, 1, 'CREATE TABLE ma_s1 (id INTEGER)', 'DROP TABLE ma_s1');
		$second = $this->migration($dir, 2, 'CREATE TABLE ma_s2 (id INTEGER)', 'DROP TABLE ma_s2');
		$this->assertTrue($this->call($action, 'actionUp', ['migrate/up', '1']));
		$this->assertSame("  Applied {$first}\n  1 applied\n", str_replace("\r", '', $this->_out->flush()));

		$this->call($action, 'actionStatus', ['migrate/status']);
		$out = str_replace("\r", '', $this->_out->flush());
		$this->assertMatchesRegularExpression('/^  \d{4}-\d\d-\d\d \d\d:\d\d:\d\d  ' . $first . '$/m', $out);
		$this->assertMatchesRegularExpression('/^  pending {14}' . $second . '$/m', $out);
		$this->assertStringEndsWith("\n  1 applied, 1 pending\n", $out);
		$this->assertStringNotContainsString('No migrations', $out);

		unlink($dir . DIRECTORY_SEPARATOR . $first . '.php');
		$this->call($action, 'actionStatus', ['migrate/status']);
		$out = str_replace("\r", '', $this->_out->flush());
		$this->assertMatchesRegularExpression('/  ' . $first . '  \(file missing\)$/m', $out);
		$this->assertMatchesRegularExpression('/  ' . $second . '$/m', $out);
	}

	public function testUpAndDown_readTheNumberFromTheSecondArgument()
	{
		$dir = $this->_app . DIRECTORY_SEPARATOR . 'migrations';
		mkdir($dir);
		$first = $this->migration($dir, 1, 'CREATE TABLE ma_n1 (id INTEGER)', 'DROP TABLE ma_n1');
		$second = $this->migration($dir, 2, 'CREATE TABLE ma_n2 (id INTEGER)', 'DROP TABLE ma_n2');
		$third = $this->migration($dir, 3, 'CREATE TABLE ma_n3 (id INTEGER)', 'DROP TABLE ma_n3');
		$action = $this->newAction();

		$this->call($action, 'actionUp', ['migrate/up', '0']);
		$this->assertSame("  Nothing to apply.\n", str_replace("\r", '', $this->_out->flush()));
		$this->call($action, 'actionUp', ['migrate/up', '']);
		$this->assertSame("  Applied {$first}\n  Applied {$second}\n  Applied {$third}\n  3 applied\n", str_replace("\r", '', $this->_out->flush()));

		$this->call($action, 'actionDown', ['migrate/down', '0']);
		$this->assertSame("  Nothing to take back.\n", str_replace("\r", '', $this->_out->flush()));
		$this->assertTrue($this->call($action, 'actionDown', ['migrate/down', '']));
		$this->assertSame("  Took back {$third}\n  1 taken back\n", str_replace("\r", '', $this->_out->flush()));
		$this->call($action, 'actionDown', ['migrate/down', '2']);
		$this->assertSame("  Took back {$second}\n  Took back {$first}\n  2 taken back\n", str_replace("\r", '', $this->_out->flush()));
	}

	public function testDirectory_mustLieInsideTheApplicationDirectory()
	{
		$sibling = $this->_app . '-other';
		mkdir($sibling);
		try {
			$action = $this->newAction();
			$action->setPath($sibling);
			$this->assertTrue($this->call($action, 'actionCreate', ['migrate/create', 'outside']));
			$text = str_replace(' ', '', $this->errorText());
			$this->assertSame(str_replace(' ', '', 'The migration directory ' . $sibling . ' must be within directory ' . $this->_app), $text);
			$this->assertSame([], glob($sibling . DIRECTORY_SEPARATOR . '*'));
		} finally {
			rmdir($sibling);
		}

		$action = $this->newAction();
		$action->setPath($this->_app);
		$this->call($action, 'actionCreate', ['migrate/create', 'inside' . self::$_serial]);
		$this->assertStringContainsString('Created ' . $this->_app . DIRECTORY_SEPARATOR . 'm', $this->_out->flush());
	}

	public function testDirectory_isCreatedByCreateOnly()
	{
		$dir = $this->_app . DIRECTORY_SEPARATOR . 'migrations';

		$action = $this->newAction();
		$this->call($action, 'actionStatus', ['migrate/status']);
		$this->assertSame(str_replace(' ', '', 'The migration directory ' . $dir . ' does not exist.'), str_replace(' ', '', $this->errorText()));
		$this->assertDirectoryDoesNotExist($dir);

		$action = $this->newAction();
		$this->call($action, 'actionCreate', ['migrate/create', 'made' . self::$_serial]);
		$this->assertDirectoryExists($dir);
		$this->assertSame(0o775 & ~umask(), fileperms($dir) & 0o777);
	}

	public function testErrors_stopBeforeTheManagerIsCreated()
	{
		// The console wraps the text of an error, so the output is compared without white space.
		$compact = fn (string $out) => preg_replace('/[\s*]+/', '', $out);

		TActiveRecordManager::getInstance(new TActiveRecordManager());
		$action = $this->newAction();
		$this->call($action, 'actionStatus', ['migrate/status']);
		$out = $compact($this->_out->flush());
		$this->assertStringContainsString('nodatabaseconnection', $out);
		$this->assertStringNotContainsString('doesnotexist', $out);
		$this->assertStringNotContainsString('mustbeoftype', $out);

		TActiveRecordManager::getInstance()->setDbConnection($this->_connection);
		$action = $this->newAction();
		$this->call($action, 'actionUp', ['migrate/up']);
		$out = $compact($this->_out->flush());
		$this->assertStringContainsString('doesnotexist', $out);
		$this->assertStringNotContainsString('mustbeoftype', $out);
		$this->assertSame([], $this->tables());
	}

	public function testTable_optionIsTrimmed()
	{
		$action = $this->newAction();
		$action->table = ' versions ';
		$this->assertSame('versions', $action->getTable());
	}
}
