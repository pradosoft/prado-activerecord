<?php

declare(strict_types=1);

/**
 * TActiveRecordAction class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Shell\Actions;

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
	protected $optional = [['soap', 'overwrite', '--attributes', '--namespace=<ns>'], ['soap', 'overwrite', 'prefix', 'suffix', '--attributes', '--namespace=<ns>']];
	protected $description = [
		'Provides Active Record skeleton generation.',
		'Generate Active Record skeleton for <table> to <output>. May also generate [soap] properties. [--attributes] writes typed properties and mapping attributes, in [--namespace].',
		"Generate Active Record skeleton for all Tables to <output>. May also generate [soap] properties.\nGenerated Classes are named like the Table with optional [Prefix] and/or [Suffix]. [Overwrite] is used to overwrite existing Files. [--attributes] writes typed properties, mapping attributes, and the relations of the foreign keys, in [--namespace].",
	];
	private $_soap = false;
	private $_overwrite = false;

	private $_soapall = false;
	private $_overwriteall = false;
	private $_prefix = '';
	private $_postfix = '';

	/** @var bool whether the classes are written with typed properties and attributes. */
	private bool $_attributes = false;

	/** @var string the namespace of the classes written with attributes. */
	private string $_namespace = '';

	/** @var array<string, array<int, array{0: string, 1: string, 2: string, 3: string[]}>> lower case table name => its relations as attribute class, related class, key, and property names in order of preference. */
	private array $_tableRelations = [];

	/**
	 * @return bool whether a class is written with typed properties and mapping attributes.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getAttributes(): bool
	{
		return $this->_attributes;
	}

	/**
	 * @param bool|string $value the `--attributes` option; the bare option is true.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setAttributes($value): void
	{
		$this->_attributes = TPropertyValue::ensureBoolean($value === '' ? true : $value);
	}

	/**
	 * @return string the namespace of a class written with attributes; empty for the global namespace.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getNamespace(): string
	{
		return $this->_namespace;
	}

	/**
	 * @param string $value the `--namespace` option, such as `App\Records`.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setNamespace($value): void
	{
		$this->_namespace = trim((string) $value, " \\");
	}

	/**
	 * @param string $methodID the method being run.
	 * @return string[] the options of both methods: `attributes` and `namespace`.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function options($methodID): array
	{
		return ['attributes', 'namespace'];
	}

	/**
	 * @return array<string, string> `a` for `attributes` and `n` for `namespace`.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function optionAliases(): array
	{
		return ['a' => 'attributes', 'n' => 'namespace'];
	}



	/**
	 * This is the Shell Command for Generating all Action Record table skeletons
	 * @param array $args parameters
	 * @return bool is the action handled
	 */
	public function actionGenerateAll($args)
	{
		$app_dir = Prado::getApplication()->getBasePath();
		$this->_soapall = count($args) > 2 ? ($args[2] == "soap" || $args[2] == "true" ? true : false) : false;
		$this->_overwriteall = count($args) > 3 ? ($args[3] == "overwrite" || $args[3] == "true" ? true : false) : false;
		$this->_prefix = count($args) > 4 ? $args[4] : '';
		$this->_postfix = count($args) > 5 ? $args[5] : '';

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
			$command = null;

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
					$this->_outWriter->writeError("Sorry, generateAll is not implemented for " . $con->getDriverName() . ".");
					$con->setActive($wasActive);
					return true;
			}

			$dataReader = $command->query();
			$dataReader->bindColumn(1, $table);
			$tables = [];
			while ($dataReader->read() !== false) {
				$tables[] = $table;
			}
			$this->_tableRelations = $this->getAttributes() ? $this->findTableRelations($con, $tables) : [];
			foreach ($tables as $key => $table) {
				$classname = $this->getTableClassName((string) $table);
				$output = $args[1] . "." . $classname;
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
			$this->_tableRelations = [];
			$con->setActive($wasActive);
		}
		return true;
	}

	/**
	 * @param string $table a table name.
	 * @return string the class name `generate-all` gives the table: prefix, the table name
	 *   with an upper case first letter, and suffix, with `_` for every other character.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getTableClassName(string $table): string
	{
		return preg_replace('/[^A-Za-z0-9_\x80-\xff]/', '_', $this->_prefix . ucfirst($table) . $this->_postfix);
	}

	/**
	 * Reads the foreign keys of the tables and returns the relations of each table.
	 *
	 * | Foreign key | On its table | On the table it references |
	 * |---|---|---|
	 * | its columns are the primary key | TBelongsTo | THasOne |
	 * | any other | TBelongsTo | THasMany |
	 *
	 * A foreign key to a table outside the list gives no relation.
	 * @param \Prado\Data\TDbConnection $connection the connection.
	 * @param string[] $tables the tables that get a class.
	 * @return array lower case table name => relations, each an array of the attribute
	 *   class, the related class, the key, and property names in order of preference.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function findTableRelations($connection, array $tables): array
	{
		$classes = [];
		foreach ($tables as $table) {
			$classes[strtolower((string) $table)] = $this->getTableClassName((string) $table);
		}
		$gateway = TActiveRecordManager::getInstance()->getRecordGateway();
		$relations = [];
		foreach ($tables as $table) {
			try {
				$info = $gateway->getTableInfo($connection, $table);
			} catch (TDbException $e) {
				continue;
			}
			$source = strtolower((string) $table);
			$primary = array_map('strtolower', array_map('strval', $info->getPrimaryKeys()));
			sort($primary);
			foreach ($info->getForeignKeys() as $key) {
				$target = strtolower((string) ($key['table'] ?? ''));
				if (!isset($classes[$target]) || empty($key['keys']) || !is_array($key['keys'])) {
					continue;
				}
				$columns = array_map('strval', array_keys($key['keys']));
				$list = implode(', ', $columns);
				$suffix = implode('_', $columns);
				$owner = count($columns) === 1 ? preg_replace('/(?<=.)(_id|Id|_ID)$/', '', $columns[0]) : $target;
				$relations[$source][] = ['TBelongsTo', $classes[$target], $list, [$owner, $target, $target . '_' . $suffix]];
				$lower = array_map('strtolower', $columns);
				sort($lower);
				$relations[$target][] = [$lower === $primary ? 'THasOne' : 'THasMany', $classes[$source], $list, [$source, $source . '_' . $suffix]];
			}
		}
		return $relations;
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
		$this->_soap = count($args) > 3 && ($args[3] == 'soap' || $args[3] == 'true');
		$this->_overwrite = count($args) > 4 && ($args[4] == 'overwrite' || $args[4] == 'true');
		$config = $this->getActiveRecordConfig();
		$output = $this->getOutputFile($args[2]);
		if ($output !== false && is_file($output) && !$this->_overwrite) {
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
					$properties[] = $this->getAttributes()
						? $this->generateTypedProperty($name, $column, (string) $field)
						: $this->generateProperty($name, $column);
				}
			}

			$classname = basename($output, '.php');
			if (!$this->isIdentifier($classname)) {
				$this->_outWriter->writeError('"' . $classname . '" is not a valid class name.');
				return false;
			}
			if ($this->getAttributes()) {
				$namespace = $this->getNamespace();
				if ($namespace !== '' && count(array_filter(explode('\\', $namespace), fn ($part) => !$this->isIdentifier($part))) > 0) {
					$this->_outWriter->writeError('"' . $namespace . '" is not a valid namespace.');
					return false;
				}
				$uses = count($mapping) > 0 ? ['TRecordColumn'] : [];
				foreach ($this->_tableRelations[strtolower((string) $tablename)] ?? [] as [$attribute, $related, $key, $candidates]) {
					$name = $this->getRelationPropertyName($candidates, $names);
					$names[] = $name;
					$uses[] = $attribute;
					$properties[] = $this->generateRelationProperty($attribute, $related, $key, $name);
				}
				$class = $this->generateAttributedClass($properties, $tablename, $classname, $namespace, $uses);
			} else {
				$class = $this->generateClass($properties, $tablename, $classname, $mapping);
			}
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

	/**
	 * @param string[] $candidates property names in order of preference.
	 * @param string[] $taken the property names of the class so far.
	 * @return string the first candidate that is free, or the last one with a number.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getRelationPropertyName(array $candidates, array $taken): string
	{
		$name = '';
		foreach ($candidates as $candidate) {
			$name = $this->getPropertyName((string) $candidate);
			if (!in_array($name, $taken, true)) {
				return $name;
			}
		}
		$base = $name;
		for ($i = 2; in_array($name, $taken, true); $i++) {
			$name = $base . '_' . $i;
		}
		return $name;
	}

	/**
	 * @param string $name the property name.
	 * @param \Prado\Data\Common\TDbTableColumn $column the column.
	 * @param string $field the column name.
	 * @return string a nullable typed property with a null default, with a TRecordColumn
	 *   attribute when the column name is not the property name.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function generateTypedProperty(string $name, $column, string $field): string
	{
		$phpType = (string) $column->getPHPType();
		$type = match (strtolower($phpType)) {
			'int', 'integer' => 'int',
			'bool', 'boolean' => 'bool',
			'float', 'double' => 'float',
			default => 'string',
		};
		$prop = '';
		if ($this->_soap) {
			$prop .= "\n\t/**\n\t * @var {$phpType} \${$name}\n\t * @soapproperty\n\t */\n";
		}
		if ($name !== $field) {
			$prop .= "\t#[TRecordColumn(" . var_export($field, true) . ")]\n";
		}
		return $prop . "\tpublic ?{$type} \${$name} = null;";
	}

	/**
	 * @param string $attribute the relation attribute class: TBelongsTo, THasOne, or THasMany.
	 * @param string $related the related class name.
	 * @param string $key the foreign key column names, comma delimited.
	 * @param string $name the property name.
	 * @return string the relation property with its attribute. A THasMany property is an
	 *   array; the others hold one record or null. The property has no default value,
	 *   so the relation loads on its first read.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function generateRelationProperty(string $attribute, string $related, string $key, string $name): string
	{
		// A typed relation property without a default loads on its first read.
		$declaration = $attribute === 'THasMany' ? "public array \${$name};" : "public ?{$related} \${$name};";
		return "\n\t#[{$attribute}({$related}::class, " . var_export($key, true) . ")]\n\t{$declaration}";
	}

	/**
	 * @param string[] $properties the property declarations.
	 * @param string $tablename the table name.
	 * @param string $class the class name.
	 * @param string $namespace the namespace; empty for the global namespace.
	 * @param string[] $uses the attribute classes the properties name.
	 * @return string the file of a class that declares its table with TRecordTable.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function generateAttributedClass(array $properties, $tablename, string $class, string $namespace = '', array $uses = []): string
	{
		$uses[] = 'TRecordTable';
		$uses = array_unique($uses);
		sort($uses);
		$imports = '';
		foreach ($uses as $use) {
			$imports .= "use Prado\\Data\\ActiveRecord\\Attributes\\{$use};\n";
		}
		$imports .= "use Prado\\Data\\ActiveRecord\\TActiveRecord;\n";
		$date = date('Y-m-d H:i:s');
		return "<?php\n\n/**\n * Auto generated by prado-cli.php on {$date}.\n */\n\n"
			. ($namespace !== '' ? "namespace {$namespace};\n\n" : '')
			. $imports
			. "\n#[TRecordTable(" . var_export((string) $tablename, true) . ")]\n"
			. "class {$class} extends TActiveRecord\n{\n"
			. implode("\n", $properties)
			. "\n}\n";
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
	 * @return string
	 */
	protected function generateClass($properties, $tablename, $class, $mapping = [])
	{
		$props = implode("\n", $properties);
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
