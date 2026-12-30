<?php

declare(strict_types=1);

/**
 * TSchemaTable class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Migrations;

/**
 * TSchemaTable class.
 *
 * Collects the columns, keys, and indexes of a table for
 * {@see TSchemaBuilder::createTable()}.
 *
 * ```php
 * $schema->createTable('notes', function (TSchemaTable $table) {
 *     $table->id();
 *     $table->integer('author_id');
 *     $table->string('title', 120);
 *     $table->text('body')->nullable();
 *     $table->boolean('pinned')->default(false);
 *     $table->timestamps();
 *     $table->index('author_id');
 *     $table->foreign('author_id', 'authors', 'id', 'cascade');
 * });
 * ```
 *
 * | Method | Column |
 * |---|---|
 * | `id()` | an integer that the database numbers, as the primary key |
 * | `integer()`, `bigInteger()` | a whole number |
 * | `string($name, $length)` | text of up to `$length` characters, 255 by default |
 * | `text()` | text of any length |
 * | `boolean()` | true or false |
 * | `decimal($name, $precision, $scale)` | an exact number |
 * | `float()` | a double precision number |
 * | `date()`, `dateTime()` | a date, or a date and time |
 * | `binary()` | bytes |
 * | `timestamps()` | the nullable `dateTime` columns `created_at` and `updated_at` |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TSchemaTable
{
	/** @var TSchemaColumn[] */
	private array $_columns = [];
	/** @var string[] */
	private array $_primary = [];
	/** @var array<int, array{columns: string[], unique: bool, name: ?string}> */
	private array $_indexes = [];
	/** @var array<int, array{columns: string[], table: string, references: string[], onDelete: ?string, name: ?string}> */
	private array $_foreignKeys = [];

	/**
	 * @param string $name the table name.
	 */
	public function __construct(private readonly string $name)
	{
	}

	/**
	 * @return string the table name.
	 */
	public function getName(): string
	{
		return $this->name;
	}

	/**
	 * Adds a column.
	 * @param string $name the column name.
	 * @param string $type a type of {@see TSchemaBuilder::TYPES}.
	 * @param ?int $length the length of a `string` column, or the precision of a `decimal` column.
	 * @param ?int $scale the scale of a `decimal` column.
	 * @return TSchemaColumn the column, for its modifiers.
	 */
	public function column(string $name, string $type, ?int $length = null, ?int $scale = null): TSchemaColumn
	{
		return $this->_columns[] = new TSchemaColumn($name, $type, $length, $scale);
	}

	/**
	 * Adds an integer column that the database numbers, as the primary key.
	 * @param string $name the column name.
	 * @return TSchemaColumn the column.
	 */
	public function id(string $name = 'id'): TSchemaColumn
	{
		return $this->column($name, 'id')->primary();
	}

	/**
	 * Adds an `integer` column.
	 * @param string $name the column name.
	 * @return TSchemaColumn the column.
	 */
	public function integer(string $name): TSchemaColumn
	{
		return $this->column($name, 'integer');
	}

	/**
	 * Adds a `bigInteger` column.
	 * @param string $name the column name.
	 * @return TSchemaColumn the column.
	 */
	public function bigInteger(string $name): TSchemaColumn
	{
		return $this->column($name, 'bigInteger');
	}

	/**
	 * Adds a `string` column of at most `$length` characters.
	 * @param string $name the column name.
	 * @param int $length the most characters the column holds.
	 * @return TSchemaColumn the column.
	 */
	public function string(string $name, int $length = 255): TSchemaColumn
	{
		return $this->column($name, 'string', $length);
	}

	/**
	 * Adds a `text` column of unlimited length.
	 * @param string $name the column name.
	 * @return TSchemaColumn the column.
	 */
	public function text(string $name): TSchemaColumn
	{
		return $this->column($name, 'text');
	}

	/**
	 * Adds a `boolean` column.
	 * @param string $name the column name.
	 * @return TSchemaColumn the column.
	 */
	public function boolean(string $name): TSchemaColumn
	{
		return $this->column($name, 'boolean');
	}

	/**
	 * Adds a `decimal` column of `$precision` digits, `$scale` of them after the decimal point.
	 * @param string $name the column name.
	 * @param int $precision the number of digits.
	 * @param int $scale the number of digits after the decimal point.
	 * @return TSchemaColumn the column.
	 */
	public function decimal(string $name, int $precision = 10, int $scale = 2): TSchemaColumn
	{
		return $this->column($name, 'decimal', $precision, $scale);
	}

	/**
	 * Adds a `float` column of double precision.
	 * @param string $name the column name.
	 * @return TSchemaColumn the column.
	 */
	public function float(string $name): TSchemaColumn
	{
		return $this->column($name, 'float');
	}

	/**
	 * Adds a `date` column.
	 * @param string $name the column name.
	 * @return TSchemaColumn the column.
	 */
	public function date(string $name): TSchemaColumn
	{
		return $this->column($name, 'date');
	}

	/**
	 * Adds a `dateTime` column, a date with a time of day.
	 * @param string $name the column name.
	 * @return TSchemaColumn the column.
	 */
	public function dateTime(string $name): TSchemaColumn
	{
		return $this->column($name, 'dateTime');
	}

	/**
	 * Adds a `binary` column of unlimited length.
	 * @param string $name the column name.
	 * @return TSchemaColumn the column.
	 */
	public function binary(string $name): TSchemaColumn
	{
		return $this->column($name, 'binary');
	}

	/**
	 * Adds the nullable `dateTime` columns `created_at` and `updated_at`.
	 */
	public function timestamps(): void
	{
		$this->dateTime('created_at')->nullable();
		$this->dateTime('updated_at')->nullable();
	}

	/**
	 * Names the columns of the primary key. A column with
	 * {@see TSchemaColumn::primary()} joins them.
	 * @param string|string[] $columns the column names.
	 */
	public function primary(array|string $columns): void
	{
		$this->_primary = array_values((array) $columns);
	}

	/**
	 * Adds an index.
	 * @param string|string[] $columns the column names.
	 * @param ?string $name the index name; null derives it from the table and the columns.
	 */
	public function index(array|string $columns, ?string $name = null): void
	{
		$this->_indexes[] = ['columns' => array_values((array) $columns), 'unique' => false, 'name' => $name];
	}

	/**
	 * Adds a unique index.
	 * @param string|string[] $columns the column names.
	 * @param ?string $name the index name; null derives it from the table and the columns.
	 */
	public function unique(array|string $columns, ?string $name = null): void
	{
		$this->_indexes[] = ['columns' => array_values((array) $columns), 'unique' => true, 'name' => $name];
	}

	/**
	 * Adds a foreign key.
	 * @param string|string[] $columns the columns of this table.
	 * @param string $table the table they refer to.
	 * @param string|string[] $references the columns of that table.
	 * @param ?string $onDelete `cascade`, `set null`, `restrict`, or `no action`; null leaves it to the database.
	 * @param ?string $name the constraint name; null derives it from the table and the columns.
	 */
	public function foreign(array|string $columns, string $table, array|string $references = 'id', ?string $onDelete = null, ?string $name = null): void
	{
		$this->_foreignKeys[] = ['columns' => array_values((array) $columns), 'table' => $table, 'references' => array_values((array) $references), 'onDelete' => $onDelete, 'name' => $name];
	}

	/**
	 * @return TSchemaColumn[] the columns, in the order they were added.
	 */
	public function getColumns(): array
	{
		return $this->_columns;
	}

	/**
	 * @return string[] the columns of the primary key: those of {@see primary()}, then
	 *   the columns with {@see TSchemaColumn::primary()}.
	 */
	public function getPrimaryKey(): array
	{
		$columns = $this->_primary;
		foreach ($this->_columns as $column) {
			if ($column->getPrimary() && !in_array($column->getName(), $columns, true)) {
				$columns[] = $column->getName();
			}
		}
		return $columns;
	}

	/**
	 * @return array<int, array{columns: string[], unique: bool, name: ?string}> the indexes:
	 *   those of {@see index()} and {@see unique()}, then one for each column with {@see TSchemaColumn::unique()}.
	 */
	public function getIndexes(): array
	{
		$indexes = $this->_indexes;
		foreach ($this->_columns as $column) {
			if ($column->getUnique()) {
				$indexes[] = ['columns' => [$column->getName()], 'unique' => true, 'name' => null];
			}
		}
		return $indexes;
	}

	/**
	 * @return array<int, array{columns: string[], table: string, references: string[], onDelete: ?string, name: ?string}> the foreign keys.
	 */
	public function getForeignKeys(): array
	{
		return $this->_foreignKeys;
	}
}
