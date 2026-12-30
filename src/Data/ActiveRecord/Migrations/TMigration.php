<?php

declare(strict_types=1);

/**
 * TMigration class file.
 *
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Migrations;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\TDbConnection;

/**
 * TMigration class.
 *
 * A migration is one change of the database schema or data. {@see up()} applies the
 * change and {@see down()} takes it back. {@see TMigrationManager} runs the
 * migrations of a directory in the order of their names and records each applied
 * one in its version table.
 *
 * A migration file holds one class in the global namespace, named as the file:
 *
 * ```php
 * // m20270115_093000_create_notes.php
 * use Prado\Data\ActiveRecord\Migrations\TMigration;
 *
 * class m20270115_093000_create_notes extends TMigration
 * {
 *     public function up(): void
 *     {
 *         $this->execute('CREATE TABLE notes (note_id INTEGER NOT NULL PRIMARY KEY, title VARCHAR(50))');
 *     }
 *
 *     public function down(): void
 *     {
 *         $this->execute('DROP TABLE notes');
 *     }
 * }
 * ```
 *
 * The statements are SQL of the application's database. {@see getDriverName()}
 * tells a migration that serves several databases which one it runs on.
 *
 * @since 2.0.0 of prado-activerecord
 */
abstract class TMigration extends \Prado\TComponent
{
	private ?TDbConnection $_connection = null;
	private ?TSchemaBuilder $_schema = null;

	/**
	 * Returns the schema builder of the migration's connection, which creates, changes,
	 * and drops tables with the SQL of the driver.
	 * ```php
	 * $this->getSchema()->createTable('notes', function (TSchemaTable $table) {
	 *     $table->id();
	 *     $table->string('title', 120);
	 * });
	 * ```
	 * @return TSchemaBuilder the builder.
	 */
	public function getSchema(): TSchemaBuilder
	{
		if ($this->_schema === null || $this->_schema->getDbConnection() !== $this->getDbConnection()) {
			$this->_schema = new TSchemaBuilder($this->getDbConnection());
		}
		return $this->_schema;
	}

	/**
	 * Applies the change.
	 */
	abstract public function up(): void;

	/**
	 * Takes the change back. The default states that the migration has no way back.
	 * @throws TActiveRecordException always (`ar_migration_irreversible`).
	 */
	public function down(): void
	{
		throw new TActiveRecordException('ar_migration_irreversible', $this::class);
	}

	/**
	 * Returns whether the manager runs the migration and its version row in one transaction.
	 *
	 * | Return | Result |
	 * |---|---|
	 * | null (default) | a transaction, except on MySQL and Oracle, which commit at every schema statement |
	 * | true | a transaction |
	 * | false | no transaction |
	 * @return ?bool whether the migration runs in a transaction; null for the driver's default.
	 */
	public function getUseTransaction(): ?bool
	{
		return null;
	}

	/**
	 * @return TDbConnection the connection the migration runs on.
	 */
	public function getDbConnection(): TDbConnection
	{
		return $this->_connection;
	}

	/**
	 * @param TDbConnection $value the connection the migration runs on.
	 */
	public function setDbConnection(TDbConnection $value): void
	{
		$this->_connection = $value;
	}

	/**
	 * @return string the PDO driver name of the connection, in lower case, such as `mysql` or `pgsql`.
	 */
	public function getDriverName(): string
	{
		return strtolower((string) $this->getDbConnection()->getDriverName());
	}

	/**
	 * Runs one SQL statement.
	 * @param string $sql the statement.
	 * @param array $parameters the values to bind: a list for `?` placeholders, or
	 *   parameter name => value for named ones.
	 * @return int the number of rows the statement changed.
	 */
	public function execute(string $sql, array $parameters = []): int
	{
		return (int) $this->createCommand($sql, $parameters)->execute();
	}

	/**
	 * Runs one SQL query and returns its rows.
	 * @param string $sql the query.
	 * @param array $parameters the values to bind, as for {@see execute()}.
	 * @return array[] the rows, each column name => value.
	 */
	public function queryAll(string $sql, array $parameters = []): array
	{
		return $this->createCommand($sql, $parameters)->query()->readAll();
	}

	/**
	 * @param string $sql the statement.
	 * @param array $parameters the values to bind.
	 * @return \Prado\Data\TDbCommand the command with its values bound.
	 */
	protected function createCommand(string $sql, array $parameters)
	{
		$command = $this->getDbConnection()->createCommand($sql);
		foreach ($parameters as $name => $value) {
			$command->bindValue(is_int($name) ? $name + 1 : $name, $value);
		}
		return $command;
	}
}
