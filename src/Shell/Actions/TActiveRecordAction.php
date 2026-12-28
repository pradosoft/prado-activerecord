<?php

/**
 * TActiveRecordAction class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Shell\Actions;

use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordConfig;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbDriver;
use Prado\Exceptions\TDbException;
use Prado\Prado;
use Prado\Shell\TShellAction;
use Prado\TPropertyValue;

/**
 * TActiveRecordAction class.
 *
 * Create active record skeleton
 *
 * The flags and names are read from named options, which may stand anywhere after the
 * action, or from the positional arguments. A named option takes precedence.
 *
 * | Option               | Result                                                         |
 * |----------------------|----------------------------------------------------------------|
 * | `--soap`             | adds a `@soapproperty` docblock to each property               |
 * | `--overwrite`        | replaces an existing file                                      |
 * | `--relations`        | writes `$RELATIONS` from the foreign keys of the database      |
 * | `--prefix=<text>`    | starts the class name of each table                            |
 * | `--suffix=<text>`    | ends the class name of each table                              |
 *
 * @author Brad Anderson <belisoful[at]icloud[dot]com> - Shell refactor, expanded DB support
 * @author Matthias Endres <me[at]me23[dot]de> - Generate-All
 * @author Daniel Sampedro Bello <darthdaniel85[at]gmail[dot]com> - Generate-All
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com> - Generate
 * @since 3.1
 */
class TActiveRecordAction extends TShellAction
{
	protected $action = 'activerecord';
	protected $methods = ['generate', 'generate-all'];
	protected $parameters = [['table', 'output'], ['output']];
	protected $optional = [['soap', 'overwrite'], ['soap', 'overwrite', 'prefix', 'suffix']];
	protected $description = [
		'Provides Active Record skeleton generation.',
		'Generate Active Record skeleton for <table> to <output>. May also generate [soap] properties. Options: --soap, --overwrite, --relations, and --prefix=<text> and --suffix=<text> for the class names of related tables.',
		"Generate Active Record skeleton for all Tables to <output>. May also generate [soap] properties.\nGenerated Classes are named like the Table with optional [Prefix] and/or [Suffix]. [Overwrite] is used to overwrite existing Files. Options: --soap, --overwrite, --relations, --prefix=<text>, --suffix=<text>.",
	];
	private $_soap = false;
	private $_overwrite = false;

	private $_soapall = false;
	private $_overwriteall = false;
	private $_prefix = '';
	private $_postfix = '';

	private ?bool $_soapOption = null;
	private ?bool $_overwriteOption = null;
	private bool $_relations = false;
	private ?string $_prefixOption = null;
	private ?string $_suffixOption = null;

	/**
	 * @param string $actionID the action being executed
	 * @return string[] the named options of the action
	 * @since 1.1.0 of prado-activerecord
	 */
	public function options($actionID): array
	{
		return ['soap', 'overwrite', 'relations', 'prefix', 'suffix'];
	}

	/**
	 * @return ?bool whether to write SOAP docblocks, null when the option is not given
	 * @since 1.1.0 of prado-activerecord
	 */
	public function getSoap(): ?bool
	{
		return $this->_soapOption;
	}

	/**
	 * @param null|bool|string $value the option value; an option without a value is true
	 * @since 1.1.0 of prado-activerecord
	 */
	public function setSoap($value): void
	{
		$this->_soapOption = $this->ensureFlag($value);
	}

	/**
	 * @return ?bool whether to replace existing files, null when the option is not given
	 * @since 1.1.0 of prado-activerecord
	 */
	public function getOverwrite(): ?bool
	{
		return $this->_overwriteOption;
	}

	/**
	 * @param null|bool|string $value the option value; an option without a value is true
	 * @since 1.1.0 of prado-activerecord
	 */
	public function setOverwrite($value): void
	{
		$this->_overwriteOption = $this->ensureFlag($value);
	}

	/**
	 * @return bool whether to write `$RELATIONS`. Defaults to false.
	 * @since 1.1.0 of prado-activerecord
	 */
	public function getRelations(): bool
	{
		return $this->_relations;
	}

	/**
	 * @param null|bool|string $value the option value; an option without a value is true
	 * @since 1.1.0 of prado-activerecord
	 */
	public function setRelations($value): void
	{
		$this->_relations = $this->ensureFlag($value);
	}

	/**
	 * @return ?string the start of each class name, null when the option is not given
	 * @since 1.1.0 of prado-activerecord
	 */
	public function getPrefix(): ?string
	{
		return $this->_prefixOption;
	}

	/**
	 * @param ?string $value the start of each class name
	 * @since 1.1.0 of prado-activerecord
	 */
	public function setPrefix($value): void
	{
		$this->_prefixOption = $value;
	}

	/**
	 * @return ?string the end of each class name, null when the option is not given
	 * @since 1.1.0 of prado-activerecord
	 */
	public function getSuffix(): ?string
	{
		return $this->_suffixOption;
	}

	/**
	 * @param ?string $value the end of each class name
	 * @since 1.1.0 of prado-activerecord
	 */
	public function setSuffix($value): void
	{
		$this->_suffixOption = $value;
	}

	/**
	 * @param null|bool|string $value option value. `--name` gives an empty string.
	 * @return bool true for an option without a value, otherwise the boolean value
	 */
	private function ensureFlag($value): bool
	{
		return $value === null || $value === '' || TPropertyValue::ensureBoolean($value);
	}

	/**
	 * Checks the arguments that remain after the named options are taken out. The
	 * shell counts the arguments before that, so an option can stand in for a
	 * required one.
	 * @param array $args the action and its arguments
	 * @param string $method the action method
	 * @return bool whether the required arguments are present and every option is known.
	 */
	private function checkArguments(array $args, string $method): bool
	{
		foreach ($args as $arg) {
			if (str_starts_with((string) $arg, '--')) {
				$this->_outWriter->writeError("Unknown option $arg.");
				return false;
			}
		}
		$required = $this->parameters[array_search($method, $this->methods, true)];
		if (count($args) <= count($required)) {
			$this->_outWriter->writeError("Usage: {$this->action}/$method <" . implode('> <', $required) . '>');
			return false;
		}
		return true;
	}

	/**
	 * This is the Shell Command for Generating all Action Record table skeletons
	 * @param array $args parameters
	 * @return bool is the action handled
	 */
	public function actionGenerateAll($args)
	{
		if (!$this->checkArguments($args, 'generate-all')) {
			return true;
		}
		$app_dir = Prado::getApplication()->getBasePath();
		$this->_soapall = $this->getSoap() ?? (count($args) > 2 && ($args[2] == "soap" || $args[2] == "true"));
		$this->_overwriteall = $this->getOverwrite() ?? (count($args) > 3 && ($args[3] == "overwrite" || $args[3] == "true"));
		$this->_prefix = $this->getPrefix() ?? $args[4] ?? '';
		$this->_postfix = $this->getSuffix() ?? $args[5] ?? '';

		if ($app_dir !== false) {
			$config = $this->getActiveRecordConfig();

			$manager = TActiveRecordManager::getInstance();
			$con = $manager->getDbConnection();
			if (!$con) {
				$this->writeConnectionError($config);
				return true;
			}
			$wasActive = $con->getActive();
			$con->setActive(true);
			$tables = $this->getTableNames($con);
			if ($tables === null) {
				$this->_outWriter->writeError("Sorry, generateAll is not implemented for " . $con->getDriverName() . ".");
				$con->setActive($wasActive);
				return true;
			}
			foreach ($tables as $key => $table) {
				$output = $args[1] . "." . $this->getTableClassName($table);
				if ($config !== false) {
					$this->actionGenerate([
						'generate',
						$table,
						$output,
						$this->_soapall ? 'soap' : 'false',
						$this->_overwriteall ? 'overwrite' : 'false',
					]);
				}
			}
			$con->setActive($wasActive);
		}
		return true;
	}

	/**
	 * Lists the tables of the database with the query of its driver.
	 * @param \Prado\Data\TDbConnection $con active database connection
	 * @return ?string[] the table names, null when the driver has no query
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function getTableNames($con): ?array
	{
		switch ($con->getDriverName()) {
			case TDbDriver::EXTENSION_MYSQLI:
			case TDbDriver::DRIVER_MYSQL:
				$command = $con->createCommand("SHOW TABLES");
				break;
			case TDbDriver::DRIVER_SQLITE: //sqlite 3
			case TDbDriver::DRIVER_SQLITE2: //sqlite 2
				$command = $con->createCommand("SELECT DISTINCT tbl_name FROM sqlite_master WHERE tbl_name<>'sqlite_sequence'");
				break;
			case TDbDriver::DRIVER_PGSQL:
				$command = $con->createCommand("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'");
				break;
			case TDbDriver::EXTENSION_MSSQL: // Mssql driver on windows hosts
			case TDbDriver::DRIVER_SQLSRV: // sqlsrv driver on windows hosts
			case TDbDriver::DRIVER_DBLIB: // dblib drivers on linux (and maybe others os) hosts
				$command = $con->createCommand("SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_TYPE = 'BASE TABLE'");
				break;
			case TDbDriver::DRIVER_OCI:
				$command = $con->createCommand("SELECT table_name FROM user_tables");
				break;
			case TDbDriver::DRIVER_IBM:
				$command = $con->createCommand("SELECT TABNAME FROM SYSCAT.TABLES WHERE TABSCHEMA = CURRENT SCHEMA AND TYPE = 'T' ORDER BY TABNAME");
				break;
			case TDbDriver::DRIVER_FIREBIRD:
			case TDbDriver::DRIVER_INTERBASE:
				$command = $con->createCommand("SELECT TRIM(RDB\$RELATION_NAME) AS tbl_name FROM RDB\$RELATIONS WHERE RDB\$SYSTEM_FLAG = 0 AND RDB\$VIEW_BLR IS NULL ORDER BY RDB\$RELATION_NAME");
				break;
			default:
				return null;
		}

		$dataReader = $command->query();
		$dataReader->bindColumn(1, $table);
		$tables = [];
		while ($dataReader->read() !== false) {
			$tables[] = $table;
		}
		return $tables;
	}

	/**
	 * @param string $table table name
	 * @return string the class name `generate-all` gives the table: the prefix, the table
	 *   name with its first letter in upper case, and the suffix.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function getTableClassName(string $table): string
	{
		return preg_replace('/[^A-Za-z0-9_\x80-\xff]/', '_', $this->_prefix . ucfirst($table) . $this->_postfix);
	}

	/**
	 * Runs {@see actionGenerate()} from a command line string.
	 * @param string $l command line in the form `generate <table> <output> [soap] [overwrite]`
	 */
	public function generate($l)
	{
		$input = explode(" ", trim($l));
		if (count($input) > 2) {
			$this->actionGenerate(array_slice($input, 0, 5));
		} else {
			$this->_outWriter->writeLine("\n    Usage: generate table_name Application.pages.RecordClassName");
		}
	}


	/**
	 * This is the Shell Command for Generating a specific Action Record table skeleton
	 * @param array $args parameters
	 * @return bool is the action handled
	 */
	public function actionGenerate($args)
	{
		if (!$this->checkArguments($args, 'generate')) {
			return true;
		}
		$this->_soap = $this->getSoap() ?? (count($args) > 3 && ($args[3] == 'soap' || $args[3] == 'true'));
		$this->_overwrite = $this->getOverwrite() ?? (count($args) > 4 && ($args[4] == 'overwrite' || $args[4] == 'true'));
		$this->_prefix = $this->getPrefix() ?? $this->_prefix;
		$this->_postfix = $this->getSuffix() ?? $this->_postfix;
		$config = $this->getActiveRecordConfig();
		$output = $this->getOutputFile($args[2]);
		if (is_file($output) && !$this->_overwrite) {
			$this->_outWriter->writeError("File $output already exists, skipping. ");
		} elseif ($config !== false && $output !== false) {
			$this->generateActiveRecord($config, $args[1], $output);
		}
		return true;
	}

	/**
	 * gets the TActiveRecordConfig for the application
	 * @return null|\Prado\Data\ActiveRecord\TActiveRecordConfig
	 */
	protected function getActiveRecordConfig()
	{
		foreach (Prado::getApplication()->getModules() as $module) {
			if ($module instanceof TActiveRecordConfig) {
				return $module;
			}
		}
		return null;
	}

	/**
	 * @param string $namespace output file in namespace format
	 * @return false|string
	 */
	protected function getOutputFile($namespace)
	{
		$app_dir = Prado::getApplication()->getBasePath();
		$real_dir = realpath($app_dir);
		if (is_file($namespace) && $this->isWithinDirectory(realpath($namespace), $real_dir)) {
			return $namespace;
		}
		$file = Prado::getPathOfNamespace($namespace, ".php");
		if ($file !== null && false !== ($path = realpath(dirname($file))) && is_dir($path)) {
			if ($this->isWithinDirectory($path, $real_dir)) {
				return $file;
			}
		}
		$this->_outWriter->writeError('Output file ' . ($file ?? $namespace) . ' must be within directory ' . $app_dir . "");
		return false;
	}

	/**
	 * @param string $path canonical path
	 * @param false|string $dir canonical directory, false when it does not exist
	 * @return bool whether $path is $dir or lies below it
	 * @since 1.0.0 of prado-activerecord
	 */
	private function isWithinDirectory($path, $dir): bool
	{
		if ($dir === false) {
			return false;
		}
		$dir = rtrim($dir, '/\\');
		return $path === $dir || str_starts_with($path, $dir . DIRECTORY_SEPARATOR);
	}

	/**
	 * Writes the error for a missing database connection.
	 * @param ?TActiveRecordConfig $config active record module, null when the application has none
	 * @since 1.0.0 of prado-activerecord
	 */
	private function writeConnectionError($config): void
	{
		$this->_outWriter->writeError('Unable to connect to database with ConnectionID=\'' . ($config ? $config->getConnectionID() : '') . "'. Please check your settings in application.xml and ensure your database connection is set up first.");
	}

	/**
	 * @param TActiveRecordConfig $config database configuration
	 * @param string $tablename table name
	 * @param string $output output file name
	 * @return bool
	 */
	protected function generateActiveRecord($config, $tablename, $output)
	{
		$manager = TActiveRecordManager::getInstance();
		if ($manager->getDbConnection()) {
			$gateway = $manager->getRecordGateway();
			try {
				$tableInfo = $gateway->getTableInfo($manager->getDbConnection(), $tablename);
			} catch (TDbException $e) {
				$tableInfo = null;
			}
			if ($tableInfo === null || count($tableInfo->getColumns()) === 0) {
				$this->_outWriter->writeError('Unable to find table or view "' . $tablename . '" in "' . $manager->getDbConnection()->getConnectionString() . "\".");
				return false;
			} else {
				$properties = [];
				$mapping = [];
				$names = [];
				foreach ($tableInfo->getColumns() as $field => $column) {
					$name = $this->getPropertyName((string) $field, array_values($mapping));
					if ($name !== (string) $field) {
						$mapping[(string) $field] = $name;
					}
					$names[] = $name;
					$properties[] = $this->generateProperty($name, $column);
				}
			}

			$classname = basename($output, '.php');
			if (!$this->isIdentifier($classname)) {
				$this->_outWriter->writeError('"' . $classname . '" is not a valid class name.');
				return false;
			}
			$relations = $this->getRelations() ? $this->getTableRelations($manager->getDbConnection(), $tableInfo, $tablename, $classname, $names) : [];
			$class = $this->generateClass($properties, $tablename, $classname, $mapping, $relations);
			$this->_outWriter->writeLine("  Writing class $classname to file $output");
			if (file_put_contents($output, $class) === false) {
				$this->_outWriter->writeError('Unable to write file ' . $output . '.');
				return false;
			}
		} else {
			$this->writeConnectionError($config);
		}
		return true;
	}

	/**
	 * Builds the relations of a table from the foreign keys of the database.
	 *
	 * | Foreign key                       | Relation     | Property name                                      |
	 * |-----------------------------------|--------------|----------------------------------------------------|
	 * | from this table to another        | `BELONGS_TO` | the column without its key ending, or the table    |
	 * | from another table to this table  | `HAS_MANY`   | the other table, with the column when it has two   |
	 *
	 * Each relation names its foreign key columns. A key is left out when its table is
	 * not listed by {@see getTableNames()}, or when it does not name the referenced column.
	 * @param \Prado\Data\TDbConnection $con database connection
	 * @param \Prado\Data\Common\IDataTableInfo $tableInfo metadata of the table
	 * @param string $tablename table name
	 * @param string $class class name of the table's record
	 * @param string[] $properties the column property names of the record
	 * @return array<string, array> property name => relation type constant name, class name,
	 *   and foreign key columns
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function getTableRelations($con, $tableInfo, string $tablename, string $class, array $properties): array
	{
		$wasActive = $con->getActive();
		$con->setActive(true);
		$tables = [];
		foreach ($this->getTableNames($con) ?? [] as $table) {
			$tables[$this->getTableKey($table)] = $table;
		}
		$self = $this->getTableKey($tablename);
		$classOf = fn (string $key): string => $key === $self ? $class : $this->getTableClassName($tables[$key]);

		$relations = [];
		foreach ($this->getForeignKeyConstraints($tableInfo) as [$foreign, $keys]) {
			if (isset($tables[$foreign]) && $this->isIdentifier($classOf($foreign))) {
				$columns = array_keys($keys);
				$names = [$foreign, $foreign . '_by_' . implode('_', $columns)];
				if (count($keys) === 1) {
					array_unshift($names, $this->getKeyBaseName($columns[0], $keys[$columns[0]]));
				}
				$name = $this->getRelationName($names, [...$properties, ...array_keys($relations)]);
				$relations[$name] = ['BELONGS_TO', $classOf($foreign), implode(', ', $columns)];
			}
		}
		foreach ($tables as $key => $table) {
			$key = (string) $key;
			if (!$this->isIdentifier($classOf($key))) {
				continue;
			}
			try {
				$info = $key === $self ? $tableInfo : TActiveRecordManager::getInstance()->getRecordGateway()->getTableInfo($con, $table);
			} catch (TDbException $e) {
				continue;
			}
			$constraints = array_filter($this->getForeignKeyConstraints($info), fn ($constraint) => $constraint[0] === $self);
			foreach ($constraints as [, $keys]) {
				$columns = array_keys($keys);
				$names = [$key . '_by_' . implode('_', count($keys) === 1 ? [$this->getKeyBaseName($columns[0], $keys[$columns[0]])] : $columns)];
				if (count($constraints) === 1) {
					array_unshift($names, $key);
				}
				$name = $this->getRelationName($names, [...$properties, ...array_keys($relations)]);
				$relations[$name] = ['HAS_MANY', $classOf($key), implode(', ', $columns)];
			}
		}
		$con->setActive($wasActive);
		return $relations;
	}

	/**
	 * @param string $table table name, with or without its schema
	 * @return string the table name in lower case without schema and quotes. The metadata
	 *   and the table list of a driver differ in these.
	 */
	private function getTableKey(string $table): string
	{
		$table = strtolower(str_replace(['"', '`', '[', ']'], '', trim($table)));
		$dot = strrpos($table, '.');
		return $dot === false ? $table : substr($table, $dot + 1);
	}

	/**
	 * Lists the foreign key constraints of a table. The SQLite metadata groups the
	 * constraints to the same table into one entry, where a repeated referenced column
	 * starts the next constraint. A constraint that does not name the referenced
	 * column, as SQLite allows, is left out: a relation cannot load through it.
	 * @param \Prado\Data\Common\IDataTableInfo $tableInfo table metadata
	 * @return array[] the referenced table key, and the columns as key => referenced column
	 */
	private function getForeignKeyConstraints($tableInfo): array
	{
		$constraints = [];
		foreach ($tableInfo->getForeignKeys() as $entry) {
			$table = $this->getTableKey($entry['table']);
			$keys = [];
			foreach ($entry['keys'] as $column => $foreignColumn) {
				if (in_array($foreignColumn, $keys, true)) {
					$constraints[] = [$table, $keys];
					$keys = [];
				}
				$keys[$column] = $foreignColumn;
			}
			$constraints[] = [$table, $keys];
		}
		return array_values(array_filter($constraints, fn ($constraint) => !in_array(null, $constraint[1], true)));
	}

	/**
	 * @param string $column foreign key column
	 * @param string $foreignColumn referenced column
	 * @return string the column without the ending that marks it as a key: `_<referenced
	 *   column>`, `_id`, or `Id`. `owner_id` gives `owner`.
	 */
	private function getKeyBaseName(string $column, string $foreignColumn): string
	{
		$name = preg_replace('/(_' . preg_quote($foreignColumn, '/') . '|_id)$/i', '', $column);
		if ($name === $column) {
			$name = preg_replace('/(?<=[a-z0-9])I[dD]$/', '', $column);
		}
		return $name;
	}

	/**
	 * Picks the property name of a relation. Relation names are looked up without regard
	 * to case, and a name with a getter or setter in {@see TActiveRecord} reads that
	 * property and not the relation, so both count as taken.
	 * @param string[] $names candidate names, the preferred one first
	 * @param string[] $taken names in use
	 * @return string the first free candidate, or the last one with a numeric suffix
	 */
	private function getRelationName(array $names, array $taken): string
	{
		$taken = array_map('strtolower', $taken);
		$isTaken = fn (string $name): bool => in_array(strtolower($name), $taken, true)
			|| method_exists(TActiveRecord::class, 'get' . $name)
			|| method_exists(TActiveRecord::class, 'set' . $name);
		$name = '';
		foreach ($names as $candidate) {
			$name = $this->getPropertyName($candidate);
			if (!$isTaken($name)) {
				return $name;
			}
		}
		$i = 2;
		while ($isTaken($name . '_' . $i)) {
			$i++;
		}
		return $name . '_' . $i;
	}

	/**
	 * @param string $field php variable name
	 * @param \Prado\Data\Common\TDbTableColumn $column database column name
	 * @param string $name
	 * @return string
	 */
	/**
	 * @param string $name the name to check.
	 * @return bool true when the name is a PHP identifier: a class or property name.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function isIdentifier(string $name): bool
	{
		return preg_match('/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/', $name) === 1;
	}

	/**
	 * Returns the property name for a column. A column name that is a PHP identifier
	 * is the property name. Any other name has each invalid character replaced by an
	 * underscore and gets a leading underscore when it starts with a digit; the class
	 * maps the column to it in `$COLUMN_MAPPING`. A name that is `this` or already
	 * taken gets a numeric suffix.
	 * @param string $field the column name.
	 * @param string[] $taken the property names generated for other mapped columns.
	 * @return string the property name.
	 * @since 1.1.0 of prado-activerecord
	 */
	protected function getPropertyName(string $field, array $taken = []): string
	{
		if ($this->isIdentifier($field) && $field !== 'this') {
			return $field;
		}
		$name = preg_replace('/[^A-Za-z0-9_\x80-\xff]/', '_', $field);
		if ($name === '' || preg_match('/^[0-9]/', $name)) {
			$name = '_' . $name;
		}
		$base = $name;
		for ($i = 2; $name === 'this' || in_array($name, $taken, true); $i++) {
			$name = $base . '_' . $i;
		}
		return $name;
	}

	protected function generateProperty($field, $column)
	{
		$prop = '';
		$name = '$' . $field;
		$type = $column->getPHPType();
		if ($this->_soap) {
			$prop .= <<<EOD

					/**
					 * @var $type $name
					 * @soapproperty
					 */

				EOD;
		}
		$prop .= "\tpublic $name;";
		return $prop;
	}

	/**
	 * @param array $properties class varibles
	 * @param string $tablename database table name
	 * @param string $class php class name
	 * @param array<string, string> $mapping column name => property name, for the columns whose
	 *   name is not a PHP identifier. Parameter available since 1.1.0 of prado-activerecord.
	 * @param array<string, array> $relations property name => relation type constant name, class
	 *   name, and foreign key columns. Parameter available since 1.1.0 of prado-activerecord.
	 * @return string
	 */
	protected function generateClass($properties, $tablename, $class, $mapping = [], $relations = [])
	{
		$props = implode("\n", $properties);
		if (!empty($relations)) {
			$entries = [];
			foreach ($relations as $property => [$type, $foreignClass, $columns]) {
				$entries[] = "\t\t" . var_export((string) $property, true) . " => [self::$type, " . var_export($foreignClass, true) . ', ' . var_export($columns, true) . '],';
			}
			$props = "\tpublic static \$RELATIONS = [\n" . implode("\n", $entries) . "\n\t];\n\n" . $props;
		}
		if (!empty($mapping)) {
			$entries = [];
			foreach ($mapping as $column => $property) {
				$entries[] = "\t\t" . var_export((string) $column, true) . ' => ' . var_export((string) $property, true) . ',';
			}
			$props = "\tpublic static \$COLUMN_MAPPING = [\n" . implode("\n", $entries) . "\n\t];\n\n" . $props;
		}
		$tablename = var_export((string) $tablename, true);
		$date = date('Y-m-d H:i:s');
		return <<<EOD
			<?php
			/**
			 * Auto generated by prado-cli.php on $date.
			 */
			class $class extends TActiveRecord
			{
				const TABLE=$tablename;

			$props

				public static function finder(\$className=__CLASS__)
				{
					return parent::finder(\$className);
				}
			}

			EOD;
	}
}
