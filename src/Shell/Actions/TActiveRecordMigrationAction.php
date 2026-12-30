<?php

declare(strict_types=1);

/**
 * TActiveRecordMigrationAction class file.
 *
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Shell\Actions;

use Prado\Exceptions\TExitException;
use Prado\Data\ActiveRecord\Migrations\TMigrationManager;
use Prado\Data\ActiveRecord\TActiveRecordConfig;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Prado;
use Prado\Shell\TShellAction;

/**
 * TActiveRecordMigrationAction class.
 *
 * The `migrate` command of `prado-cli`. It runs the
 * {@see \Prado\Data\ActiveRecord\Migrations\TMigration} files of the application
 * through a {@see TMigrationManager} on the connection of the Active Record module.
 *
 * | Command | Result |
 * |---|---|
 * | `migrate/status` | lists every migration with the time it was applied, or `pending` |
 * | `migrate/up [steps]` | applies the pending migrations, or the oldest `steps` of them |
 * | `migrate/down [steps]` | takes back the newest applied migration, or the newest `steps` |
 * | `migrate/create <name>` | writes a new migration file |
 *
 * `--path=<dir>` names the directory of the migration files, as a dot namespace or
 * a path. `--table=<name>` names the version table. Without them the command uses
 * `MigrationPath` and `MigrationTable` of {@see TActiveRecordConfig}.
 *
 * @since 2.0.0 of prado-activerecord
 */
class TActiveRecordMigrationAction extends TShellAction
{
	protected $action = 'migrate';
	protected $methods = ['status', 'up', 'down', 'create'];
	protected $parameters = [null, null, null, 'name'];
	protected $optional = [['--path=<dir>', '--table=<name>', '--connection=<name>'], ['steps', '--path=<dir>', '--table=<name>', '--connection=<name>'], ['steps', '--path=<dir>', '--table=<name>', '--connection=<name>'], ['--path=<dir>']];
	protected $description = [
		'Runs the database migrations of the application.',
		'Lists every migration with the time it was applied, or pending.',
		'Applies the pending migrations, oldest first. [steps] limits their number.',
		'Takes back the newest applied migration, or the newest [steps] migrations.',
		'Writes a new migration file for <name>, such as create_notes.',
	];

	private string $_path = '';
	private string $_table = '';
	private string $_connection = '';
	private bool $_failed = false;

	/**
	 * The exit status of the process after a command wrote an error.
	 * @since 2.0.0 of prado-activerecord
	 */
	public const EXIT_FAILURE = 1;

	/**
	 * @return string the `--connection` option; empty uses the default connection.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getConnection(): string
	{
		return $this->_connection;
	}

	/**
	 * @param string $value the name of a connection of the record manager.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setConnection($value): void
	{
		$this->_connection = trim((string) $value);
	}

	/**
	 * @return string the `--path` option; empty uses the module's `MigrationPath`.
	 */
	public function getPath(): string
	{
		return $this->_path;
	}

	/**
	 * @param string $value the directory of the migration files, as a dot namespace or a path.
	 */
	public function setPath($value): void
	{
		$this->_path = trim((string) $value);
	}

	/**
	 * @return string the `--table` option; empty uses the module's `MigrationTable`.
	 */
	public function getTable(): string
	{
		return $this->_table;
	}

	/**
	 * @param string $value the version table.
	 */
	public function setTable($value): void
	{
		$this->_table = trim((string) $value);
	}

	/**
	 * @param string $methodID the method being run.
	 * @return string[] the options of every method: `path`, `table`, and `connection`.
	 */
	public function options($methodID): array
	{
		return ['path', 'table', 'connection'];
	}

	/**
	 * @return array<string, string> `p` for `path`, `t` for `table`, and `c` for `connection`.
	 */
	public function optionAliases(): array
	{
		return ['p' => 'path', 't' => 'table', 'c' => 'connection'];
	}

	/**
	 * Lists every migration with the time it was applied.
	 * @param array $args the command line arguments.
	 * @return bool true; the command is handled.
	 */
	public function actionStatus($args)
	{
		$this->run(function (TMigrationManager $manager) {
			$status = $manager->getStatus();
			if (count($status) === 0) {
				$this->_outWriter->writeLine('  No migrations in ' . $manager->getPath());
			}
			$pending = 0;
			foreach ($status as $name => $state) {
				$pending += $state['applied'] === null ? 1 : 0;
				$this->_outWriter->writeLine('  ' . str_pad($state['applied'] ?? 'pending', 21) . $name . ($state['file'] ? '' : '  (file missing)'));
			}
			$this->_outWriter->writeLine('  ' . (count($status) - $pending) . ' applied, ' . $pending . ' pending');
		});
		return true;
	}

	/**
	 * Applies the pending migrations.
	 * @param array $args the command line arguments; `$args[1]` limits the number.
	 * @return bool true; the command is handled.
	 */
	public function actionUp($args)
	{
		$this->run(function (TMigrationManager $manager) use ($args) {
			$limit = isset($args[1]) && $args[1] !== '' ? (int) $args[1] : null;
			$applied = $manager->up($limit, fn ($name) => $this->_outWriter->writeLine('  Applied ' . $name));
			$this->_outWriter->writeLine(count($applied) === 0 ? '  Nothing to apply.' : '  ' . count($applied) . ' applied');
		});
		return true;
	}

	/**
	 * Takes back the newest applied migrations.
	 * @param array $args the command line arguments; `$args[1]` is the number, 1 without it.
	 * @return bool true; the command is handled.
	 */
	public function actionDown($args)
	{
		$this->run(function (TMigrationManager $manager) use ($args) {
			$steps = isset($args[1]) && $args[1] !== '' ? (int) $args[1] : 1;
			$reverted = $manager->down($steps, fn ($name) => $this->_outWriter->writeLine('  Took back ' . $name));
			$this->_outWriter->writeLine(count($reverted) === 0 ? '  Nothing to take back.' : '  ' . count($reverted) . ' taken back');
		});
		return true;
	}

	/**
	 * Writes a new migration file. The directory is created when it is missing.
	 * @param array $args the command line arguments; `$args[1]` is the name.
	 * @return bool true; the command is handled.
	 */
	public function actionCreate($args)
	{
		$this->run(function (TMigrationManager $manager) use ($args) {
			$this->_outWriter->writeLine('  Created ' . $manager->create((string) ($args[1] ?? '')));
		}, true);
		return true;
	}

	/**
	 * Creates the manager and calls the work with it. An exception of the work is
	 * written as an error. After an error the command ends the process with the exit
	 * status {@see EXIT_FAILURE}, so a deployment script stops.
	 * @param callable $work called with the {@see TMigrationManager}.
	 * @param bool $createDirectory true to create the migration directory when it is missing.
	 * @throws TExitException after an error was written.
	 */
	protected function run(callable $work, bool $createDirectory = false): void
	{
		$this->_failed = false;
		$this->runWork($work, $createDirectory);
		if ($this->_failed) {
			// The application ends the process with this status after it writes the output.
			throw new TExitException(self::EXIT_FAILURE);
		}
	}

	/**
	 * Writes an error and marks the command as failed.
	 * @param string $message the error text.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function writeFailure(string $message): void
	{
		$this->_failed = true;
		$this->_outWriter->writeError($message);
	}

	/**
	 * @param callable $work called with the {@see TMigrationManager}.
	 * @param bool $createDirectory true to create the migration directory when it is missing.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function runWork(callable $work, bool $createDirectory): void
	{
		$manager = TActiveRecordManager::getInstance();
		if ($this->getConnection() !== '' && !$manager->hasConnection($this->getConnection())) {
			$this->writeFailure('The Active Record module has no connection named "' . $this->getConnection() . '". Check the Connections property of the TActiveRecordConfig module.');
			return;
		}
		try {
			$connection = $this->getConnection() !== '' ? $manager->getConnection($this->getConnection()) : $manager->getDbConnection();
		} catch (\Throwable $e) {
			$this->writeFailure($e->getMessage());
			return;
		}
		if (!$connection instanceof \Prado\Data\TDbConnection) {
			$this->writeFailure('The Active Record module has no database connection. Check the TActiveRecordConfig module in the application configuration.');
			return;
		}
		$path = $this->getMigrationDirectory($createDirectory);
		if ($path === null) {
			return;
		}
		$config = $this->getActiveRecordConfig();
		$table = $this->getTable() !== '' ? $this->getTable() : ($config?->getMigrationTable() ?? TMigrationManager::DEFAULT_TABLE);
		try {
			$work(new TMigrationManager($connection, $path, $table));
		} catch (\Throwable $e) {
			$this->writeFailure($e->getMessage());
		}
	}

	/**
	 * Resolves the migration directory from `--path`, the module's `MigrationPath`,
	 * or `Application.migrations`. The directory lies inside the application directory.
	 * @param bool $create true to create the directory when it is missing.
	 * @return ?string the directory; null after an error is written.
	 */
	protected function getMigrationDirectory(bool $create): ?string
	{
		$value = $this->getPath() !== '' ? $this->getPath() : ($this->getActiveRecordConfig()?->getMigrationPath() ?? TActiveRecordConfig::DEFAULT_MIGRATION_PATH);
		$path = is_dir($value) ? $value : Prado::getPathOfNamespace($value);
		if ($path === null || $path === '') {
			$this->writeFailure('Unable to find the migration directory "' . $value . '".');
			return null;
		}
		$base = realpath((string) Prado::getApplication()->getBasePath());
		$parent = realpath(is_dir($path) ? $path : dirname($path));
		$inside = $base !== false && $parent !== false && ($parent === $base || str_starts_with($parent, rtrim($base, '/\\') . DIRECTORY_SEPARATOR));
		if (!$inside) {
			$this->writeFailure('The migration directory ' . $path . ' must be within directory ' . Prado::getApplication()->getBasePath());
			return null;
		}
		if (!is_dir($path)) {
			if (!$create || !@mkdir($path, 0o775) && !is_dir($path)) {
				$this->writeFailure('The migration directory ' . $path . ' does not exist.');
				return null;
			}
		}
		return realpath($path);
	}

	/**
	 * @return ?TActiveRecordConfig the Active Record module of the application, if it has one.
	 */
	protected function getActiveRecordConfig(): ?TActiveRecordConfig
	{
		foreach (Prado::getApplication()->getModules() as $module) {
			if ($module instanceof TActiveRecordConfig) {
				return $module;
			}
		}
		return null;
	}
}
