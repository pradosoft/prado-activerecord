[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Mapping Attributes

# Mapping Attributes

Version 2.0 declares a record class with PHP attributes and typed properties. The attributes are in `Prado\Data\ActiveRecord\Attributes`. A class written for version 1, with the `TABLE` constant, `$COLUMN_MAPPING`, and `$RELATIONS`, runs unchanged, and one class can use both forms.

```php
use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;

#[TRecordTable('teams')]
class TeamRecord extends TActiveRecord
{
    public ?int $id = null;

    #[TRecordColumn('team_name')]
    public string $name;

    /** @var PlayerRecord[] */
    #[THasMany(PlayerRecord::class, 'team_id')]
    public array $players;
}

#[TRecordTable('players')]
class PlayerRecord extends TActiveRecord
{
    public ?int $id = null;
    public ?int $team_id = null;
    public string $name;

    #[TBelongsTo(TeamRecord::class, 'team_id')]
    public ?TeamRecord $team;
}

$team = TeamRecord::finder()->findByPk(1);
$team->name;        // string, from the team_name column
$team->players;     // PlayerRecord[], one query on the first read
```

## Attributes

| Attribute | Target | Arguments | Version 1 member |
|---|---|---|---|
| `TRecordTable` | class | table name | `TABLE` constant, `table()` method |
| `TRecordColumn` | public property | column name, `cast` | `$COLUMN_MAPPING` entry |
| `TRecordConnection` | class | connection name | `getDbConnection()` override; see [Named connections](integration.md#named-connections) |
| `TRecordVersion` | public property | none | none; see [Optimistic Locking](#optimistic-locking) |
| `TRecordGenerated` | public property | `update` | none; see [Values the database generates](records.md#values-the-database-generates) |
| `TRecordCreatedAt`, `TRecordUpdatedAt` | public property | none | none; see [Timestamps and Soft Delete](timestamps.md) |
| `TRecordUuid` | public property | `version` (4 or 7) | none; see [UUIDs and the Current User](timestamps.md#uuids-and-the-current-user) |
| `TRecordCreatedBy`, `TRecordUpdatedBy` | public property | none | none; see [UUIDs and the Current User](timestamps.md#uuids-and-the-current-user) |
| `TRecordDeletedAt` | public property | none | none; the class soft-deletes, see [Timestamps and Soft Delete](timestamps.md#soft-delete) |
| `THasMany` | public property | record class, foreign key, condition, parameters, `cascade`, `inverse` | `$RELATIONS` entry with `HAS_MANY` |
| `THasOne` | public property | record class, foreign key, condition, parameters, `cascade`, `inverse` | `$RELATIONS` entry with `HAS_ONE` |
| `TBelongsTo` | public property | record class, foreign key, condition, parameters, `cascade` | `$RELATIONS` entry with `BELONGS_TO` |
| `TManyToMany` | public property | record class, association table, condition, parameters, `cascade` | `$RELATIONS` entry with `MANY_TO_MANY` |
| `TMorphTo` | public property | name, map of types | `$RELATIONS` entry with `MORPH_TO`; see [Polymorphic Relations](relations.md#polymorphic-relations) |
| `TMorphMany`, `TMorphOne` | public property | record class, name, type value, `inverse` | `$RELATIONS` entry with `HAS_MANY` or `HAS_ONE` and a condition on the type column |
| `THasManyThrough` | public property | record class, path of relation names | `$RELATIONS` entry with `HAS_MANY_THROUGH`; see [Relations Through Other Relations](relations.md#relations-through-other-relations) |
| `TRecordEventHandler` | method, repeatable | event name | an override of `onSaving()` and the other event methods; see [Events](events.md#handler-methods-by-attribute) |

Every argument after the record class is optional. The foreign key and association table arguments take the same strings as the third element of a `$RELATIONS` entry (see [Relations](relations.md)).

## Precedence

| Part | Order |
|---|---|
| table name | `TRecordTable` on the class or its nearest parent → `TABLE` constant → `table()` method → lower case class name |
| column of a property | `$COLUMN_MAPPING` entry → `TRecordColumn` → the property name, without regard to case |
| relation of a name | relation attribute → `$RELATIONS` entry |

An empty `TRecordTable` name throws `TActiveRecordException` (`ar_invalid_tablename_attribute`).

## Typed Properties

| Declaration | New record | Loaded record |
|---|---|---|
| `public ?int $id = null;` | `null` | the column value, converted by PHP to `int` |
| `public string $name;` | unassigned; reads as `null` in `save()`, `toArray()`, and `getViewData()` | the column value |
| `public bool $active = true;` | `true` | the column value, converted by PHP to `bool` |

- PHP converts a scalar column value to a scalar property type. MySQL returns `"5"` for an integer column, and an `int` property receives `5`.
- A `NULL` column value needs a nullable property type. A non-nullable property throws `TypeError` when a row with `NULL` loads.
- An unassigned property of a `NOT NULL` column without a default throws `TActiveRecordException` (`ar_value_must_not_be_null`) on `save()`.
- A backed enum or date-time property type selects a cast (see [Casts](#casts)).

## Casts

A cast converts one column between its database value and the property value. Casts are in `Prado\Data\ActiveRecord\Casts`.

| Property | Cast | Database value | Property value |
|---|---|---|---|
| type is a backed enum | `TEnumCast`, from the type | the backing value | the enum case |
| type is `DateTimeImmutable`, `DateTime`, or `DateTimeInterface` | `TDateTimeCast`, from the type | `Y-m-d H:i:s` string | the date-time object |
| `#[TRecordColumn(cast: TJsonCast::class)]` | `TJsonCast` | JSON text | array, scalar, or `stdClass` |
| `#[TRecordColumn(cast: ...)]` | any `IRecordCast` | what `toDatabase()` returns | what `fromDatabase()` returns |

```php
enum UserStatus: string
{
    case Active = 'active';
    case Banned = 'banned';
}

#[TRecordTable('users')]
class UserRecord extends TActiveRecord
{
    public ?int $id = null;
    public UserStatus $status = UserStatus::Active;
    public ?DateTimeImmutable $created = null;

    #[TRecordColumn('born', cast: new TDateTimeCast(format: TDateTimeCast::FORMAT_DATE))]
    public ?DateTimeImmutable $birthday = null;

    #[TRecordColumn(cast: TJsonCast::class)]
    public array $settings = [];
}

$user = UserRecord::finder()->findByPk(1);
$user->status;                     // UserStatus::Banned
$user->getColumnValue('status');   // 'banned'
```

- The property holds the PHP value. `getColumnValue()`, `toArray()`, and `toJSON()` return the database value. `setColumnValue()`, the constructor, `copyFrom()`, and `setViewData()` accept either form.
- A null is never passed to a cast.
- The attribute takes a cast object, or the name of a cast class without constructor arguments. A name that is not an `IRecordCast` class throws `TActiveRecordException` (`ar_cast_class_invalid`).
- A value the cast cannot convert throws `TActiveRecordException`: `ar_cast_enum_invalid`, `ar_cast_datetime_invalid`, or `ar_cast_json_invalid`.
- `TDateTimeCast` writes no fraction and no time zone by default. Pass a format, such as `'Y-m-d H:i:s.u'`, for a column that stores them. A string without a time zone is read in PHP's default time zone.
- `TJsonCast` decodes a string that is assigned through `setColumnValue()`, the constructor, `copyFrom()`, or `setViewData()`. Assign the property to store a PHP string as a JSON string.
- A condition parameter is not converted. Pass the database value: `find('status = ?', UserStatus::Banned->value)`.

A custom cast implements `IRecordCast`:

```php
final class TCsvCast implements IRecordCast
{
    public function fromDatabase(mixed $value): mixed
    {
        return is_array($value) ? $value : explode(',', (string) $value);
    }

    public function toDatabase(mixed $value): mixed
    {
        return is_array($value) ? implode(',', $value) : $value;
    }
}
```

### Column Types on the Servers

The casts run over each server's own column types in the database test suites.

| Server | Date and time column | JSON column |
|---|---|---|
| SQLite | `TIMESTAMP` | text |
| MySQL | `DATETIME` | `JSON` |
| PostgreSQL | `TIMESTAMP(0)` | `JSONB` |
| SQL Server | `DATETIME2(0)` | text |
| Firebird | `TIMESTAMP` | text |
| Oracle | `TIMESTAMP(0)`, with the session format below | text |
| IBM DB2 | `TIMESTAMP` | text |

- MySQL and PostgreSQL return a JSON column with their own spacing and key order. `TJsonCast` decodes it to the same value, and the record is unmodified after the read.
- Oracle converts text to and from a `TIMESTAMP` column with the session's `NLS_TIMESTAMP_FORMAT`, and a `DATE` column with `NLS_DATE_FORMAT`. Set the session format to the format of the cast when the connection opens. Without it, Oracle rejects the `Y-m-d H:i:s` string that `TDateTimeCast` writes.

```php
// Matches TDateTimeCast::FORMAT_DATETIME, 'Y-m-d H:i:s'.
$connection->createCommand("ALTER SESSION SET NLS_TIMESTAMP_FORMAT = 'YYYY-MM-DD HH24:MI:SS'")->execute();
$connection->createCommand("ALTER SESSION SET NLS_DATE_FORMAT = 'YYYY-MM-DD HH24:MI:SS'")->execute();
```

## Select List

A finder selects the table columns that the record class declares, by name and in table order. It does not select `*`.

```php
#[TRecordTable('users')]
class UserNameRecord extends TActiveRecord
{
    public ?int $id = null;
    public ?string $username = null;
}

UserNameRecord::finder()->findAll();   // SELECT "id", "username" FROM "users"
```

| Finder | Select list |
|---|---|
| `find()`, `findAll()`, `findByPk()`, `findAllByPks()`, dynamic finders | the declared columns |
| relation queries, the `MANY_TO_MANY` join included | the declared columns of the related class |
| a criteria with its own `Select` | that list |
| `findBySql()`, `findAllBySql()` | the SQL as written; an undeclared result column is ignored |
| a schemaless table, or a criteria that is not a `TSqlCriteria` | every field |

- A record class can declare a subset of a table. A column it leaves out is not read, and `save()` does not write it.
- A column that is added to the table reaches no record class that has no property for it. This holds while cached table metadata is older than the table, so the column can be added before the class is deployed.
- The related class of a `HAS_MANY` or `HAS_ONE` relation declares its foreign key column, and the related class of a `BELONGS_TO` relation declares its primary key. The relation matches records by these values.

## Change Tracking

A record keeps the database values of its column properties from the last read or write. `save()` updates the columns that differ.

```php
$user = UserRecord::finder()->findByPk(1);
$user->status = UserStatus::Active;

$user->getIsModified();                      // true
$user->getModifiedPropertyNames();           // ['status']
$user->getOriginalColumnValue('status');     // 'banned'
$user->save();                               // UPDATE users SET status = :status WHERE id = :id
$user->save();                               // true; no statement runs
```

| Record | Snapshot | `save()` writes |
|---|---|---|
| read by a finder or a relation | the row | the modified columns |
| after `save()` inserts or updates it | the written values | the modified columns |
| new | none | an insert of the non-null columns |
| after `insertOrIgnore()` or `upsert()` | none; the row may hold values of an existing row | every column |
| built by `createRecord()` alone, or after `setRecordSnapshot(null)` | none | every column |

- The comparison uses database values. A date-time object or an array that is changed in place is modified.
- Scalars compare as strings, so `5` and `'5'` are equal.
- A property with a getter and setter is outside the snapshot and is written by every update.
- Two records of one row that change different columns both keep their change. Version 1 wrote every column, so the second save restored the first record's old values.
- A column that an insert left to its database default is not overwritten with `NULL` by a later update.
- `acceptRecordChanges()` takes the current values as the row without writing them.
- `OnUpdate` is raised for a `save()` that writes nothing.

## Optimistic Locking

`TRecordVersion` marks the integer property that counts the writes of a row. A record class with a version property detects a row that another writer changed after the record read it.

```php
#[TRecordTable('articles')]
class ArticleRecord extends TActiveRecord
{
    public ?int $id = null;
    public ?string $title = null;

    #[TRecordVersion]
    public ?int $version = null;
}

$mine = ArticleRecord::finder()->findByPk(1);     // version 3
$theirs = ArticleRecord::finder()->findByPk(1);   // version 3

$theirs->title = 'Theirs';
$theirs->save();   // UPDATE articles SET title = ?, version = 4 WHERE id = ? AND version = ?

$mine->title = 'Mine';
$mine->save();     // throws TActiveRecordStaleException: no row has id 1 and version 3
```

| Operation | Version |
|---|---|
| `save()` of a new record | a `null` version is written as 1; a given version is kept |
| `save()` of a loaded record with changes | the row is matched by its key and the version the record read; the version is written one higher and the property is updated |
| `save()` of a loaded record without changes | no statement; the version is unchanged |
| `delete()` | the row is matched by its key and the version the record read |
| update or delete matches no row | `TActiveRecordStaleException` (`ar_record_stale`); the record keeps its values, its changes, and its state |

- The gateway writes the version. A value the application assigns to the property of a loaded record is not written.
- A row whose version column is `NULL` matches with `IS NULL` and is written as 1, so the column can be added to a table that has rows.
- A record class has one version property. `TRecordColumn` names its column when the names differ. The attribute also works on an untyped property of a version 1 style class.
- A stale record is resolved by the application: read the row again, apply the change, and save.
- The check covers `save()` and `delete()` of a record. `deleteByPk()`, `deleteAll()`, `insertOrIgnore()`, `upsert()`, and SQL run on the connection do not check or increment the version. A schemaless table has no version check. `upsert()` of a record with no version writes version 1, also to the row it updates.
- The version increment changes the row, so a driver that reports changed rows, such as MySQL, reports one row for every successful versioned update.

## Relation Properties

| Property declaration | Loading |
|---|---|
| typed, without a default value: `public array $players;` | on the first read, and by `with<Property>()` |
| with a default value: `public array $players = [];` | by `with<Property>()` and `fetchResultsFor()` only |
| untyped: `public $players;` | by `with<Property>()` and `fetchResultsFor()` only |

- A relation that loads on the first read keeps its result. `isset()` reports whether it is loaded and not null, without loading it. `unset()` discards the result.
- Assigning the property sets the value and no query runs.
- `cascade: true` on a relation attribute saves the related records of the property when the record is saved. See [Cascade on save](relations.md#cascade-on-save).
- `with<Property>()` without arguments uses the condition and parameters the relation declares. A criteria argument replaces them. Version 1 ignored the declared condition in `with<Property>()`.
- The property type documents the value. PHP does not check it for a relation that loads on the first read, because the record keeps the value outside the property.

## Reading a Definition

`TActiveRecordDefinition` holds what a record class states. One definition is built per class per process.

```php
$definition = TeamRecord::getRecordDefinition();
$definition->getTableName();                 // 'teams'; null without TRecordTable
$definition->getColumnMapping();             // ['id' => 'id', 'name' => 'name', 'team_name' => 'name', 'players' => 'players']
$definition->getRelations();                 // ['players' => ['players', ['HAS_MANY', PlayerRecord::class, 'team_id']]]
$definition->getLazyRelationProperties();    // ['players']
```

`TActiveRecordDefinition::of(TeamRecord::class)` returns the same object without a record.

| Method | Returns |
|---|---|
| `getClassName()` | the record class |
| `getTableName()` | the table that `TRecordTable` states; null when no attribute states one |
| `getConnectionName()` | the connection name that `TRecordConnection` states; null for the default connection |
| `getPropertyNames()` | the public instance properties, in declaration order |
| `getColumnMapping()` | lower case column name => property name |
| `getScalarPropertyTypes()` | property name => `int`, `float`, `bool`, or `string`, for the typed scalar properties |
| `getCasts()` | property name => `IRecordCast` |
| `getRelations()` | lower case relation name => the property and its declaration |
| `getLazyRelationProperties()` | the relation properties that load on the first read |
| `getCascadeRelations()` | the relation properties with `cascade: true` |
| `getVersionProperty()` | the property with `TRecordVersion`; null when the class has none |
| `getCreatedAtProperty()`, `getUpdatedAtProperty()`, `getDeletedAtProperty()` | the property with that time attribute; null when the class has none |
| `getCreatedByProperty()`, `getUpdatedByProperty()` | the property with that user attribute; null when the class has none |
| `getUuidProperties()` | property name => UUID version, for the properties with `TRecordUuid` |
| `getGeneratedProperties()` | property name => whether an update reads the value back, for the properties with `TRecordGenerated` |
| `getEventHandlers()` | lower case event name => the methods with `TRecordEventHandler` |
| `getIsUninitializedProperty($name)` | true for a typed property without a default value |

The [API Index](api.md#tactiverecorddefinition) lists the signatures.

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Mapping Attributes

## See Also

- [Record Classes](records.md): the version 1 declarations, record state, and `copyFrom()`
- [Relations](relations.md): the relation types and their loading
- [Timestamps and Soft Delete](timestamps.md): the time, UUID, and user attributes
- [Events](events.md): `TRecordEventHandler`
- [Command Line](cli.md): generating a class with attributes
- [API Index](api.md#attributes): every attribute class
