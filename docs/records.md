[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Record Classes

# Record Classes

A record class extends `Prado\Data\ActiveRecord\TActiveRecord` and describes one table or view. This page covers naming the table, mapping columns to properties, the `finder()` method, primary keys, record state, copying and exporting data, serialization, the `InvalidFinderResult` setting, and read-only records.

---

## A Record Class

```php
use Prado\Data\ActiveRecord\TActiveRecord;

class UserRecord extends TActiveRecord
{
    const TABLE = 'users';

    public $username;
    public $email;
    public $active = true;

    public static function finder($className = __CLASS__)
    {
        return parent::finder($className);
    }
}
```

| Part | Purpose |
|---|---|
| `const TABLE` | Table or view name. |
| Public properties | One per column. A property default is the column value for a new record. |
| `finder()` | Returns the shared finder instance for this class. |

`TActiveRecord` extends `TComponent`, so a record class may add getter/setter properties, events, and behaviors.

---

## Table Name

`TActiveRecordGateway` resolves the table name in this order:

1. `TABLE` constant → its value. An empty value throws `TActiveRecordException` (`ar_invalid_tablename_property`).
2. `table()` method → its return value. An empty value throws `TActiveRecordException` (`ar_invalid_tablename_method`).
3. Neither → the lowercased class name without its namespace.

A `table()` method computes the name at run time:

```php
class LogRecord extends TActiveRecord
{
    public function table()
    {
        return 'log_' . date('Y');
    }
}
```

Declare `TABLE` or `table()` for a namespaced class. The fallback `app\logrecord` is not a table name. The value is passed to the metadata reader as written, so a schema-qualified name is accepted where the database supports it.

The name resolves against the record's connection. A missing table or view raises a `TDbException` from the metadata reader.

---

## Columns and Properties

The record maps a column name to a property through `getColumnValue()` and `setColumnValue()`:

- The column name is a key in the static `$COLUMN_MAPPING` array → the mapped property name is used.
- The column name matches a public property without regard to case → that property is used. A lower case property receives the upper case columns of Firebird, Oracle, and DB2.
- Otherwise → the column name is the property name.

The property is a public property, or a `TComponent` property defined by a getter/setter pair. A column with neither is not declared by the record class (`hasRecordColumn()` returns `false`):

| Operation | Undeclared column |
|---|---|
| finder, `findBySql()` | left out of the record |
| `save()` | left out of the insert and update; the database default applies to an insert |
| `toArray()` | left out of the result |
| constructor data, `copyFrom()`, `setColumnValue()` | throws `TActiveRecordException` (`ar_property_not_assignable`) |

A getter of `TActiveRecord` itself, such as `getRecordState()` or `getDbConnection()`, declares no column. A table column named `recordstate` needs a public property or a `$COLUMN_MAPPING` entry to another property name.

A column can therefore be added to a table before the record class declares it. Properties that are not columns are allowed; the gateway reads only the columns the table metadata lists.

### Column mapping

`$COLUMN_MAPPING` keys are physical column names and values are property names. The keys match without regard to case. Columns whose names already match a property are left out.

```php
class UserRecord extends TActiveRecord
{
    const TABLE = 'users';

    public static $COLUMN_MAPPING = [
        'user_id' => 'id',
        'email_address' => 'email',
        'first_name' => 'firstName',
    ];

    public $id;
    public $username;
    public $email;
    public $firstName;
}
```

Finder conditions and dynamic finder names use the physical column names (`findByUser_Id()`, `find('email_address = ?', $value)`). Property access uses the mapped names (`$user->firstName`).

### Insert and update values

| Condition | Insert | Update |
|---|---|---|
| Column `getIsExcluded()` is `true` | skipped | skipped |
| Value is `null`, column is `NOT NULL`, has no default, and (insert only) has no sequence | `TActiveRecordException` `ar_value_must_not_be_null` | `TActiveRecordException` `ar_value_must_not_be_null` |
| Value is `null` otherwise | column left out of the `INSERT` | `NULL` written |
| Column is a primary key | written | used in the `WHERE` clause |

After an insert, a column with a sequence (auto-increment, serial) receives the last insert id.

### Values the database generates

`#[TRecordGenerated]` marks a property whose column the database sets: a default, a computed column, or a trigger. The record reads the value back after an insert. With `update: true` it reads the value after an update too. It is new in 2.0.

```php
class OrderRecord extends TActiveRecord
{
    public ?int $id = null;
    public ?string $item = null;

    #[TRecordGenerated]
    public ?string $state = null;        // DEFAULT 'new'

    #[TRecordGenerated(update: true)]
    public ?float $total = null;         // a trigger sets it on every write
}

$order = new OrderRecord(['item' => 'pen']);
$order->save();
$order->state;    // 'new'
```

| Write | Driver | How the value is read |
|---|---|---|
| insert | PostgreSQL, SQLite 3.35 and later | the `INSERT` ends with `RETURNING`; no second statement |
| insert | any other | a `SELECT` by primary key after the insert |
| update | all | a `SELECT` by primary key after the update |

- A generated property that is `null` is left out of the `INSERT` and is exempt from the `NOT NULL` check. A value the application sets is written.
- `RETURNING` reports the row as the insert wrote it, with the values of defaults and `BEFORE` triggers. A value that an `AFTER` trigger writes is read only by the `SELECT` form.
- The `SELECT` form needs a primary key (`ar_generated_key`).
- An update that writes no column reads nothing.
- `insertOrIgnore()`, `upsert()`, and the set-based writes of a query read nothing back.
- The value passes through the cast and the scalar type of the property, and the record is unmodified after the read.

A table whose metadata implements `IDataSchemalessTableInfo` and reports `isSchemaless()`, such as a document collection without a validator, is schemaless. Its values come from `getRecordColumnValues()`: the record's public properties that are not relations, keyed by property name. An insert leaves out `null` values; an update writes them, and the metadata's primary keys select the row.

### `saveOrFail()`

`save()` returns `false` when a handler of `OnSaving`, `OnInsert`, or `OnUpdate` stops the write, or when the statement changes no row. `saveOrFail()` throws `TActiveRecordException` (`ar_save_failed`) in that case and returns the record otherwise. It is new in 2.0.

```php
$order->saveOrFail();
```

### Insert or ignore, and upsert

`insertOrIgnore($conflictColumns = null)` inserts the record unless the row conflicts with an existing key. `upsert($updateData = null, $conflictColumns = null)` inserts the record, or updates the row it conflicts with. PRADO's data gateway builds the statement for each driver.

| `$updateData` | A conflict updates |
|---|---|
| `null` | every column except the conflict columns, from the record |
| `['email', 'status']` | those columns, from the record |
| `['email' => 'x@example.com']` | those columns, to the given values |
| `['email', 'status' => 'active']` | both forms |
| `[]` | nothing; the call behaves as `insertOrIgnore()` |

`$conflictColumns` names the unique columns that detect the conflict; `null` uses the primary key. SQL Server, Oracle, DB2, and Firebird match their `MERGE` on these columns, so a table with an identity primary key needs them. A record class sets defaults with two constants:

| Constant | Default | Use |
|---|---|---|
| `CONFLICT_COLUMNS` | `null` (primary key) | Replaced by a non-null `$conflictColumns` argument |
| `UPSERT_UPDATE_DATA` | `null` (every other column) | A non-null `$updateData` argument is merged over it with `array_merge()` |

```php
class UserRecord extends TActiveRecord
{
    const TABLE = 'users';
    const CONFLICT_COLUMNS = ['email'];
    const UPSERT_UPDATE_DATA = ['last_login'];
    // ...
}

$user->upsert();                         // conflicts on email, updates last_login
$user->upsert(['status' => 'active']);   // updates last_login and status
```

Both methods raise `OnInsert`, on the update path too, and return the last insert id, `true` when no id is available, or `false` when no row is written or `OnInsert` cancels the call. A written row marks the record Loaded. SQL Server, Oracle, DB2, and Firebird build a `MERGE` statement and need an active transaction:

```php
$transaction = $user->getDbConnection()->beginTransaction();
$user->upsert();
$transaction->commit();
```

---

## `finder()`

`TActiveRecord::finder($className)` returns one shared instance per class, created with `Prado::createComponent()`. The override in each record class passes its own name, so `UserRecord::finder()` and `TActiveRecord::finder(UserRecord::class)` return the same object.

- Finder methods (`find`, `findAll`, `count`, `deleteAll`, and the rest) are instance methods, called on the finder or on any record object.
- Event handlers attached to the finder are class-wide: they fire for every query that finder runs. See [Events](events.md).
- The finder is never saved. Records a finder loads are new objects.
- A finder without its own connection uses the manager's current connection. `UserRecord::finder()->setDbConnection($db)` binds the finder, and the records it loads, to `$db`.

---

## Primary Keys

Primary keys come from the table metadata. `findByPk()`, `findAllByPks()`, `deleteByPk()`, `save()` on a loaded record, and `delete()` all need at least one primary key column. A table without one raises `TDbException` (`dbtablegateway_no_primary_key_found`) from those calls; `delete()` raises `TActiveRecordException` (`ar_no_primary_key_found`).

| Key | `findByPk()` | `deleteByPk()` one row | `deleteByPk()` several rows |
|---|---|---|---|
| Single column | `findByPk($id)` | `deleteByPk($id)` | `deleteByPk($id1, $id2)` or `deleteByPk([$id1, $id2])` |
| Composite | `findByPk($a, $b)`, `findByPk([$a, $b])`, or `findByPk(['col_a' => $a, 'col_b' => $b])` | `deleteByPk([$a, $b])` | `deleteByPk([$a, $b], [$c, $d])` or `deleteByPk([[$a, $b], [$c, $d]])` |

Composite values given as a plain list follow the order of the primary key columns in the metadata. `findByPk(null)` returns `null` without a query.

The values must fit the key:

| Key | Values | Result |
|---|---|---|
| Composite | a set with fewer or more values than the key has columns | `TActiveRecordException` (`ar_pk_value_count_mismatch`) |
| Single column | several values in `findByPk()` | `TActiveRecordException` (`ar_primary_key_is_scalar`) |

```php
$section = DepSections::finder()->findByPk(3, 7);
$section = DepSections::finder()->findByPk(['department_id' => 3, 'section_id' => 7]);
```

---

## Record State

Each record carries a state that decides what `save()` and `delete()` do.

| State | Constant | How a record gets it |
|---|---|---|
| New | `TActiveRecord::STATE_NEW` | `new UserRecord()` |
| Loaded | `TActiveRecord::STATE_LOADED` | Returned by a finder, or a new record after a successful `save()`, `insertOrIgnore()`, or `upsert()` |
| Deleted | `TActiveRecord::STATE_DELETED` | After a successful `delete()` |

| Call | New | Loaded | Deleted |
|---|---|---|---|
| `save()` | `INSERT`, then state becomes Loaded | `UPDATE` by primary key | `TActiveRecordException` `ar_save_invalid` |
| `delete()` | `TActiveRecordException` `ar_delete_invalid` | `DELETE` by primary key, then state becomes Deleted | `TActiveRecordException` `ar_delete_invalid` |

`save()` and `delete()` return `true` when the row count the driver reports is greater than zero and `false` otherwise. The state is stored in the protected `_recordState` property; there is no public getter. `TActiveRecord::createRecord($className, $data)` builds a record in the Loaded state from an array, and returns `null` for empty data.

Records hold copies of row data. Two finder calls for the same row return two objects, so `===` compares object identity. Use `equals()` to compare rows.

---

## Constructor and `copyFrom()`

```php
public function __construct($data = [], $connection = null)
```

`$data` is an array or object of column values; `$connection` is a `TDbConnection` for this instance. Both are optional.

`copyFrom($data)` copies an array or an object's public properties into the record through `setColumnValue()`, so `$COLUMN_MAPPING` applies. Any other type throws `TActiveRecordException` (`ar_data_invalid`).

```php
$user = new UserRecord(['username' => 'guest', 'email' => 'guest@example.com']);

// Request data: copy the keys the form may set, and no others.
$input = $this->Request->toArray();
$user->copyFrom(array_intersect_key($input, array_flip(['username', 'email'])));
$user->save();
```

A key of the data is one of these names. Any other key throws `TActiveRecordException` (`ar_property_not_assignable`).

| Key | Assigned |
|---|---|
| a public property of the record class | yes |
| a column that `$COLUMN_MAPPING` or `TRecordColumn` maps, in any case | yes, to its property |
| a relation of the record class | yes |
| a property with a public setter that the record class declares, such as `Label` for `setLabel()` | yes, through the setter |
| a setter of `TActiveRecord` or `TComponent`, such as `DbConnection` | no |
| an event, such as `OnSaving` | no |
| a private or protected member | no |

`getIsColumnAssignable($name)` returns the answer for a name. Every column is assignable, the primary key included, so pass request data through a list of allowed keys; see [Security](security.md#assigning-request-data).

---

## `__get()` and `__set()`

`TActiveRecord` overrides the `TComponent` magic accessors for one case: a name that is a key in `$RELATIONS` and is not a declared property.

- Read → the relation is loaded and the related record or array is returned. See [Relations](relations.md#lazy-loading).
- Write → the value is stored for that relation name.

Every other name follows `TComponent` rules: a public property, a getter/setter pair, or an event. An undefined name throws `TInvalidOperationException`.

---

## Exporting Data

| Method | Returns |
|---|---|
| `toArray()` | Array keyed by column name, one entry per table column, values from the record |
| `toJSON()` | `json_encode()` of `toArray()` |
| `equals($record, $strict = false)` | `true` when both records are the same class and their primary key values match (`==`, or `===` with `$strict`). A table without primary keys compares every column. |
| `getViewData()` | Array keyed by property name: every public non-static property that is not a relation, in declaration order, then one entry per `$RELATIONS` key. `BELONGS_TO` and `HAS_ONE` give the related record or `null`; `HAS_MANY` and `MANY_TO_MANY` give the related records as a list. A relation that is not loaded loads on this call. |
| `setViewData(array $data)` | Assigns each key that names a column property. Relation keys and unknown keys are ignored. |

`toArray()` lists table columns, so extra properties and relation values are left out. `getViewData()` lists declared
properties, so it needs no database connection for the columns and includes the relations.

`TActiveRecord` implements `Prado\Web\UI\IViewDataModel` with `getViewData()` and `setViewData()`. `TTemplateControl::tryToUpdateView()` and `tryToUpdateModel()` call them; see
[integration.md](integration.md#binding-records-to-template-controls).

---

## Table Metadata

| Method | Returns |
|---|---|
| `getRecordTableInfo()` | `Prado\Data\Common\TDbTableInfo` for the record's table on the record's connection |
| `getRecordGateway()` | The `TActiveRecordGateway` |
| `getRecordManager()` (static) | The `TActiveRecordManager` singleton |
| `getDbConnection()` / `setDbConnection($conn)` | The record's connection; defaults to the manager's connection |
| `getColumnValue($column)` / `setColumnValue($column, $value)` | Property access by physical column name |

`TDbTableInfo` exposes `getColumns()`, `getColumn($name)`, `getPrimaryKeys()`, `getForeignKeys()`, `getTableName()`, `getTableFullName()`, and `getIsView()`. Each column is a `TDbTableColumn` with `getDbType()`, `getPHPType()`, `getAllowNull()`, `getDefaultValue()`, `getIsPrimaryKey()`, `hasSequence()`, and `getColumnSize()`.

```php
foreach (UserRecord::finder()->getRecordTableInfo()->getColumns() as $name => $column) {
    echo $name, ': ', $column->getDbType(), PHP_EOL;
}
```

---

## Serialization

A record serializes with `serialize()` and survives a session or cache round trip.

- `_getZappableSleepProps()` drops the connection, so credentials and the PDO handle are not stored.
- The record state, column values, and relation values are stored.
- `__wakeup()` rebuilds the column mapping and relation tables for the class.
- After `unserialize()`, `getDbConnection()` returns the class override or the manager connection.

A subclass that leaves out more properties overrides `_getZappableSleepProps(&$exprops)`, calls the parent first, and appends to `$exprops`.

---

## InvalidFinderResult

`TActiveRecord::__call()` handles the dynamic prefixes `with`, `findBy`, `findAllBy`, `deleteBy`, and `deleteAllBy`, and passes `dy` and `fx` names to `TComponent`. Any other method name is an invalid finder, and so is a `with<Property>()` call that names no relation. The `InvalidFinderResult` setting decides the outcome.

| `TActiveRecordInvalidFinderResult` | `$finder->noSuchMethod()` | `$finder->withNoSuchRelation()` |
|---|---|---|
| `Exception` (default) | throws `TActiveRecordException` `ar_invalid_finder_method` | throws `TActiveRecordException` `ar_invalid_relation_method` |
| `Null` (default of version 1) | returns `null` | returns `null` |

A mistyped method name, such as `$record->sav()`, therefore throws. Set `InvalidFinderResult="Null"` on `TActiveRecordConfig` for an application that relies on `null`.

The setting is read in this order:

1. The record's own `InvalidFinderResult` property, when not `null`.
2. `TActiveRecordManager::getInvalidFinderResult()`, set by the `InvalidFinderResult` attribute of `TActiveRecordConfig`.

```php
UserRecord::finder()->setInvalidFinderResult(TActiveRecordInvalidFinderResult::Null);
UserRecord::finder()->setInvalidFinderResult(null); // back to the manager setting
```

`TActiveRecordInvalidFinderResult` is a `TEnumerable` with the constants `Null` and `Exception`. Both the string and the constant are accepted. A dynamic finder whose name matches no column throws `TDbException` regardless of this setting.

---

## Read-Only Records and Views

`TABLE` may name a database view. Finders work on a view like a table. Writes depend on the view's primary key metadata:

- The view reports no primary key → `save()` on a loaded record throws `TDbException` (`dbtablegateway_no_primary_key_found`), and `delete()` throws `TActiveRecordException` (`ar_no_primary_key_found`). `save()` on a new record sends an `INSERT`, and the database accepts or rejects it.
- The view reports a primary key → the statements are sent, and the database decides.

To make a record class read-only in code, stop the change events. The message file defines `ar_readonly_exception` for this purpose.

```php
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;

class SalesSummary extends TActiveRecord
{
    const TABLE = 'v_sales_summary';

    public $region;
    public $total;

    public function onInsert($param)
    {
        throw new TActiveRecordException('ar_readonly_exception', static::class);
    }

    public function onUpdate($param)
    {
        throw new TActiveRecordException('ar_readonly_exception', static::class);
    }

    public function onDelete($param)
    {
        throw new TActiveRecordException('ar_readonly_exception', static::class);
    }
}
```

Setting `$param->IsValid = false` in those methods instead makes `save()` and `delete()` return `false` without a statement. See [Events](events.md).

---

## Transactions

The record's connection provides transactions.

```php
$finder = UserRecord::finder();
$finder->getDbConnection()->setActive(true);
$transaction = $finder->getDbConnection()->beginTransaction();
try {
    $user = $finder->findByPk('admin');
    $user->email = 'root@example.com';
    $user->save();
    $transaction->commit();
} catch (\Exception $e) {
    $transaction->rollBack();
    throw $e;
}
```

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Record Classes

## See Also

- [Finders](finders.md): loading, counting, and deleting rows
- [Relations](relations.md): `$RELATIONS` and related records
- [Events](events.md): `OnInsert`, `OnUpdate`, `OnDelete`
- [Prado Integration](integration.md): connections and the manager
- [Security](security.md): assigning request data to a record
- [Testing Records](testing.md): records in a test
- [Error Reference](errors.md): every error code
- [API Index](api.md#tactiverecord): every public method of `TActiveRecord`
