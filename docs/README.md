[prado-activerecord](../README.md) -> ActiveRecord Docs

# ActiveRecord Documentation

Active Record wraps one row of a database table or view in a PHP object. A record class extends `TActiveRecord`, declares one public property per column, and reads and writes its row through `find*()`, `save()`, and `delete()`. Table metadata (columns, primary keys, foreign keys) comes from the PRADO `Prado\Data` layer, so one record class works on MySQL/MariaDB, PostgreSQL, SQLite, Firebird/InterBase, SQL Server, Oracle, and IBM DB2. The package also ships the Scaffold controls, which build list, search, and edit views from a record class, and the `prado-cli activerecord` command, which generates record classes from tables.

## Contents

| Section | Description |
|---|---|
| [Migration](migration.md) | Moving from the framework-bundled Active Record to this package |
| [Upgrading to 2.0](upgrading.md) | Changed behavior from 1.x, the settings that restore it, what to search for, and the order to adopt the 2.0 features |
| [Prado Integration](integration.md) | Registering `TActiveRecordConfig` as an application module, connection and cache settings, multiple connections, manager and gateway events, binding records to template controls |
| [Quick Start](quickstart.md) | Minimal working example: install, module, table, record class, find, save, delete |
| [Tutorial](tutorial.md) | A notes application from an empty directory: install, `application.xml`, migrations with the schema builder, record classes with attributes, finders, queries, relations, a transaction, and a Scaffold page |
| [Record Classes](records.md) | `TABLE` and `table()`, columns, insert or ignore and upsert, `finder()`, primary keys, record state, `copyFrom()`, `toArray()`, serialization, `InvalidFinderResult`, read-only records |
| [Finders](finders.md) | `find`, `findAll`, `findByPk`, `findAllByPks`, `findBySql`, `count`, `deleteAll`, dynamic finders, parameter binding, `TActiveRecordCriteria` |
| [Queries](queries.md) | `TActiveRecordQuery` (2.0): `query()`, `where()` and its forms, ordering and limits, `all`, `one`, `count`, aggregates, `chunk()`, `each()` and `stream()`, set-based `update()`, `insert()` and `delete()`, `join()`, `groupBy()` and `rows()`, `with()` and nested eager loading, `withCount()`, `rowsInto()`, relations as queries |
| [Relations](relations.md) | `$RELATIONS`, the relation types, foreign key detection, `with<Relation>()`, lazy loading, saving related records, polymorphic relations, relations through other relations |
| [Events](events.md) | `OnSaving`, `OnInsert`, `OnUpdate`, `OnDelete`, the after events `OnInserted`, `OnUpdated`, `OnSaved`, `OnDeleted`, `OnLoaded`, the command events, and their order during `save()` and `delete()` |
| [Timestamps and Soft Delete](timestamps.md) | `TRecordCreatedAt`, `TRecordUpdatedAt`, `TRecordDeletedAt` (2.0): the times a write sets, soft `delete()`, `restore()`, `forceDelete()`, `withDeleted()` and `onlyDeleted()`; `TRecordUuid`, `TRecordCreatedBy`, `TRecordUpdatedBy` |
| [Identity Map Session](session.md) | `TActiveRecord::session()` and `TActiveRecordSession` (2.0): one object per row, the refresh of an unmodified record, weak references |
| [Transactions](transactions.md) | `transaction()` (2.0): commit and rollback of a function, savepoints for nested calls, retry after a deadlock, `lockForUpdate()`, the statements per driver |
| [Scaffold](scaffold.md) | `TScaffoldView`, `TScaffoldListView`, `TScaffoldEditView`, `TScaffoldSearch`, edit renderers, input builders, `style.css` |
| [Command Line](cli.md) | `prado-cli activerecord/generate` and `activerecord/generate-all` |
| [Migrations](migrations.md) | `TMigration`, `prado-cli migrate/status`, `up`, `down`, and `create`, the schema builder, the version table, transactions per database, `TMigrationManager` (2.0) |
| [Database Support](databases.md) | The seven databases: driver names, the feature matrix, the statements of `insertOrIgnore()` and `upsert()`, the column types of the schema builder, the Scaffold controls, and notes per database |
| [Security](security.md) | Which arguments are bound and which are SQL text, sorting and paging by request input, assigning request data, the write guards, output, the command line, serialization |
| [Testing Records](testing.md) | An in-memory SQLite connection per test, the state to reset, fixed times and UUIDs, counting statements, migrations in a test |
| [Error Reference](errors.md) | Every `ar_*` error code: the message, when it is thrown, and what to do |
| [API Index](api.md) | Every class with its constants and public methods, generated from the docblocks |

## TActiveRecord Quick Reference

`finder()` is static. Every other method is called on the finder instance (`UserRecord::finder()`) or on a record object. `...$params` stands for the parameter forms listed in [Finders](finders.md#parameter-binding).

| Method | Returns |
|---|---|
| `finder($className = __CLASS__)` | The shared finder instance for the class |
| `query()` | Static. A `TActiveRecordQuery` over the table of the class; see [Queries](queries.md) |
| `find($criteria, ...$params)` | One record, or `null` |
| `findAll($criteria = null, ...$params)` | Array of records; empty array when nothing matches |
| `findByPk($keys)` | One record by primary key, or `null` |
| `findAllByPks($keys)` | Array of records for a list of primary keys |
| `findBySql($sql, ...$params)` | One record from a full SQL statement, or `null` |
| `findAllBySql($sql, ...$params)` | Array of records from a full SQL statement |
| `findAllByIndex($criteria, $fields, $values)` | Array of records where `(fields) IN (values)` |
| `count($criteria = null, ...$params)` | `int` row count |
| `findBy<Columns>(...)` | One record, or `null` (dynamic finder) |
| `findAllBy<Columns>(...)` | Array of records (dynamic finder) |
| `with<Relation>(...)` | Relation handler; call a finder method on it to load related records |
| `getRelationQuery($name)`, `<relation>()` | A `TActiveRecordQuery` over the related rows of the record |
| `linkRelation($name, $targets)`, `unlinkRelation($name, $targets = null)` | `int` association rows added or deleted for a `MANY_TO_MANY` relation |
| `syncRelation($name, $targets)` | The added and deleted pairs after matching the association rows to a list |
| `save()` | `true` when the row is inserted or updated, `false` otherwise |
| `saveWith(...$relations)` | `true` when the record and the related records of the named relations are saved, in one transaction |
| `insertOrIgnore()` | Last insert id or `true` when the row is inserted; `false` when it conflicts |
| `upsert($updateData = null, $conflictColumns = null)` | Last insert id or `true` when the row is inserted or updated, `false` otherwise |
| `delete()` | `true` when the row is deleted, `false` otherwise |
| `deleteByPk($keys)`, `deleteAllByPks($keys)` | `int` number of rows deleted |
| `deleteAll($criteria, ...$params)` | `int` number of rows deleted; a condition is required |
| `deleteAllRecords()` | `int` number of rows deleted; every row of the table |
| `deleteBy<Columns>(...)`, `deleteAllBy<Columns>(...)` | `int` number of rows deleted (dynamic finder) |
| `copyFrom($data)` | Nothing; copies an array or object into the record |
| `toArray()`, `toJSON()` | Column values as an array, or as a JSON string |
| `getRecordColumnValues()` | Public non-relation property values by property name; the values a schemaless table stores |
| `equals($record, $strict = false)` | `true` when the primary key values match |
| `getRecordTableInfo()` | `TDbTableInfo` for the record's table |
| `getDbConnection()`, `setDbConnection($conn)` | The record's connection; without its own, the manager's current connection |

## Relation Type Constants

The first element of a `$RELATIONS` entry is one of these `TActiveRecord` constants. See [Relations](relations.md).

| Constant | Value | Meaning |
|---|---|---|
| `TActiveRecord::BELONGS_TO` | `'BELONGS_TO'` | This table holds a foreign key to the related table. The property holds one record or `null`. |
| `TActiveRecord::HAS_ONE` | `'HAS_ONE'` | One row of the related table holds a foreign key to this table. The property holds one record. |
| `TActiveRecord::HAS_MANY` | `'HAS_MANY'` | Many rows of the related table hold a foreign key to this table. The property holds an array. |
| `TActiveRecord::MANY_TO_MANY` | `'MANY_TO_MANY'` | An association table links the two tables. The property holds an array. |
| `TActiveRecord::MORPH_TO` | `'MORPH_TO'` | A type column and an id column of this table name one record of any of several classes (2.0). Read-only. |
| `TActiveRecord::HAS_MANY_THROUGH` | `'HAS_MANY_THROUGH'` | A path of other relations reaches the related table (2.0). The property holds an array and is read-only. |

---

[prado-activerecord](../README.md) -> ActiveRecord Docs

## See Also

- [Prado Integration](integration.md): module registration, `TActiveRecordConfig`, connection wiring
- [Record Classes](records.md): defining a record class
- [Mapping Attributes](attributes.md): declaring the table, columns, and relations with PHP attributes and typed properties, casts, change tracking, optimistic locking (2.0)
- [Finders](finders.md): loading, counting, and deleting rows
- [Queries](queries.md): the fluent query, eager loading, and relations as queries (2.0)
- [Transactions](transactions.md): `transaction()` and savepoints (2.0)
- [Identity Map Session](session.md): one object per row (2.0)
- [Timestamps and Soft Delete](timestamps.md): time attributes and soft delete (2.0)
