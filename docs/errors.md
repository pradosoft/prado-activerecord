[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Error Reference

# Error Reference

Each Active Record and Scaffold exception of the package carries an error code that selects its message. This page lists each code with its message, the condition that throws it, and the fix. It covers how to catch and read an exception, the codes by area, and the codes that the package does not throw. It applies to version 2.0.

---

## Catching and Reading Errors

| Exception class | Extends | Thrown for |
|---|---|---|
| `TActiveRecordException` | `Prado\Exceptions\TDbException` | most codes |
| `TActiveRecordConfigurationException` | `TActiveRecordException` | configuration and class declaration errors |
| `TActiveRecordStaleException` | `TActiveRecordException` | a version conflict |
| `Prado\Exceptions\TConfigurationException` | `Prado\Exceptions\TSystemException` | the Scaffold codes |

A code marked (configuration) throws `TActiveRecordConfigurationException`. The code marked (stale) throws `TActiveRecordStaleException`. A code in the Scaffold section throws `TConfigurationException`. Every other code throws `TActiveRecordException`.

The package classes are in `Prado\Data\ActiveRecord\Exceptions`. Every class in the table descends from `Prado\Exceptions\TException`.

| Method | Returns |
|---|---|
| `getErrorCode()` | the code, such as `ar_save_invalid` |
| `getMessage()` | the formatted message |
| `getErrorArguments()` | the message arguments as strings, in placeholder order |

```php
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordStaleException;

try {
    $user->save();
} catch (TActiveRecordStaleException $e) {
    $user = UserRecord::finder()->findByPk($user->id); // another writer changed the row
} catch (TActiveRecordException $e) {
    if ($e->getErrorCode() !== 'ar_value_must_not_be_null') {
        throw $e;
    }
    [$class, $table, $column] = $e->getErrorArguments();
}
```

- Compare `getErrorCode()`, not the message text. A translation changes the text.
- A statement the database rejects throws a `TDbException` of the framework. `catch (TActiveRecordException $e)` does not catch it.

### Message Files

The English messages are in `src/Data/ActiveRecord/Exceptions/messages.txt`. `composer.json` registers the file through `extra.prado.error-messages`, which a PRADO application loads for installed packages. Each message is an ICU MessageFormat pattern.

A translation uses the same codes. A file registered later overrides an earlier definition. Register one with `TException::addMessageFile()`, or through `extra.prado.error-messages` of a Composer package.

In the tables below, `{0:class}` stands for the placeholder `{0}` of the file, which holds the class.

---

## Configuration and Connections

These codes come from the module and the record manager. See [Prado Integration](integration.md).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_invalid_db_connection` | `Missing or invalid default database connection for ActiveRecord class '{0:class}', default connection is set by the DbConnection property of TActiveRecordManager.` | A record runs a statement and `getDbConnection()` returns no connection. | Configure `TActiveRecordConfig`, or set the connection of the manager or the record. |
| `ar_connections_invalid` (configuration) | `The Connections property holds '{0:pair}'; each pair is name=moduleID.` | `TActiveRecordConfig` initializes and a pair of its `Connections` property is not `name=moduleID`. | Write the property as comma-delimited `name=moduleID` pairs. |
| `ar_connection_unknown` (configuration) | `The record manager has no connection named '{0:name}'. Its connections: {1:registered names}.` | `getConnection()` on the record manager, or a record class with `#[TRecordConnection]`, names a connection that is not registered. | Add the name to `Connections` or register it with `addConnection()`. |
| `ar_connection_invalid` (configuration) | `The connection '{0:name}' is no data connection; give addConnection() a connection or a function that returns one.` | `addConnection()` receives a value that is neither a data connection nor callable, or the registered function returns something else on first use. | Pass a data connection, or a function that returns one. |

---

## Record Classes and Mapping

The class definition codes are raised when the package first reads the class. See [Record Classes](records.md), [Mapping Attributes](attributes.md), and [Events](events.md).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_invalid_tablename_attribute` | `The TRecordTable attribute of Active Record '{0:class}' must name a table.` | A finder or write resolves the table and `#[TRecordTable]` gives an empty name. | Give the attribute a table name. |
| `ar_invalid_tablename_property` | `Constant {0:class}::{1:constant} must be a valid database table name.` | A finder or write resolves the table and the `TABLE` constant is empty. | Set `TABLE` to the table name. |
| `ar_invalid_tablename_method` | `Method {0:class}::{1:method} must return a valid database table name.` | A finder or write resolves the table and `table()` returns an empty value. | Return the table name from `table()`. |
| `ar_uuid_version` (configuration) | `Property '{1:property}' of '{0:class}' asks for UUID version {2:version}; the versions are 4 and 7.` | A property has `#[TRecordUuid]` with a version other than 4 or 7. | Ask for version 4 or 7. |
| `ar_time_property_multiple` (configuration) | `Active Record '{0:class}' declares {1:attribute} on '{2:first property}' and '{3:second property}'; a record class has one such property.` | Two properties carry the same one of `TRecordCreatedAt`, `TRecordUpdatedAt`, `TRecordDeletedAt`, `TRecordCreatedBy`, or `TRecordUpdatedBy`. | Keep the attribute on one property. |
| `ar_version_multiple` (configuration) | `Active Record '{0:class}' declares TRecordVersion on '{1:first property}' and '{2:second property}'; a record class has one version property.` | Two properties carry `#[TRecordVersion]`. | Keep the attribute on one property. |
| `ar_event_handler_method` (configuration) | `Method '{1:method}' of '{0:class}' handles a record event; it is public or protected and not static.` | A method with `#[TRecordEventHandler]` is static, private, or abstract. | Declare the method public or protected, and neither static nor abstract. |
| `ar_event_handler_unknown` (configuration) | `Method '{1:method}' of '{0:class}' names the record event '{2:event}', which is none of: {3:valid events}.` | `#[TRecordEventHandler]` names an event that records do not raise. | Use one of the event names the message lists. |
| `ar_data_invalid` | `$data in {0:class}::copyFrom($data) must be an object or an array.` | The record constructor or `copyFrom()` receives data that is neither an object nor an array. | Pass an array or an object. |
| `ar_property_not_assignable` | `Data cannot set '{1:name}' of {0:class}: the name is not a column, a relation, or a property with a setter of the record class.` | The record constructor, `copyFrom()`, or `setColumnValue()` receives a name that is no column, relation, or record class setter, such as an unknown key, an event name, or `DbConnection`. | Remove the key from the data, or declare the property. Pass request data through a list of allowed keys; see [Security](security.md#assigning-request-data). |

---

## Casts

See [Casts](attributes.md#casts).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_cast_class_invalid` | `Cast '{0:cast}' of {1:class}::${2:property} must be a class that implements {3:interface}.` | A `cast:` string of `#[TRecordColumn]` is not a class that implements `IRecordCast`. | Name a cast class that implements `IRecordCast`, or pass a cast object. |
| `ar_cast_enum_class_invalid` | `TEnumCast needs a backed enum class, '{0:class}' given.` | `TEnumCast` is constructed with a class that is not a backed enum. | Pass a backed enum class. |
| `ar_cast_enum_invalid` | `'{0:value}' is not a backing value of enum {1:enum class}.` | `TEnumCast` converts a stored or assigned value that no case of the enum has. | Correct the value in the row or in the code, or add the case to the enum. |
| `ar_cast_datetime_class_invalid` | `TDateTimeCast needs a date-time class, '{0:class}' given.` | `TDateTimeCast` is constructed with a class that does not implement `DateTimeInterface`. | Pass a date-time class such as `DateTimeImmutable`. |
| `ar_cast_datetime_invalid` | `'{0:value or type}' cannot be read as a {1:date-time class}.` | `TDateTimeCast` converts a value it cannot read as a date and time, such as an empty string. | Store a value the date-time class can parse, or `NULL`. |
| `ar_cast_json_invalid` | `Invalid JSON value: {0:JSON error}` | `TJsonCast` reads text that is not valid JSON, or writes a value that cannot be encoded. | Correct the stored text or the assigned value. |

---

## Finders

See [Finders](finders.md). The first two codes are raised only when `InvalidFinderResult` is `Exception`, which is the default; see [InvalidFinderResult](records.md#invalidfinderresult).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_invalid_finder_class_name` | `Class name for finder($className) method must not be 'TActiveRecord', you should override the finder() method in your record class or pass in a valid record class name.` | `TActiveRecord::finder()` is called on the base class without a record class name. | Call `finder()` on the record class. |
| `ar_primary_key_is_scalar` | `Primary key '{1:column}' in table '{0:table}' is one column; '{2:values}' gives several values for one row.` | `findByPk()` receives several values and the table has a one-column primary key. | Pass one value, or call `findAllByPks()` for several rows. |
| `ar_pk_value_count_mismatch` | `Composite key value count mismatch for table '{0:table}': each row needs one value per primary key column.` | `findByPk()`, `findAllByPks()`, `deleteByPk()`, or `deleteAllByPks()` receives a set of values whose count differs from the columns of a composite primary key. | Pass one value per key column for each row. |
| `ar_invalid_finder_method` | `Unsupported Active Record finder method '{0:method}'.` | A call to an undefined method of a record is neither a dynamic finder nor a relation name. | Correct the method name. |
| `ar_invalid_relation_method` | `Active Record '{1:class}' has no relation '{0:relation}' for method '{2:method}'.` | A `with<Relation>()` call names a relation the class does not declare. | Declare the relation or correct the name. |

---

## Saving and Deleting

See [Record Classes](records.md) and [Timestamps and Soft Delete](timestamps.md).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_no_primary_key_found` | `Table '{0:table}' does not contain any primary key fields.` | `delete()` or `forceDelete()` is called on a record whose table or view reports no primary key. | Delete with `deleteAll()` and a condition, or declare a primary key. |
| `ar_save_invalid` | `Active Record '{0:class}' cannot be saved after it has been deleted.` | `save()` is called on a record that was deleted. | Create a new record instead of saving the deleted one. |
| `ar_save_failed` | `Active Record '{0:class}' was not saved: an event handler stopped the write, or the statement changed no row.` | `saveOrFail()` gets `false` from `save()`: an event handler stopped the write, or the statement changed no row. | Check the event handlers and confirm that the row exists. |
| `ar_delete_invalid` | `Active Record '{0:class}' must be retrieved or saved before it can be deleted, and cannot be deleted twice.` | `delete()` or `forceDelete()` is called on a record that is new or already deleted. | Delete a record that was loaded or saved, and delete it once. |
| `ar_delete_all_unconditional` | `{0:class}::deleteAll() needs a condition. Call deleteAllRecords() to delete every row of the table.` | `deleteAll()`, or `delete()` or `forceDelete()` on a query, has no condition. | Add a condition, or call `deleteAllRecords()` to delete every row. |
| `ar_value_must_not_be_null` | `Property '{0:class}::${2:column}' must not be null as defined by column '{2:column}' in table '{1:table}'.` | `save()`, `insertOrIgnore()`, or `upsert()` writes `null` to a column that does not allow it. | Set the property before the write. |
| `ar_generated_key` | `'{0:class}' has no primary key, so the generated column '{1:column}' cannot be read after a write.` | A write must read a `#[TRecordGenerated]` column back and the table has no primary key. | Add a primary key to the table, or remove the attribute. |
| `ar_soft_delete_undefined` | `Active Record '{0:class}' has no TRecordDeletedAt property, so it does not soft-delete.` | `restore()` is called on a class without a `#[TRecordDeletedAt]` property. | Add the property, or remove the call. |

---

## Optimistic Locking

See [Optimistic Locking](attributes.md#optimistic-locking).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_record_stale` (stale) | `The row of Active Record '{0:class}' was changed or deleted by another writer; no row has its key and version {1:loaded version}.` | A write or delete of a record with `#[TRecordVersion]`, including a soft delete, finds no row with its key and version. | Read the row again, apply the change, and save. |

---

## Relations

See [Relations](relations.md).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_undefined_relation_prop` | `Unable to find {1:class}::${2:array name}['{0:relation}'], Active Record relationship definition for property "{0:relation}" not found in entries of {1:class}::${2:array name}.` | `getRelationQuery()`, `saveWith()`, a relation write, or a query method such as `with()` or `join()` names an undeclared relation. | Declare the relation in `$RELATIONS` or with a relation attribute. |
| `ar_invalid_relationship` | `Invalid active record relationship.` | A relation entry has an unknown relation type. | Use one of the relation type constants of `TActiveRecord`. |
| `ar_relations_missing_fk` | `Unable to find foreign key relationships in table '{0:searched table}' that corresponds to table '{1:referenced table}'.` | A relation is loaded or queried and no matching foreign key is found between the tables. | Add the foreign key, or name the key columns in the relation. |
| `ar_mn_relation_keys_required` | `MANY_TO_MANY relationship to '{0:related class}' through schemaless association table '{1:association table}' requires both association key columns, declared as '{1:association table}.(sourceKey, foreignKey)'.` | A `MANY_TO_MANY` relation uses an association table without a schema and does not name both key columns. | Declare the table as `table.(sourceKey, foreignKey)`. |
| `ar_belongs_to_multiple_result` | `Expected one related record for a BELONGS_TO or HAS_ONE relationship but found several.` | Loading a `BELONGS_TO` or `HAS_ONE` relation finds several related rows for one record. | Make the related key unique, or declare the relation `HAS_MANY`. |
| `ar_relation_inverse_type` (configuration) | `Relation '{0:relation}' of '{1:class}' names an inverse relation; only a HAS_MANY or HAS_ONE relation has one.` | A relation other than `HAS_MANY` or `HAS_ONE` names an inverse relation. | Remove the inverse from the relation. |
| `ar_relation_inverse_unknown` | `Relation '{0:relation}' of '{1:class}' names the inverse relation '{2:inverse}', which '{3:related class}' does not declare.` | A relation is loaded and the related class does not declare the inverse relation it names. | Declare the inverse on the related class, or correct its name. |
| `ar_relation_write_type` | `Relation '{0:relation}' of '{1:class}' is {2:relation type}; linkRelation(), unlinkRelation(), and syncRelation() write a MANY_TO_MANY relation.` | `linkRelation()`, `unlinkRelation()`, or `syncRelation()` names a relation that is not `MANY_TO_MANY`. | Set the foreign key and call `save()` for other relation types. |
| `ar_relation_write_no_key` | `Relation '{0:relation}' cannot be written: a '{1:class}' record has no value for its key '{2:key column}'. Save the record first.` | A relation write finds no value for a key of the source record or of a target. | Save the record first, or pass a complete key. |
| `ar_relation_through_path` | `Relation '{0:relation}' of '{1:class}' names a path of two or more relations, such as 'users.posts'.` | A `HAS_MANY_THROUGH` relation is loaded and its path has fewer than two relations. | Name a path such as `users.posts`. |
| `ar_relation_through_unknown` | `Relation '{0:relation}' of '{1:class}' passes through '{2:path step}', which is no relation of '{3:step class}'.` | A `HAS_MANY_THROUGH` path names a relation that the class at that step does not declare. | Correct the path. |
| `ar_relation_through_query` | `Relation '{0:relation}' of '{1:class}' passes through other relations; it has no query, join, or count. Load it with with() or read the property.` | A `HAS_MANY_THROUGH` relation is used with `getRelationQuery()`, `join()`, `withCount()`, or a `with()` function. | Load it with `with()` without a function, or read the property. |
| `ar_relation_morph_type` | `Relation '{0:relation}' of '{1:class}' reads the type '{2:type value}', which names no record class of the relation.` | A `MORPH_TO` relation reads a type value that names no record class. | Add the value to the type map of the relation, or correct the stored value. |
| `ar_relation_morph_key` | `Relation '{0:relation}' of '{1:class}' points at '{2:related class}', which needs one primary key column.` | A `MORPH_TO` relation points at a class whose table does not have exactly one primary key column. | Point the relation only at tables with a single-column primary key. |
| `ar_relation_morph_query` | `Relation '{0:relation}' of '{1:class}' points at records of several classes; it has no query, join, count, or nested relation. Load it with with() or read the property.` | A `MORPH_TO` relation is used with `getRelationQuery()`, `join()`, `withCount()`, a `with()` function, or a nested `with()`. | Load it with `with()` alone, or read the property. |
| `ar_lazy_load_guard` | `Lazy read of relation '{0:relation}' on one of {2:record count} '{1:class}' records of one result. Load the relation with with(), or set LazyLoading to Batch.` | `LazyLoading` is `Exception` and a relation property is read on one of several records of one result. | Load the relation with `with()`, or set `LazyLoading` to `Batch`. |

---

## Query Conditions and Columns

See [Queries](queries.md).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_query_unknown_column` | `Active Record '{1:class}' has no column or property '{0:name}' in table '{2:table}'.` | A query method names a column or property that the table does not have, or `insert()` or `update()` receives a dotted name. | Use a column or property of the record class. |
| `ar_query_unknown_join` | `Query column '{0:column}' names relation '{1:relation path}', which the query of '{2:class}' has not joined. Call join('{1:relation path}') first.` | A query names a `relation.column` whose relation is not joined. | Call `join()` or `leftJoin()` for the relation before naming its column. |
| `ar_query_invalid_operator` | `The query operator '{0:operator}' is not one of: {1:valid operators}.` | `where()`, `orWhere()`, or `havingAggregate()` receives an unsupported operator. | Use a listed operator, or write the condition with `whereRaw()`. |
| `ar_query_parameter_count` | `The query condition '{0:condition}' has a number of '?' placeholders other than its {1:value count} parameter values.` | The `?` placeholders of a raw condition do not match its list of values. | Pass one value for each `?`. |
| `ar_query_invalid_aggregate` | `The aggregate function '{0:function}' is not one of: {1:valid functions}.` | `selectAggregate()` or `havingAggregate()` names an unsupported function. | Use a listed function, or write the expression with `selectRaw()` or `havingRaw()`. |
| `ar_query_invalid_alias` | `The select alias '{0:alias}' holds a character other than a letter, a digit, or an underscore.` | `selectAggregate()` or `selectRaw()` receives an alias that is not a plain identifier. | Use letters, digits, and underscores, and do not start with a digit. |

---

## Query Joins, Results, and Locks

See [Queries](queries.md) and [Locking Rows](transactions.md#locking-rows).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_query_join_self` | `Relation '{0:relation}' of '{1:class}' refers to the table of '{1:class}'; a query joins a relation to another table.` | `join()`, `leftJoin()`, or `withCount()` uses a relation to the table of the source class. | Load the relation with `with()`. |
| `ar_query_join_table` | `Relation '{0:relation path}' joins the table '{1:table}', which the query of '{2:class}' already reads; a table joins once.` | A join adds a table that the query already reads. | Join each table once; load the other relation with `with()`. |
| `ar_query_join_connection` | `Relation '{0:relation path}' reads '{1:related class}' on another connection than '{2:class}'; a join reads one database. Load it with with().` | A join reaches a record class on another connection. | Load the relation with `with()`. |
| `ar_query_relation_schemaless` | `The relation '{0:relation}' of '{1:class}' uses a schemaless association table and has no SQL query.` | A join, a count, or a relation query uses a relation through an association table without a schema. | Load the relation with `with()`, or read the property. |
| `ar_query_count_key` | `Query of '{0:class}' cannot count relations: the table has no primary key.` | `withCount()` runs on a table without a primary key. | Add a primary key, or count with a separate query. |
| `ar_query_rows_only` | `A query of '{0:class}' with a group or a select list returns rows(); it builds no records and runs no single aggregate.` | A query with a group or a select list calls a method that builds records, such as `all()`, `chunk()`, or `stream()`, or calls `sum()`, `avg()`, `min()`, or `max()`. | Read the result with `rows()` or `rowsInto()`. |
| `ar_query_compound` | `{0:method} does not apply to a query of '{1:class}' with a join, a group, a select list, or distinct().` | `delete()`, `forceDelete()`, `update()`, or `toCriteria()` runs on a query with a join, a group, a having condition, a select list, or `distinct()`. | Build a query with conditions only. |
| `ar_query_projection_unknown` | `Row value '{0:row key}' has no constructor parameter or public property '{2:expected name}' in '{1:class}'.` | `rowsInto()` reads a row value that the target class has no constructor parameter or public property for. | Add the parameter or property, or remove the value from the select list. |
| `ar_query_projection_missing` | `Constructor parameter '{0:parameter}' of '{1:class}' has no value in the row; select it or give it a default.` | `rowsInto()` has no row value for a required constructor parameter. | Select the value, or give the parameter a default. |
| `ar_query_lock_compound` | `A query of '{0:class}' with lockForUpdate() takes no join, group, select list, or distinct().` | A query with `lockForUpdate()` also has a join, a group, a having condition, a select list, or `distinct()`. | Lock with a query that has conditions only. |
| `ar_query_lock_limit` | `A query of '{0:class}' with lockForUpdate() takes no limit or offset on Oracle, which has no row limit with FOR UPDATE.` | On Oracle, a locked read has a limit or an offset, which includes the reads of `chunk()` and `each()`. | Remove the limit and the offset, or call `one()`. |

---

## Query Writes and Iteration

See [Queries](queries.md).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_query_delete_limit` | `A query of '{0:class}' with a limit or an offset cannot delete; remove them or delete the records it returns.` | `delete()` or `forceDelete()` runs on a query with a limit or an offset. | Remove them, or delete the records the query returns. |
| `ar_query_update_limit` | `update() on a query of '{0:class}' takes no limit or offset.` | `update()` runs on a query with a limit or an offset. | Remove the limit and the offset. |
| `ar_query_delete_unconditional` | `delete() on a query of '{0:class}' matches every row because a whereNotIn() list is empty; add whereRaw('1=1') to delete every row.` | `delete()` or `forceDelete()` runs on a query whose only conditions are empty `whereNotIn()` lists, or that joins one with OR. | Skip the call for an empty list; `whereRaw('1=1')` deletes every row. |
| `ar_query_update_unconditional` | `update() on a query of '{0:class}' needs a condition; add whereRaw('1=1') to update every row.` | `update()` runs on a query without a condition, or on one that an empty `whereNotIn()` list makes true for every row. | Add a condition; `whereRaw('1=1')` updates every row. |
| `ar_query_insert_columns` | `insert() on a query of '{0:class}' needs every row to have the keys of the first row, in order: {1:keys of the first row}.` | A row given to `insert()` is empty or its keys differ from the first row in name or order. | Give every row the same keys in the same order. |
| `ar_query_chunk_size` | `The chunk size {0:size} is less than 1.` | `chunk()` or `each()` receives a size less than 1. | Pass a size of 1 or more. |
| `ar_query_chunk_order` | `chunk() on a query of '{0:class}' needs an ordering, because the table has no primary key.` | `chunk()` or `each()` runs without `orderBy()` on a table without a primary key. | Call `orderBy()` first. |
| `ar_query_stream_with` | `stream() on a query of '{0:class}' loads no relations; use each() or chunk() with with().` | `stream()` runs on a query with `with()`. | Use `each()` or `chunk()`. |

---

## Transactions

See [Transactions](transactions.md).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_transaction_connection` | `Record class '{0:class}' needs a TDbConnection to run a transaction.` | `transaction()`, or `insert()` on a query, finds no `TDbConnection` for the class. | Configure a `TDbConnection` for the record class or the manager. |

---

## Migrations

See [Migrations](migrations.md). The `prado-cli` command writes the message as an error and exits with status 1.

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_migration_table_invalid` | `'{0:table name}' is not a valid name for the migration version table; use letters, digits, and underscores, with an optional schema.` | `TMigrationManager` is constructed with an invalid version table name, for example from `--table` or `MigrationTable`. | Use letters, digits, and underscores, with an optional schema. |
| `ar_migration_name_invalid` | `'{0:name}' is not a valid migration name; use letters, digits, and underscores, starting with a letter.` | `create()` receives an invalid migration name. | Use letters, digits, and underscores, starting with a letter. |
| `ar_migration_file_unwritable` | `Unable to write the migration file '{0:file}'.` | `create()` cannot write the file: it exists already, the directory is missing, or the write fails. | Check the directory and its permissions. |
| `ar_migration_file_missing` | `Migration '{0:migration}' has no file in '{1:directory}'.` | `up()`, `down()`, or `createMigration()` needs a migration that has no valid file in the directory. | Restore the file, or point the command at the right directory. |
| `ar_migration_class_invalid` | `Migration file '{0:file}' must declare a class '{1:class}' that extends TMigration.` | A migration file does not declare a `TMigration` subclass named as the file. | Declare the class with that name and extend `TMigration`. |
| `ar_migration_irreversible` | `Migration '{0:migration class}' has no down() method and cannot be taken back.` | `down()` takes back a migration that does not override `down()`. | Implement `down()`, or leave the migration applied. |

---

## Schema Builder

See [The Schema Builder](migrations.md#the-schema-builder).

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `ar_schema_driver` | `The schema builder has no SQL for the driver '{0:driver}'; write the statement with execute().` | `TSchemaBuilder` builds a statement for a driver it has no SQL for. | Write the statement with `execute()`. |
| `ar_schema_unsupported` | `The schema builder cannot run {0:operation} on the driver '{1:driver}'; write the statement with execute().` | The driver cannot run the operation: `renameTable()` on Firebird, `addColumn()` of type `id`, or `addForeignKey()` and `dropForeignKey()` on SQLite. | Write the statement with `execute()`. |
| `ar_schema_name` | `'{0:name}' is not a valid name for the schema builder; use letters, digits, and underscores, starting with a letter or an underscore.` | A table, column, index, or key name is invalid. | Use letters, digits, and underscores, not starting with a digit; a dot separates a schema. |
| `ar_schema_type` | `'{0:type}' is no column type of the schema builder for the column '{1:column}'. The types: {2:valid types}.` | A column is declared with an unknown type. | Use a listed type. |
| `ar_schema_no_columns` | `The table '{0:table}' has no columns; add them in the function given to createTable().` | The function given to `createTable()` adds no column. | Add at least one column in the function. |
| `ar_schema_on_delete` | `'{0:action}' is no action for a deleted row; use cascade, set null, restrict, or no action.` | A foreign key has an unknown `onDelete` action. | Use `cascade`, `set null`, `restrict`, or `no action`. |

---

## Scaffold

See [Scaffold](scaffold.md). These codes are thrown as the framework class `TConfigurationException`.

| Code | Message | Thrown when | What to do |
|---|---|---|---|
| `scaffold_invalid_record_class` | `Scaffold control '{1:control ID}' requires a RecordClass; '{0:record class}' is not a record class.` | A scaffold control needs a new record and `RecordClass` is not set. | Set `RecordClass`. |
| `scaffold_invalid_record_pk` | `Unable to find a '{0:record class}' record with primary key '{1:primary key}'.` | A scaffold control loads `RecordPk` and no record has that key. | Pass the key of an existing record, or `null` for a new one. |
| `scaffold_invalid_column` | `'{0:column}' is not a column of the table of record class '{1:record class}'; check the Columns, ExcludedColumns, and ReadOnlyColumns of scaffold control '{2:control ID}'.` | `Columns`, `ExcludedColumns`, or `ReadOnlyColumns` names a column the table does not have. | Correct the column name. |
| `scaffold_invalid_edit_renderer` | `The edit renderer of scaffold control '{0:control ID}' for record class '{1:record class}' must implement IScaffoldEditRenderer.` | `EditRenderer` names a class that does not implement `IScaffoldEditRenderer`. | Implement the interface. |
| `scaffold_unable_to_find_edit_view` | `Unable to find the TScaffoldEditView with ID '{0:ID}'.` | A `TScaffoldListView` finds no control with its `EditViewID`. | Set `EditViewID` to the ID of a `TScaffoldEditView` that the list view's parent can find. |
| `scaffold_unable_to_find_list_view` | `Unable to find the TScaffoldListView with ID '{0:ID}'.` | A `TScaffoldSearch` finds no control with its `ListViewID`. | Set `ListViewID` to the ID of a `TScaffoldListView` that the search control's parent can find. |
| `ar_invalid_database_driver` | `Active Record does not support database '{0:driver}'.` | The scaffold edit view has no input builder for the database driver. | Use a supported driver, or supply a builder through the `fxActiveRecordScaffoldInputClass` event. |
| `ar_not_input_base` | `Expected driver class {1:interface} but got class {0:returned class or type}.` | An `fxActiveRecordScaffoldInputClass` handler returns something that is not a class implementing `IScaffoldInput`. | Return the name of a class that implements the interface. |

---

## Other Exceptions

| Exception | Thrown when |
|---|---|
| `Prado\Exceptions\TDbException` | the database rejects a connection or a statement |
| `Prado\Exceptions\TExitException` | a `prado-cli migrate` action fails; it ends the process with status 1 |

`prado-cli activerecord/generate` and the migration command also write plain error messages without a code, for example for a missing table or a directory outside the application. See [Command Line](cli.md) and [Migrations](migrations.md).

---

## Codes for Applications

`messages.txt` defines this code and no code under `src/` throws it. [Read-Only Records and Views](records.md#read-only-records-and-views) shows a record class that throws it.

| Code | Message |
|---|---|
| `ar_readonly_exception` | `Active Record '{0}' is read only.` |

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Error Reference

## See Also

- [Record Classes](records.md): `save()`, `delete()`, and `InvalidFinderResult`
- [Relations](relations.md): the relation types and their loading
- [Queries](queries.md): the fluent query
- [Scaffold](scaffold.md): the scaffold controls
- [Migrations](migrations.md): migrations and the schema builder
