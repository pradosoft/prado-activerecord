<?php

declare(strict_types=1);

/**
 * TMigrationManager class file.
 *
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Migrations;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\TDbConnection;

/**
 * TMigrationManager class.
 *
 * TMigrationManager runs the {@see TMigration} files of one directory on one
 * connection. A migration file is named `m<yyyymmdd>_<hhmmss>_<name>.php` and holds
 * a class of the same name. The names sort by time, and that is the order the
 * manager applies them in.
 *
 * The version table holds one row per applied migration: its name in `version` and
 * the time it was applied, in UTC, in `applied_at`. The manager creates the table
 * on first use.
 *
 * | Method | Result |
 * |---|---|
 * | {@see getStatus()} | every migration of the directory and the table, with the time it was applied |
 * | {@see up()} | applies the pending migrations, oldest first |
 * | {@see down()} | takes back the newest applied migrations |
 * | {@see create()} | writes a new migration file |
 *
 * ```php
 * $manager = new TMigrationManager($connection, '/app/protected/migrations');
 * $applied = $manager->up();
 * ```
 *
 * A migration and its version row run in one transaction where the database rolls
 * schema statements back; see {@see TMigration::getUseTransaction()}. A migration
 * that fails stops the run, and the migrations before it stay applied.
 *
 * @since 2.0.0 of prado-activerecord
 */
class TMigrationManager extends \Prado\TComponent
{
	/** The default name of the version table. */
	public const DEFAULT_TABLE = 'ar_migrations';

	/** The pattern of a migration name: `m`, the date, the time, and a name. */
	public const NAME_PATTERN = '/^m\d{8}_\d{6}_[A-Za-z0-9_]+$/';

	/** The drivers that commit the open transaction at every schema statement. */
	private const IMPLICIT_COMMIT_DRIVERS = ['mysql', 'mysqli', 'oci'];

	private bool $_tableChecked = false;

	/**
	 * @param TDbConnection $connection the connection the migrations run on.
	 * @param string $path the directory of the migration files.
	 * @param string $tableName the version table, with its schema when it has one.
	 * @throws TActiveRecordException when the table name has a character other than
	 *   letters, digits, `_`, and `.` (`ar_migration_table_invalid`).
	 */
	public function __construct(private readonly TDbConnection $connection, private readonly string $path, private readonly string $tableName = self::DEFAULT_TABLE)
	{
		if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $tableName) !== 1) {
			throw new TActiveRecordException('ar_migration_table_invalid', $tableName);
		}
		parent::__construct();
	}

	/**
	 * @return TDbConnection the connection the migrations run on.
	 */
	public function getDbConnection(): TDbConnection
	{
		return $this->connection;
	}

	/**
	 * @return string the directory of the migration files.
	 */
	public function getPath(): string
	{
		return $this->path;
	}

	/**
	 * @return string the version table.
	 */
	public function getTableName(): string
	{
		return $this->tableName;
	}

	/**
	 * @return string[] the names of the migration files of the directory, oldest first.
	 *   A file whose name does not match {@see NAME_PATTERN} is no migration.
	 */
	public function getMigrationNames(): array
	{
		$names = [];
		if (is_dir($this->getPath())) {
			foreach (scandir($this->getPath()) as $file) {
				$name = substr($file, 0, -4);
				if (str_ends_with($file, '.php') && preg_match(self::NAME_PATTERN, $name) === 1) {
					$names[] = $name;
				}
			}
		}
		sort($names, SORT_STRING);
		return $names;
	}

	/**
	 * @return array<string, string> migration name => the time it was applied, oldest name first.
	 */
	public function getAppliedMigrations(): array
	{
		$this->ensureTable();
		$applied = [];
		$reader = $this->getDbConnection()->createCommand('SELECT version, applied_at FROM ' . $this->getTableName())->query();
		foreach ($reader as $row) {
			[$name, $time] = array_values($row);
			$applied[(string) $name] = (string) $time;
		}
		ksort($applied, SORT_STRING);
		return $applied;
	}

	/**
	 * @return string[] the names of the files that are not applied, oldest first.
	 */
	public function getPendingMigrations(): array
	{
		return array_values(array_diff($this->getMigrationNames(), array_keys($this->getAppliedMigrations())));
	}

	/**
	 * Returns every migration the directory or the version table knows.
	 * @return array<string, array{applied: ?string, file: bool}> migration name =>
	 *   the time it was applied, or null when it is pending, and whether its file exists.
	 */
	public function getStatus(): array
	{
		$applied = $this->getAppliedMigrations();
		$files = array_flip($this->getMigrationNames());
		$names = array_unique(array_merge(array_keys($applied), array_keys($files)));
		sort($names, SORT_STRING);
		$status = [];
		foreach ($names as $name) {
			$status[$name] = ['applied' => $applied[$name] ?? null, 'file' => isset($files[$name])];
		}
		return $status;
	}

	/**
	 * Applies the pending migrations, oldest first.
	 * @param ?int $limit the most migrations to apply; null applies all of them.
	 * @param ?callable $report called with the name of each migration after it is applied.
	 * @throws \Throwable what a migration throws. The migrations before it stay applied.
	 * @return string[] the names of the migrations it applied.
	 */
	public function up(?int $limit = null, ?callable $report = null): array
	{
		$pending = $this->getPendingMigrations();
		if ($limit !== null) {
			$pending = array_slice($pending, 0, max(0, $limit));
		}
		foreach ($pending as $name) {
			$this->runMigration($name, true);
			if ($report !== null) {
				$report($name);
			}
		}
		return $pending;
	}

	/**
	 * Takes back the newest applied migrations, newest first.
	 * @param int $steps the number of migrations to take back.
	 * @param ?callable $report called with the name of each migration after it is taken back.
	 * @throws TActiveRecordException when the file of an applied migration is missing
	 *   (`ar_migration_file_missing`) or a migration has no way back (`ar_migration_irreversible`).
	 * @return string[] the names of the migrations it took back.
	 */
	public function down(int $steps = 1, ?callable $report = null): array
	{
		$names = array_slice(array_reverse(array_keys($this->getAppliedMigrations())), 0, max(0, $steps));
		foreach ($names as $name) {
			$this->runMigration($name, false);
			if ($report !== null) {
				$report($name);
			}
		}
		return $names;
	}

	/**
	 * Writes a new migration file with empty `up()` and `down()` methods. The file
	 * name starts with the current UTC time.
	 * @param string $name what the migration does, in letters, digits, and `_`, such as `create_notes`.
	 * @throws TActiveRecordException when the name has another character
	 *   (`ar_migration_name_invalid`) or the file cannot be written (`ar_migration_file_unwritable`).
	 * @return string the path of the file.
	 */
	public function create(string $name): string
	{
		if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name) !== 1) {
			throw new TActiveRecordException('ar_migration_name_invalid', $name);
		}
		$class = 'm' . gmdate('Ymd_His') . '_' . $name;
		$file = $this->getMigrationFile($class);
		if (is_file($file) || !is_dir($this->getPath()) || file_put_contents($file, $this->createMigrationSource($class)) === false) {
			throw new TActiveRecordException('ar_migration_file_unwritable', $file);
		}
		return $file;
	}

	/**
	 * @param string $class the class name of the migration.
	 * @return string the source of a migration file with empty methods.
	 */
	protected function createMigrationSource(string $class): string
	{
		return "<?php\n\nuse Prado\\Data\\ActiveRecord\\Migrations\\TMigration;\n\n"
			. "class {$class} extends TMigration\n{\n"
			. "\tpublic function up(): void\n\t{\n\t\t// \$this->getSchema()->createTable('notes', fn (\\Prado\\Data\\ActiveRecord\\Migrations\\TSchemaTable \$table) => \$table->id());\n\t}\n\n"
			. "\tpublic function down(): void\n\t{\n\t\t// \$this->getSchema()->dropTable('notes');\n\t}\n}\n";
	}

	/**
	 * @param string $name a migration name.
	 * @return string the path of its file.
	 */
	protected function getMigrationFile(string $name): string
	{
		return rtrim($this->getPath(), '/\\') . DIRECTORY_SEPARATOR . $name . '.php';
	}

	/**
	 * Loads the file of a migration and creates its object.
	 * @param string $name the migration name.
	 * @throws TActiveRecordException when the name is no migration name or the file is
	 *   missing (`ar_migration_file_missing`), or the file declares no {@see TMigration}
	 *   class of that name (`ar_migration_class_invalid`).
	 * @return TMigration the migration, on the manager's connection.
	 */
	public function createMigration(string $name): TMigration
	{
		$file = $this->getMigrationFile($name);
		if (preg_match(self::NAME_PATTERN, $name) !== 1 || !is_file($file)) {
			throw new TActiveRecordException('ar_migration_file_missing', $name, $this->getPath());
		}
		if (!class_exists($name, false)) {
			require_once $file;
		}
		if (!class_exists($name, false) || !is_subclass_of($name, TMigration::class)) {
			throw new TActiveRecordException('ar_migration_class_invalid', $file, $name);
		}
		$migration = new $name();
		$migration->setDbConnection($this->getDbConnection());
		return $migration;
	}

	/**
	 * Runs one migration and writes or deletes its version row.
	 * @param string $name the migration name.
	 * @param bool $up true to apply it, false to take it back.
	 */
	protected function runMigration(string $name, bool $up): void
	{
		$migration = $this->createMigration($name);
		$connection = $this->getDbConnection();
		$current = $connection->getCurrentTransaction();
		$transactional = $migration->getUseTransaction() ?? !in_array(strtolower((string) $connection->getDriverName()), self::IMPLICIT_COMMIT_DRIVERS, true);
		$transaction = $transactional && ($current === null || !$current->getActive()) ? $connection->beginTransaction() : null;
		try {
			if ($up) {
				$migration->up();
				$command = $connection->createCommand('INSERT INTO ' . $this->getTableName() . ' (version, applied_at) VALUES (:version, :applied)');
				$command->bindValue(':applied', gmdate('Y-m-d H:i:s'));
			} else {
				$migration->down();
				$command = $connection->createCommand('DELETE FROM ' . $this->getTableName() . ' WHERE version = :version');
			}
			$command->bindValue(':version', $name);
			$command->execute();
			$transaction?->commit();
		} catch (\Throwable $e) {
			if ($transaction !== null && $transaction->getActive()) {
				try {
					$transaction->rollback();
				} catch (\Throwable $ignored) {
					// The failure of the migration is the one to report.
				}
			}
			throw $e;
		}
	}

	/**
	 * Creates the version table when the connection has none. The check and the
	 * statement run outside a migration's transaction.
	 */
	protected function ensureTable(): void
	{
		if ($this->_tableChecked) {
			return;
		}
		$connection = $this->getDbConnection();
		$connection->setActive(true);
		try {
			$connection->createCommand('SELECT COUNT(*) FROM ' . $this->getTableName())->queryScalar();
		} catch (\Throwable $e) {
			$connection->createCommand($this->getCreateTableSql())->execute();
		}
		$this->_tableChecked = true;
	}

	/**
	 * @return string the statement that creates the version table. Both columns are
	 *   VARCHAR, which every supported database has.
	 */
	protected function getCreateTableSql(): string
	{
		return 'CREATE TABLE ' . $this->getTableName() . ' (version VARCHAR(180) NOT NULL PRIMARY KEY, applied_at VARCHAR(19) NOT NULL)';
	}
}
