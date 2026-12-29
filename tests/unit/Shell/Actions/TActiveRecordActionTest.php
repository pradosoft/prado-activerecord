<?php

namespace Prado\Test\Unit\Shell\Actions;

use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordConfig;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;
use Prado\Data\TDbDriver;
use Prado\IO\TTextWriter;
use Prado\Prado;
use Prado\Shell\Actions\TActiveRecordAction;
use Prado\Shell\TShellWriter;
use Prado\Test\Unit\PradoUnit;

/**
 * Covers `activerecord/generate` and `activerecord/generate-all`.
 *
 * Each test runs with its own {@see TActiveRecordManager}, so the gateway's table
 * information cache never carries a schema from one test into another. Tests that write
 * class files work in a unique directory under the system temporary directory: its `app`
 * subdirectory is the application base path and the `ArActionApp` path alias.
 */
class TActiveRecordActionTest extends \PHPUnit\Framework\TestCase
{
	private const OUTPUT = 'Application.nowhere.UserRecord';

	private const ALIAS = 'ArActionApp';

	private TTextWriter $_out;

	private ?TActiveRecordManager $_previousManager = null;

	private array $_aliases = [];

	private ?string $_basePath = null;

	private array $_modules = [];

	/** @var ?string root of the temporary directory tree, null until {@see appDir()} */
	private ?string $_root = null;

	/** @var string[] files this test created or expects the generator to create */
	private array $_files = [];

	/** @var string[] directories this test created, in creation order */
	private array $_dirs = [];

	protected function setUp(): void
	{
		$this->_previousManager = TActiveRecordManager::getInstance();
		TActiveRecordManager::getInstance(new TActiveRecordManager());
		$app = Prado::getApplication();
		$this->_aliases = PradoUnit::getStaticProp(Prado::class, '_aliases');
		$this->_basePath = $app->getBasePath();
		$this->_modules = PradoUnit::getProp($app, '_modules');
	}

	protected function tearDown(): void
	{
		$app = Prado::getApplication();
		PradoUnit::setProp($app, '_modules', $this->_modules);
		$app->setBasePath($this->_basePath);
		PradoUnit::setStaticProp(Prado::class, '_aliases', $this->_aliases);
		TActiveRecordManager::getInstance($this->_previousManager);
		foreach ($this->_files as $file) {
			if (is_file($file)) {
				unlink($file);
			}
		}
		foreach (array_reverse($this->_dirs) as $dir) {
			if (is_dir($dir)) {
				rmdir($dir);
			}
		}
	}

	private function newAction(): TActiveRecordAction
	{
		$this->_out = new TTextWriter();
		$writer = new TShellWriter($this->_out);
		$writer->setColorSupported(false);
		$action = new TActiveRecordAction();
		$action->setWriter($writer);
		return $action;
	}

	private function assertFlags(TActiveRecordAction $action, bool $soap, bool $overwrite): void
	{
		$this->assertSame($soap, PradoUnit::getProp($action, '_soap'), 'soap flag');
		$this->assertSame($overwrite, PradoUnit::getProp($action, '_overwrite'), 'overwrite flag');
	}

	/**
	 * @return string the text of the error boxes in the captured output, one space between wrapped lines
	 */
	private function errorText(string $output): string
	{
		$text = [];
		foreach (explode("\n", $output) as $line) {
			if (preg_match('/^\*  (.*)  \*$/', $line, $match)) {
				$text[] = trim($match[1]);
			}
		}
		return implode(' ', $text);
	}

	private function mkdir(string $dir): string
	{
		mkdir($dir);
		$this->_dirs[] = $dir;
		return realpath($dir);
	}

	/**
	 * Creates `<root>/app/records`, makes `<root>/app` the application base path, and
	 * points the `ArActionApp` alias at it.
	 * @return string the canonical application directory
	 */
	private function appDir(): string
	{
		if ($this->_root === null) {
			$this->_root = $this->mkdir(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'prado-ar-action-' . bin2hex(random_bytes(6)));
			$app = $this->mkdir($this->_root . DIRECTORY_SEPARATOR . 'app');
			$this->mkdir($app . DIRECTORY_SEPARATOR . 'records');
			Prado::getApplication()->setBasePath($app);
			Prado::setPathOfAlias(self::ALIAS, $app);
		}
		return $this->_root . DIRECTORY_SEPARATOR . 'app';
	}

	/**
	 * @return string path of `<class>.php` in the records directory, removed in tearDown
	 */
	private function recordFile(string $class): string
	{
		return $this->_files[] = $this->appDir() . DIRECTORY_SEPARATOR . 'records' . DIRECTORY_SEPARATOR . $class . '.php';
	}

	private function writeFile(string $file, string $content): void
	{
		$this->_files[] = $file;
		file_put_contents($file, $content);
	}

	private function useConnection(TDbConnection $conn): TDbConnection
	{
		TActiveRecordManager::getInstance()->setDbConnection($conn);
		return $conn;
	}

	private function memoryConnection(string ...$ddl): TDbConnection
	{
		$conn = $this->useConnection(new TDbConnection('sqlite::memory:'));
		$conn->setActive(true);
		foreach ($ddl as $sql) {
			$conn->createCommand($sql)->execute();
		}
		return $conn;
	}

	private function registerConfig(string $connectionID): TActiveRecordConfig
	{
		$config = new TActiveRecordConfig();
		$config->setConnectionID($connectionID);
		Prado::getApplication()->setModule('ar-action-test', $config);
		return $config;
	}

	/**
	 * @return string the generated source with the generation timestamp replaced by `DATE`
	 */
	private function readGenerated(string $file): string
	{
		$this->assertFileExists($file);
		return preg_replace('/^ \* Auto generated by prado-cli\.php on .*\.$/m', ' * Auto generated by prado-cli.php on DATE.', file_get_contents($file));
	}

	private function expectedClass(string $class, string $table, string $props): string
	{
		return "<?php\n"
			. "/**\n"
			. " * Auto generated by prado-cli.php on DATE.\n"
			. " */\n"
			. "class $class extends TActiveRecord\n"
			. "{\n"
			. "\tconst TABLE='$table';\n"
			. "\n"
			. $props . "\n"
			. "\n"
			. "\tpublic static function finder(\$className=__CLASS__)\n"
			. "\t{\n"
			. "\t\treturn parent::finder(\$className);\n"
			. "\t}\n"
			. "}\n";
	}

	// ---------------------------------------------------------------------
	// Argument handling
	// ---------------------------------------------------------------------

	public function testActionGenerate_flagsDefaultToFalse()
	{
		$action = $this->newAction();
		$this->assertTrue($action->actionGenerate(['generate', 'users', self::OUTPUT]));
		$this->assertFlags($action, false, false);
		$this->assertStringContainsString('must be within directory', $this->errorText($this->_out->flush()));
	}

	public function testActionGenerate_readsSoapAndOverwrite()
	{
		$action = $this->newAction();
		$action->actionGenerate(['generate', 'users', self::OUTPUT, 'soap', 'overwrite']);
		$this->assertFlags($action, true, true);
	}

	public function testActionGenerate_acceptsTrueForEitherFlag()
	{
		$action = $this->newAction();
		$action->actionGenerate(['generate', 'users', self::OUTPUT, 'true', 'true']);
		$this->assertFlags($action, true, true);
	}

	public function testActionGenerate_overwriteWithoutSoap()
	{
		$action = $this->newAction();
		$action->actionGenerate(['generate', 'users', self::OUTPUT, 'false', 'overwrite']);
		$this->assertFlags($action, false, true);
	}

	public function testGenerate_passesCommandLineTokensThrough()
	{
		$action = $this->newAction();
		$action->generate('generate users ' . self::OUTPUT . ' false overwrite');
		$this->assertFlags($action, false, true);

		$action = $this->newAction();
		$action->generate('generate users ' . self::OUTPUT . ' soap');
		$this->assertFlags($action, true, false);
	}

	public function testGenerate_printsUsageWithoutEnoughArguments()
	{
		$action = $this->newAction();
		$action->generate('generate users');
		$this->assertStringContainsString('Usage: generate', $this->_out->flush());
	}

	// ---------------------------------------------------------------------
	// generate: class file contents
	// ---------------------------------------------------------------------

	public function testActionGenerate_writesRecordClassForTable()
	{
		$file = $this->recordFile('ArActionUserAccountRecord');
		$this->memoryConnection('CREATE TABLE user_accounts (id INTEGER PRIMARY KEY, username VARCHAR(50), score REAL)');

		$action = $this->newAction();
		$this->assertTrue($action->actionGenerate(['generate', 'user_accounts', self::ALIAS . '.records.ArActionUserAccountRecord']));

		$this->assertSame("  Writing class ArActionUserAccountRecord to file $file\n", $this->_out->flush());
		$this->assertSame(
			$this->expectedClass('ArActionUserAccountRecord', 'user_accounts', "\tpublic \$id;\n\tpublic \$username;\n\tpublic \$score;"),
			$this->readGenerated($file)
		);

		require $file;
		$class = new \ReflectionClass('ArActionUserAccountRecord');
		$this->assertTrue($class->isSubclassOf(TActiveRecord::class));
		$this->assertSame('user_accounts', $class->getConstant('TABLE'));
		$this->assertSame(['id', 'username', 'score'], array_values(array_map(fn ($p) => $p->getName(), array_filter($class->getProperties(\ReflectionProperty::IS_PUBLIC), fn ($p) => !$p->isStatic()))));
	}

	public function testActionGenerate_mapsColumnNamesThatAreNotIdentifiers()
	{
		$file = $this->recordFile('ArActionOddColumnRecord');
		$this->memoryConnection('CREATE TABLE "odd-table" (id INTEGER PRIMARY KEY, "first name" TEXT, "2nd" TEXT, "first-name" TEXT, "a\'b" TEXT)');

		$action = $this->newAction();
		$this->assertTrue($action->actionGenerate(['generate', 'odd-table', self::ALIAS . '.records.ArActionOddColumnRecord']));
		$this->assertSame('', $this->errorText($this->_out->flush()));

		require $file;
		$class = new \ReflectionClass('ArActionOddColumnRecord');
		$this->assertSame('odd-table', $class->getConstant('TABLE'));
		$this->assertSame(
			['first name' => 'first_name', '2nd' => '_2nd', 'first-name' => 'first_name_2', "a'b" => 'a_b'],
			$class->getStaticPropertyValue('COLUMN_MAPPING')
		);
		$this->assertSame(
			['id', 'first_name', '_2nd', 'first_name_2', 'a_b'],
			array_values(array_map(fn ($p) => $p->getName(), array_filter($class->getProperties(\ReflectionProperty::IS_PUBLIC), fn ($p) => !$p->isStatic() && $p->getDeclaringClass()->getName() === 'ArActionOddColumnRecord')))
		);
	}

	public function testGenerateClass_escapesTheTableName()
	{
		$generate = new \ReflectionMethod(TActiveRecordAction::class, 'generateClass');
		$source = $generate->invoke($this->newAction(), ["\tpublic \$id;"], "it's\\", 'QuotedRecord');

		$this->assertStringContainsString("const TABLE='it\\'s\\\\';", $source);
	}

	public function testActionGenerate_rejectsClassNameThatIsNotAnIdentifier()
	{
		$file = $this->recordFile('9Lives');
		$this->memoryConnection('CREATE TABLE lives (id INTEGER PRIMARY KEY)');

		$action = $this->newAction();
		$action->actionGenerate(['generate', 'lives', self::ALIAS . '.records.9Lives']);

		$this->assertStringContainsString('"9Lives" is not a valid class name.', $this->errorText($this->_out->flush()));
		$this->assertFileDoesNotExist($file);
	}

	public function testActionGenerate_stampsGenerationTimeOnTwentyFourHourClock()
	{
		$file = $this->recordFile('StampRecord');
		$this->memoryConnection('CREATE TABLE stamps (id INTEGER PRIMARY KEY)');

		$before = time();
		$this->newAction()->actionGenerate(['generate', 'stamps', self::ALIAS . '.records.StampRecord']);
		$after = time();

		$this->assertMatchesRegularExpression('/ \* Auto generated by prado-cli\.php on (\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\.\n/', file_get_contents($file));
		preg_match('/on (\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\./', file_get_contents($file), $match);
		$stamp = \DateTime::createFromFormat('Y-m-d H:i:s', $match[1])->getTimestamp();
		$this->assertGreaterThanOrEqual($before, $stamp);
		$this->assertLessThanOrEqual($after, $stamp);
	}

	public function testActionGenerate_soapAddsDocblockToEachProperty()
	{
		$file = $this->recordFile('SoapUserRecord');
		$this->memoryConnection('CREATE TABLE soap_users (id INTEGER PRIMARY KEY, username VARCHAR(50))');

		$this->newAction()->actionGenerate(['generate', 'soap_users', self::ALIAS . '.records.SoapUserRecord', 'soap']);

		$props = "\n\t/**\n\t * @var integer \$id\n\t * @soapproperty\n\t */\n\tpublic \$id;\n"
			. "\n\t/**\n\t * @var string \$username\n\t * @soapproperty\n\t */\n\tpublic \$username;";
		$this->assertSame($this->expectedClass('SoapUserRecord', 'soap_users', $props), $this->readGenerated($file));
	}

	// ---------------------------------------------------------------------
	// generate: existing files
	// ---------------------------------------------------------------------

	public function testActionGenerate_skipsExistingFileWithoutOverwrite()
	{
		$file = $this->recordFile('KeptRecord');
		$this->writeFile($file, 'original');
		$this->memoryConnection('CREATE TABLE kept (id INTEGER PRIMARY KEY)');

		$this->newAction()->actionGenerate(['generate', 'kept', self::ALIAS . '.records.KeptRecord']);

		$this->assertSame("File $file already exists, skipping.", $this->errorText($this->_out->flush()));
		$this->assertSame('original', file_get_contents($file));
	}

	public function testActionGenerate_overwriteReplacesExistingFile()
	{
		$file = $this->recordFile('ReplacedRecord');
		$this->writeFile($file, 'original');
		$this->memoryConnection('CREATE TABLE replaced (id INTEGER PRIMARY KEY)');

		$this->newAction()->actionGenerate(['generate', 'replaced', self::ALIAS . '.records.ReplacedRecord', 'false', 'overwrite']);

		$this->assertSame($this->expectedClass('ReplacedRecord', 'replaced', "\tpublic \$id;"), $this->readGenerated($file));
	}

	public function testActionGenerate_acceptsExistingFilePathInsideApplication()
	{
		$file = $this->recordFile('PathRecord');
		$this->writeFile($file, 'original');
		$this->memoryConnection('CREATE TABLE by_path (id INTEGER PRIMARY KEY)');

		$this->newAction()->actionGenerate(['generate', 'by_path', $file, 'false', 'overwrite']);

		$this->assertSame("  Writing class PathRecord to file $file\n", $this->_out->flush());
		$this->assertSame($this->expectedClass('PathRecord', 'by_path', "\tpublic \$id;"), $this->readGenerated($file));
	}

	// ---------------------------------------------------------------------
	// generate: output location
	// ---------------------------------------------------------------------

	public function testActionGenerate_rejectsFilePathThatClimbsOutOfApplication()
	{
		$app = $this->appDir();
		$outside = $this->_root . DIRECTORY_SEPARATOR . 'Outside.php';
		$this->writeFile($outside, 'original');
		$this->memoryConnection('CREATE TABLE outside (id INTEGER PRIMARY KEY)');

		$climbing = $app . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'Outside.php';
		$this->newAction()->actionGenerate(['generate', 'outside', $climbing, 'false', 'overwrite']);

		$this->assertStringContainsString('must be within directory ' . $app, $this->errorText($this->_out->flush()));
		$this->assertSame('original', file_get_contents($outside));
	}

	public function testActionGenerate_rejectsSiblingDirectorySharingTheApplicationPrefix()
	{
		$app = $this->appDir();
		$sibling = $this->mkdir($app . '2');
		Prado::setPathOfAlias('ArActionSibling', $sibling);
		$this->_files[] = $sibling . DIRECTORY_SEPARATOR . 'SiblingRecord.php';
		$this->memoryConnection('CREATE TABLE sibling (id INTEGER PRIMARY KEY)');

		$this->newAction()->actionGenerate(['generate', 'sibling', 'ArActionSibling.SiblingRecord']);

		$this->assertSame(
			'Output file ' . $sibling . DIRECTORY_SEPARATOR . 'SiblingRecord.php must be within directory ' . $app,
			$this->errorText($this->_out->flush())
		);
		$this->assertFileDoesNotExist($sibling . DIRECTORY_SEPARATOR . 'SiblingRecord.php');
	}

	public function testActionGenerate_acceptsNonCanonicalApplicationBasePath()
	{
		$app = $this->appDir();
		$file = $this->recordFile('CanonicalRecord');
		Prado::getApplication()->setBasePath($app . DIRECTORY_SEPARATOR . 'records' . DIRECTORY_SEPARATOR . '..');
		$this->memoryConnection('CREATE TABLE canonical (id INTEGER PRIMARY KEY)');

		$this->newAction()->actionGenerate(['generate', 'canonical', self::ALIAS . '.records.CanonicalRecord']);

		$this->assertSame($this->expectedClass('CanonicalRecord', 'canonical', "\tpublic \$id;"), $this->readGenerated($file));
	}

	public function testActionGenerate_rejectsOutputWhenApplicationDirectoryIsMissing()
	{
		$missing = $this->appDir() . DIRECTORY_SEPARATOR . 'missing';
		Prado::getApplication()->setBasePath($missing);
		$file = $this->recordFile('OrphanRecord');
		$this->memoryConnection('CREATE TABLE orphans (id INTEGER PRIMARY KEY)');

		$this->newAction()->actionGenerate(['generate', 'orphans', self::ALIAS . '.records.OrphanRecord']);

		$this->assertSame("Output file $file must be within directory $missing", $this->errorText($this->_out->flush()));
		$this->assertFileDoesNotExist($file);
	}

	public function testActionGenerate_unknownAliasNamesTheNamespace()
	{
		$app = $this->appDir();
		$this->newAction()->actionGenerate(['generate', 'users', 'NoSuchAlias.records.UserRecord']);

		$this->assertSame(
			'Output file NoSuchAlias.records.UserRecord must be within directory ' . $app,
			$this->errorText($this->_out->flush())
		);
	}

	// ---------------------------------------------------------------------
	// generate: database errors
	// ---------------------------------------------------------------------

	public function testActionGenerate_missingTableWritesError()
	{
		$file = $this->recordFile('MissingRecord');
		$this->memoryConnection();

		$this->assertTrue($this->newAction()->actionGenerate(['generate', 'missing', self::ALIAS . '.records.MissingRecord']));

		$this->assertSame('Unable to find table or view "missing" in "sqlite::memory:".', $this->errorText($this->_out->flush()));
		$this->assertFileDoesNotExist($file);
	}

	public function testActionGenerate_missingConnectionWithoutConfigWritesError()
	{
		$file = $this->recordFile('NoConnRecord');

		$this->assertTrue($this->newAction()->actionGenerate(['generate', 'users', self::ALIAS . '.records.NoConnRecord']));

		$this->assertStringStartsWith('Unable to connect to database with ConnectionID=\'\'.', $this->errorText($this->_out->flush()));
		$this->assertFileDoesNotExist($file);
	}

	public function testActionGenerate_missingConnectionNamesConfiguredConnectionID()
	{
		$file = $this->recordFile('NoConnRecord');
		$this->registerConfig('db1');

		$this->newAction()->actionGenerate(['generate', 'users', self::ALIAS . '.records.NoConnRecord']);

		$this->assertSame(
			'Unable to connect to database with ConnectionID=\'db1\'. Please check your settings in application.xml and ensure your database connection is set up first.',
			$this->errorText($this->_out->flush())
		);
		$this->assertFileDoesNotExist($file);
	}

	public function testGetActiveRecordConfig_findsApplicationModule()
	{
		$action = $this->newAction();
		$this->assertNull(PradoUnit::invoke($action, 'getActiveRecordConfig'));
		$config = $this->registerConfig('db1');
		$this->assertSame($config, PradoUnit::invoke($action, 'getActiveRecordConfig'));
	}

	// ---------------------------------------------------------------------
	// generate-all
	// ---------------------------------------------------------------------

	public function testActionGenerateAll_forwardsFlagsPrefixAndSuffixToEachTable()
	{
		$this->memoryConnection('CREATE TABLE widgets (id INTEGER PRIMARY KEY, name TEXT)');
		$action = $this->newAction();
		$this->assertTrue($action->actionGenerateAll(['generate-all', 'Application.nowhere', 'soap', 'overwrite', 'Pre', 'Suffix']));
		$this->assertFlags($action, true, true);
		$this->assertTrue(PradoUnit::getProp($action, '_soapall'));
		$this->assertTrue(PradoUnit::getProp($action, '_overwriteall'));
		$this->assertSame('Pre', PradoUnit::getProp($action, '_prefix'));
		$this->assertSame('Suffix', PradoUnit::getProp($action, '_postfix'));
		$this->assertStringContainsString('PreWidgetsSuffix', $this->_out->flush());

		$action = $this->newAction();
		$action->actionGenerateAll(['generate-all', 'Application.nowhere', 'false', 'true']);
		$this->assertFlags($action, false, true);
		$this->assertSame('', PradoUnit::getProp($action, '_prefix'));
		$this->assertSame('', PradoUnit::getProp($action, '_postfix'));
		$this->assertStringContainsString('Widgets.php', $this->_out->flush());

		$action = $this->newAction();
		$action->actionGenerateAll(['generate-all', 'Application.nowhere']);
		$this->assertFlags($action, false, false);
	}

	public function testActionGenerateAll_writesClassForEveryTableOfInMemoryDatabase()
	{
		$widgets = $this->recordFile('PreWidgetsRecord');
		$gadgets = $this->recordFile('PreGadgetsRecord');
		$this->recordFile('PreSqlite_sequenceRecord');
		$conn = $this->memoryConnection(
			'CREATE TABLE widgets (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)',
			'CREATE TABLE gadgets (gadget_id INTEGER PRIMARY KEY, label TEXT, price REAL)',
			'CREATE INDEX gadgets_label ON gadgets (label)'
		);

		$action = $this->newAction();
		$this->assertTrue($action->actionGenerateAll(['generate-all', self::ALIAS . '.records', 'false', 'false', 'Pre', 'Record']));

		$out = $this->_out->flush();
		$this->assertStringContainsString("Writing class PreWidgetsRecord to file $widgets", $out);
		$this->assertStringContainsString("Writing class PreGadgetsRecord to file $gadgets", $out);
		$this->assertSame('', $this->errorText($out));
		$this->assertSame($this->expectedClass('PreWidgetsRecord', 'widgets', "\tpublic \$id;\n\tpublic \$name;"), $this->readGenerated($widgets));
		$this->assertSame($this->expectedClass('PreGadgetsRecord', 'gadgets', "\tpublic \$gadget_id;\n\tpublic \$label;\n\tpublic \$price;"), $this->readGenerated($gadgets));
		$this->assertCount(2, glob(dirname($widgets) . DIRECTORY_SEPARATOR . '*.php'));
		$this->assertTrue($conn->getActive(), 'an open connection stays open');
	}

	public function testActionGenerateAll_turnsTableNameIntoValidClassName()
	{
		$file = $this->recordFile('Line_itemsRecord');
		$this->memoryConnection('CREATE TABLE "line-items" (id INTEGER PRIMARY KEY)');

		$this->newAction()->actionGenerateAll(['generate-all', self::ALIAS . '.records', 'false', 'false', '', 'Record']);

		$this->assertSame('', $this->errorText($this->_out->flush()));
		$this->assertSame($this->expectedClass('Line_itemsRecord', 'line-items', "\tpublic \$id;"), $this->readGenerated($file));
	}

	public function testActionGenerateAll_skipsExistingFilesUnlessOverwrite()
	{
		$file = $this->recordFile('Things');
		$this->writeFile($file, 'original');
		$this->memoryConnection('CREATE TABLE things (id INTEGER PRIMARY KEY)');

		$this->newAction()->actionGenerateAll(['generate-all', self::ALIAS . '.records', 'soap']);
		$this->assertSame("File $file already exists, skipping.", $this->errorText($this->_out->flush()));
		$this->assertSame('original', file_get_contents($file));

		$this->newAction()->actionGenerateAll(['generate-all', self::ALIAS . '.records', 'soap', 'overwrite']);
		$this->assertStringContainsString(' * @soapproperty', file_get_contents($file));
		$this->assertStringContainsString('class Things extends TActiveRecord', file_get_contents($file));
	}

	public static function provideTableListSql(): array
	{
		$mysql = 'SHOW TABLES';
		$sqlite = "SELECT DISTINCT tbl_name FROM sqlite_master WHERE tbl_name<>'sqlite_sequence'";
		$mssql = "SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_TYPE = 'BASE TABLE'";
		$firebird = 'SELECT TRIM(RDB$RELATION_NAME) AS tbl_name FROM RDB$RELATIONS WHERE RDB$SYSTEM_FLAG = 0 AND RDB$VIEW_BLR IS NULL ORDER BY RDB$RELATION_NAME';
		return [
			'mysqli' => [TDbDriver::EXTENSION_MYSQLI, $mysql],
			'mysql' => [TDbDriver::DRIVER_MYSQL, $mysql],
			'sqlite' => [TDbDriver::DRIVER_SQLITE, $sqlite],
			'sqlite2' => [TDbDriver::DRIVER_SQLITE2, $sqlite],
			'pgsql' => [TDbDriver::DRIVER_PGSQL, "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'"],
			'mssql' => [TDbDriver::EXTENSION_MSSQL, $mssql],
			'sqlsrv' => [TDbDriver::DRIVER_SQLSRV, $mssql],
			'dblib' => [TDbDriver::DRIVER_DBLIB, $mssql],
			'oci' => [TDbDriver::DRIVER_OCI, 'SELECT table_name FROM user_tables'],
			'ibm' => [TDbDriver::DRIVER_IBM, "SELECT TABNAME FROM SYSCAT.TABLES WHERE TABSCHEMA = CURRENT SCHEMA AND TYPE = 'T' ORDER BY TABNAME"],
			'firebird' => [TDbDriver::DRIVER_FIREBIRD, $firebird],
			'interbase' => [TDbDriver::DRIVER_INTERBASE, $firebird],
		];
	}

	/**
	 * @dataProvider provideTableListSql
	 */
	public function testActionGenerateAll_listsTablesWithDriverQuery(string $driver, string $sql)
	{
		$conn = $this->useConnection(new TActiveRecordActionTestConnection($driver));

		$this->assertTrue($this->newAction()->actionGenerateAll(['generate-all', self::OUTPUT]));

		$this->assertSame([$sql], $conn->commands);
		$this->assertSame('', $this->_out->flush());
		$this->assertFalse($conn->getActive(), 'a closed connection is closed again');
	}

	public function testActionGenerateAll_unsupportedDriverWritesError()
	{
		$conn = $this->useConnection(new TActiveRecordActionTestConnection(TDbDriver::DRIVER_ODBC));

		$this->assertTrue($this->newAction()->actionGenerateAll(['generate-all', self::OUTPUT]));

		$this->assertSame('Sorry, generateAll is not implemented for odbc.', $this->errorText($this->_out->flush()));
		$this->assertSame([], $conn->commands);
		$this->assertFalse($conn->getActive());
	}

	public function testActionGenerateAll_missingConnectionWritesError()
	{
		$this->registerConfig('db1');

		$this->assertTrue($this->newAction()->actionGenerateAll(['generate-all', self::OUTPUT]));

		$this->assertSame(
			'Unable to connect to database with ConnectionID=\'db1\'. Please check your settings in application.xml and ensure your database connection is set up first.',
			$this->errorText($this->_out->flush())
		);
	}

	// ---------------------------------------------------------------------
	// --attributes
	// ---------------------------------------------------------------------

	public function testOptions_attributesAndNamespaceAreSetAsProperties()
	{
		$action = $this->newAction();
		$this->assertSame(['attributes', 'namespace'], $action->options('generate'));
		$this->assertSame(['a' => 'attributes', 'n' => 'namespace'], $action->optionAliases());
		$this->assertFalse($action->getAttributes());

		$action->attributes = '';
		$action->namespace = '\\App\\Records\\';
		$this->assertTrue($action->getAttributes());
		$this->assertSame('App\\Records', $action->getNamespace());

		$action->attributes = 'false';
		$this->assertFalse($action->getAttributes());
	}

	public function testActionGenerate_attributesWritesTypedPropertiesAndTableAttribute()
	{
		$file = $this->recordFile('ArActionTypedRecord');
		$this->memoryConnection('CREATE TABLE typed_items (id INTEGER PRIMARY KEY, title VARCHAR(50), price REAL, "unit cost" INTEGER)');

		$action = $this->newAction();
		$action->setAttributes(true);
		$action->setNamespace('ArActionGenerated');
		$this->assertTrue($action->actionGenerate(['generate', 'typed_items', self::ALIAS . '.records.ArActionTypedRecord']));

		$this->assertSame(
			"<?php\n\n/**\n * Auto generated by prado-cli.php on DATE.\n */\n\n"
			. "namespace ArActionGenerated;\n\n"
			. "use Prado\\Data\\ActiveRecord\\Attributes\\TRecordColumn;\n"
			. "use Prado\\Data\\ActiveRecord\\Attributes\\TRecordTable;\n"
			. "use Prado\\Data\\ActiveRecord\\TActiveRecord;\n\n"
			. "#[TRecordTable('typed_items')]\n"
			. "class ArActionTypedRecord extends TActiveRecord\n{\n"
			. "\tpublic ?int \$id = null;\n"
			. "\tpublic ?string \$title = null;\n"
			. "\tpublic ?float \$price = null;\n"
			. "\t#[TRecordColumn('unit cost')]\n"
			. "\tpublic ?int \$unit_cost = null;\n"
			. "}\n",
			$this->readGenerated($file)
		);

		require $file;
		$class = 'ArActionGenerated\\ArActionTypedRecord';
		// The framework's INSERT names a parameter after the column, which a space breaks; the row is written in SQL.
		TActiveRecordManager::getInstance()->getDbConnection()->createCommand('INSERT INTO typed_items VALUES (1, \'first\', 2.5, 7)')->execute();
		$found = $class::finder()->findByPk(1);
		$this->assertSame('first', $found->title);
		$this->assertSame(2.5, $found->price);
		$this->assertSame(7, $found->unit_cost);
	}

	public function testActionGenerate_attributesRejectsAnInvalidNamespace()
	{
		$file = $this->recordFile('ArActionBadNamespaceRecord');
		$this->memoryConnection('CREATE TABLE widgets (id INTEGER PRIMARY KEY)');

		$action = $this->newAction();
		$action->setAttributes(true);
		$action->setNamespace('App\\1st');
		$action->actionGenerate(['generate', 'widgets', self::ALIAS . '.records.ArActionBadNamespaceRecord']);

		$this->assertSame('"App\\1st" is not a valid namespace.', $this->errorText($this->_out->flush()));
		$this->assertFileDoesNotExist($file);
	}

	public function testActionGenerateAll_attributesWritesTheRelationsOfTheForeignKeys()
	{
		$teams = $this->recordFile('ArgTeamsRecord');
		$players = $this->recordFile('ArgPlayersRecord');
		$profiles = $this->recordFile('ArgProfilesRecord');
		$this->memoryConnection(
			'CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT)',
			'CREATE TABLE players (id INTEGER PRIMARY KEY, team_id INTEGER REFERENCES teams(id), mentor INTEGER REFERENCES players(id), name TEXT)',
			'CREATE TABLE profiles (player_id INTEGER PRIMARY KEY REFERENCES players(id), bio TEXT)'
		);

		$action = $this->newAction();
		$action->setAttributes(true);
		$action->setNamespace('ArActionRelated');
		$this->assertTrue($action->actionGenerateAll(['generate-all', self::ALIAS . '.records', 'false', 'false', 'Arg', 'Record']));
		$this->assertSame('', $this->errorText($this->_out->flush()));

		$source = $this->readGenerated($players);
		$this->assertStringContainsString("\t#[TBelongsTo(ArgTeamsRecord::class, 'team_id')]\n\tpublic ?ArgTeamsRecord \$team;", $source);
		$this->assertStringContainsString("\t#[TBelongsTo(ArgPlayersRecord::class, 'mentor')]\n\tpublic ?ArgPlayersRecord \$players;", $source);
		$this->assertStringContainsString("\t#[THasMany(ArgPlayersRecord::class, 'mentor')]\n\tpublic array \$players_mentor;", $source);
		$this->assertStringContainsString("\t#[THasOne(ArgProfilesRecord::class, 'player_id')]\n\tpublic ?ArgProfilesRecord \$profiles;", $source);
		$this->assertStringContainsString("use Prado\\Data\\ActiveRecord\\Attributes\\TBelongsTo;\nuse Prado\\Data\\ActiveRecord\\Attributes\\THasMany;\nuse Prado\\Data\\ActiveRecord\\Attributes\\THasOne;\nuse Prado\\Data\\ActiveRecord\\Attributes\\TRecordTable;\n", $source);
		$this->assertStringContainsString("\t#[THasMany(ArgPlayersRecord::class, 'team_id')]\n\tpublic array \$players;", $this->readGenerated($teams));
		$this->assertStringContainsString("\t#[TBelongsTo(ArgPlayersRecord::class, 'player_id')]\n\tpublic ?ArgPlayersRecord \$player;", $this->readGenerated($profiles));

		require $teams;
		require $players;
		require $profiles;
		$team = 'ArActionRelated\\ArgTeamsRecord';
		$player = 'ArActionRelated\\ArgPlayersRecord';
		$profile = 'ArActionRelated\\ArgProfilesRecord';
		$reds = new $team(['name' => 'reds']);
		$reds->save();
		$ann = new $player(['name' => 'ann', 'team_id' => $reds->id]);
		$ann->save();
		$ben = new $player(['name' => 'ben', 'team_id' => $reds->id, 'mentor' => $ann->id]);
		$ben->save();
		(new $profile(['player_id' => $ann->id, 'bio' => 'captain']))->save();

		$loaded = $team::query()->with('players.profiles')->one();
		$this->assertCount(2, $loaded->players);
		$this->assertSame('captain', $loaded->players[0]->profiles->bio);
		$found = $player::finder()->findByPk($ben->id);
		$this->assertSame('reds', $found->team->name);
		$this->assertSame('ann', $found->players->name);
		$this->assertSame('ben', $player::finder()->findByPk($ann->id)->players_mentor[0]->name);
	}

	public function testActionGenerateAll_withoutAttributesWritesNoRelations()
	{
		$players = $this->recordFile('PlainPlayersRecord');
		$this->recordFile('PlainTeamsRecord');
		$this->memoryConnection(
			'CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT)',
			'CREATE TABLE players (id INTEGER PRIMARY KEY, team_id INTEGER REFERENCES teams(id))'
		);

		$this->newAction()->actionGenerateAll(['generate-all', self::ALIAS . '.records', 'false', 'false', 'Plain', 'Record']);

		$this->assertSame($this->expectedClass('PlainPlayersRecord', 'players', "\tpublic \$id;\n\tpublic \$team_id;"), $this->readGenerated($players));
	}

	// ---------------------------------------------------------------------
	// names and types of the generated properties
	// ---------------------------------------------------------------------

	private function call(TActiveRecordAction $action, string $method, mixed ...$args): mixed
	{
		return (new \ReflectionMethod($action, $method))->invoke($action, ...$args);
	}

	public static function providePropertyNames(): array
	{
		return [
			['name', [], 'name'],
			['_x9', [], '_x9'],
			['first name', [], 'first_name'],
			['first name', ['first_name'], 'first_name_2'],
			['first name', ['first_name', 'first_name_2'], 'first_name_3'],
			['2nd', [], '_2nd'],
			['a-2', [], 'a_2'],
			['', [], '_'],
			['this', [], 'this_2'],
			['this', ['this_2'], 'this_3'],
			['name', ['name'], 'name'],
		];
	}

	/**
	 * @dataProvider providePropertyNames
	 */
	public function testGetPropertyName(string $column, array $taken, string $expected)
	{
		$this->assertSame($expected, $this->call($this->newAction(), 'getPropertyName', $column, $taken));
	}

	public function testGetRelationPropertyName_takesTheFirstFreeCandidate()
	{
		$action = $this->newAction();

		$this->assertSame('team', $this->call($action, 'getRelationPropertyName', ['team', 'teams'], []));
		$this->assertSame('teams', $this->call($action, 'getRelationPropertyName', ['team', 'teams'], ['team']));
		$this->assertSame('teams_2', $this->call($action, 'getRelationPropertyName', ['team', 'teams'], ['team', 'teams']));
		$this->assertSame('teams_3', $this->call($action, 'getRelationPropertyName', ['team', 'teams'], ['team', 'teams', 'teams_2']));
		$this->assertSame('home_team', $this->call($action, 'getRelationPropertyName', ['home team'], []));
	}

	public static function providePropertyTypes(): array
	{
		return [
			['integer', 'int'], ['int', 'int'], ['INT', 'int'],
			['boolean', 'bool'], ['bool', 'bool'], ['Boolean', 'bool'],
			['double', 'float'], ['float', 'float'], ['Float', 'float'],
			['string', 'string'], ['mixed', 'string'], ['', 'string'],
		];
	}

	/**
	 * @dataProvider providePropertyTypes
	 */
	public function testGenerateTypedProperty_mapsThePhpTypeOfTheColumn(string $phpType, string $type)
	{
		$column = new class ($phpType) {
			public function __construct(private string $_type)
			{
			}

			public function getPHPType()
			{
				return $this->_type;
			}
		};
		$action = $this->newAction();

		$this->assertSame("\tpublic ?{$type} \$score = null;", $this->call($action, 'generateTypedProperty', 'score', $column, 'score'));
		$this->assertSame(
			"\t#[TRecordColumn('high score')]\n\tpublic ?{$type} \$high_score = null;",
			$this->call($action, 'generateTypedProperty', 'high_score', $column, 'high score')
		);

		PradoUnit::setProp($action, '_soap', true);
		$this->assertSame(
			"\n\t/**\n\t * @var {$phpType} \$score\n\t * @soapproperty\n\t */\n\tpublic ?{$type} \$score = null;",
			$this->call($action, 'generateTypedProperty', 'score', $column, 'score')
		);
	}

	public function testActionGenerate_fourArgumentsSetSoapOnly()
	{
		$action = $this->newAction();
		$action->actionGenerate(['generate', 'users', self::OUTPUT, 'soap']);
		$this->assertFlags($action, true, false);

		$action = $this->newAction();
		$action->actionGenerate(['generate', 'users', self::OUTPUT, 'yes', 'yes']);
		$this->assertFlags($action, false, false);
	}

	public function testGenerate_trimsTheCommandLine()
	{
		$action = $this->newAction();
		$action->generate('  generate users ' . self::OUTPUT . ' soap overwrite  ');
		$this->assertFlags($action, true, true);
	}

	public function testActionGenerateAll_flagWordsAndMissingSuffix()
	{
		$this->memoryConnection('CREATE TABLE widgets (id INTEGER PRIMARY KEY, name TEXT)');

		$action = $this->newAction();
		$action->actionGenerateAll(['generate-all', 'Application.nowhere', 'soap', 'nope', 'Pre']);
		$this->assertTrue(PradoUnit::getProp($action, '_soapall'));
		$this->assertFalse(PradoUnit::getProp($action, '_overwriteall'));
		$this->assertSame('Pre', PradoUnit::getProp($action, '_prefix'));
		$this->assertSame('', PradoUnit::getProp($action, '_postfix'));

		$action = $this->newAction();
		$action->actionGenerateAll(['generate-all', 'Application.nowhere', 'true', 'overwrite']);
		$this->assertTrue(PradoUnit::getProp($action, '_soapall'));
		$this->assertTrue(PradoUnit::getProp($action, '_overwriteall'));
		$this->assertSame('', PradoUnit::getProp($action, '_prefix'));

		$action = $this->newAction();
		$action->actionGenerateAll(['generate-all', 'Application.nowhere', 'nope', 'true']);
		$this->assertFalse(PradoUnit::getProp($action, '_soapall'));
		$this->assertTrue(PradoUnit::getProp($action, '_overwriteall'));
	}

	public function testFindTableRelations_compositeKeysAndTableNamesInAnotherCase()
	{
		$connection = $this->memoryConnection(
			'CREATE TABLE Orders (region INTEGER, num INTEGER, PRIMARY KEY (region, num))',
			'CREATE TABLE receipts (num INTEGER, region INTEGER, total INTEGER, PRIMARY KEY (num, region), FOREIGN KEY (region, num) REFERENCES orders (region, num))',
			'CREATE TABLE lines (id INTEGER PRIMARY KEY, region INTEGER, num INTEGER, FOREIGN KEY (region, num) REFERENCES orders (region, num))'
		);
		$action = $this->newAction();

		$relations = $this->call($action, 'findTableRelations', $connection, ['Orders', 'receipts', 'lines']);

		$this->assertSame(['lines', 'orders', 'receipts'], (function (array $keys) {
			sort($keys);
			return $keys;
		})(array_keys($relations)));
		$this->assertSame([['TBelongsTo', 'Orders', 'region, num', ['orders', 'orders', 'orders_region_num']]], $relations['receipts']);
		$this->assertSame([['TBelongsTo', 'Orders', 'region, num', ['orders', 'orders', 'orders_region_num']]], $relations['lines']);
		$this->assertSame([
			['THasOne', 'Receipts', 'region, num', ['receipts', 'receipts_region_num']],
			['THasMany', 'Lines', 'region, num', ['lines', 'lines_region_num']],
		], $relations['orders']);
	}
}
