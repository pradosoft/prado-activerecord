[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Queries

# Queries

`TActiveRecordQuery` builds a query over the table of one record class from method calls. Every value is bound as a parameter, and every column is named by a property or a column of the record class. This page covers the conditions, ordering and limits, the methods that run a query, eager loading with `with()`, and relations as queries. It is new in 2.0.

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
- `whereIn()` with an empty list matches no row. `whereNotIn()` with an empty list matches every row.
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
