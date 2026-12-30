[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Upgrading to 2.0

# Upgrading from 1.x to 2.0

A record class, a module definition, and a template written for version 1 run on 2.0. Version 2.0 changes some defaults and adds features that a class opts into. This page lists the changes that can alter the result of existing code, the setting that restores each 1.x result, and the order in which to adopt the new features.

An application that still uses the Active Record bundled with the framework moves to the package first; see the [migration guide](migration.md).

## Requirements

| | 1.0.0 | 1.1 | 2.0 |
|---|---|---|---|
| PHP | 8.1 | 8.2 | 8.2 |
| PRADO | 4.3.3 or 4.4 | 4.4 | 4.4 |
| Class names and namespaces | `Prado\Data\ActiveRecord\...` | the same | the same |

```sh
composer require pradosoft/prado-activerecord:^2.0
```

Until 2.0.0 is tagged, the code is on the `v2` branch: `composer require pradosoft/prado-activerecord:2.x-dev`.

## Steps

1. Upgrade to the newest 1.x release and run the application's tests. The 1.x fixes are part of 2.0, so a failure here is not caused by 2.0.
2. Search the code for the patterns in [What to search for](#what-to-search-for).
3. Install 2.0 with the two compatibility settings below, and run the tests.
4. Remove one compatibility setting at a time and fix what it shows.
5. Adopt the new features class by class, in the order of [Adopting the 2.0 features](#adopting-the-20-features).

```xml
<module id="db" class="TActiveRecordConfig" ConnectionID="main"
        InvalidFinderResult="Null" LazyLoading="Single" />
```

These two settings restore the 1.x result of a mistyped method and of a lazy relation read. The other changes have no global switch; the tables name the call that restores each one.

## Changed Behavior

### Records and finders

| Area | 1.x | 2.0 | To keep the 1.x behavior |
|---|---|---|---|
| `findByPk()` with more values than the key has columns, such as `findByPk(1, 2)` on a one-column key | the extra values are ignored | throws `TActiveRecordException` (`ar_primary_key_is_scalar` or `ar_pk_value_count_mismatch`) | pass one value per key column |
| `delete()` on a record whose table has no primary key | returns `false` | throws `TActiveRecordException` (`ar_no_primary_key_found`) | delete with `deleteAll()` and a condition |
| A composite key with too few values | PHP warning or `TDbException` (`dbtablegateway_pk_value_count_mismatch`) | throws `TActiveRecordException` (`ar_pk_value_count_mismatch`) | catch `TActiveRecordException` |
| Unknown method on a record, such as `$record->sav()` | returns `null` | throws `TActiveRecordException` (`ar_invalid_finder_method`) | `InvalidFinderResult="Null"` on `TActiveRecordConfig` |
| Constructor data, `copyFrom()`, and `setColumnValue()` with a name that is no column, relation, or setter of the record class | an unknown name throws `TInvalidOperationException`; an event name, a private member, or a setter of `TActiveRecord`, such as `DbConnection`, is set | throws `TActiveRecordException` (`ar_property_not_assignable`) | none; set the connection with `setDbConnection()` and attach a handler with `attachEventHandler()` |
| `with<Property>()` that names no relation | returns `null` | throws `TActiveRecordException` (`ar_invalid_relation_method`) | the same setting |
| `deleteAll()` without a condition | deletes every row | throws `TActiveRecordException` (`ar_delete_all_unconditional`) | call `deleteAllRecords()` |
| `save()` of a loaded record | writes every column | writes the modified columns; no statement when none differs | `setRecordSnapshot(null)` before `save()` |
| Finder queries | `SELECT *` | select the declared columns by name | set `Select` on a criteria |
| A table column the class does not declare | every finder throws | the column is not read and not written | declare the property |
| A typed scalar property (`int`, `float`, `bool`, `string`) | PHP converts the driver's value | the package converts the driver's value in the same way | none needed |
| A typed property and a driver value that does not fit, such as `'abc'` for `int` | `TypeError` | `TypeError` | declare a [cast](attributes.md#casts) or widen the type |

### Relations

| Area | 1.x | 2.0 | To keep the 1.x behavior |
|---|---|---|---|
| `with<Property>()` and a condition declared on the relation | condition ignored | condition applied | pass a criteria to `with<Property>()` |
| First read of a relation property on a record of a result of several | one query per record | one query for every record of the result | `LazyLoading="Single"` on `TActiveRecordConfig` |
| A method call named as a relation, such as `$team->players()` | returns `null` | returns a `TActiveRecordQuery` over the related rows | none; rename a call that relied on `null` |
| `TActiveRecordBelongsTo::updateAssociatedRecords()` when the related record is not saved | returns `true` | returns `false` | none |

### Events

| Area | 1.x | 2.0 | To keep the 1.x behavior |
|---|---|---|---|
| A handler of `OnInsert`, `OnUpdate`, or `OnDelete` attached to `RecordClass::finder()` | never called | called for every record of the class, with the record as sender | attach the handler to the record instance |
| `OnUpdate` when `save()` finds no modified column | raised, then an `UPDATE` of every column | raised, no statement | `setRecordSnapshot(null)` before `save()` |

### Connections

| Area | 1.x | 2.0 | To keep the 1.x behavior |
|---|---|---|---|
| `transaction()` and `TActiveRecordQuery::insert()` on a connection that is not a `TDbConnection` | not available | throw `TActiveRecordException` (`ar_transaction_connection`) | none; both are new |

### Scaffold

| Change | To keep the 1.x behavior |
|---|---|
| The edit view adds a `null` check box to check box, date, time, and year inputs of columns that allow null. Blank text of a string column that allows null writes null unless the record holds an empty string. A null value of a loaded record shows as null where 1.x showed the column default. | `NullInputs="false"` on the edit view, or `EditView.NullInputs="false"` on a `TScaffoldView` |
| The `save` command stops and the form stays open when `save()` returns false or the row is stale. 1.x closed the form. | none; handle `OnSaveFailed` |
| `TScaffoldEditView.tpl` has a `_message` label above the buttons. | a custom template without the label shows no message |

`Columns`, `ExcludedColumns`, and `ReadOnlyColumns` are new and empty by default. See [Scaffold](scaffold.md).

## What to Search For

| Pattern in the application | Why |
|---|---|
| `->deleteAll()` with no argument | throws in 2.0; use `deleteAllRecords()` where every row is meant |
| `if ($record->someMethod() === null)` on a method the class does not define | the call throws in 2.0 |
| A call such as `$team->players()` where `players` is a relation | returns a query in 2.0 |
| `save()` used to write a record back unchanged, for example to fire a database trigger | runs no statement in 2.0 |
| A record class that declares fewer properties than its table has columns | the other columns are not read and not written |
| `'condition'` or a fourth element in a `$RELATIONS` entry, together with `with<Property>()` | the condition now applies to the eager load |
| `attachEventHandler('OnInsert', ...)` on a finder | the handler now runs |
| A custom `TScaffoldEditView` template | add the `_message` label to show save errors |
| A subclass of `TActiveRecordGateway` named in `GatewayClass` | run its tests; a loaded record updates its modified columns only, and finders pass a select list |

## Adopting the 2.0 Features

Each feature is optional and applies to the class that declares it. A class can mix the version 1 members with attributes. This order keeps each step small.

| Step | Change | Effect | Page |
|---|---|---|---|
| 1 | Type the column properties: `public ?int $id = null;` | values arrive in the declared type on every driver | [Attributes](attributes.md#typed-properties) |
| 2 | Replace `TABLE`, `$COLUMN_MAPPING`, and `$RELATIONS` with attributes | the mapping sits on the property it describes | [Attributes](attributes.md) |
| 3 | Add casts for enums, dates, and JSON | a property holds an enum case, a `DateTimeImmutable`, or an array | [Attributes](attributes.md#casts) |
| 4 | Replace criteria strings with `RecordClass::query()` | values are bound, `with()` loads relations for the whole result | [Queries](queries.md) |
| 5 | Wrap multi-record writes in `RecordClass::transaction()` | commit, rollback, savepoints, and retry after a deadlock | [Transactions](transactions.md) |
| 6 | Add `#[TRecordVersion]` to rows that several users edit | a stale `save()` throws `TActiveRecordStaleException` | [Attributes](attributes.md#optimistic-locking) |
| 7 | Add `#[TRecordCreatedAt]`, `#[TRecordUpdatedAt]`, `#[TRecordDeletedAt]` | times are written by the record; `delete()` keeps the row | [Timestamps](timestamps.md) |
| 8 | Move schema changes into migration classes | `prado-cli migrate/up` applies them in order | [Migrations](migrations.md) |
| 9 | Replace `onInsert()`-style overrides and counting loops with `#[TRecordEventHandler]`, `withCount()`, and `#[THasManyThrough]` where they fit | one method per concern; one query per count or path | [Events](events.md#handler-methods-by-attribute), [Queries](queries.md#counting-related-rows), [Relations](relations.md#relations-through-other-relations) |

`prado-cli activerecord/generate <table> <output> --attributes --namespace=App\Records` writes a class in the 2.0 form for an existing table, and `generate-all` adds the relations it reads from the foreign keys. See [Command Line](cli.md#classes-with-attributes).

### A class before and after

```php
// 1.x
class PlayerRecord extends TActiveRecord
{
    const TABLE = 'players';
    public static $COLUMN_MAPPING = ['player_name' => 'name'];
    public static $RELATIONS = ['team' => [self::BELONGS_TO, 'TeamRecord', 'team_id']];

    public $id;
    public $team_id;
    public $name;
    public $team;
}

// 2.0
#[TRecordTable('players')]
class PlayerRecord extends TActiveRecord
{
    public ?int $id = null;
    public ?int $team_id = null;

    #[TRecordColumn('player_name')]
    public ?string $name = null;

    #[TBelongsTo(TeamRecord::class, 'team_id')]
    public ?TeamRecord $team;
}
```

- A column property keeps a default value. A typed property without a default reads as `null` in `save()` until it is assigned.
- A relation property has a type and no default value. That makes the first read load the relation.
- A relation property that keeps a default value, as in 1.x, loads through `with<Property>()` or `with()` only.

### Points to check per feature

| Feature | Check before use |
|---|---|
| Soft delete | Every finder and query of the class leaves out the deleted rows. A unique index on the table still counts them. Eager and lazy relation loads have no `withDeleted()` switch. |
| Optimistic locking | The check covers `save()` and `delete()` of a record. `deleteByPk()`, `deleteAll()`, `insertOrIgnore()`, `upsert()`, and set-based writes do not check or increment the version. |
| Date and time casts on Oracle | Set the session's `NLS_TIMESTAMP_FORMAT` and `NLS_DATE_FORMAT` when the connection opens. See [Column Types on the Servers](attributes.md#column-types-on-the-servers). |
| `insertOrIgnore()` and `upsert()` on SQL Server, Oracle, DB2, and Firebird | The `MERGE` statement needs a transaction. `transaction()` provides it. |
| `lockForUpdate()` | Call it inside a transaction. Oracle takes no row limit with the lock. SQLite has no row locks. |
| Identity map session | One object per row holds inside `TActiveRecord::session()` only. See [Session](session.md#limits). |
| Migrations on MySQL and Oracle | A schema statement commits on its own, so a failed migration can leave a part applied. See [Migrations](migrations.md). |

## Verifying the Upgrade

1. Run the application's tests with `InvalidFinderResult="Null"` and `LazyLoading="Single"`, then without them.
2. Set `LazyLoading="Log"` on a development system and read the log for relation reads that run one query per record.
3. Load a page with each Scaffold control and save a row with a null column.
4. Run `prado-cli help` and confirm `activerecord/generate`, `activerecord/generate-all`, and `migrate` are listed.

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Upgrading to 2.0

## See Also

- [Migration guide](migration.md): from the framework's bundled Active Record to the package
- [Changelog](../CHANGELOG.md): every change of 2.0.0
- [Mapping Attributes](attributes.md), [Queries](queries.md), [Transactions](transactions.md), [Timestamps and Soft Delete](timestamps.md), [Migrations](migrations.md)
- [Error Reference](errors.md): the error codes the changed defaults throw
- [Database Support](databases.md): the differences between the databases
