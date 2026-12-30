[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Security

# Security

Active Record binds or quotes the values that a condition compares. It writes other arguments into the SQL as text. This page states which arguments are which, how to sort and page by request input, how to assign request data to a record, and the guards around writes, output, the command line, and serialization. It applies to version 2.0.

---

## Values and SQL Text

A value goes in a parameter. A condition, an expression, and a column name from the application go in the SQL. Request input goes in a parameter only.

```php
$name = (string) $this->Request['name'];

// Unsafe: the input is part of the SQL text.
$users = UserRecord::finder()->findAll("username = '$name'");

// Safe: the input is bound.
$users = UserRecord::finder()->findAll('username = ?', $name);
$users = UserRecord::finder()->findAll('username = :name', [':name' => $name]);
$users = UserRecord::query()->where('username', $name)->all();
```

Cast request input to the expected type. A request value can be an array.

### Finders

| Call | SQL text | Values | Column names |
|---|---|---|---|
| `find()`, `findAll()`, `count()`, `deleteAll()` | the condition string | the parameters are bound | not checked |
| `findBySql()`, `findAllBySql()` | the whole statement | the parameters are bound | not checked |
| `with<Relation>($condition, ...)` | the condition string | the parameters are bound | not checked |
| `findByPk()` | none from the arguments | bound | the primary key of the table |
| `findAllByPks()`, `deleteByPk()` | none from the arguments | quoted by the connection and written into the SQL | the primary key of the table |
| `findAllByIndex($criteria, $fields, $values)` | the condition of the criteria | `$values` are quoted by the connection | checked against the table; unknown → `TDbException` `dbtableinfo_invalid_column_name` |
| `findBy*()`, `findAllBy*()`, `deleteBy*()` | none from the arguments | bound | the method name holds only columns of the table joined by `And` or `Or`; any other → `TDbException` `dbtablegateway_mismatch_column_name` |

- A trailing `ORDER BY`, `LIMIT`, or `OFFSET` in a condition string moves into the criteria.
- Do not build a method name from request input. A dynamic finder accepts every column of the table, and `deleteBy*()` deletes rows.

### TActiveRecordCriteria

| Property | In the SQL | Check |
|---|---|---|
| `Condition` | as text | none |
| `Parameters` | bound | none needed |
| `Select` | as text | none for a string |
| `OrdersBy` key | as text when it contains `(` and `)`; else the quoted column | a key without parentheses must be a column of the table → `TDbException` `dbtableinfo_invalid_column_name` |
| `OrdersBy` direction | `DESC` or `ASC` | `desc`, without regard to case → `DESC`; any other → `ASC` |
| `Limit`, `Offset` | an integer | cast to `int` |

Never put request input in an `OrdersBy` key, in `Condition`, or in `Select`.

### TActiveRecordQuery

A column is named by its property or its column name. It is checked against the table metadata and written as the quoted column name. An unknown name throws `TActiveRecordException` `ar_query_unknown_column`. A `relation.column` name of a relation that is not joined throws `ar_query_unknown_join`.

| Call | Column names | Values | Other checks |
|---|---|---|---|
| `where('col', $value)`, `orWhere()` | checked | bound | `null` → `IS NULL` |
| `where('col', $operator, $value)` | checked | bound | operator not in `= <> != < <= > >= LIKE NOT LIKE` → `ar_query_invalid_operator` |
| `where(['col' => $value])` | each key checked | bound | |
| `where(fn ($q) => ...)` | as the calls in the function | bound | |
| `whereIn()`, `whereNotIn()`, `whereBetween()`, and their `or` forms | checked | bound | |
| `whereNull()`, `whereNotNull()`, and their `or` forms | checked | none | |
| `whereRaw()`, `orWhereRaw()`, `havingRaw()` | not checked; the SQL is text | the parameters are bound | a count of `?` that differs from a list of values → `ar_query_parameter_count` |
| `orderBy()` | checked | none | `desc` → descending; any other direction → ascending |
| `groupBy()`, `select()` | checked | none | |
| `sum()`, `avg()`, `min()`, `max()` | checked | none | |
| `selectAggregate($function, 'col', $alias)` | checked | none | `ar_query_invalid_aggregate`, `ar_query_invalid_alias` |
| `selectRaw($sql, $alias)` | not checked; the SQL is text | none | the alias holds letters, digits, and `_` → `ar_query_invalid_alias` |
| `havingAggregate($function, 'col', $operator, $value)` | checked | bound; a finite float is written as a number | `ar_query_invalid_aggregate`, `ar_query_invalid_operator` |
| `join()`, `leftJoin()`, `with()`, `withCount()` | a relation the class declares | the relation's parameters are bound | unknown → `ar_undefined_relation_prop` |
| `limit()`, `offset()` | none | `?int`; a non-numeric string throws `TypeError` | |
| `update()`, `insert()` keys | checked | bound; `null` is written as `NULL` | |

A bound value of a `LIKE` comparison keeps `%` and `_` as wildcards. Escape them when the input is literal text.

```php
$pattern = '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
$users = UserRecord::query()->whereRaw("username LIKE ? ESCAPE '!'", [$pattern])->all();
```

---

## Sorting and Paging by Request Input

The column check accepts every column of the table. A user can then order or filter by a column the page does not show. Map the input to a list the application states.

```php
$sorts = ['name' => 'username', 'joined' => 'created'];
$column = $sorts[(string) $this->Request['sort']] ?? 'username';
$direction = $this->Request['dir'] === 'desc' ? 'desc' : 'asc';

$size = 20;
$page = min(max(0, (int) $this->Request['page']), 10000);

$users = UserRecord::query()
    ->orderBy($column, $direction)
    ->limit($size)
    ->offset($page * $size)
    ->all();
```

- The same list applies to `TActiveRecordCriteria::$OrdersBy`.
- State the page size in the application, or clamp it to a range that starts at 1. A limit of 0 or less does not restrict the rows on every driver.

---

## Assigning Request Data

`new UserRecord($data)` and `copyFrom($data)` assign the keys that name a column, a relation, or a property with a setter of the record class. Any other key throws `TActiveRecordException` (`ar_property_not_assignable`), so data sets no event handler, no record state, and no connection. Every column is still open to the data, including the primary key and a role or owner column. **Pass request data through a list of allowed keys.**

```php
$input = $this->Request->toArray();
$allowed = array_intersect_key($input, array_flip(['username', 'email']));

$user = new UserRecord($allowed);
$user->copyFrom($allowed);
```

| Call | Writes |
|---|---|
| `new UserRecord($data)`, `copyFrom($data)` | every column, relation, and record class setter the data names, including the primary key, the version, and the time and user columns; any other key → `ar_property_not_assignable` |
| `setColumnValue($name, $value)` | the named column, relation, or record class setter; any other name → `ar_property_not_assignable` |
| `setViewData($data)` | the column properties that `$data` names, including the primary key, the version, and the time and user columns; other keys are ignored |
| `query()->update($values)`, `query()->insert($rows)` | any column of the table; unknown → `ar_query_unknown_column` |

A key list also applies to `setViewData()` and to the set-based writes. A time, user, or UUID property that the application assigns before a write is kept.

### Scaffold column lists

The Scaffold controls take the comma delimited properties `Columns`, `ExcludedColumns`, and `ReadOnlyColumns`; see [Scaffold](scaffold.md).

| Column of `TScaffoldEditView` | Written on save |
|---|---|
| shown | yes |
| left out by `Columns` or `ExcludedColumns` | no |
| named in `ReadOnlyColumns` | no |
| primary key of an existing record | no |
| column with a sequence | no |

- List role, owner, and similar columns in `ExcludedColumns` or `ReadOnlyColumns`.
- A custom `EditRenderer` writes the record itself. The column lists do not limit what its `updateRecord()` assigns.
- The controls make no authorization check. Restrict the page with the authorization rules of the application.
- `SearchCondition` of `TScaffoldListView` is SQL text. Pass request input through `SearchParameters`.

---

## Guards

| Case | Result |
|---|---|
| `deleteAll()` with an empty condition | `ar_delete_all_unconditional` |
| `query()->delete()` or `forceDelete()` without a condition | `ar_delete_all_unconditional` |
| `query()->update()` without a condition | `ar_query_update_unconditional` |
| an unknown method name | `ar_invalid_finder_method` |
| an unknown `with<Relation>()` | `ar_invalid_relation_method` |
| a stale record of a versioned class is saved | `TActiveRecordStaleException` `ar_record_stale` |

- A guard checks that a condition exists. It does not check what the condition matches.
- `whereIn()` with an empty list matches no row. `whereNotIn()` with an empty list matches every row, so `whereNotIn('id', [])->delete()` deletes them all.
- `deleteAllRecords()` and `whereRaw('1=1')` state every row.
- `InvalidFinderResult` set to `Null` returns `null` for an unknown method instead of the exception; see [Record Classes](records.md).
- [Optimistic locking](attributes.md#optimistic-locking) stops a lost update of one record. `query()->update()` and `query()->delete()` do not check the version.
- [`lockForUpdate()`](transactions.md#locking-rows) holds the rows a transaction reads until it ends.

---

## Output

A record holds the values of its row as they are. A template encodes them for the place where it writes them.

```xml
<com:TRepeater ID="Users">
    <prop:ItemTemplate>
        <%# htmlspecialchars((string) $this->Data->username) %>
    </prop:ItemTemplate>
</com:TRepeater>
```

`TScaffoldListView` encodes the row values with `htmlspecialchars()`.

---

## Migrations and the Command Line

`prado-cli` uses the database credentials of the application, and `migrate/up` and `migrate/down` run the PHP files of the migration directory. Only developers and the deployment process run it. No one else writes to that directory.

| Input | Rule |
|---|---|
| `--path`, `MigrationPath` | the command requires a directory inside the application directory |
| `--table`, `MigrationTable` | letters, digits, and `_`, with one optional schema part; else `ar_migration_table_invalid` |
| name of `migrate/create` | a letter, then letters, digits, and `_`; else `ar_migration_name_invalid` |
| migration file | `m<yyyymmdd>_<hhmmss>_<name>.php`; other files are not run |
| table and column names of the schema builder | letters, digits, and `_`; else `ar_schema_name` |
| output of `activerecord/generate` | inside the application directory |
| class name and `--namespace` of the generator | PHP identifiers |
| column name that is no PHP identifier | mapped to a property with `_` in place of the invalid characters |

`TMigrationManager` used from application code takes any directory. Do not pass request input to it or to the schema builder. See [Migrations](migrations.md) and [Command Line](cli.md).

---

## Serialization

`serialize()` of a record keeps its column values, loaded relations, record state, key values, and the snapshot of the loaded row. It leaves out the connection, the result set, and the event handlers.

- Every column value is in the string, including a password hash. Protect the session and cache stores that hold records.
- Do not call `unserialize()` on data that a client can read or change.

See [Record Classes](records.md#serialization).

---

## Connection Credentials

The credentials live in the application configuration, such as `application.xml`. Keep that file outside the web root and protect it as any other secret; see [Prado Integration](integration.md).

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Security

## See Also

- [Finders](finders.md): parameter binding and dynamic finders
- [Queries](queries.md): conditions, ordering, and set-based writes
- [Scaffold](scaffold.md): the column lists
- [Mapping Attributes](attributes.md): optimistic locking
- [Transactions](transactions.md): `lockForUpdate()`
- [Migrations](migrations.md): the version table and migration files
