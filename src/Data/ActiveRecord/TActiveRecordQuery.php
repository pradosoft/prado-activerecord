<?php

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
use Prado\Data\DataGateway\TSqlCriteria;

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
	 * The comparison operators {@see where()} accepts.
	 */
	public const OPERATORS = ['=', '<>', '!=', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE'];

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
	private int $_parameterIndex = 0;
	/** @var ?array<string, string> lower case column name => column name of the table. */
	private ?array $_columnNames = null;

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
	 * Adds `column NOT IN (values)`. An empty list matches every row.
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
			$name = $this->getColumnName($name);
			unset($this->_ordersBy[$name]);
			$this->_ordersBy[$name] = strtolower((string) $dir) === 'desc' ? 'desc' : 'asc';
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
	 * @return array<string, string> column name => `asc` or `desc`, in order.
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
		$records = $this->getRecordFinder()->findAll($this->toCriteria());
		$this->loadRelations($records);
		return $records;
	}

	/**
	 * Runs the query for its first row.
	 * @return ?T the first matching record, with the relations of {@see with()} loaded; null when none matches.
	 */
	public function one(): ?TActiveRecord
	{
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
		return (int) $this->getRecordFinder()->count($this->createConditionCriteria());
	}

	/**
	 * @return bool true when a row matches.
	 */
	public function exists(): bool
	{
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
	 * @throws TActiveRecordException when the query has no condition, or has a limit or an offset.
	 * @return int the number of rows deleted.
	 */
	public function delete(): int
	{
		if ($this->getLimit() !== null || $this->getOffset() !== null) {
			throw new TActiveRecordException('ar_query_delete_limit', $this->getRecordFinder()::class);
		}
		return (int) $this->getRecordFinder()->deleteAll($this->createConditionCriteria());
	}

	/**
	 * @return TActiveRecordCriteria the condition, parameters, ordering, limit, and offset of the query.
	 */
	public function toCriteria(): TActiveRecordCriteria
	{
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
		$criteria = $this->createConditionCriteria();
		$criteria->setSelect([$function . '(' . $this->getColumnSql($column) . ')' => null]);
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
			return $not ? '1=1' : '1=0';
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
		$group($query);
		$this->_parameterIndex = $query->_parameterIndex;
		$this->_parameters = array_merge($this->_parameters, $query->_parameters);
		$condition = $query->getCondition();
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
		} else {
			foreach ($parameters as $name => $value) {
				$name = (string) $name;
				$this->_parameters[$name[0] === ':' ? $name : ':' . $name] = $value;
			}
		}
		return '(' . $sql . ')';
	}

	/**
	 * Replaces each `?` outside quoted text with a parameter name and binds the values.
	 * @param string $sql the SQL text.
	 * @param array<int, mixed> $values the values, in order.
	 * @return string the SQL with named parameters.
	 */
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
				$result .= $this->addParameter($values[$index++]);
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
	 * @return string the name of its parameter.
	 */
	protected function addParameter(mixed $value): string
	{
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
		$finder = $this->getRecordFinder();
		$definition = $finder::getRecordDefinition();
		$property = $definition->getColumnMapping()[strtolower($this->getColumnName($column))] ?? $column;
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
	 * @param string $name a property name or a column name.
	 * @return string the quoted column name. It carries no table name, because the
	 *   Oracle command builder gives the table an alias in a query with a limit.
	 */
	protected function getColumnSql(string $name): string
	{
		return $this->getTableInfo()->getColumn($this->getColumnName($name))->getColumnName();
	}

	/**
	 * Resolves a name to a column of the table. A property name resolves to the column
	 * that maps to it. Any other name resolves to the column of that name. Names match
	 * without regard to case.
	 * @param string $name a property name or a column name.
	 * @throws TActiveRecordException when the table has no such column.
	 * @return string the column name as the table metadata holds it.
	 */
	protected function getColumnName(string $name): string
	{
		if ($this->_columnNames === null) {
			$this->_columnNames = [];
			foreach ($this->getTableInfo()->getColumns() as $columnName => $column) {
				$this->_columnNames[strtolower((string) $columnName)] = (string) $columnName;
			}
		}
		$lower = strtolower($name);
		$finder = $this->getRecordFinder();
		foreach ($finder::getRecordDefinition()->getColumnMapping() as $columnName => $property) {
			if (strtolower($property) === $lower && isset($this->_columnNames[$columnName])) {
				return $this->_columnNames[$columnName];
			}
		}
		if (isset($this->_columnNames[$lower])) {
			return $this->_columnNames[$lower];
		}
		throw new TActiveRecordException('ar_query_unknown_column', $name, $finder::class, $this->getTableInfo()->getTableFullName());
	}

	/**
	 * @return \Prado\Data\Common\IDataTableInfo the metadata of the finder's table.
	 */
	protected function getTableInfo()
	{
		return $this->getRecordFinder()->getRecordTableInfo();
	}

	/**
	 * Loads the relations of {@see with()} into records.
	 * @param TActiveRecord[] $records the records of this query's class.
	 */
	protected function loadRelations(array $records): void
	{
		foreach ($this->getWith() as $path => $refine) {
			$this->loadRelationPath($this->getRecordFinder(), $records, explode('.', $path), $refine);
		}
	}

	/**
	 * Loads one relation into records and continues with the rest of the path on the
	 * related records.
	 * @param TActiveRecord $finder the finder of the records' class.
	 * @param TActiveRecord[] $records the records.
	 * @param string[] $path the relation names that remain.
	 * @param ?Closure $refine the function that refines the query of the last relation.
	 * @throws TActiveRecordException when the class declares no such relation.
	 */
	private function loadRelationPath(TActiveRecord $finder, array $records, array $path, ?Closure $refine): void
	{
		$name = trim((string) array_shift($path));
		$definition = $finder->getRecordRelation($name);
		$context = new TActiveRecordRelationContext($finder, $definition[0] ?? $name, $definition[1] ?? null);
		$criteria = null;
		if ($definition !== null && $refine !== null && count($path) === 0) {
			$query = new static($context->getForeignRecordFinder());
			$query->whereRaw((string) $context->getCondition(), (array) $context->getParameters());
			$refine($query);
			$criteria = $query->toCriteria();
		}
		$handler = $context->getRelationHandler($criteria);
		if (count($records) === 0) {
			return;
		}
		$handler->fetchResultsInto($records);
		if (count($path) === 0) {
			return;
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
		$this->loadRelationPath($context->getForeignRecordFinder(), array_values($related), $path, $refine);
	}
}
