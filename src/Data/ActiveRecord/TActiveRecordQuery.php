<?php

declare(strict_types=1);

/**
 * TActiveRecordQuery class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\Relations\TActiveRecordRelationContext;
use Prado\Data\Common\Firebird\TFirebirdCommandBuilder;
use Prado\Data\Common\Oracle\TOracleCommandBuilder;
use Prado\Data\DataGateway\TSqlCriteria;
use Prado\Data\TDbConnection;

/**
 * TActiveRecordQuery class.
 *
 * A query over the table of one record class. The methods that add a condition, an
 * ordering, a limit, or a relation return the query, and {@see all()}, {@see one()},
 * {@see count()}, {@see exists()}, the aggregates, and {@see delete()} run it.
 *
 * ```php
 * $users = UserRecord::query()
 *     ->where('status', UserStatus::Active)
 *     ->where('age', '>=', 18)
 *     ->whereIn('level', [1, 2])
 *     ->orderBy('username')
 *     ->limit(20)
 *     ->with('orders')
 *     ->all();
 * ```
 *
 * A column is named by its property or by its column name. The query writes the
 * quoted column name into the SQL. Every value is bound as a
 * parameter. A value passes through the cast of its property, so an enum case, a
 * `DateTimeInterface`, or a value object compares in its database form.
 *
 * | Call | Condition |
 * |---|---|
 * | `where('age', 30)` | `age = 30` |
 * | `where('age', '>', 30)` | `age > 30`; operators `=`, `<>`, `!=`, `<`, `<=`, `>`, `>=`, `LIKE`, `NOT LIKE` |
 * | `where('age', null)` | `age IS NULL` |
 * | `where('age', '<>', null)` | `age IS NOT NULL` |
 * | `where(['age' => 30, 'level' => null])` | `age = 30 AND level IS NULL` |
 * | `where(fn ($q) => $q->where(...)->orWhere(...))` | the conditions of the function in parentheses |
 * | `whereIn('age', [30, 31])` | `age IN (30, 31)`; an empty list matches no row |
 * | `whereBetween('age', 30, 40)` | `age BETWEEN 30 AND 40` |
 * | `whereRaw('LENGTH(name) > ?', [3])` | the SQL text in parentheses |
 *
 * Each method has an `or` form. A condition joins the conditions before it as one
 * group: `where(a)->where(b)->orWhere(c)` is `(a AND b) OR c`.
 *
 * {@see join()} and {@see leftJoin()} join the table of a relation, whose columns
 * are named `relation.column`. {@see rows()} returns arrays, with {@see select()},
 * {@see selectAggregate()}, and {@see groupBy()} for grouped results. A query with a
 * join, a group, a select list, or {@see distinct()} builds its own SQL statement; any
 * other runs through the finder.
 *
 * {@see chunk()}, {@see each()}, and {@see stream()} read a large result in parts.
 * {@see update()}, {@see insert()}, and {@see delete()} write rows with SQL statements
 * and build no records. {@see lockForUpdate()} locks the rows a query reads.
 *
 * {@see toCriteria()} returns the query as a {@see TActiveRecordCriteria}, which every
 * finder method accepts. The query builds SQL, so it applies to the SQL drivers.
 *
 * @template T of TActiveRecord
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TActiveRecordQuery
{
	/**
	 * The number of values in one IN list. Oracle accepts at most 1000.
	 */
	public const IN_LIST_SIZE = 1000;

	/**
	 * The condition of an empty {@see whereNotIn()} list, which every row matches.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected const MATCH_ALL = '1=1';

	/**
	 * The condition of an empty {@see whereIn()} list, which no row matches.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected const MATCH_NONE = '1=0';

	/** The number of records whose relation one query of {@see withCount()} counts. */
	public const COUNT_KEY_SIZE = 500;

	/**
	 * The comparison operators {@see where()} accepts.
	 */
	public const OPERATORS = ['=', '<>', '!=', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE'];

	/**
	 * The aggregate functions {@see selectAggregate()} and {@see havingAggregate()} accept.
	 */
	public const AGGREGATES = ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'];

	/**
	 * Stands for the table name of the finder in the SQL the query keeps. A query
	 * that the finder runs writes its columns without the table name; a query with a
	 * join, a group, or a select list writes them with it.
	 */
	private const MAIN = "\x01";

	/** @var T the finder the query runs on. */
	private TActiveRecord $_finder;
	/** @var array<int, array{0: string, 1: string}> the conditions, each `AND` or `OR` with its SQL. */
	private array $_conditions = [];
	/** @var array<string, mixed> parameter name => value. */
	private array $_parameters = [];
	/** @var array<string, string> column name => `asc` or `desc`. */
	private array $_ordersBy = [];
	private ?int $_limit = null;
	private ?int $_offset = null;
	/** @var array<string, ?Closure> relation path => the function that refines its query. */
	private array $_with = [];
	/** @var array<string, ?Closure> relation name => function that refines its count query */
	private array $_withCount = [];
	private int $_parameterIndex = 0;
	/** @var array<string, array<string, string>> per record class, lower case column name => column name of its table. */
	private array $_columnNames = [];
	/** @var array<string, string> order key => the SQL of the ordered column. */
	private array $_orderSql = [];
	/** @var array<string, array{sql: string, finder: TActiveRecord}> lower case relation name => its JOIN clause and the finder of the related class. */
	private array $_joins = [];
	private bool $_distinct = false;
	private bool $_lock = false;
	private TActiveRecordDeletedRows $_deletedRows = TActiveRecordDeletedRows::Exclude;
	/** @var string[] the SQL of the GROUP BY columns. */
	private array $_groups = [];
	/** @var string[] the SQL of the HAVING conditions. */
	private array $_having = [];
	/** @var array<int, array{0: string, 1: string}> the select list of {@see rows()}: result key and SQL. */
	private array $_selects = [];

	/**
	 * The constructor is final: a subclass is created with this signature for a
	 * group of conditions and for the query of an eagerly loaded relation.
	 * @param T $finder the finder the query runs on. The query reads its table, its
	 *   column mapping, its casts, and its connection.
	 */
	final public function __construct(TActiveRecord $finder)
	{
		$this->_finder = $finder;
	}

	/**
	 * @return T the finder the query runs on.
	 */
	public function getRecordFinder(): TActiveRecord
	{
		return $this->_finder;
	}

	/**
	 * Adds a condition that joins the earlier conditions with AND.
	 * @param array<string, mixed>|Closure|string $column a column, an array of column => value
	 *   equalities, or a function that receives a query and adds a group of conditions to it.
	 * @param mixed $operator the operator, or the value of an equality when $value is not passed.
	 * @param mixed $value the value. Null compares with `IS NULL` or `IS NOT NULL`.
	 * @throws TActiveRecordException for an unknown column or operator.
	 * @return $this
	 */
	public function where(array|Closure|string $column, mixed $operator = null, mixed $value = null): static
	{
		return $this->addWhere('AND', $column, func_num_args() > 2 ? [$operator, $value] : [$operator], func_num_args());
	}

	/**
	 * Adds a condition that joins the earlier conditions with OR.
	 * @param array<string, mixed>|Closure|string $column a column, an array of column => value
	 *   equalities, or a function that receives a query and adds a group of conditions to it.
	 * @param mixed $operator the operator, or the value of an equality when $value is not passed.
	 * @param mixed $value the value.
	 * @throws TActiveRecordException for an unknown column or operator.
	 * @return $this
	 */
	public function orWhere(array|Closure|string $column, mixed $operator = null, mixed $value = null): static
	{
		return $this->addWhere('OR', $column, func_num_args() > 2 ? [$operator, $value] : [$operator], func_num_args());
	}

	/**
	 * Adds `column IN (values)`. An empty list matches no row. A list longer than
	 * {@see IN_LIST_SIZE} is written as several IN lists.
	 * @param string $column the column.
	 * @param iterable<mixed> $values the values.
	 * @return $this
	 */
	public function whereIn(string $column, iterable $values): static
	{
		return $this->addCondition('AND', $this->createInCondition($column, $values, false));
	}

	/**
	 * Adds `column IN (values)` with OR.
	 * @param string $column the column.
	 * @param iterable<mixed> $values the values.
	 * @return $this
	 */
	public function orWhereIn(string $column, iterable $values): static
	{
		return $this->addCondition('OR', $this->createInCondition($column, $values, false));
	}

	/**
	 * Adds `column NOT IN (values)`. An empty list matches every row. {@see update()},
	 * {@see delete()}, and {@see forceDelete()} refuse a query that only such lists make true.
	 * @param string $column the column.
	 * @param iterable<mixed> $values the values.
	 * @return $this
	 */
	public function whereNotIn(string $column, iterable $values): static
	{
		return $this->addCondition('AND', $this->createInCondition($column, $values, true));
	}

	/**
	 * Adds `column NOT IN (values)` with OR.
	 * @param string $column the column.
	 * @param iterable<mixed> $values the values.
	 * @return $this
	 */
	public function orWhereNotIn(string $column, iterable $values): static
	{
		return $this->addCondition('OR', $this->createInCondition($column, $values, true));
	}

	/**
	 * Adds `column IS NULL`.
	 * @param string $column the column.
	 * @return $this
	 */
	public function whereNull(string $column): static
	{
		return $this->addCondition('AND', $this->getColumnSql($column) . ' IS NULL');
	}

	/**
	 * Adds `column IS NULL` with OR.
	 * @param string $column the column.
	 * @return $this
	 */
	public function orWhereNull(string $column): static
	{
		return $this->addCondition('OR', $this->getColumnSql($column) . ' IS NULL');
	}

	/**
	 * Adds `column IS NOT NULL`.
	 * @param string $column the column.
	 * @return $this
	 */
	public function whereNotNull(string $column): static
	{
		return $this->addCondition('AND', $this->getColumnSql($column) . ' IS NOT NULL');
	}

	/**
	 * Adds `column IS NOT NULL` with OR.
	 * @param string $column the column.
	 * @return $this
	 */
	public function orWhereNotNull(string $column): static
	{
		return $this->addCondition('OR', $this->getColumnSql($column) . ' IS NOT NULL');
	}

	/**
	 * Adds `column BETWEEN low AND high`.
	 * @param string $column the column.
	 * @param mixed $low the lower bound.
	 * @param mixed $high the upper bound.
	 * @return $this
	 */
	public function whereBetween(string $column, mixed $low, mixed $high): static
	{
		return $this->addCondition('AND', $this->createBetweenCondition($column, $low, $high));
	}

	/**
	 * Adds `column BETWEEN low AND high` with OR.
	 * @param string $column the column.
	 * @param mixed $low the lower bound.
	 * @param mixed $high the upper bound.
	 * @return $this
	 */
	public function orWhereBetween(string $column, mixed $low, mixed $high): static
	{
		return $this->addCondition('OR', $this->createBetweenCondition($column, $low, $high));
	}

	/**
	 * Adds SQL text as a condition, in parentheses. The text is not checked or quoted.
	 *
	 * | Parameters | Placeholders in the SQL |
	 * |---|---|
	 * | a list, `[3, 'a']` | one `?` per value, in order |
	 * | named, `[':min' => 3]` | `:min` |
	 *
	 * A `?` inside quoted text is kept.
	 * @param string $sql the condition.
	 * @param array<int|string, mixed> $parameters the values of its placeholders.
	 * @throws TActiveRecordException when the number of `?` differs from the number of listed values.
	 * @return $this
	 */
	public function whereRaw(string $sql, array $parameters = []): static
	{
		return $this->addCondition('AND', $this->createRawCondition($sql, $parameters));
	}

	/**
	 * Adds SQL text as a condition with OR. See {@see whereRaw()}.
	 * @param string $sql the condition.
	 * @param array<int|string, mixed> $parameters the values of its placeholders.
	 * @return $this
	 */
	public function orWhereRaw(string $sql, array $parameters = []): static
	{
		return $this->addCondition('OR', $this->createRawCondition($sql, $parameters));
	}

	/**
	 * Adds an ordering. A column that is ordered again moves to the end of the order.
	 * @param array<string, string>|string $column a column, or an array of column => direction.
	 * @param string $direction `asc` or `desc`, without regard to case.
	 * @throws TActiveRecordException for an unknown column.
	 * @return $this
	 */
	public function orderBy(array|string $column, string $direction = 'asc'): static
	{
		foreach (is_array($column) ? $column : [$column => $direction] as $name => $dir) {
			$sql = $this->getColumnSql((string) $name);
			$name = $this->getOrderKey((string) $name);
			unset($this->_ordersBy[$name], $this->_orderSql[$name]);
			$this->_ordersBy[$name] = strtolower((string) $dir) === 'desc' ? 'desc' : 'asc';
			$this->_orderSql[$name] = $sql;
		}
		return $this;
	}

	/**
	 * @param ?int $limit the maximum number of rows; null for no limit.
	 * @return $this
	 */
	public function limit(?int $limit): static
	{
		$this->_limit = $limit;
		return $this;
	}

	/**
	 * @param ?int $offset the number of rows to skip; null for none.
	 * @return $this
	 */
	public function offset(?int $offset): static
	{
		$this->_offset = $offset;
		return $this;
	}

	/**
	 * Joins the table of a relation with an INNER JOIN on the keys of the relation and
	 * the condition it declares. The conditions and the ordering that follow name a
	 * column of the joined table as `relation.column`.
	 * ```php
	 * PlayerRecord::query()->join('team')->where('team.name', 'Reds')->orderBy('team.name')->all();
	 * TeamRecord::query()->join('players')->where('players.score', '>', 20)->distinct()->all();
	 * ```
	 * {@see all()} and {@see one()} return records of the query's class from the
	 * columns of its own table. A join to a relation of several records repeats a
	 * record once per match; {@see distinct()} returns it once. A `MANY_TO_MANY`
	 * relation joins its association table and the related table.
	 *
	 * A path joins each relation along it, and a column of its last table is named
	 * after the whole path:
	 * ```php
	 * PlayerRecord::query()->join('team.country')->where('team.country.name', 'Chile')->all();
	 * ```
	 * The SQL names each table without an alias, so a table joins once in a query.
	 * @param string $relation the relation name, or relation names delimited by dots:
	 *   a relation of the class, then a relation of each class it reaches.
	 * @throws TActiveRecordException when a class declares no such relation, the
	 *   relation refers to the table of the query's class (`ar_query_join_self`), or
	 *   the query already reads the table (`ar_query_join_table`).
	 * @return $this
	 */
	public function join(string $relation): static
	{
		return $this->addJoin($relation, 'INNER');
	}

	/**
	 * Joins the table of a relation with a LEFT JOIN, which keeps the records without a
	 * related row. See {@see join()}.
	 * @param string $relation the relation name.
	 * @return $this
	 */
	public function leftJoin(string $relation): static
	{
		return $this->addJoin($relation, 'LEFT');
	}

	/**
	 * Locks the rows that {@see all()}, {@see one()}, and {@see rows()} read until the
	 * transaction ends, so another transaction waits before it changes or locks them.
	 * Call it inside {@see TActiveRecord::transaction()}; a lock outside a transaction
	 * ends with the statement.
	 * ```php
	 * AccountRecord::transaction(function () use ($id, $amount) {
	 *     $account = AccountRecord::query()->where('id', $id)->lockForUpdate()->one();
	 *     $account->balance -= $amount;
	 *     $account->save();
	 * });
	 * ```
	 *
	 * | Driver | SQL |
	 * |---|---|
	 * | MySQL, PostgreSQL, Oracle | `FOR UPDATE` after the statement |
	 * | SQL Server | `WITH (UPDLOCK, ROWLOCK)` after the table name |
	 * | IBM DB2 | `WITH RS USE AND KEEP UPDATE LOCKS` after the statement |
	 * | Firebird | `WITH LOCK` after the statement |
	 * | SQLite | none; a write transaction locks the database |
	 *
	 * - The lock applies to the rows of the query's table. The queries of {@see with()} take no lock.
	 * - {@see count()}, {@see exists()}, the aggregates, {@see delete()}, and {@see toCriteria()} ignore the lock.
	 * - A join, a group, a select list, or `distinct()` with the lock throws `ar_query_lock_compound`.
	 * - Oracle takes no row limit with `FOR UPDATE`: `limit()` or `offset()` with the lock
	 *   throws `ar_query_lock_limit` there, and `one()` reads and locks every matching row.
	 * @param bool $lock true to lock the rows.
	 * @return $this
	 */
	public function lockForUpdate(bool $lock = true): static
	{
		$this->_lock = $lock;
		return $this;
	}

	/**
	 * @return bool true when the query locks the rows it reads ({@see lockForUpdate()}).
	 */
	public function getIsLockForUpdate(): bool
	{
		return $this->_lock;
	}

	/**
	 * Reads every row of a soft-deleting record class, the deleted ones included
	 * ({@see Attributes\TRecordDeletedAt}). A class that does not soft-delete ignores it.
	 * @return $this
	 */
	public function withDeleted(): static
	{
		$this->_deletedRows = TActiveRecordDeletedRows::Include;
		return $this;
	}

	/**
	 * Reads the deleted rows of a soft-deleting record class alone.
	 * @return $this
	 */
	public function onlyDeleted(): static
	{
		$this->_deletedRows = TActiveRecordDeletedRows::Only;
		return $this;
	}

	/**
	 * @return TActiveRecordDeletedRows the rows of a soft-deleting record class the query
	 *   reads: `Exclude` by default, `Include` after {@see withDeleted()}, `Only` after {@see onlyDeleted()}.
	 */
	public function getDeletedRows(): TActiveRecordDeletedRows
	{
		return $this->_deletedRows;
	}

	/**
	 * @return string the condition on the deleted-at column of the finder's table that
	 *   {@see getDeletedRows()} asks for, with {@see MAIN} before the column; empty when none applies.
	 */
	private function getDeletedRowsSql(): string
	{
		$finder = $this->getRecordFinder();
		if ($this->_deletedRows === TActiveRecordDeletedRows::Include || ($column = $finder->getRecordGateway()->getDeletedAtColumn($finder)) === null) {
			return '';
		}
		return self::MAIN . $this->getTableInfo()->getColumn($column)->getColumnName()
			. ($this->_deletedRows === TActiveRecordDeletedRows::Only ? ' IS NOT NULL' : ' IS NULL');
	}

	/**
	 * @return string the condition of the query with the one of {@see getDeletedRowsSql()}, as the query keeps it.
	 */
	private function getScopedConditionSql(): string
	{
		$condition = $this->getConditionSql();
		$scope = $this->getDeletedRowsSql();
		if ($scope === '') {
			return $condition;
		}
		return $condition === '' ? $scope : '(' . $condition . ') AND ' . $scope;
	}

	/**
	 * @param bool $distinct true to return each distinct row once.
	 * @return $this
	 */
	public function distinct(bool $distinct = true): static
	{
		$this->_distinct = $distinct;
		return $this;
	}

	/**
	 * Groups the rows by columns. A grouped query returns its result through
	 * {@see rows()}, {@see count()}, which counts the groups, and {@see exists()}.
	 * ```php
	 * $totals = PlayerRecord::query()
	 *     ->select('team_id')
	 *     ->selectAggregate('SUM', 'score', 'total')
	 *     ->groupBy('team_id')
	 *     ->havingAggregate('SUM', 'score', '>', 10)
	 *     ->rows();   // [['team_id' => 1, 'total' => 30], ...]
	 * ```
	 * @param string ...$columns the columns.
	 * @return $this
	 */
	public function groupBy(string ...$columns): static
	{
		foreach ($columns as $column) {
			$this->_groups[] = $this->getColumnSql($column);
		}
		return $this;
	}

	/**
	 * Adds columns to the select list of {@see rows()}. A row holds each value under the name passed here.
	 * @param string ...$columns the columns.
	 * @return $this
	 */
	public function select(string ...$columns): static
	{
		foreach ($columns as $column) {
			$this->_selects[] = [$column, $this->getColumnSql($column)];
		}
		return $this;
	}

	/**
	 * Adds an aggregate to the select list of {@see rows()}.
	 * @param string $function one of {@see AGGREGATES}, without regard to case.
	 * @param string $column the column; `*` with `COUNT` counts the rows.
	 * @param string $alias the key of the value in a row: letters, digits, and underscores.
	 * @throws TActiveRecordException for an unknown function, column, or an invalid alias.
	 * @return $this
	 */
	public function selectAggregate(string $function, string $column, string $alias): static
	{
		$this->_selects[] = [$this->getAlias($alias), $this->createAggregateSql($function, $column)];
		return $this;
	}

	/**
	 * Adds SQL text to the select list of {@see rows()}. The text is not checked or quoted.
	 * @param string $sql the expression.
	 * @param string $alias the key of the value in a row: letters, digits, and underscores.
	 * @return $this
	 */
	public function selectRaw(string $sql, string $alias): static
	{
		$this->_selects[] = [$this->getAlias($alias), '(' . $sql . ')'];
		return $this;
	}

	/**
	 * Adds a HAVING condition that compares an aggregate with a bound value. Several conditions join with AND.
	 * @param string $function one of {@see AGGREGATES}, without regard to case.
	 * @param string $column the column; `*` with `COUNT` counts the rows.
	 * @param string $operator one of `=`, `<>`, `!=`, `<`, `<=`, `>`, `>=`.
	 * @param mixed $value the value.
	 * @throws TActiveRecordException for an unknown function, column, or operator.
	 * @return $this
	 */
	public function havingAggregate(string $function, string $column, string $operator, mixed $value): static
	{
		$operator = trim($operator);
		if (!in_array($operator, ['=', '<>', '!=', '<', '<=', '>', '>='], true)) {
			throw new TActiveRecordException('ar_query_invalid_operator', $operator, '= <> != < <= > >=');
		}
		if ($column !== '*' && in_array(strtoupper(trim($function)), ['MIN', 'MAX'], true)) {
			// MIN and MAX return a value of the column, so the value passes through its cast.
			$value = $this->getDatabaseValue($column, $value);
		} elseif ($value instanceof BackedEnum) {
			$value = $value->value;
		} elseif ($value instanceof DateTimeInterface) {
			$value = $value->format('Y-m-d H:i:s');
		}
		$this->_having[] = $this->createAggregateSql($function, $column) . ' ' . ($operator === '!=' ? '<>' : $operator) . ' ' . $this->addParameter($value, true);
		return $this;
	}

	/**
	 * Adds SQL text as a HAVING condition, in parentheses. See {@see whereRaw()} for the parameters.
	 * @param string $sql the condition.
	 * @param array<int|string, mixed> $parameters the values of its placeholders.
	 * @return $this
	 */
	public function havingRaw(string $sql, array $parameters = []): static
	{
		if (($condition = $this->createRawCondition($sql, $parameters)) !== '') {
			$this->_having[] = $condition;
		}
		return $this;
	}

	/**
	 * @param string $relation the relation name.
	 * @param string $type `INNER` or `LEFT`.
	 * @return $this
	 */
	private function addJoin(string $relation, string $type): static
	{
		$finder = $this->getRecordFinder();
		$key = '';
		foreach (explode('.', $relation) as $name) {
			$name = trim($name);
			$definition = $finder->getRecordRelation($name);
			$context = new TActiveRecordRelationContext($finder, $definition[0] ?? $name, $definition[1] ?? null);
			$handler = $context->getRelationHandler();
			$key .= ($key === '' ? '' : '.') . strtolower((string) $context->getProperty());
			if (!isset($this->_joins[$key])) {
				[$sql, $condition, $parameters] = $handler->createJoin($type);
				$foreign = $context->getForeignRecordFinder();
				$tableInfo = $foreign->getRecordTableInfo();
				$table = $tableInfo->getTableFullName();
				if ($foreign->getDbConnection() !== $this->getRecordFinder()->getDbConnection()) {
					throw new TActiveRecordException('ar_query_join_connection', $key, $foreign::class, $this->getRecordFinder()::class);
				}
				// The SQL names each table without an alias, so a table joins once.
				if (in_array($table, [$this->getTableInfo()->getTableFullName(), ...array_column($this->_joins, 'table')], true)) {
					throw new TActiveRecordException('ar_query_join_table', $key, $table, $this->getRecordFinder()::class);
				}
				$on = $this->createRawCondition((string) $condition, $parameters);
				$sql .= $on === '' ? '' : ' AND ' . $on;
				if (($deleted = $foreign->getRecordGateway()->getDeletedAtColumn($foreign)) !== null) {
					// The rows a soft-deleting related class has deleted do not join.
					$sql .= ' AND ' . $table . '.' . $tableInfo->getColumn($deleted)->getColumnName() . ' IS NULL';
				}
				$this->_joins[$key] = ['sql' => $sql, 'finder' => $foreign, 'table' => $table];
			}
			$finder = $this->_joins[$key]['finder'];
		}
		return $this;
	}

	/**
	 * @param string $function an aggregate function name.
	 * @param string $column the column, or `*` with `COUNT`.
	 * @return string the SQL of the aggregate.
	 */
	private function createAggregateSql(string $function, string $column): string
	{
		$function = strtoupper(trim($function));
		if (!in_array($function, self::AGGREGATES, true)) {
			throw new TActiveRecordException('ar_query_invalid_aggregate', $function, implode(' ', self::AGGREGATES));
		}
		return $function . '(' . ($function === 'COUNT' && $column === '*' ? '*' : $this->getColumnSql($column)) . ')';
	}

	/**
	 * @param string $alias the alias of a select expression.
	 * @throws TActiveRecordException when it holds a character other than a letter, a digit, or an underscore.
	 * @return string the alias.
	 */
	private function getAlias(string $alias): string
	{
		if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias) !== 1) {
			throw new TActiveRecordException('ar_query_invalid_alias', $alias);
		}
		return $alias;
	}

	/**
	 * @return ?int the maximum number of rows; null for no limit.
	 */
	public function getLimit(): ?int
	{
		return $this->_limit;
	}

	/**
	 * @return ?int the number of rows to skip; null for none.
	 */
	public function getOffset(): ?int
	{
		return $this->_offset;
	}

	/**
	 * @return array<string, string> column name => `asc` or `desc`, in order. A column of
	 *   a joined relation is named `relation.column`.
	 */
	public function getOrdersBy(): array
	{
		return $this->_ordersBy;
	}

	/**
	 * @return array<string, ?Closure> relation path => the function that refines its query, or null.
	 */
	public function getWith(): array
	{
		return $this->_with;
	}

	/**
	 * @return array<string, ?Closure> relation name => the function that refines its
	 *   count query, or null, as {@see withCount()} collected them.
	 */
	public function getWithCount(): array
	{
		return $this->_withCount;
	}

	/**
	 * Names relations whose related rows {@see all()}, {@see one()}, {@see chunk()},
	 * and {@see each()} count for every record of their result. One query per relation
	 * counts for all the records, and {@see TActiveRecord::getRelationCount()} returns
	 * the number.
	 * ```php
	 * $teams = TeamRecord::query()->withCount('players')->all();
	 * $teams[0]->getRelationCount('players');   // 0 when the team has none
	 *
	 * TeamRecord::query()->withCount(['players' => fn ($q) => $q->where('players.active', true)]);
	 * ```
	 *
	 * | Rule | Detail |
	 * |---|---|
	 * | Counted rows | the rows the relation joins: its declared condition applies, and the deleted rows of a soft-deleting related class do not count |
	 * | Function | receives the count query, a query of this class with the relation joined; name a related column as `relation.column` |
	 * | Records | every record counts, also a deleted one that the query read |
	 * | Not counted | a relation to the table of this class, and a {@see Attributes\THasManyThrough} relation; both throw |
	 * @param array<int|string, Closure|string>|string ...$relations relation names, or arrays of them.
	 * @return $this
	 */
	public function withCount(array|string ...$relations): static
	{
		foreach ($relations as $relation) {
			foreach ((array) $relation as $name => $refine) {
				if ($refine instanceof Closure) {
					$this->_withCount[(string) $name] = $refine;
				} else {
					$this->_withCount[(string) $refine] ??= null;
				}
			}
		}
		return $this;
	}

	/**
	 * Names relations that {@see all()} and {@see one()} load for their result. Each
	 * relation loads with one query for the whole result.
	 *
	 * | Argument | Loads |
	 * |---|---|
	 * | `'orders'` | the `orders` relation |
	 * | `'orders.items'` | `orders`, then `items` of every order |
	 * | `['orders' => fn ($q) => $q->where('paid', true)->orderBy('placed')]` | the orders the function's query selects |
	 *
	 * The function receives a query of the related class that holds the condition the
	 * relation declares. Its limit and offset apply to the related rows of the whole
	 * result.
	 * @param array<int|string, Closure|string>|string ...$relations relation paths, or arrays of them.
	 * @return $this
	 */
	public function with(array|string ...$relations): static
	{
		foreach ($relations as $relation) {
			foreach ((array) $relation as $path => $refine) {
				if ($refine instanceof Closure) {
					$this->_with[(string) $path] = $refine;
				} else {
					$this->_with[(string) $refine] ??= null;
				}
			}
		}
		return $this;
	}

	/**
	 * Runs the query.
	 * @return T[] the matching records, with the relations of {@see with()} loaded.
	 */
	public function all(): array
	{
		if (count($this->_groups) > 0 || count($this->_selects) > 0) {
			throw new TActiveRecordException('ar_query_rows_only', $this->getRecordFinder()::class);
		}
		$finder = $this->getRecordFinder();
		if ($this->getIsCompound() || $this->_lock) {
			$records = $finder->populateRecords($this->runSql($this->createSelectSql($this->getRecordSelect(), $this->_distinct, true, true, $this->_lock)));
		} else {
			$records = $finder->findAll($this->toCriteria());
		}
		$this->loadRelations($records);
		return $records;
	}

	/**
	 * Runs the query and returns its rows as arrays, without building records.
	 *
	 * | Select list | Keys of a row |
	 * |---|---|
	 * | none | the property names of the columns the record class declares |
	 * | {@see select()} | the names as they were passed |
	 * | {@see selectAggregate()}, {@see selectRaw()} | the alias |
	 *
	 * A value is in its database form, as the driver returns it. No cast applies.
	 * @return array<int, array<string, mixed>> the rows.
	 */
	public function rows(): array
	{
		[$select, $keys] = $this->getRowSelect();
		$rows = [];
		foreach ($this->runSql($this->createSelectSql($select, $this->_distinct, true, true, $this->_lock)) as $row) {
			$values = [];
			foreach ($row as $name => $value) {
				$values[$keys[strtolower((string) $name)] ?? $name] = $value;
			}
			$rows[] = $values;
		}
		return $rows;
	}

	/**
	 * Runs the query and returns an object of a class for each row of {@see rows()}.
	 * ```php
	 * final class PlayerSummary
	 * {
	 *     public function __construct(public readonly string $name, public readonly int $score, public readonly ?string $team_name = null)
	 *     {
	 *     }
	 * }
	 *
	 * $list = PlayerRecord::query()->leftJoin('team')->select('name', 'score', 'team.name')->rowsInto(PlayerSummary::class);
	 * ```
	 *
	 * | Rule | Detail |
	 * |---|---|
	 * | Name | the key of the row value, with `_` for the dot of a joined column: `team.name` is `team_name` |
	 * | Class with constructor parameters | each value goes to the parameter of its name |
	 * | Class without | each value goes to the public property of its name |
	 * | Type `int`, `float`, `bool`, `string` | the driver's value is converted, as for a record property |
	 * | Type of a backed enum | the case of the value |
	 * | Type `DateTimeImmutable`, `DateTime`, `DateTimeInterface` | an object of the text, or of the Unix time when the value is an integer |
	 * | A value without a parameter or public property | `ar_query_projection_unknown` |
	 * | A required parameter without a value | `ar_query_projection_missing` |
	 * @template TObject of object
	 * @param class-string<TObject> $class the class of the objects.
	 * @return TObject[] one object per row.
	 */
	public function rowsInto(string $class): array
	{
		$reflection = new \ReflectionClass($class);
		$parameters = [];
		foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
			$parameters[$parameter->getName()] = $parameter;
		}
		$objects = [];
		foreach ($this->rows() as $row) {
			$values = [];
			foreach ($row as $key => $value) {
				$name = str_replace('.', '_', (string) $key);
				if (count($parameters) > 0) {
					if (!isset($parameters[$name])) {
						throw new TActiveRecordException('ar_query_projection_unknown', (string) $key, $class, $name);
					}
					$type = $parameters[$name]->getType();
				} else {
					if (!$reflection->hasProperty($name) || !$reflection->getProperty($name)->isPublic() || $reflection->getProperty($name)->isStatic()) {
						throw new TActiveRecordException('ar_query_projection_unknown', (string) $key, $class, $name);
					}
					$type = $reflection->getProperty($name)->getType();
				}
				$values[$name] = $this->convertProjectionValue($value, $type);
			}
			if (count($parameters) > 0) {
				foreach ($parameters as $name => $parameter) {
					if (!array_key_exists($name, $values) && !$parameter->isOptional()) {
						throw new TActiveRecordException('ar_query_projection_missing', $name, $class);
					}
				}
				$objects[] = $reflection->newInstanceArgs($values);
			} else {
				$object = $reflection->newInstance();
				foreach ($values as $name => $value) {
					$object->$name = $value;
				}
				$objects[] = $object;
			}
		}
		return $objects;
	}

	/**
	 * @param mixed $value a value of a row.
	 * @param ?\ReflectionType $type the declared type of the parameter or property that takes it.
	 * @return mixed the value in the declared type, or as it is when the type names no conversion.
	 */
	private function convertProjectionValue(mixed $value, ?\ReflectionType $type): mixed
	{
		if ($value === null || !$type instanceof \ReflectionNamedType) {
			return $value;
		}
		$name = $type->getName();
		if (in_array($name, ['int', 'float', 'bool', 'string'], true)) {
			return TActiveRecord::convertScalarValue($value, $name);
		}
		if (is_a($name, \BackedEnum::class, true) && is_scalar($value)) {
			$backing = (new \ReflectionEnum($name))->getBackingType();
			return $name::from(TActiveRecord::convertScalarValue($value, $backing instanceof \ReflectionNamedType ? $backing->getName() : 'string'));
		}
		if (is_a($name, \DateTimeInterface::class, true) && (is_string($value) || is_int($value))) {
			$class = $name === \DateTime::class ? \DateTime::class : \DateTimeImmutable::class;
			return is_int($value) ? (new $class())->setTimestamp($value) : new $class($value);
		}
		return $value;
	}

	/**
	 * Runs the query for its first row.
	 * @return ?T the first matching record, with the relations of {@see with()} loaded; null when none matches.
	 */
	public function one(): ?TActiveRecord
	{
		if ($this->getIsCompound() || $this->_lock) {
			$query = clone $this;
			// Oracle takes no row limit with FOR UPDATE.
			$query->limit($this->_lock && $this->getLockDialect() === 'oci' ? null : 1);
			return $query->all()[0] ?? null;
		}
		$record = $this->getRecordFinder()->find($this->toCriteria());
		if ($record !== null) {
			$this->loadRelations([$record]);
		}
		return $record;
	}

	/**
	 * Counts the matching rows. The ordering, the limit, and the offset do not apply.
	 * @return int the number of rows.
	 */
	public function count(): int
	{
		if ($this->getIsCompound()) {
			$grouped = count($this->_groups) > 0;
			$distinct = $this->_distinct && !$grouped;
			$inner = $this->createSelectSql($distinct ? $this->getRowSelect()[0] : '1 AS arc1', $distinct, false, false);
			$rows = $this->runSql('SELECT COUNT(*) AS arc1 FROM (' . $inner . ') arq');
			return (int) reset($rows[0]);
		}
		return (int) $this->getRecordFinder()->count($this->createConditionCriteria());
	}

	/**
	 * @return bool true when a row matches.
	 */
	public function exists(): bool
	{
		if ($this->getIsCompound()) {
			$query = clone $this;
			$query->limit(1)->offset(null);
			return count($query->runSql($query->createSelectSql('1 AS arc1', false, false, true))) > 0;
		}
		$criteria = $this->createConditionCriteria();
		$criteria->setLimit(1);
		$finder = $this->getRecordFinder();
		$row = $finder->getRecordGateway()->findRecordsByCriteria($finder, $criteria);
		return is_array($row) && count($row) > 0;
	}

	/**
	 * @param string $column the column.
	 * @return mixed the sum of the column over the matching rows, as the driver returns it; null when no row matches.
	 */
	public function sum(string $column): mixed
	{
		return $this->aggregate('SUM', $column);
	}

	/**
	 * @param string $column the column.
	 * @return mixed the average of the column over the matching rows, as the driver returns it; null when no row matches.
	 */
	public function avg(string $column): mixed
	{
		return $this->aggregate('AVG', $column);
	}

	/**
	 * @param string $column the column.
	 * @return mixed the smallest value of the column in the matching rows, in its database form; null when no row matches.
	 */
	public function min(string $column): mixed
	{
		return $this->aggregate('MIN', $column);
	}

	/**
	 * @param string $column the column.
	 * @return mixed the largest value of the column in the matching rows, in its database form; null when no row matches.
	 */
	public function max(string $column): mixed
	{
		return $this->aggregate('MAX', $column);
	}

	/**
	 * Deletes the matching rows with one statement. No OnDelete event is raised and
	 * no version column is checked. The ordering does not apply.
	 * @throws TActiveRecordException when the query has no condition, has a limit or an
	 *   offset, or has a join, a group, a select list, or `distinct()`.
	 * @return int the number of rows deleted.
	 */
	public function delete(): int
	{
		if ($this->getIsCompound()) {
			throw new TActiveRecordException('ar_query_compound', 'delete()', $this->getRecordFinder()::class);
		}
		if ($this->getLimit() !== null || $this->getOffset() !== null) {
			throw new TActiveRecordException('ar_query_delete_limit', $this->getRecordFinder()::class);
		}
		if ($this->getConstantCondition() === true) {
			throw new TActiveRecordException('ar_query_delete_unconditional', $this->getRecordFinder()::class);
		}
		return (int) $this->getRecordFinder()->deleteAll($this->createConditionCriteria());
	}

	/**
	 * Deletes the matching rows with one DELETE statement, also in a soft-deleting
	 * class, where {@see delete()} writes the deleted-at time. {@see withDeleted()}
	 * and {@see onlyDeleted()} state which rows of such a class match.
	 * ```php
	 * ArticleRecord::query()->onlyDeleted()->where('deleted', '<', $lastYear)->forceDelete();
	 * ```
	 * @throws TActiveRecordException when the query has no condition, has a limit or an
	 *   offset, or has a join, a group, a select list, or `distinct()`.
	 * @return int the number of rows deleted.
	 */
	public function forceDelete(): int
	{
		$finder = $this->getRecordFinder();
		if ($this->getIsCompound()) {
			throw new TActiveRecordException('ar_query_compound', 'forceDelete()', $finder::class);
		}
		if ($this->getLimit() !== null || $this->getOffset() !== null) {
			throw new TActiveRecordException('ar_query_delete_limit', $finder::class);
		}
		if ($this->getConstantCondition() === true) {
			throw new TActiveRecordException('ar_query_delete_unconditional', $finder::class);
		}
		$criteria = $this->createConditionCriteria();
		if (trim((string) $criteria->getCondition()) === '') {
			throw new TActiveRecordException('ar_delete_all_unconditional', $finder::class);
		}
		return (int) $finder->getRecordGateway()->forceDeleteRecordsByCriteria($finder, $criteria);
	}

	/**
	 * Updates the matching rows with one statement.
	 * ```php
	 * PlayerRecord::query()->where('team_id', 3)->update(['active' => false, 'rank' => Rank::Retired]);
	 * ```
	 * - A key is a property name or a column name. A value passes through the cast of its property; null writes `NULL`.
	 * - No record is built: no OnUpdate or OnSaved event is raised, no version column is checked or counted up, and records in memory keep their values.
	 * - The ordering does not apply.
	 * @param array<string, mixed> $values column => new value.
	 * @throws TActiveRecordException when the query has no condition (`ar_query_update_unconditional`),
	 *   has a limit or an offset (`ar_query_update_limit`), or has a join, a group, a select list, or `distinct()`.
	 * @return int the number of rows the driver reports as updated; 0 for an empty `$values`.
	 */
	public function update(array $values): int
	{
		$finder = $this->getRecordFinder();
		if ($this->getIsCompound()) {
			throw new TActiveRecordException('ar_query_compound', 'update()', $finder::class);
		}
		if ($this->getLimit() !== null || $this->getOffset() !== null) {
			throw new TActiveRecordException('ar_query_update_limit', $finder::class);
		}
		if ($this->getConditionSql() === '' || $this->getConstantCondition() === true) {
			throw new TActiveRecordException('ar_query_update_unconditional', $finder::class);
		}
		$condition = $this->compile($this->getScopedConditionSql(), false);
		if (count($values) === 0) {
			return 0;
		}
		$updated = $finder::getRecordDefinition()->getUpdatedAtProperty();
		if ($updated !== null && !$this->getIsColumnNamed($updated, array_map('strval', array_keys($values)))) {
			$values[$updated] = $finder->createRecordTimestamp($updated);
		}
		$updatedBy = $finder::getRecordDefinition()->getUpdatedByProperty();
		if ($updatedBy !== null && ($user = $finder->getRecordUserId()) !== null && !$this->getIsColumnNamed($updatedBy, array_map('strval', array_keys($values)))) {
			$values[$updatedBy] = $user;
		}
		$parameters = $this->getParameters();
		$sets = [];
		$index = 0;
		foreach ($values as $name => $value) {
			$value = $this->getDatabaseValue((string) $name, $value);
			if ($value === null) {
				$sets[] = $this->getWriteColumnSql((string) $name) . ' = NULL';
				continue;
			}
			$parameter = ':aru' . (++$index);
			$parameters[$parameter] = $value;
			$sets[] = $this->getWriteColumnSql((string) $name) . ' = ' . $parameter;
		}
		$sql = 'UPDATE ' . $this->getTableInfo()->getTableFullName() . ' SET ' . implode(', ', $sets) . ' WHERE ' . $condition;
		return $this->executeSql($sql, $parameters);
	}

	/**
	 * Inserts rows into the table of the query's class, inside one transaction. The
	 * conditions, the ordering, and the limit of the query do not apply.
	 * ```php
	 * PlayerRecord::query()->insert([
	 *     ['name' => 'Ann', 'team_id' => 1, 'rank' => Rank::Pro],
	 *     ['name' => 'Ben', 'team_id' => 1, 'rank' => Rank::Rookie],
	 * ]);
	 * ```
	 *
	 * | Driver | Statements |
	 * |---|---|
	 * | MySQL, PostgreSQL, SQLite, SQL Server | one INSERT with several rows, for up to 500 rows and 900 values each |
	 * | Oracle, Firebird, IBM DB2 | one INSERT per row |
	 *
	 * - A row is an array of property name or column name => value. Every row has the keys of the first row.
	 * - A value passes through the cast of its property; null writes `NULL`. A column that no row names takes its default.
	 * - No record is built: no OnInsert or OnSaved event is raised, no version column is set, and no generated key is returned.
	 * - A failed statement rolls back every row of the call. Inside an active transaction the call uses a savepoint.
	 * @param iterable<array<string, mixed>> $rows the rows.
	 * @throws TActiveRecordException when a row is empty or its keys differ from the first row (`ar_query_insert_columns`).
	 * @return int the number of rows the driver reports as inserted.
	 */
	public function insert(iterable $rows): int
	{
		$finder = $this->getRecordFinder();
		$names = null;
		$columns = [];
		$stamps = [];
		$uuids = [];
		$data = [];
		foreach ($rows as $row) {
			if ($names === null) {
				$names = array_map('strval', array_keys($row));
				foreach ($names as $name) {
					$columns[] = $this->getWriteColumnSql($name);
				}
				$definition = $finder::getRecordDefinition();
				foreach ([$definition->getCreatedAtProperty(), $definition->getUpdatedAtProperty()] as $property) {
					if ($property !== null && count($names) > 0 && !$this->getIsColumnNamed($property, $names)) {
						$stamps[$property] = $finder->createRecordTimestamp($property);
						$columns[] = $this->getWriteColumnSql($property);
					}
				}
				foreach ([$definition->getCreatedByProperty(), $definition->getUpdatedByProperty()] as $property) {
					if ($property !== null && count($names) > 0 && ($user = $finder->getRecordUserId()) !== null && !$this->getIsColumnNamed($property, $names)) {
						$stamps[$property] = $user;
						$columns[] = $this->getWriteColumnSql($property);
					}
				}
				foreach (array_keys($definition->getUuidProperties()) as $property) {
					if (count($names) > 0 && !$this->getIsColumnNamed($property, $names)) {
						$uuids[] = $property;
						$columns[] = $this->getWriteColumnSql($property);
					}
				}
			}
			if (count($row) === 0 || array_map('strval', array_keys($row)) !== $names) {
				throw new TActiveRecordException('ar_query_insert_columns', $finder::class, implode(', ', $names));
			}
			$values = [];
			foreach ($row + $stamps as $name => $value) {
				$values[] = $this->getDatabaseValue((string) $name, $value);
			}
			foreach ($uuids as $property) {
				$values[] = $finder->createRecordUuid($property);
			}
			$data[] = $values;
		}
		if (count($data) === 0) {
			return 0;
		}
		$driver = strtolower((string) $finder->getDbConnection()->getDriverName());
		$multiRow = in_array($driver, ['mysql', 'pgsql', 'sqlite', 'sqlsrv', 'mssql', 'dblib'], true);
		$size = $multiRow ? max(1, min(500, intdiv(900, count($columns)))) : 1;
		$head = 'INSERT INTO ' . $this->getTableInfo()->getTableFullName() . ' (' . implode(', ', $columns) . ') VALUES ';
		$connection = $finder->getDbConnection();
		if (!$connection instanceof TDbConnection) {
			throw new TActiveRecordException('ar_transaction_connection', $finder::class);
		}
		return $finder->getRecordGateway()->transaction($connection, function () use ($data, $size, $head) {
			$count = 0;
			foreach (array_chunk($data, $size) as $chunk) {
				$parameters = [];
				$tuples = [];
				foreach ($chunk as $values) {
					$items = [];
					foreach ($values as $value) {
						if ($value === null) {
							$items[] = 'NULL';
							continue;
						}
						$parameter = ':ari' . (count($parameters) + 1);
						$parameters[$parameter] = $value;
						$items[] = $parameter;
					}
					$tuples[] = '(' . implode(', ', $items) . ')';
				}
				$count += $this->executeSql($head . implode(', ', $tuples), $parameters);
			}
			return $count;
		});
	}

	/**
	 * Reads the matching records in groups, with one query per group, so a large
	 * result does not stay in memory at once.
	 * ```php
	 * foreach (PlayerRecord::query()->where('active', true)->with('team')->chunk(500) as $players) {
	 *     foreach ($players as $player) { ... }
	 * }
	 * ```
	 *
	 * | Query | Paging |
	 * |---|---|
	 * | no ordering, no offset, and a table with a single-column primary key | by key: each query reads the rows after the last key, in key order |
	 * | any other | by offset, in the ordering of the query, then in primary key order |
	 *
	 * - Paging by key is not affected by rows that the loop inserts, updates, or deletes. Paging by offset skips or repeats rows when the loop changes which rows match or their order.
	 * - {@see with()} loads the relations of each group. The records of a group share a result set for batch lazy loading.
	 * - {@see limit()} is the total number of records. {@see offset()} is where the first group starts.
	 * @param int $size the number of records per group, 1 or more.
	 * @throws TActiveRecordException when `$size` is less than 1 (`ar_query_chunk_size`), or the
	 *   query has no ordering and its table has no primary key (`ar_query_chunk_order`).
	 * @return \Generator<int, T[]> the groups; the last one can hold fewer records.
	 */
	public function chunk(int $size): \Generator
	{
		$finder = $this->getRecordFinder();
		if ($size < 1) {
			throw new TActiveRecordException('ar_query_chunk_size', $size);
		}
		$primary = array_values($this->getTableInfo()->getPrimaryKeys());
		$ordered = count($this->getOrdersBy()) > 0;
		if (!$ordered && count($primary) === 0) {
			throw new TActiveRecordException('ar_query_chunk_order', $finder::class);
		}
		$byKey = !$ordered && $this->getOffset() === null && count($primary) === 1;
		// The primary key ends the ordering, so rows that tie in it keep one order from query to query.
		$order = [];
		foreach ($primary as $column) {
			if (!array_key_exists($this->getColumnName((string) $column), $this->getOrdersBy())) {
				$order[] = (string) $column;
			}
		}
		return $this->readChunks($size, $byKey ? (string) $primary[0] : null, $order);
	}

	/**
	 * @param int $size the number of records per group.
	 * @param ?string $key the primary key column to page by; null to page by offset.
	 * @param string[] $order the columns to order by when the query has no ordering.
	 * @return \Generator<int, T[]> the groups.
	 */
	private function readChunks(int $size, ?string $key, array $order): \Generator
	{
		$remaining = $this->getLimit();
		$offset = $this->getOffset() ?? 0;
		$last = null;
		while ($remaining === null || $remaining > 0) {
			$query = clone $this;
			foreach ($order as $column) {
				$query->orderBy($column);
			}
			$take = $remaining === null ? $size : min($size, $remaining);
			$query->limit($take);
			if ($key === null) {
				$query->offset($offset > 0 ? $offset : null);
			} elseif ($last !== null) {
				$query->where($key, '>', $last);
			}
			$records = $query->all();
			$count = count($records);
			if ($count === 0) {
				return;
			}
			if ($key !== null) {
				$last = $records[$count - 1]->getColumnValue($this->getColumnName($key));
			}
			$offset += $count;
			if ($remaining !== null) {
				$remaining -= $count;
			}
			yield $records;
			if ($count < $take) {
				return;
			}
		}
	}

	/**
	 * Reads the matching records one at a time over the groups of {@see chunk()}.
	 * ```php
	 * foreach (PlayerRecord::query()->where('active', true)->each() as $player) { ... }
	 * ```
	 * @param int $size the number of records each query reads.
	 * @return \Generator<int, T> the records, with keys that count from 0.
	 */
	public function each(int $size = 100): \Generator
	{
		$chunks = $this->chunk($size);
		return (function () use ($chunks) {
			$index = 0;
			foreach ($chunks as $records) {
				foreach ($records as $record) {
					yield $index++ => $record;
				}
			}
		})();
	}

	/**
	 * Runs the query once and builds each record when the loop reaches its row, so
	 * the records are not held together.
	 * ```php
	 * foreach (LogRecord::query()->where('level', 'error')->orderBy('id')->stream() as $log) { ... }
	 * ```
	 * - The statement stays open during the loop. A driver that allows one open statement per connection runs no other query on it until the loop ends; {@see each()} has no such limit.
	 * - The MySQL driver buffers the result rows in the client unless `PDO::MYSQL_ATTR_USE_BUFFERED_QUERY` is false.
	 * - The records share no result set, so a lazy relation loads per record.
	 * @throws TActiveRecordException when the query names relations with {@see with()}
	 *   (`ar_query_stream_with`), or has a group or a select list.
	 * @return \Generator<int, T> the records.
	 */
	public function stream(): \Generator
	{
		$finder = $this->getRecordFinder();
		if (count($this->_groups) > 0 || count($this->_selects) > 0) {
			throw new TActiveRecordException('ar_query_rows_only', $finder::class);
		}
		if (count($this->getWith()) > 0) {
			throw new TActiveRecordException('ar_query_stream_with', $finder::class);
		}
		$sql = $this->createSelectSql($this->getRecordSelect(), $this->_distinct, true, true, $this->_lock);
		$gatewayCommand = $finder->getRecordGateway()->getCommand($finder);
		$builder = $gatewayCommand->getBuilder();
		$command = $builder->createCommand($sql);
		$builder->bindArrayValues($command, $this->getParameters());
		$gatewayCommand->onCreateCommand($command, new TActiveRecordCriteria());
		$reader = $gatewayCommand->onExecuteCommand($command, $command->query());
		return (function () use ($reader, $finder) {
			foreach ($reader as $row) {
				yield $finder->populateRecords([$row])[0];
			}
		})();
	}

	/**
	 * @throws TActiveRecordException when the query has a join, a group, a select list, or
	 *   `distinct()`, which a criteria does not hold.
	 * @return TActiveRecordCriteria the condition, parameters, ordering, limit, and offset of the query.
	 */
	public function toCriteria(): TActiveRecordCriteria
	{
		if ($this->getIsCompound()) {
			throw new TActiveRecordException('ar_query_compound', 'toCriteria()', $this->getRecordFinder()::class);
		}
		$criteria = $this->createConditionCriteria();
		foreach ($this->getOrdersBy() as $column => $direction) {
			$criteria->getOrdersBy()->add($column, $direction);
		}
		if ($this->getLimit() !== null) {
			$criteria->setLimit($this->getLimit());
		}
		if ($this->getOffset() !== null) {
			$criteria->setOffset($this->getOffset());
		}
		return $criteria;
	}

	/**
	 * @return string the SQL condition of the query; empty when it has none.
	 */
	public function getCondition(): string
	{
		return $this->compile($this->getConditionSql(), $this->getIsCompound());
	}

	/**
	 * @return string the condition as the query keeps it, with {@see MAIN} before each column of the finder's table.
	 */
	private function getConditionSql(): string
	{
		$sql = '';
		$lastOperator = null;
		foreach ($this->_conditions as [$operator, $condition]) {
			if ($sql === '') {
				$sql = $condition;
				continue;
			}
			if ($lastOperator !== null && $lastOperator !== $operator) {
				$sql = '(' . $sql . ')';
			}
			$sql .= ' ' . $operator . ' ' . $condition;
			$lastOperator = $operator;
		}
		return $sql;
	}

	/**
	 * Tells whether the conditions give the same result for every row. An empty list
	 * of {@see whereIn()} is false for every row, and one of {@see whereNotIn()} is true.
	 * The other conditions depend on the row. The conditions combine in the order
	 * they were added, as {@see getCondition()} writes them.
	 *
	 * | Earlier | Operator | Condition | Result |
	 * |---|---|---|---|
	 * | true | AND | true | true |
	 * | false | AND | any | false |
	 * | true | OR | any | true |
	 * | false | OR | false | false |
	 * | any other combination | | | null |
	 *
	 * @return ?bool true when every row matches, false when no row matches, null when
	 *   the result depends on the row or the query has no condition.
	 * @since 2.0.0 of prado-activerecord
	 */
	protected function getConstantCondition(): ?bool
	{
		$result = null;
		foreach ($this->_conditions as $index => [$operator, $condition]) {
			$value = $condition === self::MATCH_ALL ? true : ($condition === self::MATCH_NONE ? false : null);
			if ($index === 0) {
				$result = $value;
			} elseif ($operator === 'AND') {
				$result = ($result === false || $value === false) ? false : (($result === true && $value === true) ? true : null);
			} else {
				$result = ($result === true || $value === true) ? true : (($result === false && $value === false) ? false : null);
			}
		}
		return $result;
	}

	/**
	 * @return array<string, mixed> parameter name => bound value.
	 */
	public function getParameters(): array
	{
		return $this->_parameters;
	}

	/**
	 * @return TActiveRecordCriteria the condition and parameters of the query.
	 */
	protected function createConditionCriteria(): TActiveRecordCriteria
	{
		$criteria = new TActiveRecordCriteria();
		$criteria->setCondition($this->getCondition());
		$criteria->setDeletedRows($this->_deletedRows);
		foreach ($this->getParameters() as $name => $value) {
			$criteria->getParameters()->add($name, $value);
		}
		return $criteria;
	}

	/**
	 * Runs an aggregate function over one column of the matching rows.
	 * @param string $function the SQL function name.
	 * @param string $column the column.
	 * @return mixed the value the driver returns.
	 */
	protected function aggregate(string $function, string $column): mixed
	{
		if ($this->getIsCompound()) {
			if (count($this->_groups) > 0 || count($this->_selects) > 0) {
				throw new TActiveRecordException('ar_query_rows_only', $this->getRecordFinder()::class);
			}
			$select = $function . '(' . $this->getColumnSql($column) . ') AS arc1';
			$rows = $this->runSql($this->createSelectSql($select, false, false, false));
			return isset($rows[0]) ? reset($rows[0]) : null;
		}
		$criteria = $this->createConditionCriteria();
		$criteria->setSelect([$function . '(' . $this->compile($this->getColumnSql($column), false) . ')' => null]);
		$finder = $this->getRecordFinder();
		$row = $finder->getRecordGateway()->findRecordsByCriteria($finder, $criteria);
		return is_array($row) && count($row) > 0 ? reset($row) : null;
	}

	/**
	 * @param string $operator `AND` or `OR`.
	 * @param array<string, mixed>|Closure|string $column the first argument of {@see where()}.
	 * @param array<int, mixed> $args the arguments after it.
	 * @param int $count the number of arguments of the call.
	 * @return $this
	 */
	private function addWhere(string $operator, array|Closure|string $column, array $args, int $count): static
	{
		if ($column instanceof Closure) {
			return $this->addCondition($operator, $this->createGroupCondition($column));
		}
		if (is_array($column)) {
			$terms = [];
			foreach ($column as $name => $value) {
				$terms[] = $this->createComparison((string) $name, '=', $value);
			}
			if (count($terms) === 0) {
				return $this;
			}
			return $this->addCondition($operator, count($terms) === 1 ? $terms[0] : '(' . implode(' AND ', $terms) . ')');
		}
		if ($count > 2) {
			return $this->addCondition($operator, $this->createComparison($column, (string) $args[0], $args[1]));
		}
		return $this->addCondition($operator, $this->createComparison($column, '=', $args[0]));
	}

	/**
	 * @param string $operator `AND` or `OR`.
	 * @param string $condition the SQL of one condition; empty adds nothing.
	 * @return $this
	 */
	protected function addCondition(string $operator, string $condition): static
	{
		if ($condition !== '') {
			$this->_conditions[] = [$operator, $condition];
		}
		return $this;
	}

	/**
	 * @param string $column the column.
	 * @param string $operator one of {@see OPERATORS}, without regard to case.
	 * @param mixed $value the value.
	 * @return string the SQL of the comparison.
	 */
	protected function createComparison(string $column, string $operator, mixed $value): string
	{
		$operator = strtoupper(trim($operator));
		if (!in_array($operator, self::OPERATORS, true)) {
			throw new TActiveRecordException('ar_query_invalid_operator', $operator, implode(' ', self::OPERATORS));
		}
		$sql = $this->getColumnSql($column);
		if ($value === null) {
			if ($operator === '=') {
				return $sql . ' IS NULL';
			}
			if ($operator === '<>' || $operator === '!=') {
				return $sql . ' IS NOT NULL';
			}
		}
		if ($operator === '!=') {
			$operator = '<>';
		}
		return $sql . ' ' . $operator . ' ' . $this->addParameter($this->getDatabaseValue($column, $value));
	}

	/**
	 * @param string $column the column.
	 * @param iterable<mixed> $values the values.
	 * @param bool $not true for NOT IN.
	 * @return string the SQL of the condition.
	 */
	protected function createInCondition(string $column, iterable $values, bool $not): string
	{
		$sql = $this->getColumnSql($column);
		$names = [];
		foreach ($values as $value) {
			$names[] = $this->addParameter($this->getDatabaseValue($column, $value));
		}
		if (count($names) === 0) {
			return $not ? self::MATCH_ALL : self::MATCH_NONE;
		}
		$lists = [];
		foreach (array_chunk($names, self::IN_LIST_SIZE) as $chunk) {
			$lists[] = $sql . ($not ? ' NOT IN (' : ' IN (') . implode(', ', $chunk) . ')';
		}
		return count($lists) === 1 ? $lists[0] : '(' . implode($not ? ' AND ' : ' OR ', $lists) . ')';
	}

	/**
	 * @param string $column the column.
	 * @param mixed $low the lower bound.
	 * @param mixed $high the upper bound.
	 * @return string the SQL of the condition.
	 */
	protected function createBetweenCondition(string $column, mixed $low, mixed $high): string
	{
		$sql = $this->getColumnSql($column);
		$low = $this->addParameter($this->getDatabaseValue($column, $low));
		$high = $this->addParameter($this->getDatabaseValue($column, $high));
		return $sql . ' BETWEEN ' . $low . ' AND ' . $high;
	}

	/**
	 * Runs a function on a query of the same finder and returns the conditions it adds.
	 * @param Closure $group receives the query.
	 * @return string the conditions in parentheses; empty when the function adds none.
	 */
	protected function createGroupCondition(Closure $group): string
	{
		$query = new static($this->getRecordFinder());
		$query->_parameterIndex = $this->_parameterIndex;
		$query->_columnNames = $this->_columnNames;
		$query->_joins = $this->_joins;
		$group($query);
		$this->_parameterIndex = $query->_parameterIndex;
		if (($constant = $query->getConstantCondition()) !== null) {
			// The group is true or false for every row. Its parameters are not bound.
			return $constant ? self::MATCH_ALL : self::MATCH_NONE;
		}
		$this->_parameters = array_merge($this->_parameters, $query->_parameters);
		$condition = $query->getConditionSql();
		return $condition === '' ? '' : '(' . $condition . ')';
	}

	/**
	 * @param string $sql the SQL text.
	 * @param array<int|string, mixed> $parameters a list of values for `?`, or name => value.
	 * @return string the SQL in parentheses, each `?` replaced by a parameter name.
	 */
	protected function createRawCondition(string $sql, array $parameters): string
	{
		if (trim($sql) === '') {
			return '';
		}
		if (count($parameters) > 0 && array_is_list($parameters)) {
			$sql = $this->bindPositionalParameters($sql, $parameters);
		} elseif (count($parameters) > 0) {
			$sql = $this->bindNamedParameters($sql, $parameters);
		}
		return '(' . $sql . ')';
	}

	/**
	 * Replaces each `?` outside quoted text with a parameter name and binds the values.
	 * @param string $sql the SQL text.
	 * @param array<int, mixed> $values the values, in order.
	 * @return string the SQL with named parameters.
	 */
	/**
	 * Gives each named parameter of SQL text a name of the query's own, so the same
	 * name in two conditions, or in a condition a relation declares, binds two values.
	 * Text inside quotes and a `::` type cast are left as they are.
	 * @param string $sql the SQL text.
	 * @param array<string, mixed> $values parameter name, with or without the colon, => value.
	 * @return string the SQL text with the new names.
	 */
	private function bindNamedParameters(string $sql, array $values): string
	{
		$named = [];
		foreach ($values as $name => $value) {
			$name = (string) $name;
			$named[$name !== '' && $name[0] === ':' ? $name : ':' . $name] = $value;
		}
		$renamed = [];
		$sql = preg_replace_callback(
			'/\'[^\']*\'|"[^"]*"|`[^`]*`|(?<!:)(:[A-Za-z_][A-Za-z0-9_]*)/',
			function (array $match) use ($named, &$renamed) {
				$name = $match[1] ?? '';
				if ($name === '' || !array_key_exists($name, $named)) {
					return $match[0];
				}
				return $renamed[$name] ??= $this->addParameter($named[$name], true);
			},
			$sql
		);
		foreach ($named as $name => $value) {
			if (!isset($renamed[$name])) {
				// A name the text does not hold outside quotes is bound as it was given.
				$this->_parameters[$name] = $value;
			}
		}
		return (string) $sql;
	}

	private function bindPositionalParameters(string $sql, array $values): string
	{
		$result = '';
		$index = 0;
		$quote = null;
		for ($i = 0, $length = strlen($sql); $i < $length; $i++) {
			$char = $sql[$i];
			if ($quote !== null) {
				if ($char === $quote) {
					$quote = null;
				}
			} elseif ($char === "'" || $char === '"' || $char === '`') {
				$quote = $char;
			} elseif ($char === '?') {
				if (!array_key_exists($index, $values)) {
					throw new TActiveRecordException('ar_query_parameter_count', $sql, count($values));
				}
				$result .= $this->addParameter($values[$index++], true);
				continue;
			}
			$result .= $char;
		}
		if ($index !== count($values)) {
			throw new TActiveRecordException('ar_query_parameter_count', $sql, count($values));
		}
		return $result;
	}

	/**
	 * @param mixed $value the value to bind.
	 * @param bool $expression true when the value can stand beside an expression, as in
	 *   raw SQL or a HAVING condition. A float is then written as a numeric literal:
	 *   the drivers bind a float as text, and SQLite compares text with the number of
	 *   an expression as text.
	 * @return string the name of its parameter, or the literal.
	 */
	protected function addParameter(mixed $value, bool $expression = false): string
	{
		if ($expression && is_float($value) && is_finite($value)) {
			return var_export($value, true);
		}
		$name = ':arq' . (++$this->_parameterIndex);
		$this->_parameters[$name] = $value;
		return $name;
	}

	/**
	 * Converts a value to the form its column stores.
	 *
	 * | Value | Bound as |
	 * |---|---|
	 * | of a property with a cast | the result of the cast's `toDatabase()` |
	 * | a backed enum case | its value |
	 * | a `DateTimeInterface` | `Y-m-d H:i:s` text |
	 * | any other | the value |
	 * @param string $column the column.
	 * @param mixed $value the value.
	 * @return mixed the value to bind.
	 */
	protected function getDatabaseValue(string $column, mixed $value): mixed
	{
		if ($value === null) {
			return null;
		}
		[$finder, $columnName] = $this->resolveColumn($column);
		$definition = $finder::getRecordDefinition();
		$property = $definition->getColumnMapping()[strtolower($columnName)] ?? $column;
		$cast = $definition->getCasts()[$property] ?? null;
		if ($cast !== null) {
			$value = $cast->toDatabase($value);
		}
		if ($value instanceof BackedEnum) {
			return $value->value;
		}
		if ($value instanceof DateTimeInterface) {
			return $value->format('Y-m-d H:i:s');
		}
		return $value;
	}

	/**
	 * @param string $name a property name or a column name; `relation.name` for a column of a joined relation.
	 * @return string the quoted column name: after {@see MAIN} for a column of the
	 *   finder's table, and after the table name for a column of a joined table.
	 */
	protected function getColumnSql(string $name): string
	{
		[$finder, $columnName] = $this->resolveColumn($name);
		$tableInfo = $finder->getRecordTableInfo();
		$sql = $tableInfo->getColumn($columnName)->getColumnName();
		return $finder === $this->getRecordFinder() ? self::MAIN . $sql : $tableInfo->getTableFullName() . '.' . $sql;
	}

	/**
	 * Resolves a name to a column of the table. A property name resolves to the column
	 * that maps to it. Any other name resolves to the column of that name. Names match
	 * without regard to case.
	 * @param string $name a property name or a column name; `relation.name` for a column of a joined relation.
	 * @throws TActiveRecordException when the table has no such column, or the relation is not joined.
	 * @return string the column name as the table metadata holds it.
	 */
	protected function getColumnName(string $name): string
	{
		return $this->resolveColumn($name)[1];
	}

	/**
	 * @param string $name a column argument.
	 * @return string the key of the column in {@see getOrdersBy()}: the column name,
	 *   after the lower case relation name and a dot for a joined relation.
	 */
	private function getOrderKey(string $name): string
	{
		$columnName = $this->getColumnName($name);
		$dot = strrpos($name, '.');
		return $dot === false ? $columnName : strtolower(substr($name, 0, $dot)) . '.' . $columnName;
	}

	/**
	 * @param string $name a property name or a column name; `relation.name` for a column of a joined relation.
	 * @throws TActiveRecordException when the table has no such column, or the relation is not joined.
	 * @return array{0: TActiveRecord, 1: string} the finder of the column's record class and
	 *   the column name as its table metadata holds it.
	 */
	protected function resolveColumn(string $name): array
	{
		$finder = $this->getRecordFinder();
		$column = $name;
		if (($dot = strrpos($name, '.')) !== false) {
			$relation = strtolower(substr($name, 0, $dot));
			if (!isset($this->_joins[$relation])) {
				throw new TActiveRecordException('ar_query_unknown_join', $name, substr($name, 0, $dot), $finder::class);
			}
			$finder = $this->_joins[$relation]['finder'];
			$column = substr($name, $dot + 1);
		}
		$class = $finder::class;
		if (!isset($this->_columnNames[$class])) {
			$this->_columnNames[$class] = [];
			foreach ($finder->getRecordTableInfo()->getColumns() as $columnName => $info) {
				$this->_columnNames[$class][strtolower((string) $columnName)] = (string) $columnName;
			}
		}
		$names = $this->_columnNames[$class];
		$lower = strtolower($column);
		foreach ($finder::getRecordDefinition()->getColumnMapping() as $columnName => $property) {
			if (strtolower($property) === $lower && isset($names[$columnName])) {
				return [$finder, $names[$columnName]];
			}
		}
		if (isset($names[$lower])) {
			return [$finder, $names[$lower]];
		}
		throw new TActiveRecordException('ar_query_unknown_column', $name, $finder::class, $finder->getRecordTableInfo()->getTableFullName());
	}

	/**
	 * @return bool true when the query has a join, a group, a having condition, a select
	 *   list, or `distinct()`. Such a query builds its own SQL; any other runs through the finder.
	 */
	protected function getIsCompound(): bool
	{
		return $this->_distinct
			|| count($this->_joins) > 0
			|| count($this->_groups) > 0
			|| count($this->_having) > 0
			|| count($this->_selects) > 0;
	}

	/**
	 * @param string $sql SQL the query keeps.
	 * @param bool $qualified true to write the table name before each column of the finder's table.
	 * @return string the SQL to run.
	 */
	private function compile(string $sql, bool $qualified): string
	{
		return str_replace(self::MAIN, $qualified ? $this->getTableInfo()->getTableFullName() . '.' : '', $sql);
	}

	/**
	 * @return array<string, string> property name => column SQL of the table columns the record class declares, in table order.
	 */
	private function getDeclaredColumns(): array
	{
		$finder = $this->getRecordFinder();
		$mapping = $finder::getRecordDefinition()->getColumnMapping();
		$columns = [];
		foreach ($this->getTableInfo()->getColumns() as $name => $column) {
			if ($finder->hasRecordColumn((string) $name)) {
				$columns[$mapping[strtolower((string) $name)] ?? (string) $name] = self::MAIN . $column->getColumnName();
			}
		}
		return $columns;
	}

	/**
	 * @return array{0: string, 1: array<string, string>} the select list of {@see rows()},
	 *   each item under an alias, and alias => key of the value in a row.
	 */
	private function getRowSelect(): array
	{
		$selects = $this->_selects;
		if (count($selects) === 0) {
			foreach ($this->getDeclaredColumns() as $property => $sql) {
				$selects[] = [$property, $sql];
			}
		}
		$items = [];
		$keys = [];
		foreach ($selects as $i => [$key, $sql]) {
			$alias = 'arc' . ($i + 1);
			$items[] = $sql . ' AS ' . $alias;
			$keys[$alias] = $key;
		}
		return [implode(', ', $items), $keys];
	}

	/**
	 * @return string the select list that builds records: the declared columns of the
	 *   finder's table, or every column of it when the class declares none.
	 */
	private function getRecordSelect(): string
	{
		$columns = $this->getDeclaredColumns();
		return count($columns) > 0 ? implode(', ', $columns) : self::MAIN . '*';
	}

	/**
	 * Builds the SELECT statement of a query with a join, a group, or a select list.
	 * @param string $select the select list.
	 * @param bool $distinct true for SELECT DISTINCT.
	 * @param bool $ordered true to apply the ordering.
	 * @param bool $limited true to apply the limit and the offset.
	 * @param bool $locked true to lock the rows ({@see lockForUpdate()}).
	 * @throws TActiveRecordException when a locked query is compound, or has a limit on Oracle.
	 * @return string the SQL.
	 */
	private function createSelectSql(string $select, bool $distinct, bool $ordered, bool $limited, bool $locked = false): string
	{
		$sql = ' FROM ' . $this->getTableInfo()->getTableFullName();
		$lock = '';
		if ($locked) {
			if ($this->getIsCompound()) {
				throw new TActiveRecordException('ar_query_lock_compound', $this->getRecordFinder()::class);
			}
			$dialect = $this->getLockDialect();
			if ($dialect === 'oci' && $limited && ($this->getLimit() !== null || $this->getOffset() !== null)) {
				throw new TActiveRecordException('ar_query_lock_limit', $this->getRecordFinder()::class);
			}
			if ($dialect === 'sqlsrv') {
				$sql .= ' WITH (UPDLOCK, ROWLOCK)';
			}
			$lock = match ($dialect) {
				'sqlsrv', 'sqlite' => '',
				'ibm' => ' WITH RS USE AND KEEP UPDATE LOCKS',
				'firebird' => ' WITH LOCK',
				default => ' FOR UPDATE',
			};
		}
		foreach ($this->_joins as $join) {
			$sql .= ' ' . $join['sql'];
		}
		if (($condition = $this->getScopedConditionSql()) !== '') {
			$sql .= ' WHERE ' . $condition;
		}
		if (count($this->_groups) > 0) {
			$sql .= ' GROUP BY ' . implode(', ', $this->_groups);
		}
		if (count($this->_having) > 0) {
			$sql .= ' HAVING ' . implode(' AND ', $this->_having);
		}
		if ($ordered && count($this->_orderSql) > 0) {
			$orders = [];
			foreach ($this->_orderSql as $key => $column) {
				$orders[] = $column . ' ' . strtoupper($this->_ordersBy[$key]);
			}
			$sql .= ' ORDER BY ' . implode(', ', $orders);
		}
		$sql = $this->compile($select . $sql, true);
		$head = $distinct ? 'SELECT DISTINCT ' : 'SELECT ';
		$limit = $limited ? $this->getLimit() : null;
		$offset = $limited ? $this->getOffset() : null;
		if ($limit === null && $offset === null) {
			return $head . $sql . $lock;
		}
		$builder = $this->getRecordFinder()->getRecordGateway()->getCommand($this->getRecordFinder())->getBuilder();
		if ($builder instanceof TFirebirdCommandBuilder) {
			// FIRST and SKIP stand before DISTINCT.
			$window = ($limit !== null ? 'FIRST ' . $limit . ' ' : '') . ($offset !== null ? 'SKIP ' . $offset . ' ' : '');
			return 'SELECT ' . $window . ($distinct ? 'DISTINCT ' : '') . $sql . $lock;
		}
		if ($builder instanceof TOracleCommandBuilder) {
			// The Oracle builder rewrites the statement over the table alone, without its joins.
			return $head . $sql . ($offset !== null ? ' OFFSET ' . $offset . ' ROWS' : '')
				. ($limit !== null ? ' FETCH NEXT ' . $limit . ' ROWS ONLY' : '');
		}
		return $builder->applyLimitOffset($head . $sql, $limit ?? -1, $offset ?? -1) . $lock;
	}

	/**
	 * @return string the driver family that decides the lock clause: `sqlsrv`, `sqlite`,
	 *   `ibm`, `firebird`, `oci`, or an empty string for `FOR UPDATE`.
	 */
	protected function getLockDialect(): string
	{
		$driver = strtolower((string) $this->getRecordFinder()->getDbConnection()->getDriverName());
		return match ($driver) {
			'sqlsrv', 'mssql', 'dblib' => 'sqlsrv',
			'sqlite', 'ibm', 'firebird', 'oci' => $driver,
			default => '',
		};
	}

	/**
	 * Runs SQL with the parameters of the query on the finder's connection. The
	 * gateway raises OnCreateCommand and OnExecuteCommand for it.
	 * @param string $sql the statement.
	 * @return array<int, array<string, mixed>> the rows.
	 */
	private function runSql(string $sql): array
	{
		$finder = $this->getRecordFinder();
		$gatewayCommand = $finder->getRecordGateway()->getCommand($finder);
		$builder = $gatewayCommand->getBuilder();
		$command = $builder->createCommand($sql);
		$builder->bindArrayValues($command, $this->getParameters());
		$gatewayCommand->onCreateCommand($command, new TActiveRecordCriteria());
		$rows = [];
		foreach ($gatewayCommand->onExecuteCommand($command, $command->query()) as $row) {
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * Runs a statement that writes rows on the finder's connection. The gateway
	 * raises OnCreateCommand for it.
	 * @param string $sql the statement.
	 * @param array<string, mixed> $parameters parameter name => bound value.
	 * @return int the number of rows the driver reports.
	 */
	private function executeSql(string $sql, array $parameters): int
	{
		$finder = $this->getRecordFinder();
		$gatewayCommand = $finder->getRecordGateway()->getCommand($finder);
		$builder = $gatewayCommand->getBuilder();
		$command = $builder->createCommand($sql);
		$builder->bindArrayValues($command, $parameters);
		$gatewayCommand->onCreateCommand($command, new TActiveRecordCriteria());
		return (int) $command->execute();
	}

	/**
	 * @param string $property a property name.
	 * @param string[] $names property names or column names.
	 * @return bool true when one of the names resolves to the column of the property.
	 */
	private function getIsColumnNamed(string $property, array $names): bool
	{
		$column = $this->getColumnName($property);
		foreach ($names as $name) {
			if (!str_contains($name, '.') && $this->getColumnName($name) === $column) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $name a property name or a column name of the finder's table.
	 * @return string the quoted column name, without the table name.
	 */
	private function getWriteColumnSql(string $name): string
	{
		if (str_contains($name, '.')) {
			throw new TActiveRecordException('ar_query_unknown_column', $name, $this->getRecordFinder()::class, $this->getTableInfo()->getTableFullName());
		}
		return $this->getTableInfo()->getColumn($this->getColumnName($name))->getColumnName();
	}

	/**
	 * @return \Prado\Data\Common\IDataTableInfo the metadata of the finder's table.
	 */
	protected function getTableInfo()
	{
		return $this->getRecordFinder()->getRecordTableInfo();
	}

	/**
	 * Loads the relations of {@see with()} into records. Paths that share their first
	 * relations load each of those once.
	 * @param TActiveRecord[] $records the records of this query's class.
	 */
	protected function loadRelations(array $records): void
	{
		$tree = [];
		foreach ($this->getWith() as $path => $refine) {
			$tree = $this->addRelationPath($tree, array_map('trim', explode('.', (string) $path)), $refine);
		}
		$this->loadRelationTree($this->getRecordFinder(), $records, $tree);
		$this->loadRelationCounts($records);
	}

	/**
	 * Counts the relations of {@see withCount()} for records, with one query per
	 * relation and 500 records.
	 * @param TActiveRecord[] $records the records of this query's class.
	 * @throws TActiveRecordException when the table has no primary key (`ar_query_count_key`).
	 */
	protected function loadRelationCounts(array $records): void
	{
		if (count($this->_withCount) === 0 || count($records) === 0) {
			return;
		}
		$finder = $this->getRecordFinder();
		$primary = array_map('strval', array_values($this->getTableInfo()->getPrimaryKeys()));
		if (count($primary) === 0) {
			throw new TActiveRecordException('ar_query_count_key', $finder::class);
		}
		$hash = fn (array $values) => serialize(array_map('strval', $values));
		foreach ($this->_withCount as $name => $refine) {
			$counts = [];
			foreach (array_chunk($records, self::COUNT_KEY_SIZE) as $chunk) {
				$keys = [];
				foreach ($chunk as $record) {
					$values = array_map(fn ($column) => $record->getColumnValue($this->getColumnName($column)), $primary);
					if (!in_array(null, $values, true)) {
						$keys[$hash($values)] = $values;
					}
				}
				if (count($keys) === 0) {
					continue;
				}
				$query = new static($finder);
				$query->withDeleted()->join($name)->select(...$primary)->groupBy(...$primary)->selectAggregate('COUNT', '*', 'arcount');
				if (count($primary) === 1) {
					$query->whereIn($primary[0], array_column($keys, 0));
				} else {
					$query->where(function (self $group) use ($keys, $primary) {
						foreach ($keys as $values) {
							$group->orWhere(array_combine($primary, $values));
						}
					});
				}
				if ($refine !== null) {
					$refine($query);
				}
				foreach ($query->rows() as $row) {
					$count = $row['arcount'];
					unset($row['arcount']);
					$counts[$hash(array_values($row))] = (int) $count;
				}
			}
			foreach ($records as $record) {
				$values = array_map(fn ($column) => $record->getColumnValue($this->getColumnName($column)), $primary);
				$record->setRelationCount($name, $counts[$hash($values)] ?? 0);
			}
		}
	}

	/**
	 * Adds one path of {@see with()} to the tree of relations to load.
	 * @param array<string, array{name: string, refine: ?Closure, children: array}> $tree the relations by lower case name.
	 * @param string[] $names the relation names of the path that remain.
	 * @param ?Closure $refine the function that refines the query of the last relation.
	 * @return array<string, array{name: string, refine: ?Closure, children: array}> the tree with the path.
	 */
	private function addRelationPath(array $tree, array $names, ?Closure $refine): array
	{
		$name = (string) array_shift($names);
		$key = strtolower($name);
		$node = $tree[$key] ?? ['name' => $name, 'refine' => null, 'children' => []];
		if (count($names) === 0) {
			$node['refine'] = $refine ?? $node['refine'];
		} else {
			$node['children'] = $this->addRelationPath($node['children'], $names, $refine);
		}
		$tree[$key] = $node;
		return $tree;
	}

	/**
	 * Loads relations into records and continues with the relations below each on the
	 * related records.
	 * @param TActiveRecord $finder the finder of the records' class.
	 * @param TActiveRecord[] $records the records.
	 * @param array<string, array{name: string, refine: ?Closure, children: array}> $tree the relations by lower case name.
	 * @throws TActiveRecordException when the class declares no such relation.
	 */
	private function loadRelationTree(TActiveRecord $finder, array $records, array $tree): void
	{
		foreach ($tree as $node) {
			$name = $node['name'];
			$definition = $finder->getRecordRelation($name);
			$context = new TActiveRecordRelationContext($finder, $definition[0] ?? $name, $definition[1] ?? null);
			$criteria = null;
			if ($definition !== null && $node['refine'] !== null && $context->getRelationType() === TActiveRecord::HAS_MANY_THROUGH) {
				throw new TActiveRecordException('ar_relation_through_query', $name, $finder::class);
			}
			if ($definition !== null && $context->getRelationType() === TActiveRecord::MORPH_TO && ($node['refine'] !== null || count($node['children']) > 0)) {
				throw new TActiveRecordException('ar_relation_morph_query', $name, $finder::class);
			}
			if ($definition !== null && $node['refine'] !== null) {
				$query = new static($context->getForeignRecordFinder());
				// The declared condition is parsed first: it can end with ORDER BY or LIMIT.
				$declared = new TSqlCriteria((string) $context->getCondition(), (array) $context->getParameters());
				$query->whereRaw((string) $declared->getCondition(), $declared->getParameters()->toArray());
				foreach ($declared->getOrdersBy() as $column => $direction) {
					$query->orderBy((string) $column, (string) $direction);
				}
				if ($declared->getLimit() !== null && $declared->getLimit() >= 0) {
					$query->limit((int) $declared->getLimit());
				}
				if ($declared->getOffset() !== null && $declared->getOffset() >= 0) {
					$query->offset((int) $declared->getOffset());
				}
				($node['refine'])($query);
				// A MANY_TO_MANY load joins the association table, so its columns carry the table name.
				$criteria = $query->createRelationCriteria($context->getRelationType() === TActiveRecord::MANY_TO_MANY);
			}
			$handler = $context->getRelationHandler($criteria);
			if (count($records) === 0) {
				continue;
			}
			$handler->fetchResultsInto($records);
			if (count($node['children']) === 0) {
				continue;
			}
			$property = $context->getProperty();
			$related = [];
			foreach ($records as $record) {
				$value = $record->$property;
				foreach ($value instanceof TActiveRecord ? [$value] : (is_iterable($value) ? $value : []) as $child) {
					if ($child instanceof TActiveRecord) {
						$related[spl_object_id($child)] = $child;
					}
				}
			}
			$this->loadRelationTree($context->getForeignRecordFinder(), array_values($related), $node['children']);
		}
	}

	/**
	 * @param bool $qualified true to write the table name before each column of the condition.
	 * @return TActiveRecordCriteria the criteria a relation handler loads with.
	 */
	private function createRelationCriteria(bool $qualified): TActiveRecordCriteria
	{
		$criteria = $this->toCriteria();
		if ($qualified) {
			$criteria->setCondition($this->compile($this->getConditionSql(), true));
		}
		return $criteria;
	}
}
