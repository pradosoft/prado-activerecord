[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Queries

# Queries

`TActiveRecordQuery` builds a query over the table of one record class from method calls. Every value is bound as a parameter, and every column is named by a property or a column of the record class. This page covers the conditions, ordering and limits, the methods that run a query, large results, set-based writes, joins, grouped rows, eager loading with `with()`, and relations as queries. It is new in 2.0.

A query builds SQL, so it applies to the SQL drivers. The finder methods of [Finders](finders.md) remain available, and `toCriteria()` passes a query to any of them.

---

## Creating a Query

`query()` is static and returns a new query on the finder of the called class.

```php
$users = UserRecord::query()
    ->where('status', UserStatus::Active)
    ->where('age', '>=', 18)
    ->orderBy('username')
    ->limit(20)
    ->all();
```

`new TActiveRecordQuery($finder)` builds a query on a finder instance that has its own connection.

The methods that add a condition, an ordering, a limit, or a relation change the query and return it. `clone` copies a query, so a base query can branch:

```php
$active = UserRecord::query()->where('active', true);
$admins = (clone $active)->where('level', '>=', 5)->all();
$total = $active->count();
```

---

## Column Names

A column argument is a property name or a column name, without regard to case. The query resolves it to a column of the table and writes the quoted column name.

| Record class | Argument | SQL |
|---|---|---|
| `#[TRecordColumn('email_address')] public string $email;` | `'email'` or `'email_address'` | `"email_address"` |
| `public $username;` | `'username'` | `"username"` |

A name that is neither throws `TActiveRecordException` (`ar_query_unknown_column`). A column argument never reaches the SQL as text.

---

## Conditions

| Call | Condition |
|---|---|
| `where('age', 30)` | `age = 30` |
| `where('age', '>', 30)` | `age > 30` |
| `where('age', null)` | `age IS NULL` |
| `where('age', '<>', null)` | `age IS NOT NULL` |
| `where(['age' => 30, 'level' => null])` | `(age = 30 AND level IS NULL)` |
| `where(fn ($q) => $q->where(...)->orWhere(...))` | the conditions of the function, in parentheses |
| `whereIn('age', [30, 31])` | `age IN (30, 31)` |
| `whereNotIn('age', [30, 31])` | `age NOT IN (30, 31)` |
| `whereNull('age')`, `whereNotNull('age')` | `age IS NULL`, `age IS NOT NULL` |
| `whereBetween('age', 30, 40)` | `age BETWEEN 30 AND 40` |
| `whereRaw('LENGTH(name) > ?', [3])` | the SQL text, in parentheses |

- The operators are `=`, `<>`, `!=`, `<`, `<=`, `>`, `>=`, `LIKE`, and `NOT LIKE`. Any other throws `ar_query_invalid_operator`.
- `whereIn()` with an empty list matches no row. `whereNotIn()` with an empty list matches every row. `update()` and `delete()` refuse a query that an empty `whereNotIn()` list makes true for every row; see [Set-Based Writes](#set-based-writes).
- A list longer than `TActiveRecordQuery::IN_LIST_SIZE` (1000) is written as several lists. Oracle accepts at most 1000 values in one list.

### AND and OR

Each method has an `or` form: `orWhere()`, `orWhereIn()`, `orWhereNotIn()`, `orWhereNull()`, `orWhereNotNull()`, `orWhereBetween()`, and `orWhereRaw()`. A condition joins the conditions before it as one group.

```php
// (team_id = 1 AND active = 1) OR name = 'cat'
PlayerRecord::query()->where('team_id', 1)->where('active', true)->orWhere('name', 'cat');

// active = 1 AND (name = 'ann' OR score > 25)
PlayerRecord::query()
    ->where('active', true)
    ->where(fn (TActiveRecordQuery $q) => $q->where('name', 'ann')->orWhere('score', '>', 25));
```

### Values and casts

A value passes through the cast of its property ([Casts](attributes.md#casts)) before it is bound.

| Value | Bound as |
|---|---|
| of a property with a cast | the result of the cast's `toDatabase()` |
| a backed enum case | its value |
| a `DateTimeInterface` | `Y-m-d H:i:s` text |
| any other | the value |

```php
OrderRecord::query()
    ->where('status', OrderStatus::Paid)
    ->where('placed', '>', new DateTimeImmutable('-30 days'))
    ->all();
```

### Raw conditions

`whereRaw()` adds SQL text for a condition the other methods do not build. The text is not checked or quoted. Its values are bound.

| Parameters | Placeholders |
|---|---|
| a list, `[3, 'a']` | one `?` per value, in order |
| named, `[':min' => 3]` | `:min` |

The query gives each named parameter a name of its own, so two conditions can use the same name with different values. A float value is written into the SQL as a number, because the drivers bind a float as text and SQLite compares an expression with text as text.

The number of `?` placeholders and listed values must match (`ar_query_parameter_count`). A `?` inside quoted text is kept. The query names its own parameters `:arq1`, `:arq2`, and so on.

---

## Ordering, Limit, Offset

```php
UserRecord::query()->orderBy('level', 'desc')->orderBy('username')->limit(10)->offset(20);
UserRecord::query()->orderBy(['level' => 'desc', 'username' => 'asc']);
```

`orderBy()` takes a column and `asc` or `desc`, or an array of column => direction. A column that is ordered again moves to the end of the order. `limit(null)` and `offset(null)` remove a limit and an offset.

---

## Running a Query

| Method | Returns |
|---|---|
| `all()` | array of records; empty when no row matches |
| `one()` | the first record, or `null` |
| `count()` | `int` number of matching rows |
| `exists()` | `true` when a row matches |
| `sum($column)`, `avg($column)`, `min($column)`, `max($column)` | the value the driver returns; `null` when no row matches |
| `delete()` | `int` number of rows deleted |
| `rows()` | array of rows as arrays; see [Rows, Select Lists, and Groups](#rows-select-lists-and-groups) |
| `toCriteria()` | a `TActiveRecordCriteria` with the condition, parameters, ordering, limit, and offset |

- `count()`, `exists()`, the aggregates, and `delete()` do not apply the ordering. `count()` and the aggregates do not apply the limit and the offset.
- An aggregate returns the driver's value: a sum can be an `int` on one driver and a numeric string on another, and an average of integers is an integer on SQL Server, DB2, and Firebird.
- `delete()` runs one `DELETE` statement. It raises no `OnDelete` event and checks no version column. A query without a condition throws `ar_delete_all_unconditional`, and a query with a limit or an offset throws `ar_query_delete_limit`.
- `all()` and `one()` build records as the finder methods do: declared columns in the select list, casts, change tracking, and the finder's connection.

```php
$criteria = UserRecord::query()->where('level', '>', 3)->orderBy('username')->toCriteria();
$users = UserRecord::finder()->withOrders()->findAll($criteria);
```

---

## Large Results

`all()` builds every record before it returns. Three methods read a large result in parts. Each returns a generator for a `foreach` loop.

```php
foreach (PlayerRecord::query()->where('active', true)->with('team')->chunk(500) as $players) {
    // $players is an array of up to 500 records, with their teams loaded
}

foreach (PlayerRecord::query()->where('active', true)->each() as $player) {
    // one record at a time, read 100 per query
}

foreach (LogRecord::query()->where('level', 'error')->orderBy('id')->stream() as $log) {
    // one record at a time from a single open statement
}
```

| Method | Queries | Yields | `with()` |
|---|---|---|---|
| `chunk($size)` | one per group | arrays of up to `$size` records | loads per group |
| `each($size = 100)` | one per group | records, with keys from 0 | loads per group |
| `stream()` | one | records, built when the loop reaches their row | throws `ar_query_stream_with` |

`chunk()` and `each()` page in one of two ways:

| Query | Paging |
|---|---|
| no ordering, no offset, and a single-column primary key | by key: each query reads the rows after the last key, in key order |
| any other | by offset, in the ordering of the query, then in primary key order |

- Paging by key reads each row once when the loop inserts, updates, or deletes rows. Paging by offset skips or repeats rows when the loop changes which rows match or their order; give such a loop no ordering.
- `limit()` is the total number of records. `offset()` is where the first group starts.
- A table without a primary key needs an ordering (`ar_query_chunk_order`). A `$size` under 1 throws `ar_query_chunk_size`.
- The records of a group share a result set, so a lazy relation loads once per group.
- `stream()` keeps its statement open during the loop. A driver that allows one open statement per connection runs no other query on it until the loop ends. The MySQL driver buffers the rows in the client unless `PDO::MYSQL_ATTR_USE_BUFFERED_QUERY` is false.
- A streamed record has no result set, so a lazy relation loads per record.
- `chunk()` and `stream()` check their arguments and `stream()` runs its query at the call. The queries of `chunk()` run as the loop advances.

---

## Set-Based Writes

`update()`, `insert()`, and `delete()` write rows with SQL statements and build no records.

```php
// one UPDATE
PlayerRecord::query()->where('team_id', 3)->update(['active' => false, 'rank' => Rank::Retired]);

// one INSERT with two rows
PlayerRecord::query()->insert([
    ['name' => 'Ann', 'team_id' => 1, 'rank' => Rank::Pro],
    ['name' => 'Ben', 'team_id' => 1, 'rank' => Rank::Rookie],
]);

// one DELETE
PlayerRecord::query()->where('active', false)->delete();
```

| Method | Statement | Returns |
|---|---|---|
| `update(array $values)` | `UPDATE ... SET ... WHERE` the conditions of the query | the row count the driver reports |
| `insert(iterable $rows)` | `INSERT` of the rows, in one transaction | the row count the driver reports |
| `delete()` | `DELETE ... WHERE` the conditions of the query | the row count |

Rules for all three:

- A key is a property name or a column name. A value passes through the cast of its property. `null` writes `NULL`.
- No event of the record is raised: no `OnSaving`, `OnInsert`, `OnUpdate`, `OnDelete`, and none of the after events. `OnCreateCommand` is raised.
- A `#[TRecordVersion]` column is not checked, set, or counted up. Name it in `$values` or in the rows to write it.
- Records in memory keep their values.

`update()` and `delete()`:

- need a condition (`ar_query_update_unconditional`, `ar_delete_all_unconditional`); `whereRaw('1=1')` states every row
- refuse a condition that is true for every row because a `whereNotIn()` list is empty (`ar_query_update_unconditional`, `ar_query_delete_unconditional`). `where('owner_id', 5)->whereNotIn('id', [])` still writes the rows of owner 5.
- take no limit or offset (`ar_query_update_limit`, `ar_query_delete_limit`) and no join, group, select list, or `distinct()` (`ar_query_compound`)
- return the row count of the driver; MySQL leaves out a row whose values did not change, unless the connection sets `PDO::MYSQL_ATTR_FOUND_ROWS`

`insert()`:

| Driver | Statements |
|---|---|
| MySQL, PostgreSQL, SQLite, SQL Server | one `INSERT` with several rows, for up to 500 rows and 900 values each |
| Oracle, Firebird, IBM DB2 | one `INSERT` per row |

- Every row has the keys of the first row, in the same order (`ar_query_insert_columns`). The check runs on all rows before the first statement.
- A column that no row names takes its default. No generated key is returned.
- A failed statement rolls back every row of the call. Inside an active transaction the call uses a savepoint.
- `$rows` can be a generator. The rows are held in memory until the call ends, so a very large import calls `insert()` once per batch.
- The conditions, the ordering, and the limit of the query do not apply.

---

## Soft-Deleted Rows

A query of a class with a `TRecordDeletedAt` property reads the rows that are not deleted. `withDeleted()` reads every row and `onlyDeleted()` reads the deleted rows. `delete()` marks the rows and `forceDelete()` removes them. `update()` and `insert()` add the `TRecordUpdatedAt` and `TRecordCreatedAt` columns the values do not name. See [Timestamps and Soft Delete](timestamps.md).

---

## Row Locks

`lockForUpdate()` makes `all()`, `one()`, and `rows()` lock the rows they read until the transaction ends.

```php
$account = AccountRecord::query()->where('id', $id)->lockForUpdate()->one();
```

The clause differs per driver, and a locked query takes no join, group, select list, or `distinct()`. See [Locking Rows](transactions.md#locking-rows).

---

## Joins

`join()` and `leftJoin()` join the table of a relation on the keys of the relation. The conditions and the ordering that follow name a column of the joined table as `relation.column`.

```php
// players of the Reds, by team name
PlayerRecord::query()->join('team')->where('team.name', 'Reds')->orderBy('team.name')->all();

// teams with a player who scored over 20, each team once
TeamRecord::query()->join('players')->where('players.score', '>', 20)->distinct()->all();

// teams without players
TeamRecord::query()->leftJoin('players')->whereNull('players.id')->all();
```

| Call | Join |
|---|---|
| `join('team')` | `INNER JOIN`; a record without a related row is left out |
| `leftJoin('team')` | `LEFT JOIN`; a record without a related row is kept, and its joined columns are `NULL` |
| `distinct()` | `SELECT DISTINCT`; a record that matches several related rows is returned once |

- `all()` and `one()` return records of the query's class from the columns of its own table. The joined columns filter and order; `with()` loads the related records.
- A `MANY_TO_MANY` relation joins its association table and the related table.
- The condition a relation declares is part of its `ON` clause. Its column names are written as declared, so a name that both tables hold needs its table name in the declaration.
- A joined column takes the cast of its property in the related class.
- Call `join()` before the first `relation.column` argument. A relation that is not joined throws `ar_query_unknown_join`.
- A relation to the table of the query's own class throws `ar_query_join_self`. The join names tables without aliases.
- A `HAS_MANY_THROUGH` or `MORPH_TO` relation has no join.

### Joins along a path

A path of relation names joins each relation along it: a relation of the class, then a relation of each class it reaches. A column of a joined table is named after the whole path to it.

```php
// players whose team is in Chile
PlayerRecord::query()->join('team.country')->where('team.country.name', 'Chile')->all();

// one row per badge, with the names along the way
CountryRecord::query()
    ->join('teams.players.badges')
    ->select('name', 'teams.name', 'teams.players.name', 'teams.players.badges.label')
    ->rows();
```

| Rule | Detail |
|---|---|
| Join type | `join()` and `leftJoin()` apply to every relation of the path that is not joined yet |
| A relation joined earlier | joins once; `join('team')->join('team.country')` adds the country only |
| Column name | `team.country.name`; the path matches without regard to case |
| Row key of `rows()` | the name as selected, `teams.players.name`; `rowsInto()` reads it as `teams_players_name` |
| A table that the query already reads | `ar_query_join_table`; the join names tables without aliases, so a table joins once |
- `distinct()` with an ordering by a joined column is rejected by PostgreSQL, SQL Server, and Oracle, because the ordered column is not in the select list.
- `count()`, `exists()`, `sum()`, `avg()`, `min()`, and `max()` run over the joined rows. `count()` with `distinct()` counts the distinct records.
- `delete()` and `toCriteria()` throw `ar_query_compound` on a query with a join, a group, a select list, or `distinct()`.

The package builds the SQL of such a query itself until the framework's command builder has joins and groups (pradosoft/prado#1801). The limit and the offset use the syntax of each driver; Oracle needs version 12c or later for them.

---

## Rows, Select Lists, and Groups

`rows()` returns arrays in place of records. `select()`, `selectAggregate()`, and `selectRaw()` set its columns, and `groupBy()` groups it.

```php
$totals = PlayerRecord::query()
    ->select('team_id')
    ->selectAggregate('COUNT', '*', 'players')
    ->selectAggregate('SUM', 'score', 'total')
    ->groupBy('team_id')
    ->havingAggregate('SUM', 'score', '>', 10)
    ->orderBy('team_id')
    ->rows();
// [['team_id' => 1, 'players' => 2, 'total' => 30], ...]
```

| Method | Adds |
|---|---|
| `select('name', 'team.name')` | columns; the row holds each value under the name passed |
| `selectAggregate('SUM', 'score', 'total')` | `COUNT`, `SUM`, `AVG`, `MIN`, or `MAX` of a column under an alias; `COUNT` takes `*` |
| `selectRaw('score * 2', 'doubled')` | SQL text under an alias; the text is not checked or quoted |
| `groupBy('team_id', 'team.name')` | `GROUP BY` columns |
| `havingAggregate('COUNT', '*', '>=', 2)` | a `HAVING` condition on an aggregate, with a bound value |
| `havingRaw('SUM(score) > ?', [10])` | SQL text as a `HAVING` condition, with the parameters of `whereRaw()` |

- Without a select list, `rows()` returns the declared columns under their property names.
- A value in a row is the database value as the driver returns it. No cast applies, and a number can be an `int` on one driver and a numeric string on another.
- An alias holds letters, digits, and underscores (`ar_query_invalid_alias`).
- Several `HAVING` conditions join with `AND`.
- A query with a group or a select list returns `rows()`, `count()`, and `exists()`. `count()` counts the groups. `all()`, `one()`, and the single aggregates throw `ar_query_rows_only`.

### Rows as objects

`rowsInto()` runs the query as `rows()` does and returns an object of a class for each row. The class is any class; it does not extend `TActiveRecord`.

```php
final class PlayerSummary
{
    public function __construct(
        public readonly string $name,
        public readonly int $score,
        public readonly ?string $team_name = null,
    ) {
    }
}

$list = PlayerRecord::query()
    ->leftJoin('team')
    ->select('name', 'score', 'team.name')
    ->rowsInto(PlayerSummary::class);
```

| Rule | Detail |
|---|---|
| Name | the key of the row value, with `_` for the dot of a joined column: `team.name` is `team_name`; an aggregate uses its alias |
| Class with constructor parameters | each value goes to the parameter of its name |
| Class without | each value goes to the public property of its name |
| Type `int`, `float`, `bool`, `string` | the driver's value is converted, as for a record property |
| Type of a backed enum | the case of the value |
| Type `DateTimeImmutable`, `DateTime`, `DateTimeInterface` | an object of the text, or of the Unix time when the value is an integer |
| A value without a parameter or public property | `ar_query_projection_unknown` |
| A required parameter without a value | `ar_query_projection_missing` |

A null value is passed as it is, so a parameter that can receive one is nullable. The casts of the record class do not apply; the types of the class decide.

---

## Eager Loading

`with()` names relations that `all()` and `one()` load for their result. Each relation loads with one query for the whole result.

```php
$teams = TeamRecord::query()->with('players', 'sponsor')->all();
```

| Argument | Loads |
|---|---|
| `'players'` | the `players` relation |
| `'players.skills'` | `players`, then `skills` of every player |
| `['players' => fn ($q) => $q->where('active', true)->orderBy('name')]` | the players the function's query selects |

- A path loads each relation along it once: `with('players.skills')` runs three queries for any number of teams and players.
- The function receives a `TActiveRecordQuery` of the related class that holds the condition the relation declares. Its conditions and ordering apply to the related query. Its limit and offset apply to the related rows of the whole result. A function on a path refines the last relation of the path.
- A name the record class does not declare as a relation throws `ar_undefined_relation_prop`.

### Counting related rows

`withCount()` names relations whose related rows are counted for every record of the result, with one query per relation. `getRelationCount()` of a record returns the number.

```php
$teams = TeamRecord::query()->withCount('players')->all();
$teams[0]->getRelationCount('players');    // 0 when the team has none

TeamRecord::query()->withCount(['players' => fn ($q) => $q->where('players.active', true)])->all();
```

| Rule | Detail |
|---|---|
| Runs with | `all()`, `one()`, `chunk()`, and `each()`; `stream()` and `rows()` count nothing |
| Counted rows | the rows the relation joins: its declared condition applies, and the deleted rows of a soft-deleting related class do not count |
| Function | receives the count query, a query of the record class with the relation joined; a related column is named `relation.column` |
| Queries | one per relation for each `TActiveRecordQuery::COUNT_KEY_SIZE` (500) records |
| Related records | none are loaded; `with()` loads them |
| `getRelationCount()` | the number; `null` when no query counted the relation for the record |

- The record class needs a primary key (`ar_query_count_key`).
- A relation to the table of the record class, and a `HAS_MANY_THROUGH` relation, cannot be counted. The first throws `ar_query_join_self`, the second `ar_relation_through_query`.

---

## Relations as Queries

`getRelationQuery($name)` returns the related rows of one record as a query. A call of a method named as the relation returns the same query.

```php
$team = TeamRecord::finder()->findByPk(1);

$active = $team->players()->where('active', true)->orderBy('name')->all();
$count = $team->players()->count();
$best = $team->getRelationQuery('players')->max('score');
```

| Relation | Condition of the query |
|---|---|
| `HAS_MANY`, `HAS_ONE` | the foreign key columns of the related table equal the key of the record |
| `BELONGS_TO` | the key of the related table equals the foreign key columns of the record |
| `MANY_TO_MANY` | the key of the related table is `IN` the association rows of the record; `EXISTS` over the association table for a key of several columns |

- The query holds the condition, ordering, and limit the relation declares.
- The query reads the database on every run. It does not read or assign the relation property.
- A record whose key holds a `null`, such as a new record, selects no row.
- A `MANY_TO_MANY` query whose related key has several columns takes no limit on Oracle, because the `EXISTS` condition names the related table and the Oracle command builder gives the table an alias in a query with a limit.
- A `MANY_TO_MANY` relation over a schemaless association table throws `ar_query_relation_schemaless`.
- PHPStan and IDEs read the method from a `@method` tag on the record class: `@method TActiveRecordQuery<PlayerRecord> players()`.

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Queries

## See Also

- [Finders](finders.md): the finder methods and `TActiveRecordCriteria`
- [Relations](relations.md): declaring relations, `with<Relation>()`, lazy loading
- [Mapping Attributes](attributes.md): typed properties and casts
- [Security](security.md): column checks and bound values of a query
- [Database Support](databases.md): the differences between the databases
- [API Index](api.md#tactiverecordquery): every public method of `TActiveRecordQuery`
