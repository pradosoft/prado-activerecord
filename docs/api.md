[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> API Index

# API Index

This page lists every class of the package with its constants and the public methods it declares. Each class links to the page that explains it. A method that a class inherits is listed under the class that declares it. The page is generated from the docblocks by `composer docs`; edit the docblock, not this page. It applies to version 2.0.

| Group | Namespace | Classes |
|---|---|---|
| [Core](#core) | `Prado\Data\ActiveRecord` | [`TActiveRecord`](#tactiverecord), [`TActiveRecordChangeEventParameter`](#tactiverecordchangeeventparameter), [`TActiveRecordConfig`](#tactiverecordconfig), [`TActiveRecordCriteria`](#tactiverecordcriteria), [`TActiveRecordDefinition`](#tactiverecorddefinition), [`TActiveRecordDeletedRows`](#tactiverecorddeletedrows), [`TActiveRecordGateway`](#tactiverecordgateway), [`TActiveRecordInvalidFinderResult`](#tactiverecordinvalidfinderresult), [`TActiveRecordLazyLoading`](#tactiverecordlazyloading), [`TActiveRecordManager`](#tactiverecordmanager), [`TActiveRecordQuery`](#tactiverecordquery), [`TActiveRecordResultSet`](#tactiverecordresultset), [`TActiveRecordSavedEventParameter`](#tactiverecordsavedeventparameter), [`TActiveRecordSession`](#tactiverecordsession) |
| [Attributes](#attributes) | `Prado\Data\ActiveRecord\Attributes` | [`TBelongsTo`](#tbelongsto), [`THasMany`](#thasmany), [`THasManyThrough`](#thasmanythrough), [`THasOne`](#thasone), [`TManyToMany`](#tmanytomany), [`TMorphMany`](#tmorphmany), [`TMorphOne`](#tmorphone), [`TMorphTo`](#tmorphto), [`TRecordColumn`](#trecordcolumn), [`TRecordConnection`](#trecordconnection), [`TRecordCreatedAt`](#trecordcreatedat), [`TRecordCreatedBy`](#trecordcreatedby), [`TRecordDeletedAt`](#trecorddeletedat), [`TRecordEventHandler`](#trecordeventhandler), [`TRecordGenerated`](#trecordgenerated), [`TRecordRelation`](#trecordrelation), [`TRecordTable`](#trecordtable), [`TRecordUpdatedAt`](#trecordupdatedat), [`TRecordUpdatedBy`](#trecordupdatedby), [`TRecordUuid`](#trecorduuid), [`TRecordVersion`](#trecordversion) |
| [Casts](#casts) | `Prado\Data\ActiveRecord\Casts` | [`IRecordCast`](#irecordcast), [`TDateTimeCast`](#tdatetimecast), [`TEnumCast`](#tenumcast), [`TJsonCast`](#tjsoncast) |
| [Relations](#relations) | `Prado\Data\ActiveRecord\Relations` | [`TActiveRecordBelongsTo`](#tactiverecordbelongsto), [`TActiveRecordHasMany`](#tactiverecordhasmany), [`TActiveRecordHasManyAssociation`](#tactiverecordhasmanyassociation), [`TActiveRecordHasManyThrough`](#tactiverecordhasmanythrough), [`TActiveRecordHasOne`](#tactiverecordhasone), [`TActiveRecordMorphTo`](#tactiverecordmorphto), [`TActiveRecordRelation`](#tactiverecordrelation), [`TActiveRecordRelationContext`](#tactiverecordrelationcontext) |
| [Migrations](#migrations) | `Prado\Data\ActiveRecord\Migrations` | [`TMigration`](#tmigration), [`TMigrationManager`](#tmigrationmanager), [`TSchemaBuilder`](#tschemabuilder), [`TSchemaColumn`](#tschemacolumn), [`TSchemaTable`](#tschematable) |
| [Scaffold](#scaffold) | `Prado\Data\ActiveRecord\Scaffold` | [`IScaffoldEditRenderer`](#iscaffoldeditrenderer), [`TScaffoldBase`](#tscaffoldbase), [`TScaffoldEditView`](#tscaffoldeditview), [`TScaffoldListView`](#tscaffoldlistview), [`TScaffoldSaveEventParameter`](#tscaffoldsaveeventparameter), [`TScaffoldSearch`](#tscaffoldsearch), [`TScaffoldView`](#tscaffoldview) |
| [Scaffold Input Builders](#scaffold-input-builders) | `Prado\Data\ActiveRecord\Scaffold\InputBuilder` | [`IScaffoldInput`](#iscaffoldinput), [`TFirebirdScaffoldInput`](#tfirebirdscaffoldinput), [`TIbmScaffoldInput`](#tibmscaffoldinput), [`TMysqlScaffoldInput`](#tmysqlscaffoldinput), [`TOracleScaffoldInput`](#toraclescaffoldinput), [`TPgsqlScaffoldInput`](#tpgsqlscaffoldinput), [`TScaffoldInputBase`](#tscaffoldinputbase), [`TScaffoldInputCommon`](#tscaffoldinputcommon), [`TSqlSrvScaffoldInput`](#tsqlsrvscaffoldinput), [`TSqliteScaffoldInput`](#tsqlitescaffoldinput) |
| [Exceptions](#exceptions) | `Prado\Data\ActiveRecord\Exceptions` | [`TActiveRecordConfigurationException`](#tactiverecordconfigurationexception), [`TActiveRecordException`](#tactiverecordexception), [`TActiveRecordStaleException`](#tactiverecordstaleexception) |
| [Shell Actions](#shell-actions) | `Prado\Shell\Actions` | [`TActiveRecordAction`](#tactiverecordaction), [`TActiveRecordMigrationAction`](#tactiverecordmigrationaction) |

---

## Core

Namespace `Prado\Data\ActiveRecord`.

### TActiveRecord

Abstract class, extends `TComponent`, implements `IViewDataModel`. Guide: [Record Classes](records.md).

Base class for active records.

| Constant | Value | Description |
|---|---|---|
| `BELONGS_TO` | `'BELONGS_TO'` | A relation to the one record that this record's foreign key names. |
| `HAS_ONE` | `'HAS_ONE'` | A relation to the one record whose foreign key names this record. |
| `HAS_MANY` | `'HAS_MANY'` | A relation to the records whose foreign key names this record. |
| `MANY_TO_MANY` | `'MANY_TO_MANY'` | A relation to the records that an association table links to this record. |
| `HAS_MANY_THROUGH` | `'HAS_MANY_THROUGH'` | A relation to the records at the end of a chain of this record's other relations. |
| `MORPH_TO` | `'MORPH_TO'` | A relation to one record of any of several classes: a type column names the class and an id column holds the primary key. |
| `STATE_NEW` | `0` | The record state of a record that has no row yet. `save()` inserts it. |
| `STATE_LOADED` | `1` | The record state of a record that a finder read or a write stored. `save()` updates its row. |
| `STATE_DELETED` | `2` | The record state after `delete()` removed the row. |
| `CONFLICT_COLUMNS` | `NULL` | Default conflict target of `insertOrIgnore()` and `upsert()`; null targets the primary key. A record class overrides it to target another unique constraint. A non-null `$conflictColumns` argument replaces it. |
| `UPSERT_UPDATE_DATA` | `NULL` | Default update data of `upsert()`; null updates every non-conflict column from the record. A non-null `$updateData` argument is merged over it with `array_merge()`: the argument's string keys replace the constant's, and the constant's column names stay. |

| Method | Description |
|---|---|
| `__construct($data = [], $connection = NULL)` | Create a new instance of an active record with given $data. The record can be saved to the database specified by the $connection object. |
| `getIsRelationLoaded(string $name): bool` | Returns whether a relation holds a value that needs no query. |
| `getIsLazyRelation(string $name): bool` | Returns true when the relation loads on the first read of its property: the class has no getter for it, and declares no property for it or a typed property without a default value. |
| `getRecordSet(): ?Prado\Data\ActiveRecord\TActiveRecordResultSet` | Returns the records this record was read with; null for a new record, a record that was read alone, and an unserialized record. |
| `setRecordSet(?Prado\Data\ActiveRecord\TActiveRecordResultSet $value): void` | Sets the records this record was read with; null takes the record out of batch lazy loading. |
| `static getRecordDefinition(): TActiveRecordDefinition` | Returns the table, column mapping, and relations this record class states. |
| `copyFrom($data)` | Copies data from an array or another object into the record. If $data is an object, its initialized public instance properties are extracted; protected and private properties, such as another record's state and connection, are not. Each key-value pair is set using `setColumnValue()`, so a key is a column or a name that `getIsColumnAssignable()` accepts. |
| `static getActiveDbConnection()` | Returns the default connection of the TActiveRecordManager. |
| `getDbConnection()` | Gets the current Db connection. |
| `setDbConnection($connection)` | Sets db connection object for this record. |
| `getRecordTableInfo()` | Returns the meta information of the table associated with this AR class. |
| `equals(TActiveRecord $record, $strict = false)` | Compare two records using their primary key values (all column values if table does not defined primary keys). The default uses simple == for comparison of their values. Set $strict=true for identity comparison (===). |
| `static finder($className = 'Prado\\Data\\ActiveRecord\\TActiveRecord')` | Returns the instance of a active record finder for a particular class. The finder objects are static instances for each ActiveRecord class. This means that event handlers bound to these finder instances are class wide. Create a new instance of the ActiveRecord class if you wish to bound the event handlers to object instance. A record class that does not override this method gets its own finder from `RecordClass::finder()`, because the default class name resolves to the called class. |
| `static query(): TActiveRecordQuery` | Returns a query over the table of the called record class. The query runs on the finder of the class (`finder()`). |
| `getRelationQuery(string $name): TActiveRecordQuery` | Returns the related rows of this record as a query, which adds conditions, an ordering, and a limit before it runs. A call of a method named as the relation returns the same query. |
| `linkRelation(string $name, mixed $targets): int` | Adds association rows between this record and records of a `MANY_TO_MANY` relation. A pair that the association table already holds is left as it is. |
| `unlinkRelation(string $name, mixed $targets = NULL): int` | Deletes association rows between this record and records of a `MANY_TO_MANY` relation. The related records stay in their table. |
| `syncRelation(string $name, iterable $targets): array` | Makes the association rows of this record in a `MANY_TO_MANY` relation match a list: adds the pairs that are missing and deletes the pairs the list leaves out. |
| `static getRecordManager()` | Gets the record manager for this object, the default is to call TActiveRecordManager::getInstance(). |
| `getRecordGateway()` | Returns record table gateway. |
| `getRecordKeys(): ?array` | Returns the primary key of the row this record was last read from or written to. `save()` and `delete()` select the row by these values, so a record whose primary key properties changed updates or deletes the row it came from. |
| `setRecordKeys(?array $value): void` | Sets the primary key of the row this record represents. The gateway sets it for each record a finder reads and after each row it writes. |
| `static transaction(callable $work, int $retries = 0): mixed` | Runs a function inside a transaction on the connection of the record class. |
| `saveOrFail(): static` | Saves the record and throws when it is not saved. `save()` returns false when a handler of `OnSaving`, `OnInsert`, or `OnUpdate` stops the write, or when the statement changes no row. |
| `getRelationCount(string $name): ?int` | Returns the number of related rows that a query counted for this record. |
| `setRelationCount(string $name, ?int $count): void` | Sets the relation name, without regard to case. |
| `save()` | Saves the current record to the database, insert or update is automatically determined. An update selects the row by `getRecordKeys()` and writes the primary key columns whose values changed. |
| `saveWith(string ...$relations): bool` | Saves the record and the related records it holds for the named relations, in one transaction. The relations whose attribute states `cascade: true` are included. |
| `delete()` | Deletes the current record from the database. Once deleted, this object can not be saved again in the same instance. The row is selected by `getRecordKeys()`. |
| `forceDelete(): bool` | Deletes the row of the record with a DELETE statement, also in a soft-deleting class. OnDelete is raised first and can stop it; OnDeleted follows. The record can not be saved again. |
| `restore(): bool` | Clears the `Attributes\TRecordDeletedAt` column of a soft-deleted record with `save()`, which raises the update events and sets the `Attributes\TRecordUpdatedAt` column. |
| `getIsSoftDeleted(): bool` | Returns true when the class soft-deletes and the `Attributes\TRecordDeletedAt` property of the record holds a time. |
| `createRecordTimestamp(string $property, bool $database = false): mixed` | Creates the current time for a `Attributes\TRecordCreatedAt`, `Attributes\TRecordUpdatedAt`, or `Attributes\TRecordDeletedAt` property. A record class overrides it to change the clock or the form. |
| `createRecordUuid(string $property): string` | Returns a new value for a property with `Attributes\TRecordUuid`. A record class overrides it to change the form. |
| `static generateUuid(int $version = 4): string` | Generates a UUID as RFC 9562 defines it. |
| `getRecordUserId(): mixed` | Returns the identity that the properties with `Attributes\TRecordCreatedBy` and `Attributes\TRecordUpdatedBy` take. A record class overrides it to name the user in another way. |
| `insertOrIgnore(?array $conflictColumns = NULL): mixed` | Inserts the current record unless it conflicts with an existing key. OnInsert is raised first and can cancel the insert. A written row marks the record loaded. |
| `upsert(?array $updateData = NULL, ?array $conflictColumns = NULL): mixed` | Inserts the current record, or updates the existing row it conflicts with. OnInsert is raised on both paths and can cancel the write. A written row marks the record loaded. |
| `deleteByPk($keys)` | Delete records by primary key. Usage: |
| `deleteAllByPks($keys)` | Alias for deleteByPk() |
| `deleteAll($criteria = NULL, $parameters = [])` | Delete multiple records using a criteria. The criteria needs a condition. A call without one, which would delete every row of the table, throws; `deleteAllRecords()` deletes every row. A criteria that is not a `TSqlCriteria`, such as a document store's, is not checked. |
| `deleteAllRecords()` | Deletes every row of the record's table. No OnDelete event is raised. |
| `resolveSessionRecord(array $columns): TActiveRecord` | Gives the record a finder built to the session of the record manager, and raises `onLoaded` on a record the session did not know. |
| `static session(callable $work): mixed` | Runs a function with an identity map session: inside it, a row that is read again gives the record object that was built for it before. |
| `populateRecords(iterable $rows): array` | Populates records of this class from result rows, as the finders do: undeclared columns are left out, each record takes the finder's connection, and two or more records share a `TActiveRecordResultSet`. |
| `static createRecord($type, $data)` | Create an AR instance specified by the AR class name and initial data. If the initial data is empty, the AR object will not be created and null will be returned. (You should use the "new" operator to create the AR instance in that case.) |
| `find($criteria, $parameters = [])` | Find one single record that matches the criteria. |
| `findAll($criteria = NULL, $parameters = [])` | Same as find() but returns an array of objects. |
| `findByPk($keys)` | Find one record using only the primary key or composite primary keys. Usage: |
| `findAllByPks($keys)` | Find multiple records matching a list of primary or composite keys. |
| `findBySql($sql, $parameters = [])` | Find records using full SQL, returns corresponding record object. A retrieved column that the Active Record class does not declare is ignored. |
| `findAllBySql($sql, $parameters = [])` | Find records using full SQL, returns corresponding record object. A retrieved column that the Active Record class does not declare is ignored. |
| `findAllByIndex($criteria, $fields, $values)` | Fetches records using the sql clause "(fields) IN (values)", where fields is an array of column names and values is an array of values that the columns must have. |
| `count($criteria = NULL, $parameters = [])` | Find the number of records. |
| `getInvalidFinderResult()` | Returns Defaults to the manager's setting, which is '`\Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult::Exception`' unless configured. |
| `setInvalidFinderResult($value)` | Define the way an active record finder react if an invalid magic-finder invoked |
| `onCreateCommand($param)` | Raised when a command is prepared and parameter binding is completed. The parameter object is TDataGatewayEventParameter of which the `Prado\Data\DataGateway\TDataGatewayEventParameter::getCommand` property can be inspected to obtain the sql query to be executed. |
| `onExecuteCommand($param)` | Raised when a command is executed and the result from the database was returned. The parameter object is TDataGatewayResultEventParameter of which the `Prado\Data\DataGateway\TDataGatewayEventParameter::getResult` property contains the data return from the database. The data returned can be changed by setting the `Prado\Data\DataGateway\TDataGatewayEventParameter::setResult` property. |
| `onInsert($param)` | Raised before the record inserts its row: by `save()` on a new record, `insertOrIgnore()`, and `upsert()`, after `onSaving`. A handler stops the insert by setting `IsValid` of the parameter to false. |
| `onDelete($param)` | Raised before the record deletes its row. A handler stops the delete by setting `IsValid` of the parameter to false. |
| `onUpdate($param)` | Raised before the record updates its row, after `onSaving`. A handler stops the update by setting `IsValid` of the parameter to false. |
| `onSaving($param)` | Raised before an insert or an update, ahead of `onInsert` or `onUpdate`. A handler stops the write by setting `IsValid` of the parameter to false; the other event is then not raised. |
| `onInserted($param)` | Raised after the record inserted its row, before `onSaved`. The record is loaded and holds the generated key. |
| `onUpdated($param)` | Raised after the record updated its row, before `onSaved`. |
| `onSaved($param)` | Raised after the record wrote its row with an insert, an update, or an upsert. The transaction of the write, when there is one, is still open. |
| `onDeleted($param)` | Raised after `delete()` deleted the row of the record. |
| `onLoaded($param)` | Raised after a finder or a query built the record from a row. A new record has no handlers of its own, so a handler attaches to the finder of the class. |
| `getColumnValue($columnName)` | Retrieves the column value according to column name. This method is used internally. |
| `static convertScalarValue(mixed $value, string $type): mixed` | Converts a scalar value to the declared type of a property, as PHP does for an assignment outside strict mode. A driver returns a number as a string or a boolean as an integer, and this file declares strict types. |
| `setColumnValue($columnName, $value)` | Sets the column value according to column name. The name is a column that `$COLUMN_MAPPING` or `TRecordColumn` maps, or a name that `getIsColumnAssignable()` accepts. |
| `getIsColumnAssignable(string $name): bool` | Returns whether `setColumnValue()`, `copyFrom()`, and the constructor assign a name. Data sets the columns and relations the record class declares. It does not set the state of the record, its connection, or an event handler. |
| `acceptRecordChanges(): void` | Stores the current column values as the values of the row. `getIsColumnModified()` compares against them, and `save()` updates the columns that differ. The finders call this for each record they read, and the gateway calls it after an insert or update. |
| `getRecordSnapshot(): ?array` | Returns property name => database value of each column property when the record was last read or written; null for a new record and for a record whose row values are unknown. |
| `setRecordSnapshot(?array $value): void` | Sets the row values that change tracking compares the properties with. |
| `getIsColumnModified(string $columnName): bool` | Returns whether a column differs from the row the record was read from or written to. |
| `getModifiedPropertyNames(): array` | Returns the names of the column properties that differ from the snapshot; every column property when there is no snapshot. |
| `getIsModified(): bool` | Returns true when a column property differs from the snapshot, or there is no snapshot. |
| `getOriginalColumnValue(string $columnName)` | Returns the database value a column had when the record was last read or written. |
| `hasRecordColumn(string $columnName): bool` | Returns whether the record class declares a column: a public property, a `$COLUMN_MAPPING` entry, a property with a getter, or a relation. A getter that TActiveRecord or a class above it declares, such as `getRecordState()` or `getDbConnection()`, names no column. Column names match without regard to case. |
| `getDeclaredColumnData(array $data): array` | Returns the entries of a result row whose columns the record class declares. |
| `getRecordRelation($property)` | Returns relation definition for the specified property. |
| `getRecordRelations()` | Returns all relation definitions declared in the AR class. |
| `hasRecordRelation($property)` | Returns whether a relation is declared for the specified AR property. |
| `getRecordColumnValues(): array` | Returns the record's public instance properties that are not relations, keyed by property name. A schemaless table, which has no authoritative column list, stores these values (`TActiveRecordGateway::getIsSchemaless()`). `$COLUMN_MAPPING` does not apply, because such a table has no physical column names. |
| `toArray()` | Returns record data as an associative array of column name => column value. A table column the record class does not declare is left out. |
| `toJSON()` | Returns record data as a JSON string. |
| `getViewData(): array` | Returns the record data for a view, keyed by property name. |
| `setViewData(array $data): void` | Sets the record columns from view data. |
| `static getReflectionClass(): ReflectionClass` | Returns the cached `ReflectionClass` for the calling class. |

### TActiveRecordChangeEventParameter

Class, extends `TEventParameter`. Guide: [Events](events.md).

TActiveRecordChangeEventParameter encapsulates the parameter data for ActiveRecord change commit events that are broadcasted. The following change events may be raise: `Prado\Data\ActiveRecord\TActiveRecord::OnInsert`, `Prado\Data\ActiveRecord\TActiveRecord::OnUpdate` and `Prado\Data\ActiveRecord\TActiveRecord::OnDelete`. The `setIsValid` parameter can be set to false to prevent the requested change event to be performed.

| Method | Description |
|---|---|
| `getIsValid()` | Returns whether the event should be performed. |
| `setIsValid($value)` | Sets set to false to prevent the event. |

### TActiveRecordConfig

Class, extends `TDataSourceConfig`, implements `IModuleDependency`. Guide: [Prado Integration](integration.md).

Database configuration for the default ActiveRecord manager instance.

| Constant | Value | Description |
|---|---|---|
| `DEFAULT_MANAGER_CLASS` | `'Prado\\Data\\ActiveRecord\\TActiveRecordManager'` | The manager class the module creates when `ManagerClass` is not set. |
| `DEFAULT_GATEWAY_CLASS` | `'Prado\\Data\\ActiveRecord\\TActiveRecordGateway'` | The gateway class the manager creates when `GatewayClass` is not set. |
| `DEFAULT_MIGRATION_PATH` | `'Application.migrations'` | The default directory of the migration files, as a dot namespace. |

| Method | Description |
|---|---|
| `getMigrationPath(): string` | Returns the directory of the migration files that `prado-cli migrate` runs, as a dot namespace or a path. Defaults to `Application.migrations`. |
| `setMigrationPath($value): void` | Sets the directory of the migration files, as a dot namespace or a path. |
| `getMigrationTable(): string` | Returns the version table of `prado-cli migrate`. Defaults to `ar_migrations`. |
| `setMigrationTable($value): void` | Sets the version table. |
| `init($xml)` | Initialize the active record manager. |
| `getConnections(): string` | Returns the named connections, as `name=moduleID` pairs delimited by commas. |
| `setConnections($value): void` | Names more connections for record classes with `Prado\Data\ActiveRecord\Attributes\TRecordConnection`. Each pair gives a name and the ID of a `TDataSourceConfig` module: |
| `getConnectionModules(): array` | Returns connection name => module ID, from `getConnections()`. |
| `getModuleDependencies(bool $isPreInit): array|string|null` | Returns the forwarding ConnectionID that init() depends on, when set. init() eagerly materializes the connection via setDbConnection(); a forwarded TDataSourceConfig must have applied its <database> element first. Empty ConnectionID means the local <database> element configures the connection. |
| `getManager()` | Returns the record manager of the module. The first call creates an instance of `ManagerClass` and makes it the manager that `TActiveRecordManager::getInstance()` returns. |
| `setManagerClass($value)` | Set implementation class of ActiveRecordManager |
| `getManagerClass()` | Returns the implementation class of ActiveRecordManager. Defaults to `\Prado\Data\ActiveRecord\TActiveRecordConfig::DEFAULT_GATEWAY_CLASS`. |
| `setGatewayClass($value)` | Set implementation class of ActiveRecordGateway |
| `getGatewayClass()` | Returns the implementation class of ActiveRecordGateway. Defaults to `\Prado\Data\ActiveRecord\TActiveRecordConfig::DEFAULT_GATEWAY_CLASS`. |
| `setEnableCache($value)` | Set true to cache the table meta data. |
| `getEnableCache()` | Returns true if table meta data should be cached, false otherwise. |
| `getInvalidFinderResult()` | Returns Defaults to '`\Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult::Exception`'. |
| `setInvalidFinderResult($value)` | Define the way an active record finder react if an invalid magic-finder invoked |
| `getLazyLoading()` | Returns what the first read of a relation property does for a record that was read with other records. Defaults to '`\Prado\Data\ActiveRecord\TActiveRecordLazyLoading::Batch`'. |
| `setLazyLoading($value)` | Sets Batch, Single, Log, or Exception. |

### TActiveRecordCriteria

Class, extends `TSqlCriteria`. Guide: [Finders](finders.md#tactiverecordcriteria).

Search criteria for Active Record.

| Method | Description |
|---|---|
| `getDeletedRows(): TActiveRecordDeletedRows` | Returns the rows of a soft-deleting record class the criteria reads; `Exclude` by default. A class without `Attributes\TRecordDeletedAt` ignores it. |
| `setDeletedRows(TActiveRecordDeletedRows|string $value): void` | Sets `Exclude`, `Include`, or `Only`. |

### TActiveRecordDefinition

Class. Guide: [Mapping Attributes](attributes.md#reading-a-definition).

TActiveRecordDefinition holds what a `TActiveRecord` class states about itself: its table, its column to property mapping, and its relations. It reads the mapping attributes and the class members that version 1 records declare.

| Method | Description |
|---|---|
| `static of(string $className): TActiveRecordDefinition` | Returns the definition of a record class, built on the first call for the class. |
| `getVersionProperty(): ?string` | Returns the name of the property with `TRecordVersion`; null when the record class has no optimistic locking. |
| `getCreatedAtProperty(): ?string` | Returns the name of the property with `TRecordCreatedAt`; null when the class has none. |
| `getUpdatedAtProperty(): ?string` | Returns the name of the property with `TRecordUpdatedAt`; null when the class has none. |
| `getDeletedAtProperty(): ?string` | Returns the name of the property with `TRecordDeletedAt`; null when the class does not soft-delete. |
| `getCasts(): array` | Returns property name => cast, for the column properties whose value is converted. |
| `getClassName(): string` | Returns the record class. |
| `getTableName(): ?string` | Returns the table name that `TRecordTable` states; null when the class and its parents have no TRecordTable, and the gateway reads the `TABLE` constant or `table()` method. |
| `getScalarPropertyTypes(): array` | Returns property name => `int`, `float`, `bool`, or `string`, for every public instance property declared with that type, nullable or not. |
| `getConnectionName(): ?string` | Returns the name of the connection that `TRecordConnection` gives the class or a parent; null for the default connection. |
| `getGeneratedProperties(): array` | Returns property name => whether an update reads the value too, for the properties with `TRecordGenerated`. |
| `getUuidProperties(): array` | Returns property name => UUID version, for the properties with `TRecordUuid`. |
| `getCreatedByProperty(): ?string` | Returns the property with `TRecordCreatedBy`. |
| `getUpdatedByProperty(): ?string` | Returns the property with `TRecordUpdatedBy`. |
| `getEventHandlers(): array` | Returns lower case event name => the methods that `TRecordEventHandler` marks for the event, in the order they are called. |
| `getPropertyNames(): array` | Returns the public instance properties, in declaration order. |
| `getColumnMapping(): array` | Returns lower case column name => property name: every public instance property, then the `TRecordColumn` names, then the `$COLUMN_MAPPING` entries. |
| `getRelations(): array` | Returns lower case relation name => the declared name and the relation as a `$RELATIONS` entry. |
| `getCascadeRelations(): array` | Returns the relation properties whose attribute states `cascade: true`: `TActiveRecord::save()` saves their related records with the record. |
| `getLazyRelationProperties(): array` | Returns the relation properties that load on the first read: those a `TRecordRelation` attribute declares on a typed property without a default value. |
| `getIsUninitializedProperty(string $name): bool` | Returns true when the property is typed and has no default value, so it is uninitialized until it is assigned. |

### TActiveRecordDeletedRows

Enum. Guide: [Timestamps and Soft Delete](timestamps.md).

TActiveRecordDeletedRows states which rows of a soft-deleting record class a criteria or a query reads (`Attributes\TRecordDeletedAt`).

| Constant | Value | Description |
|---|---|---|
| `Exclude` | `'Exclude'` | Reads the rows that are not deleted. |
| `Include` | `'Include'` | Reads every row. |
| `Only` | `'Only'` | Reads the deleted rows. |

### TActiveRecordGateway

Class, extends `TComponent`. Guide: [Prado Integration](integration.md#tactiverecordgateway).

TActiveRecordGateway executes SQL command queries and returns the data as arrays for finder methods.

| Constant | Value | Description |
|---|---|---|
| `DEFAULT_DATA_GATEWAY_CLASS` | `'Prado\\Data\\DataGateway\\TDataGatewayCommand'` | The command builder class the gateway creates for a table when `DataGatewayClass` is not set. |
| `TABLE_CONST` | `'TABLE'` | Constant name for specifying optional table name in TActiveRecord. |
| `TABLE_METHOD` | `'table'` | Method name for returning optional table name in in TActiveRecord |

| Method | Description |
|---|---|
| `__construct(TActiveRecordManager $manager)` | Record gateway constructor. |
| `transaction(TDbConnection $connection, callable $work, int $retries = 0): mixed` | Runs a function inside a transaction on a connection. Without an active transaction it begins one, commits it when the function returns, and rolls it back when the function throws. Inside an active transaction it sets a savepoint, releases it when the function returns, and rolls back to it when the function throws. The exception is thrown again in both cases. |
| `getRecordTableInfo(TActiveRecord $record)` | Returns table information, trys the application cache first. |
| `getTableInfo(IDataConnection $connection, $tableName)` | Returns table information for table in the database connection, trys the application cache first. |
| `getCommand(TActiveRecord $record)` | Returns the command builder for the table of a record on the record's connection. The gateway keeps one per connection and table. |
| `setDataGatewayClass($value)` | Set implementation class of DataGatewayCommand |
| `getDataGatewayClass()` | Returns the implementation class of DataGatewayCommand. Defaults to `\Prado\Data\ActiveRecord\TActiveRecordGateway::DEFAULT_DATA_GATEWAY_CLASS`. |
| `onCreateCommand($sender, $param)` | Raised when a command is prepared and parameter binding is completed. The parameter object is TDataGatewayEventParameter of which the `Prado\Data\DataGateway\TDataGatewayEventParameter::getCommand` property can be inspected to obtain the sql query to be executed. This method also raises the OnCreateCommand event on the ActiveRecord object calling this gateway. |
| `onExecuteCommand($sender, $param)` | Raised when a command is executed and the result from the database was returned. The parameter object is TDataGatewayResultEventParameter of which the `Prado\Data\DataGateway\TDataGatewayEventParameter::getResult` property contains the data return from the database. The data returned can be changed by setting the `Prado\Data\DataGateway\TDataGatewayEventParameter::setResult` property. This method also raises the OnCreateCommand event on the ActiveRecord object calling this gateway. The generated key of an insert is read before the event is raised, so a handler that inserts another row leaves the key of the first insert unchanged. |
| `findRecordByPK(TActiveRecord $record, $keys)` | Returns record data matching the given primary key(s). If the table uses composite key, specify the name value pairs as an array. |
| `findRecordsByPks(TActiveRecord $record, $keys)` | Returns records matching the list of given primary keys. |
| `findRecordsByCriteria(TActiveRecord $record, $criteria, $iterator = false)` | Returns record data matching the given critera. If $iterator is true, it will return multiple rows as TDbDataReader otherwise it returns the <b>first</b> row data. |
| `findRecordBySql(TActiveRecord $record, $criteria)` | Return record data from sql query. |
| `findRecordsBySql(TActiveRecord $record, $criteria)` | Return record data from sql query. |
| `findRecordsByIndex(TActiveRecord $record, $criteria, $fields, $values)` | Returns the number of records matching the given index fields and values. Uses SQL clause "(fields) IN (values)" for matching. |
| `countRecords(TActiveRecord $record, $criteria)` | Returns the number of records that match the given criteria. |
| `insert(TActiveRecord $record)` | Insert a new record. |
| `insertOrIgnore(TActiveRecord $record, ?array $conflictColumns = NULL): mixed` | Inserts a new record unless it conflicts with an existing key. Conflict columns route the insert through `upsert()` with no update data, which targets them. A result of 0, which DB2 returns after a MERGE, is a written row. |
| `upsert(TActiveRecord $record, ?array $updateData = NULL, ?array $conflictColumns = NULL): mixed` | Inserts a record, or updates the existing row it conflicts with. |
| `update(TActiveRecord $record)` | Update the record. The row is selected by the key the record was read with (`TActiveRecord::getRecordKeys()`), and a primary key column whose value changed since is written. A schemaless table selects the row by the current values. The columns that differ from the row the record was read from are written (`TActiveRecord::getIsColumnModified()`); a record without a snapshot writes every column. No statement runs when no column differs. A record with a version property (`Prado\Data\ActiveRecord\Attributes\TRecordVersion`) also matches the version it read and writes the version one higher. |
| `updateRecordKeys(TActiveRecord $record, $tableInfo = NULL): void` | Stores the record's current primary key values as the key of its row. |
| `delete(TActiveRecord $record)` | Delete the record. The row is selected by the key the record was read with (`TActiveRecord::getRecordKeys()`), else by its current primary key values. |
| `getDeletedAtColumn(TActiveRecord $record): ?string` | Returns the table column of the `Attributes\TRecordDeletedAt` property, as the metadata names it; null when the class does not soft-delete or the table is schemaless. |
| `deleteRecordsByPk(TActiveRecord $record, $keys)` | Delete records by primary key. A soft-deleting class sets its `Attributes\TRecordDeletedAt` column on the rows that are not deleted. |
| `deleteRecordsByCriteria(TActiveRecord $record, $criteria)` | Delete multiple records by criteria. A soft-deleting class sets its `Attributes\TRecordDeletedAt` column on the matching rows that are not deleted. |
| `forceDeleteRecordsByCriteria(TActiveRecord $record, $criteria)` | Deletes the matching rows with a DELETE statement, also in a soft-deleting class. The `DeletedRows` of the criteria states which of its rows match. |

### TActiveRecordInvalidFinderResult

Class, extends `TEnumerable`. Guide: [Record Classes](records.md#invalidfinderresult).

TActiveRecordInvalidFinderResult defines the enumerable type for possible results if an invalid `Prado\Data\ActiveRecord\TActiveRecord::__call` invoked.

| Constant | Value | Description |
|---|---|---|
| `Null` | `'Null'` | An unknown method name returns null. |
| `Exception` | `'Exception'` | An unknown method name throws a `TActiveRecordException`. |

### TActiveRecordLazyLoading

Class, extends `TEnumerable`.

TActiveRecordLazyLoading defines what the first read of a relation property does when the record was read with other records in one result (`TActiveRecordResultSet`) and several of them have not loaded the relation.

| Constant | Value | Description |
|---|---|---|
| `Batch` | `'Batch'` | The read loads the relation for every record of the result with one query. |
| `Single` | `'Single'` | The read loads the relation for the one record. |
| `Log` | `'Log'` | The read loads as `Batch` and logs a warning that names the class and the relation. |
| `Exception` | `'Exception'` | The read throws a `TActiveRecordException` (`ar_lazy_load_guard`). |

### TActiveRecordManager

Class, extends `TComponent`. Guide: [Prado Integration](integration.md#tactiverecordmanager).

TActiveRecordManager provides the default DB connection, default active record gateway, and table meta data inspector.

| Constant | Value | Description |
|---|---|---|
| `DEFAULT_GATEWAY_CLASS` | `'Prado\\Data\\ActiveRecord\\TActiveRecordGateway'` | The gateway class the manager creates when `GatewayClass` is not set. |

| Method | Description |
|---|---|
| `getCache()` | Returns application cache. |
| `setCache($value)` | Sets application cache. |
| `setDbConnection($conn)` | Sets default database connection. |
| `getDbConnection()` | Returns default database connection. |
| `addConnection(string $name, $connection): void` | Adds a connection under a name. A record class with `Attributes\TRecordConnection` of the name uses it. |
| `hasConnection(string $name): bool` | Returns true when `addConnection()` added a connection of the name. |
| `getConnection(string $name)` | Returns a named connection, active. |
| `removeConnection(string $name): void` | Removes a named connection. The connection stays open. |
| `getConnectionNames(): array` | Returns the names of the connections, in lower case. |
| `static getInstance($self = NULL)` | Returns static instance of record manager. |
| `getRecordGateway()` | Returns record gateway. |
| `setGatewayClass($value)` | Set implementation class of ActiveRecordGateway |
| `getGatewayClass()` | Returns the implementation class of ActiveRecordGateway. Defaults to `\Prado\Data\ActiveRecord\TActiveRecordManager::DEFAULT_GATEWAY_CLASS`. |
| `getInvalidFinderResult()` | Returns Defaults to '`\Prado\Data\ActiveRecord\TActiveRecordInvalidFinderResult::Exception`'. |
| `setInvalidFinderResult($value)` | Define the way an active record finder react if an invalid magic-finder invoked |
| `getUserIdProvider(): ?callable` | Returns the function that returns the identity of the current user. |
| `setUserIdProvider(?callable $value): void` | Sets the function that names the current user for the properties with `Attributes\TRecordCreatedBy` and `Attributes\TRecordUpdatedBy`. |
| `getCurrentUserId(): mixed` | Returns the identity of the current user. |
| `getSession(): ?Prado\Data\ActiveRecord\TActiveRecordSession` | Returns the identity map that the finders read and fill; null, the default, when every read builds new records. |
| `setSession(?Prado\Data\ActiveRecord\TActiveRecordSession $value): void` | Sets the identity map of the finders. A session that is set for a whole request gives one object per row for that request; `TActiveRecord::session()` sets one for the time of a function. |
| `getLazyLoading()` | Returns what the first read of a relation property does for a record that was read with other records. Defaults to '`\Prado\Data\ActiveRecord\TActiveRecordLazyLoading::Batch`'. |
| `setLazyLoading($value)` | Sets Batch, Single, Log, or Exception. |

### TActiveRecordQuery

Class. Guide: [Queries](queries.md).

A query over the table of one record class. The methods that add a condition, an ordering, a limit, or a relation return the query, and `all()`, `one()`, `count()`, `exists()`, the aggregates, and `delete()` run it.

| Constant | Value | Description |
|---|---|---|
| `IN_LIST_SIZE` | `1000` | The number of values in one IN list. Oracle accepts at most 1000. |
| `COUNT_KEY_SIZE` | `500` | The number of records whose relation one query of `withCount()` counts. |
| `OPERATORS` | `['=', '<>', '!=', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE']` | The comparison operators `where()` accepts. |
| `AGGREGATES` | `['COUNT', 'SUM', 'AVG', 'MIN', 'MAX']` | The aggregate functions `selectAggregate()` and `havingAggregate()` accept. |

| Method | Description |
|---|---|
| `__construct(TActiveRecord $finder)` | The constructor is final: a subclass is created with this signature for a group of conditions and for the query of an eagerly loaded relation. |
| `getRecordFinder(): TActiveRecord` | Returns the finder the query runs on. |
| `where(Closure|array|string $column, mixed $operator = NULL, mixed $value = NULL): static` | Adds a condition that joins the earlier conditions with AND. |
| `orWhere(Closure|array|string $column, mixed $operator = NULL, mixed $value = NULL): static` | Adds a condition that joins the earlier conditions with OR. |
| `whereIn(string $column, iterable $values): static` | Adds `column IN (values)`. An empty list matches no row. A list longer than `IN_LIST_SIZE` is written as several IN lists. |
| `orWhereIn(string $column, iterable $values): static` | Adds `column IN (values)` with OR. |
| `whereNotIn(string $column, iterable $values): static` | Adds `column NOT IN (values)`. An empty list matches every row. `update()`, `delete()`, and `forceDelete()` refuse a query that only such lists make true. |
| `orWhereNotIn(string $column, iterable $values): static` | Adds `column NOT IN (values)` with OR. |
| `whereNull(string $column): static` | Adds `column IS NULL`. |
| `orWhereNull(string $column): static` | Adds `column IS NULL` with OR. |
| `whereNotNull(string $column): static` | Adds `column IS NOT NULL`. |
| `orWhereNotNull(string $column): static` | Adds `column IS NOT NULL` with OR. |
| `whereBetween(string $column, mixed $low, mixed $high): static` | Adds `column BETWEEN low AND high`. |
| `orWhereBetween(string $column, mixed $low, mixed $high): static` | Adds `column BETWEEN low AND high` with OR. |
| `whereRaw(string $sql, array $parameters = []): static` | Adds SQL text as a condition, in parentheses. The text is not checked or quoted. |
| `orWhereRaw(string $sql, array $parameters = []): static` | Adds SQL text as a condition with OR. See `whereRaw()`. |
| `orderBy(array|string $column, string $direction = 'asc'): static` | Adds an ordering. A column that is ordered again moves to the end of the order. |
| `limit(?int $limit): static` | Sets the maximum number of rows; null for no limit. |
| `offset(?int $offset): static` | Sets the number of rows to skip; null for none. |
| `join(string $relation): static` | Joins the table of a relation with an INNER JOIN on the keys of the relation and the condition it declares. The conditions and the ordering that follow name a column of the joined table as `relation.column`. |
| `leftJoin(string $relation): static` | Joins the table of a relation with a LEFT JOIN, which keeps the records without a related row. See `join()`. |
| `lockForUpdate(bool $lock = true): static` | Locks the rows that `all()`, `one()`, and `rows()` read until the transaction ends, so another transaction waits before it changes or locks them. Call it inside `TActiveRecord::transaction()`; a lock outside a transaction ends with the statement. |
| `getIsLockForUpdate(): bool` | Returns true when the query locks the rows it reads (`lockForUpdate()`). |
| `withDeleted(): static` | Reads every row of a soft-deleting record class, the deleted ones included (`Attributes\TRecordDeletedAt`). A class that does not soft-delete ignores it. |
| `onlyDeleted(): static` | Reads the deleted rows of a soft-deleting record class alone. |
| `getDeletedRows(): TActiveRecordDeletedRows` | Returns the rows of a soft-deleting record class the query reads: `Exclude` by default, `Include` after `withDeleted()`, `Only` after `onlyDeleted()`. |
| `distinct(bool $distinct = true): static` | Sets true to return each distinct row once. |
| `groupBy(string ...$columns): static` | Groups the rows by columns. A grouped query returns its result through `rows()`, `count()`, which counts the groups, and `exists()`. |
| `select(string ...$columns): static` | Adds columns to the select list of `rows()`. A row holds each value under the name passed here. |
| `selectAggregate(string $function, string $column, string $alias): static` | Adds an aggregate to the select list of `rows()`. |
| `selectRaw(string $sql, string $alias): static` | Adds SQL text to the select list of `rows()`. The text is not checked or quoted. |
| `havingAggregate(string $function, string $column, string $operator, mixed $value): static` | Adds a HAVING condition that compares an aggregate with a bound value. Several conditions join with AND. |
| `havingRaw(string $sql, array $parameters = []): static` | Adds SQL text as a HAVING condition, in parentheses. See `whereRaw()` for the parameters. |
| `getLimit(): ?int` | Returns the maximum number of rows; null for no limit. |
| `getOffset(): ?int` | Returns the number of rows to skip; null for none. |
| `getOrdersBy(): array` | Returns column name => `asc` or `desc`, in order. A column of a joined relation is named `relation.column`. |
| `getWith(): array` | Returns relation path => the function that refines its query, or null. |
| `getWithCount(): array` | Returns relation name => the function that refines its count query, or null, as `withCount()` collected them. |
| `withCount(array|string ...$relations): static` | Names relations whose related rows `all()`, `one()`, `chunk()`, and `each()` count for every record of their result. One query per relation counts for all the records, and `TActiveRecord::getRelationCount()` returns the number. |
| `with(array|string ...$relations): static` | Names relations that `all()` and `one()` load for their result. Each relation loads with one query for the whole result. |
| `all(): array` | Runs the query. |
| `rows(): array` | Runs the query and returns its rows as arrays, without building records. |
| `rowsInto(string $class): array` | Runs the query and returns an object of a class for each row of `rows()`. |
| `one(): ?Prado\Data\ActiveRecord\TActiveRecord` | Runs the query for its first row. |
| `count(): int` | Counts the matching rows. The ordering, the limit, and the offset do not apply. |
| `exists(): bool` | Returns true when a row matches. |
| `sum(string $column): mixed` | Returns the sum of the column over the matching rows, as the driver returns it; null when no row matches. |
| `avg(string $column): mixed` | Returns the average of the column over the matching rows, as the driver returns it; null when no row matches. |
| `min(string $column): mixed` | Returns the smallest value of the column in the matching rows, in its database form; null when no row matches. |
| `max(string $column): mixed` | Returns the largest value of the column in the matching rows, in its database form; null when no row matches. |
| `delete(): int` | Deletes the matching rows with one statement. No OnDelete event is raised and no version column is checked. The ordering does not apply. |
| `forceDelete(): int` | Deletes the matching rows with one DELETE statement, also in a soft-deleting class, where `delete()` writes the deleted-at time. `withDeleted()` and `onlyDeleted()` state which rows of such a class match. |
| `update(array $values): int` | Updates the matching rows with one statement. |
| `insert(iterable $rows): int` | Inserts rows into the table of the query's class, inside one transaction. The conditions, the ordering, and the limit of the query do not apply. |
| `chunk(int $size): Generator` | Reads the matching records in groups, with one query per group, so a large result does not stay in memory at once. |
| `each(int $size = 100): Generator` | Reads the matching records one at a time over the groups of `chunk()`. |
| `stream(): Generator` | Runs the query once and builds each record when the loop reaches its row, so the records are not held together. |
| `toCriteria(): TActiveRecordCriteria` | Returns the condition, parameters, ordering, limit, and offset of the query. |
| `getCondition(): string` | Returns the SQL condition of the query; empty when it has none. |
| `getParameters(): array` | Returns parameter name => bound value. |

### TActiveRecordResultSet

Class, implements `Countable`.

The records that one finder call or one relation query read together. Each of the records holds the set (`TActiveRecord::getRecordSet()`), and the first read of a relation property on one of them loads the relation for the others (`TActiveRecordLazyLoading`).

| Method | Description |
|---|---|
| `__construct(array $records)` | Sets the records of one result. |
| `getRecords(): array` | Returns the records of the result that still exist, in result order. |
| `count(): int` | Returns the number of records of the result that still exist. |

### TActiveRecordSavedEventParameter

Class, extends `TEventParameter`.

TActiveRecordSavedEventParameter is the parameter of the events a record raises after a write: `TActiveRecord::onInserted`, `TActiveRecord::onUpdated`, and `TActiveRecord::onSaved`.

| Constant | Value | Description |
|---|---|---|
| `INSERT` | `'insert'` | The operation of `save()` on a new record and of `insertOrIgnore()`. |
| `UPDATE` | `'update'` | The operation of `save()` on a loaded record. |
| `UPSERT` | `'upsert'` | The operation of `upsert()`. |

| Method | Description |
|---|---|
| `__construct(string $_operation, array $_modifiedPropertyNames = [])` | Sets `INSERT`, `UPDATE`, or `UPSERT`. |
| `getOperation(): string` | Returns `INSERT`, `UPDATE`, or `UPSERT`. |
| `getIsInsert(): bool` | Returns true when the write was an insert. |
| `getModifiedPropertyNames(): array` | Returns the column properties whose values differed from the loaded row before the write; every column property for a record that was new. |
| `getIsPropertyModified(string $name): bool` | Returns true when the write found the property modified. |

### TActiveRecordSession

Class. Guide: [Identity Map Session](session.md).

TActiveRecordSession is an identity map: while it is the session of the `TActiveRecordManager`, a row that is read again gives the record object that was built for it before. `TActiveRecord::session()` runs a function with one.

| Method | Description |
|---|---|
| `__construct()` | Creates an empty session. |
| `resolve(TActiveRecord $record, array $properties): TActiveRecord` | Returns the record of the session for the row a new record was built from. |
| `add(TActiveRecord $record): void` | Keeps a record under its current primary key. A record that was kept under another key moves to the new one. |
| `remove(TActiveRecord $record): void` | Sets the record to drop from the session. |
| `contains(TActiveRecord $record): bool` | Returns true when the session keeps this object. |
| `get(TActiveRecord $finder, mixed $keys): ?Prado\Data\ActiveRecord\TActiveRecord` | Returns the kept record of a row without a query. |
| `clear(): void` | Drops every record. The rows build new objects afterwards. |
| `getCount(): int` | Returns the number of records the session keeps that are still in use. |

---

## Attributes

Namespace `Prado\Data\ActiveRecord\Attributes`.

### TBelongsTo

Attribute class, extends `TRecordRelation`. Guide: [Mapping Attributes](attributes.md).

TBelongsTo declares a BELONGS_TO relation: this table holds a foreign key to the related table, and the property is the related record or null.

| Method | Description |
|---|---|
| `getType(): string` | Returns `TActiveRecord::BELONGS_TO`. |

### THasMany

Attribute class, extends `TRecordRelation`. Guide: [Mapping Attributes](attributes.md).

THasMany declares a HAS_MANY relation: the related table holds a foreign key to this table, and the property is an array of related records.

| Method | Description |
|---|---|
| `getType(): string` | Returns `TActiveRecord::HAS_MANY`. |

### THasManyThrough

Attribute class, extends `TRecordRelation`. Guide: [Mapping Attributes](attributes.md).

Declares a relation to the records that a path of other relations reaches. The path names a relation of this class, then a relation of each record class it reaches. The property holds every record at the end of the path once.

| Method | Description |
|---|---|
| `__construct(string $recordClass, string $path)` | Sets the record class at the end of the path. |
| `getType(): string` | Returns `TActiveRecord::HAS_MANY_THROUGH`. |

### THasOne

Attribute class, extends `TRecordRelation`. Guide: [Mapping Attributes](attributes.md).

THasOne declares a HAS_ONE relation: the related table holds a foreign key to this table, and the property is one related record or null.

| Method | Description |
|---|---|
| `getType(): string` | Returns `TActiveRecord::HAS_ONE`. |

### TManyToMany

Attribute class, extends `TRecordRelation`. Guide: [Mapping Attributes](attributes.md).

TManyToMany declares a MANY_TO_MANY relation through an association table, which the second argument names. The property is an array of related records.

| Method | Description |
|---|---|
| `getType(): string` | Returns `TActiveRecord::MANY_TO_MANY`. |

### TMorphMany

Attribute class, extends `TRecordRelation`. Guide: [Mapping Attributes](attributes.md).

Declares a relation to the records of a class whose `TMorphTo` relation points at this record. It is a `HAS_MANY` relation on the id column with a condition on the type column.

| Method | Description |
|---|---|
| `__construct(string $recordClass, string $name, ?string $type = NULL, ?string $inverse = NULL)` | Sets the related record class, which holds the type and id columns. |
| `getType(): string` | Returns `TActiveRecord::HAS_MANY`. |
| `toRelationArray(?string $recordClass = NULL): array` | Returns the `$RELATIONS` entry of a `HAS_MANY` relation. |

### TMorphOne

Attribute class, extends `TRecordRelation`. Guide: [Mapping Attributes](attributes.md).

Declares a relation to the one record of a class whose `TMorphTo` relation points at this record. It is a `HAS_ONE` relation on the id column with a condition on the type column.

| Method | Description |
|---|---|
| `__construct(string $recordClass, string $name, ?string $type = NULL, ?string $inverse = NULL)` | Sets the related record class, which holds the type and id columns. |
| `getType(): string` | Returns `TActiveRecord::HAS_ONE`. |
| `toRelationArray(?string $recordClass = NULL): array` | Returns the `$RELATIONS` entry of a `HAS_ONE` relation. |

### TMorphTo

Attribute class, extends `TRecordRelation`. Guide: [Mapping Attributes](attributes.md).

Declares a relation to one record of any of several record classes. A type column names the class of the related record and an id column holds its primary key.

| Method | Description |
|---|---|
| `__construct(string $name, array $types = [])` | Sets the prefix of the `_type` and `_id` columns, or the type column and the id column delimited by a comma. |
| `getTypes(): array` | Returns type column value => record class. |
| `getType(): string` | Returns `TActiveRecord::MORPH_TO`. |
| `static splitName(string $name): array` | Returns the type column and the id column. |
| `toRelationArray(?string $recordClass = NULL): array` | Returns the `$RELATIONS` entry: the type, `TActiveRecord`, the name, no condition, the map of types. |

### TRecordColumn

Attribute class. Guide: [Mapping Attributes](attributes.md).

TRecordColumn states how a public property of a `Prado\Data\ActiveRecord\TActiveRecord` class maps to its column: the column name when it differs from the property name, and the `IRecordCast` that converts the value. A property whose name matches its column, without regard to case, and whose type selects its cast needs no TRecordColumn.

| Method | Description |
|---|---|
| `__construct(?string $name = NULL, IRecordCast|string|null $cast = NULL)` | Sets the physical column name; null uses the property name. |
| `getName(): ?string` | Returns the physical column name; null when the property name is the column name. |
| `getCast(): IRecordCast|string|null` | Returns the cast or cast class name; null when the property type selects it. |

### TRecordConnection

Attribute class. Guide: [Mapping Attributes](attributes.md).

Names the connection of a record class. The record manager holds the connections by name (`Prado\Data\ActiveRecord\TActiveRecordManager::addConnection()`). A subclass inherits the attribute.

| Method | Description |
|---|---|
| `__construct(string $name)` | Sets the name of the connection. |
| `getName(): string` | Returns the name of the connection. |

### TRecordCreatedAt

Attribute class. Guide: [Mapping Attributes](attributes.md).

TRecordCreatedAt marks the column property that holds the time a row was inserted. An insert by `save()`, `insertOrIgnore()`, or `upsert()` sets the property to the current time when it is null. `TActiveRecordQuery::insert()` adds the column to rows that do not name it.

### TRecordCreatedBy

Attribute class. Guide: [Mapping Attributes](attributes.md).

Marks the property that an insert sets to the identity of the current user when it is null. `Prado\Data\ActiveRecord\TActiveRecordManager::getCurrentUserId()` gives the identity.

### TRecordDeletedAt

Attribute class. Guide: [Mapping Attributes](attributes.md).

TRecordDeletedAt marks the column property that holds the time a row was deleted, and makes the record class soft-deleting: a delete writes the time and keeps the row, and the finders and queries leave out the rows that have one.

### TRecordEventHandler

Attribute class. Guide: [Mapping Attributes](attributes.md).

Marks a method of a record class as a handler of a record event. The record calls the method with the event parameter when it raises the event, before the handlers attached to the record and to the finder of its class.

| Constant | Value | Description |
|---|---|---|
| `EVENTS` | `array of 9` | The events a record raises through its event methods. |

| Method | Description |
|---|---|
| `__construct(string $event)` | Sets the event name, without regard to case. |
| `getEvent(): string` | Returns the event name as given. |

### TRecordGenerated

Attribute class. Guide: [Mapping Attributes](attributes.md).

Marks a property whose column the database sets: a default, a computed column, or a trigger. The record reads the value back after an insert, and after an update with `update: true`.

| Method | Description |
|---|---|
| `__construct(bool $update = false)` | Sets true to read the value after an update too. |
| `getUpdate(): bool` | Returns true when the value is read after an update too. |

### TRecordRelation

Abstract class. Guide: [Mapping Attributes](attributes.md).

TRecordRelation is the base of the attributes that declare a relation on a public property of a `Prado\Data\ActiveRecord\TActiveRecord` class: `THasMany`, `THasOne`, `TBelongsTo`, and `TManyToMany`. Each one states what an entry of `$RELATIONS` states, and `toRelationArray()` returns that entry.

| Method | Description |
|---|---|
| `__construct(string $recordClass, ?string $key = NULL, ?string $condition = NULL, array $parameters = [], bool $cascade = false, ?string $inverse = NULL)` | Sets the related record class. |
| `getCascade(): bool` | Returns true when `save()` of the record saves the related records of the property. |
| `getInverse(): ?string` | Returns the relation of the related class that points back at this record. |
| `getType(): string` | Returns the relation type, one of the `TActiveRecord` relation constants. |
| `getRecordClass(): string` | Returns the related record class. |
| `getKey(): ?string` | Returns the foreign key column names or the association table. |
| `getCondition(): ?string` | Returns the SQL condition on the related records. |
| `getParameters(): array` | Returns the parameters of the condition. |
| `toRelationArray(?string $recordClass = NULL): array` | Returns the relation as an entry of `TActiveRecord::$RELATIONS`. Trailing elements that are not set are left out, as in a handwritten entry. |

### TRecordTable

Attribute class. Guide: [Mapping Attributes](attributes.md).

TRecordTable names the table of a `Prado\Data\ActiveRecord\TActiveRecord` class. A subclass without its own TRecordTable uses the attribute of its nearest parent.

| Method | Description |
|---|---|
| `__construct(string $name)` | Sets the table or view name, with its schema when it has one. |
| `getName(): string` | Returns the table or view name. |

### TRecordUpdatedAt

Attribute class. Guide: [Mapping Attributes](attributes.md).

TRecordUpdatedAt marks the column property that holds the time a row was last written. An insert sets the property to the current time when it is null. An update by `save()` that writes another column sets it to the current time, unless the application assigned the property itself. `TActiveRecordQuery::update()` and `insert()` add the column when the values do not name it.

### TRecordUpdatedBy

Attribute class. Guide: [Mapping Attributes](attributes.md).

Marks the property that an insert and an update set to the identity of the current user. `Prado\Data\ActiveRecord\TActiveRecordManager::getCurrentUserId()` gives the identity.

### TRecordUuid

Attribute class. Guide: [Mapping Attributes](attributes.md).

Marks the string property that an insert sets to a new UUID when it is null. Version 4 is random; version 7 starts with the time in milliseconds, so new values sort after older ones.

| Method | Description |
|---|---|
| `__construct(int $version = 4)` | Sets the UUID version, 4 or 7. |
| `getVersion(): int` | Returns the UUID version. |

### TRecordVersion

Attribute class. Guide: [Mapping Attributes](attributes.md).

TRecordVersion marks the integer column property that counts the writes of a row. A `Prado\Data\ActiveRecord\TActiveRecord` class with a version property uses optimistic locking.

---

## Casts

Namespace `Prado\Data\ActiveRecord\Casts`.

### IRecordCast

Interface. Guide: [Mapping Attributes: Casts](attributes.md#casts).

IRecordCast converts one column between its database value and the value of the record property. `Prado\Data\ActiveRecord\TActiveRecord::setColumnValue()` calls `fromDatabase()`, and `getColumnValue()` calls `toDatabase()`. Neither method receives null; a null passes through unchanged.

| Method | Description |
|---|---|
| `fromDatabase(mixed $value): mixed` | Converts a value to the property value. The value is a database value, or a value that application code assigns through `setColumnValue()`, the record constructor, `copyFrom()`, or `setViewData()`. A value that already has the property form is returned unchanged. |
| `toDatabase(mixed $value): mixed` | Converts a property value to the value that is bound to the column. A value that is not in the property form is returned unchanged. |

### TDateTimeCast

Class, implements `IRecordCast`. Guide: [Mapping Attributes: Casts](attributes.md#casts).

TDateTimeCast converts a column between a date-time string and a date-time object. A property whose type is `DateTimeImmutable`, `DateTime`, or `DateTimeInterface` uses it without an attribute; `DateTimeInterface` receives a `DateTimeImmutable`.

| Constant | Value | Description |
|---|---|---|
| `FORMAT_DATETIME` | `'Y-m-d H:i:s'` | The format of a date-time column. |
| `FORMAT_DATE` | `'Y-m-d'` | The format of a date column. |
| `FORMAT_TIME` | `'H:i:s'` | The format of a time column. |

| Method | Description |
|---|---|
| `__construct(string $dateTimeClass = 'DateTimeImmutable', string $format = self::FORMAT_DATETIME)` | Sets the class of the property values: `DateTimeImmutable`, `DateTime`, a subclass of either, or `DateTimeInterface` for `DateTimeImmutable`. |
| `getDateTimeClass(): string` | Returns the class of the property values. |
| `getFormat(): string` | Returns the `date()` format of the database value. |
| `fromDatabase(mixed $value): mixed` | Returns an object of the date-time class. |
| `toDatabase(mixed $value): mixed` | Returns the formatted string of a date-time object; any other value unchanged. |

### TEnumCast

Class, implements `IRecordCast`. Guide: [Mapping Attributes: Casts](attributes.md#casts).

TEnumCast converts a column between the backing value of a backed enum and its case. A property whose type is a backed enum uses it without an attribute.

| Method | Description |
|---|---|
| `__construct(string $enumClass)` | Sets the backed enum class. |
| `getEnumClass(): string` | Returns the backed enum class. |
| `fromDatabase(mixed $value): mixed` | Returns the case. |
| `toDatabase(mixed $value): mixed` | Returns the backing value of a case; any other value unchanged. |

### TJsonCast

Class, implements `IRecordCast`. Guide: [Mapping Attributes: Casts](attributes.md#casts).

TJsonCast converts a column between JSON text and a PHP value. The property names it with `Prado\Data\ActiveRecord\Attributes\TRecordColumn`; no property type selects it.

| Method | Description |
|---|---|
| `__construct(bool $associative = true, int $encodeFlags = 1344)` | Sets true decodes a JSON object to an array, false to a `stdClass`. |
| `getAssociative(): bool` | Returns true when a JSON object decodes to an array. |
| `getEncodeFlags(): int` | Returns the `json_encode()` flags. |
| `fromDatabase(mixed $value): mixed` | Returns the decoded value of a string; any other value unchanged. |
| `toDatabase(mixed $value): mixed` | Returns the JSON text. |

---

## Relations

Namespace `Prado\Data\ActiveRecord\Relations`.

### TActiveRecordBelongsTo

Class, extends `TActiveRecordRelation`. Guide: [Relations](relations.md).

Implements the foreign key relationship (TActiveRecord::BELONGS_TO) between the source objects and the related foreign object. Consider the <b>entity</b> relationship between a Team and a Player.

| Method | Description |
|---|---|
| `getRelationForeignKeys()` | Returns foreign key field names as key and object properties as value. |
| `updateAssociatedRecords()` | Updates the source object first. |

### TActiveRecordHasMany

Class, extends `TActiveRecordRelation`. Guide: [Relations](relations.md).

Implements TActiveRecord::HAS_MANY relationship between the source object having zero or more foreign objects. Consider the <b>entity</b> relationship between a Team and a Player.

| Method | Description |
|---|---|
| `getRelationForeignKeys()` | Returns foreign key field names as key and object properties as value. |
| `updateAssociatedRecords()` | Updates the associated foreign objects. |

### TActiveRecordHasManyAssociation

Class, extends `TActiveRecordRelation`. Guide: [Relations](relations.md).

Implements the M-N (many to many) relationship via association table. Consider the <b>entity</b> relationship between Articles and Categories via the association table <tt>Article_Category</tt>.

| Method | Description |
|---|---|
| `getRelationForeignKeys()` | Returns the association table keys to the source table and to the foreign table. The keys come from the association table's foreign key metadata. The source keys exclude the columns `getSourceKeyExclusions()` lists. The foreign keys exclude the source key columns. A self-referencing relation, whose association table holds two keys to the same table, resolves to two different keys. |
| `createCommand($criteria, $foreignKeys, $indexValues, $sourceKeys)` | Builds the INNER JOIN command of `fetchForeignObjectsByJoin()`. |
| `createJoin(string $type): array` | Builds the JOIN clauses that join the association table to the table of the source record, and the related table to the association table. |
| `updateAssociatedRecords()` | Updates the associated foreign objects. |
| `linkRecords(iterable $targets): int` | Adds association rows between the source record and the given records. A pair that the association table already holds is left as it is. |
| `unlinkRecords(?iterable $targets = NULL): int` | Deletes association rows of the source record. The related records stay. |
| `syncRecords(iterable $targets): array` | Makes the association rows of the source record match the given records: adds the pairs that are missing and deletes the pairs that are not given. The statements run in a transaction; a transaction that is active on the connection is used as it is. |

### TActiveRecordHasManyThrough

Class, extends `TActiveRecordRelation`. Guide: [Relations](relations.md).

Loads the records that a path of relations reaches, for a relation declared with `Prado\Data\ActiveRecord\Attributes\THasManyThrough` or as

| Method | Description |
|---|---|
| `getPath(): array` | Returns the relation names of the path. |
| `getRelationForeignKeys()` | Throws always. The relation has no keys of its own. |
| `createQuery(): TActiveRecordQuery` | Throws always. The relation cannot be read as one query. |
| `createJoin(string $type): array` | Throws always. The relation cannot be joined. |
| `updateAssociatedRecords()` | Returns true; the relation writes nothing. |

### TActiveRecordHasOne

Class, extends `TActiveRecordRelation`. Guide: [Relations](relations.md).

TActiveRecordHasOne models the object relationship that a record (the source object) property is an instance of foreign record object having a foreign key related to the source object. The HAS_ONE relation is very similar to the HAS_MANY relationship (in fact, it is equivalent in the entities relationship point of view).

| Method | Description |
|---|---|
| `getRelationForeignKeys()` | Returns foreign key field names as key and object properties as value. |
| `updateAssociatedRecords()` | Updates the associated foreign objects. |

### TActiveRecordMorphTo

Class, extends `TActiveRecordRelation`. Guide: [Relations](relations.md).

Loads a `MORPH_TO` relation: one related record whose class a type column names and whose primary key an id column holds. A load runs one query for each class among the source records.

| Method | Description |
|---|---|
| `getMorphColumns(): array` | Returns the type column and the id column of the source record. |
| `getMorphTypes(): array` | Returns type column value => record class. |
| `getMorphClass(string $type): string` | Returns the record class of the value. |
| `getRelationForeignKeys()` | Throws always. The related table depends on the row. |
| `createQuery(): TActiveRecordQuery` | Throws always. The relation cannot be read as one query. |
| `createJoin(string $type): array` | Throws always. The relation cannot be joined. |
| `updateAssociatedRecords()` | Returns true; the relation writes nothing. |

### TActiveRecordRelation

Abstract class. Guide: [Relations](relations.md).

Abstract base class for all Active Record relationship handlers.

| Constant | Value | Description |
|---|---|---|
| `KEY_LIST_SIZE` | `1000` | The number of key tuples in one query for the foreign objects. Oracle accepts at most 1000 items in an IN list. |

| Method | Description |
|---|---|
| `__construct(TActiveRecordRelationContext $context, $criteria)` | Sets the source record, the property, and the relation declaration. |
| `fetchResultsInto($obj)` | Fetch results for current relationship. |
| `createQuery(): TActiveRecordQuery` | Returns the related rows of the source record as a query. The query selects the rows of the related class whose key matches the source record, with the condition, ordering, limit, and offset of this relation's criteria. A source record whose key holds a null selects no row. |
| `createJoin(string $type): array` | Builds the JOIN clause that joins the related table to the table of the source record. `TActiveRecordQuery::join()` uses it. |
| `getRelationForeignKeys()` | Returns foreign key field names as key and object properties as value. |
| `updateAssociatedRecords()` | Updates the associated foreign objects. |

### TActiveRecordRelationContext

Class. Guide: [Relations](relations.md).

TActiveRecordRelationContext holds information regarding record relationships such as record relation property name, query criteria and foreign object record class names.

| Method | Description |
|---|---|
| `__construct($record, $property = NULL, $relation = NULL)` | Sets the source record. |
| `hasRecordRelation()` | Returns true if the relation is defined in TActiveRecord::$RELATIONS. |
| `getPropertyValue()` | Returns the value the relation property of the source record holds. |
| `getProperty()` | Returns name of the record property that the relationship results will be assigned to. |
| `getSourceRecord()` | Returns the active record instance that queried for its related records. |
| `getRelationForeignKeys()` | Returns foreign key of this relations, the keys is dependent on the relationship type. |
| `getRelationType()` | Returns HAS_MANY, HAS_ONE, or BELONGS_TO. |
| `getForeignRecordClass()` | Returns foreign record class name. |
| `getFkField()` | Returns foreign key field names, comma delimited. |
| `getCondition()` | Returns the query condition for the relation as specified in RELATIONS. |
| `getParameters()` | Returns the query parameters for the relation as specified in RELATIONS. |
| `getInverse(): ?string` | Returns the relation of the related class that points back at the source record: the sixth element of a `$RELATIONS` entry, or `inverse` of a relation attribute. |
| `hasFkField()` | Returns true if the 3rd element of an TActiveRecord::$RELATION entry is set. |
| `getAssociationTable()` | Returns the M-N relationship association table name. |
| `hasAssociationTable()` | Returns true if the relationship is HAS_MANY and requires an association table. |
| `getForeignRecordFinder()` | Returns corresponding relationship foreign object finder instance. |
| `getRelationHandler($criteria = NULL)` | Creates and return the TActiveRecordRelation handler for specific relationships. An instance of TActiveRecordHasOne, TActiveRecordBelongsTo, TActiveRecordHasMany, or TActiveRecordHasManyAssocation will be returned. |
| `updateAssociatedRecords($updateBelongsTo = false)` | Saves the records that the relation properties of the source record hold. A property that holds no record is passed over. |

---

## Migrations

Namespace `Prado\Data\ActiveRecord\Migrations`.

### TMigration

Abstract class, extends `TComponent`. Guide: [Migrations](migrations.md).

A migration is one change of the database schema or data. `up()` applies the change and `down()` takes it back. `TMigrationManager` runs the migrations of a directory in the order of their names and records each applied one in its version table.

| Method | Description |
|---|---|
| `getSchema(): TSchemaBuilder` | Returns the schema builder of the migration's connection, which creates, changes, and drops tables with the SQL of the driver. |
| `up(): void` | Applies the change. |
| `down(): void` | Takes the change back. The default states that the migration has no way back. |
| `getUseTransaction(): ?bool` | Returns whether the manager runs the migration and its version row in one transaction. |
| `getDbConnection(): TDbConnection` | Returns the connection the migration runs on. |
| `setDbConnection(TDbConnection $value): void` | Sets the connection the migration runs on. |
| `getDriverName(): string` | Returns the PDO driver name of the connection, in lower case, such as `mysql` or `pgsql`. |
| `execute(string $sql, array $parameters = []): int` | Runs one SQL statement. |
| `queryAll(string $sql, array $parameters = []): array` | Runs one SQL query and returns its rows. |

### TMigrationManager

Class, extends `TComponent`. Guide: [Migrations](migrations.md).

TMigrationManager runs the `TMigration` files of one directory on one connection. A migration file is named `m<yyyymmdd>_<hhmmss>_<name>.php` and holds a class of the same name. The names sort by time, and that is the order the manager applies them in.

| Constant | Value | Description |
|---|---|---|
| `DEFAULT_TABLE` | `'ar_migrations'` | The default name of the version table. |
| `NAME_PATTERN` | `'/^m\\d{8}_\\d{6}_[A-Za-z0-9_]+$/'` | The pattern of a migration name: `m`, the date, the time, and a name. |

| Method | Description |
|---|---|
| `__construct(TDbConnection $connection, string $path, string $tableName = self::DEFAULT_TABLE)` | Sets the connection the migrations run on. |
| `getDbConnection(): TDbConnection` | Returns the connection the migrations run on. |
| `getPath(): string` | Returns the directory of the migration files. |
| `getTableName(): string` | Returns the version table. |
| `getMigrationNames(): array` | Returns the names of the migration files of the directory, oldest first. A file whose name does not match `NAME_PATTERN` is no migration. |
| `getAppliedMigrations(): array` | Returns migration name => the time it was applied, oldest name first. |
| `getPendingMigrations(): array` | Returns the names of the files that are not applied, oldest first. |
| `getStatus(): array` | Returns every migration the directory or the version table knows. |
| `up(?int $limit = NULL, ?callable $report = NULL): array` | Applies the pending migrations, oldest first. |
| `down(int $steps = 1, ?callable $report = NULL): array` | Takes back the newest applied migrations, newest first. |
| `create(string $name): string` | Writes a new migration file with empty `up()` and `down()` methods. The file name starts with the current UTC time. |
| `createMigration(string $name): TMigration` | Loads the file of a migration and creates its object. |

### TSchemaBuilder

Class. Guide: [Migrations](migrations.md).

Creates, changes, and drops tables with the SQL of the connection's driver. A migration reaches it through `TMigration::getSchema()`:

| Constant | Value | Description |
|---|---|---|
| `TYPES` | `array of 11` | The column types, each with its SQL type by driver. |
| `MAX_NAME_LENGTH` | `30` | The longest name of an index or a constraint that every driver takes. |

| Method | Description |
|---|---|
| `__construct(TDbConnection $connection)` | Sets the connection the statements run on. |
| `getDbConnection(): TDbConnection` | Returns the connection the statements run on. |
| `getDialect(): string` | Returns the driver of the connection: `mysql`, `sqlite`, `pgsql`, `sqlsrv`, `firebird`, `oci`, or `ibm`. |
| `createTable(string $name, callable $define): void` | Creates a table. |
| `getCreateTableSql(string $name, callable $define): array` | Returns the CREATE TABLE statement, then a CREATE INDEX statement for each index. |
| `dropTable(string $name): void` | Drops a table. |
| `getDropTableSql(string $name): string` | Returns the DROP TABLE statement. |
| `dropTableIfExists(string $name): bool` | Drops a table when it exists. |
| `renameTable(string $name, string $newName): void` | Renames a table. |
| `getRenameTableSql(string $name, string $newName): string` | Returns the statement that renames the table. |
| `addColumn(string $table, string $name, string $type, ?int $length = NULL, ?int $scale = NULL, ?callable $modify = NULL): void` | Adds a column to a table. |
| `getAddColumnSql(string $table, TSchemaColumn $column): string` | Returns the statement that adds the column. |
| `dropColumn(string $table, string $name): void` | Drops a column of a table. |
| `getDropColumnSql(string $table, string $name): array` | Returns the statement that drops the column; on DB2, then the call that reorganizes the table, which DB2 requires before the next statement on it. |
| `renameColumn(string $table, string $name, string $newName): void` | Renames a column of a table. |
| `getRenameColumnSql(string $table, string $name, string $newName): string` | Returns the statement that renames the column. |
| `createIndex(string $table, array|string $columns, ?string $name = NULL, bool $unique = false): void` | Creates an index. |
| `getCreateIndexSql(string $table, array $columns, ?string $name = NULL, bool $unique = false): string` | Returns the CREATE INDEX statement. |
| `dropIndex(string $table, string $name): void` | Drops an index. |
| `getDropIndexSql(string $table, string $name): string` | Returns the DROP INDEX statement. |
| `addForeignKey(string $table, array|string $columns, string $references, array|string $referenceColumns = 'id', ?string $onDelete = NULL, ?string $name = NULL): void` | Adds a foreign key to a table. |
| `getAddForeignKeySql(string $table, array $columns, string $references, array $referenceColumns = ['id'], ?string $onDelete = NULL, ?string $name = NULL): string` | Returns the statement that adds the foreign key. |
| `dropForeignKey(string $table, string $name): void` | Drops a foreign key of a table. |
| `getDropForeignKeySql(string $table, string $name): string` | Returns the statement that drops the foreign key. |
| `hasTable(string $name): bool` | Returns true when the connection has a table or a view of the name. |
| `hasColumn(string $table, string $name): bool` | Returns true when the table has the column; names match without regard to case. |
| `getIndexName(string $table, array $columns, string $suffix): string` | Derives the name of an index or a constraint from the table and the columns. A name longer than `MAX_NAME_LENGTH` is cut and ends with a hash of the whole name. |
| `getColumnSql(TSchemaColumn $column): string` | Returns the column in a CREATE TABLE or an ALTER TABLE statement: the name, the type, the default, then `NOT NULL`. |

### TSchemaColumn

Class. Guide: [Migrations](migrations.md).

Describes one column for `TSchemaBuilder`. `TSchemaTable` creates it, and its methods return the column so that they chain:

| Method | Description |
|---|---|
| `__construct(string $name, string $type, ?int $length = NULL, ?int $scale = NULL)` | Sets the column name. |
| `getName(): string` | Returns the column name. |
| `getType(): string` | Returns the type, one of `TSchemaBuilder::TYPES`. |
| `getLength(): ?int` | Returns the length of a `string` column, or the precision of a `decimal` column. |
| `getScale(): ?int` | Returns the scale of a `decimal` column. |
| `nullable(bool $value = true): static` | Lets the column hold NULL. |
| `getNullable(): bool` | Returns true when the column holds NULL. A primary key column never does. |
| `default(string|int|float|bool|null $value): static` | Sets the default value of the column. |
| `getHasDefault(): bool` | Returns true when `default()` gave the column a default. |
| `getDefault(): string|int|float|bool|null` | Returns the default value. |
| `unique(): static` | Gives the column a unique index of its own. |
| `getUnique(): bool` | Returns true when the column has a unique index of its own. |
| `primary(): static` | Makes the column part of the primary key of the table. |
| `getPrimary(): bool` | Returns true when the column is part of the primary key. |

### TSchemaTable

Class. Guide: [Migrations](migrations.md).

Collects the columns, keys, and indexes of a table for `TSchemaBuilder::createTable()`.

| Method | Description |
|---|---|
| `__construct(string $name)` | Sets the table name. |
| `getName(): string` | Returns the table name. |
| `column(string $name, string $type, ?int $length = NULL, ?int $scale = NULL): TSchemaColumn` | Adds a column. |
| `id(string $name = 'id'): TSchemaColumn` | Adds an integer column that the database numbers, as the primary key. |
| `integer(string $name): TSchemaColumn` | Adds an `integer` column. |
| `bigInteger(string $name): TSchemaColumn` | Adds a `bigInteger` column. |
| `string(string $name, int $length = 255): TSchemaColumn` | Adds a `string` column of at most `$length` characters. |
| `text(string $name): TSchemaColumn` | Adds a `text` column of unlimited length. |
| `boolean(string $name): TSchemaColumn` | Adds a `boolean` column. |
| `decimal(string $name, int $precision = 10, int $scale = 2): TSchemaColumn` | Adds a `decimal` column of `$precision` digits, `$scale` of them after the decimal point. |
| `float(string $name): TSchemaColumn` | Adds a `float` column of double precision. |
| `date(string $name): TSchemaColumn` | Adds a `date` column. |
| `dateTime(string $name): TSchemaColumn` | Adds a `dateTime` column, a date with a time of day. |
| `binary(string $name): TSchemaColumn` | Adds a `binary` column of unlimited length. |
| `timestamps(): void` | Adds the nullable `dateTime` columns `created_at` and `updated_at`. |
| `primary(array|string $columns): void` | Names the columns of the primary key. A column with `TSchemaColumn::primary()` joins them. |
| `index(array|string $columns, ?string $name = NULL): void` | Adds an index. |
| `unique(array|string $columns, ?string $name = NULL): void` | Adds a unique index. |
| `foreign(array|string $columns, string $table, array|string $references = 'id', ?string $onDelete = NULL, ?string $name = NULL): void` | Adds a foreign key. |
| `getColumns(): array` | Returns the columns, in the order they were added. |
| `getPrimaryKey(): array` | Returns the columns of the primary key: those of `primary()`, then the columns with `TSchemaColumn::primary()`. |
| `getIndexes(): array` | Returns the indexes: those of `index()` and `unique()`, then one for each column with `TSchemaColumn::unique()`. |
| `getForeignKeys(): array` | Returns the foreign keys. |

---

## Scaffold

Namespace `Prado\Data\ActiveRecord\Scaffold`.

### IScaffoldEditRenderer

Interface, implements `IDataRenderer`. Guide: [Scaffold](scaffold.md).

IScaffoldEditRenderer defines the interface that an edit renderer needs to implement. Besides the `getData` property, an edit renderer also needs to provide `updateRecord` method that is called before the save() method is called on the TActiveRecord.

| Method | Description |
|---|---|
| `updateRecord($record)` | This method should update the record with the user input data. |

### TScaffoldBase

Abstract class, extends `TTemplateControl`. Guide: [Scaffold](scaffold.md).

Base class for Active Record scaffold views.

| Method | Description |
|---|---|
| `getColumns()` | Returns the columns the control shows, comma delimited, in the order it shows them. Empty shows every column of the table in table order. |
| `setColumns($value)` | Sets column names, comma delimited. |
| `getExcludedColumns()` | Returns the columns the control leaves out, comma delimited. |
| `setExcludedColumns($value)` | Sets column names, comma delimited. |
| `getReadOnlyColumns()` | Returns the columns an edit view shows and does not write, comma delimited. |
| `setReadOnlyColumns($value)` | Sets column names, comma delimited. |
| `getIsColumnReadOnly($column): bool` | Returns true when `getReadOnlyColumns()` names the column. |
| `getRecordClass()` | Name of the Active Record class to be viewed or scaffolded. |
| `setRecordClass($value)` | Name of the Active Record class to be viewed or scaffolded. |
| `getDefaultStyle()` | Returns default scaffold stylesheet name. |
| `setDefaultStyle($value)` | Sets default scaffold stylesheet name. |
| `getEnableDefaultStyle()` | Returns enable default stylesheet, default is true. |
| `setEnableDefaultStyle($value)` | Sets enable default stylesheet, default is true. |
| `onPreRender($param)` | Publish the default stylesheet file. The stylesheet is read from the directory of the control class when the file exists there, and from the directory of TScaffoldBase otherwise. |

### TScaffoldEditView

Class, extends `TScaffoldBase`. Guide: [Scaffold](scaffold.md).

Template control for editing an Active Record instance. The <b>RecordClass</b> determines the Active Record class to be edited. A particular record can be edited by specifying the `setRecordPk` value (may be an array for composite keys).

| Method | Description |
|---|---|
| `onLoad($param)` | Initialize the editor form if it is Visible. |
| `getEditRenderer()` | Returns the class name for scaffold editor. Defaults to empty, meaning not set. |
| `setEditRenderer($value)` | Sets the class name for scaffold editor. Defaults to empty, meaning not set. |
| `setRecordPk($value)` | Sets Active Record primary key value to be edited; null for a new record. |
| `getRecordPk()` | Returns Active Record primary key value. |
| `initializeEditForm()` | Initialize the editor form |
| `bubbleEvent($sender, $param)` | Bubble the command name event. Stops bubbling when the page validator false. Otherwise, the bubble event is continued. |
| `onSaved($param)` | Raises `OnSaved` after the record is saved. |
| `onSaveFailed($param)` | Raises `OnSaveFailed` when `save()` returns false or the row has changed since the record read it. The edit form stays open. |
| `getMessageLabel()` | Returns the label that shows why a save failed; null when a custom template has no `_message` control. |
| `getSaveFailedMessage()` | Returns the message shown when `save()` returns false. |
| `setSaveFailedMessage($value)` | Sets the message shown when `save()` returns false. |
| `getStaleMessage()` | Returns the message shown when the row has changed since the record read it. |
| `setStaleMessage($value)` | Sets the message shown when the row has changed since the record read it. |
| `getNullInputs()` | Returns whether the inputs keep a null value apart from an empty one; default true. |
| `setNullInputs($value)` | Sets whether the inputs keep a null value apart from an empty one. |
| `getSaveButton()` | Returns Button triggered to save the Active Record. |
| `getClearButton()` | Returns Button to clear the editor inputs. |
| `getCancelButton()` | Returns Button to cancel the edit action (e.g. hide the edit view). |
| `getValidationGroup()` | Returns editor validation group name. |

### TScaffoldListView

Class, extends `TScaffoldBase`. Guide: [Scaffold](scaffold.md).

TScaffoldListView displays a list of Active Records.

| Method | Description |
|---|---|
| `onPreRender($param)` | Loads and display the data. |
| `setSearchCondition($value)` | Sets search condition, the SQL string after the WHERE clause. A `TScaffoldSearch` control leaves it unchanged and narrows it with `setSearchExpression()`. |
| `getSearchCondition()` | Returns SQL search condition for list display. |
| `setSearchExpression($value)` | Sets the SQL expression of the search terms a `TScaffoldSearch` control entered; an empty string clears the search. |
| `getSearchExpression()` | Returns the SQL expression of the search terms; the list shows the records that match both this and `getSearchCondition()`. |
| `setSearchParameters($value)` | Sets search parameters. |
| `getSearchParameters()` | Returns search parameters. |
| `bubbleEvent($sender, $param)` | Continue bubbling the "edit" command, "delete" command is handled in this class. |
| `getList()` | Returns Repeater control for Active Record instances. |
| `getPager()` | Returns List pager control. |
| `getSort()` | Returns Control that displays and controls the record ordering. |
| `getHeader()` | Returns Repeater control for record property names. |
| `getEditViewID()` | Returns TScaffoldEditView control ID for editing selected Active Record. |
| `setEditViewID($value)` | Sets TScaffoldEditView control ID for editing selected Active Record. |

### TScaffoldSaveEventParameter

Class, extends `TEventParameter`. Guide: [Scaffold](scaffold.md).

The parameter of the `OnSaved` and `OnSaveFailed` events of `TScaffoldEditView`. It holds the record the edit view saved or failed to save.

| Method | Description |
|---|---|
| `__construct(TActiveRecord $record, ?Prado\Data\ActiveRecord\Exceptions\TActiveRecordStaleException $exception = NULL)` | Sets the record that holds the input values. |
| `getRecord(): TActiveRecord` | Returns the record that holds the input values. |
| `getException(): ?Prado\Data\ActiveRecord\Exceptions\TActiveRecordStaleException` | Returns the exception of a stale row; null when the record is saved or `save()` returned false. |

### TScaffoldSearch

Class, extends `TScaffoldBase`. Guide: [Scaffold](scaffold.md).

TScaffoldSearch provide a simple textbox and a button that is used to perform search on a TScaffoldListView with ID given by `setListViewID`.

| Method | Description |
|---|---|
| `setListViewID($value)` | Sets ID of the TScaffoldListView this search control belongs to. |
| `getListViewID()` | Returns ID of the TScaffoldListView this search control belongs to. |
| `bubbleEvent($sender, $param)` | Sets the SearchExpression of the TScaffoldListView to the search terms given by the text of the search text box. The SearchCondition of the list view stays as the page set it. |
| `getSearchableFields()` | Returns comma delimited list of fields that may be searched. |
| `setSearchableFields($value)` | Sets comma delimited list of fields that may be searched. |
| `getSearchButton()` | Returns button with default label "Search". |
| `getSearchText()` | Returns search text box. |

### TScaffoldView

Class, extends `TScaffoldBase`. Guide: [Scaffold](scaffold.md).

TScaffoldView is a composite control consisting of TScaffoldListView with a TScaffoldSearch. In addition, it will display a TScaffoldEditView when an "edit" command is raised from the TScaffoldListView (when the edit button is clicked). Futher more, the "add" button can be clicked that shows an empty data TScaffoldListView for creating new records.

| Method | Description |
|---|---|
| `onPreRender($param)` | Copy basic record details to the list/edit/search controls. |
| `getListView()` | Returns scaffold list view. |
| `getEditView()` | Returns scaffold edit view. |
| `getSearchControl()` | Returns scaffold search textbox and button. |
| `getAddButton()` | Returns "Add new record" button. |
| `bubbleEvent($sender, $param)` | Handle the "edit" and "new" commands by displaying the edit view. Default command shows the list view. |

---

## Scaffold Input Builders

Namespace `Prado\Data\ActiveRecord\Scaffold\InputBuilder`.

### IScaffoldInput

Interface. Guide: [Scaffold: Input Builders](scaffold.md#input-builders).

IScaffoldInput defines the public contract for database-specific scaffold input builders.  Implementations map database column types to appropriate Prado web controls (TTextBox, TCheckBox, TDropDownList, TDatePicker, etc.) and read the submitted value back into the active record.

| Constant | Value | Description |
|---|---|---|
| `DEFAULT_ID` | `'scaffold_input'` | Default ID assigned to the primary input control within each scaffold item. |

| Method | Description |
|---|---|
| `createScaffoldInput($parent, $item, $column, $record)` | Creates the appropriate input control(s) for a column and attaches them to the scaffold item container. |
| `loadScaffoldInput($parent, $item, $column, $record)` | Reads the submitted input control value and stores it back into the active record column. |

### TFirebirdScaffoldInput

Class, extends `TScaffoldInputCommon`. Guide: [Scaffold: Input Builders](scaffold.md#input-builders).

Maps Firebird column types to appropriate Prado scaffold input controls.

### TIbmScaffoldInput

Class, extends `TScaffoldInputCommon`. Guide: [Scaffold: Input Builders](scaffold.md#input-builders).

TIbmScaffoldInput builds the Scaffold inputs for the columns of an IBM DB2 table. It chooses the control from the DB2 column type.

### TMysqlScaffoldInput

Class, extends `TScaffoldInputCommon`. Guide: [Scaffold: Input Builders](scaffold.md#input-builders).

TMysqlScaffoldInput builds the Scaffold inputs for the columns of a MySQL or MariaDB table. It chooses the control from the MySQL column type.

### TOracleScaffoldInput

Class, extends `TScaffoldInputCommon`. Guide: [Scaffold: Input Builders](scaffold.md#input-builders).

Maps Oracle column types to Prado scaffold input controls. `DbType` is the `ALL_TAB_COLUMNS` data type without its precision, so `NUMBER(10,0)` is `NUMBER` and `TIMESTAMP(6) WITH TIME ZONE` is `TIMESTAMP WITH TIME ZONE`.

### TPgsqlScaffoldInput

Class, extends `TScaffoldInputCommon`. Guide: [Scaffold: Input Builders](scaffold.md#input-builders).

TPgsqlScaffoldInput builds the Scaffold inputs for the columns of a PostgreSQL table. It chooses the control from the PostgreSQL column type.

### TScaffoldInputBase

Class, implements `IScaffoldInput`. Guide: [Scaffold: Input Builders](scaffold.md#input-builders).

TScaffoldInputBase is the base class for creating scaffold input builders that generate appropriate input controls for active record columns based on the database driver.  It implements `IScaffoldInput`, the common interface that all scaffold input builders must satisfy.

| Constant | Value | Description |
|---|---|---|
| `DEFAULT_ID` | `'scaffold_input'` | The ID of the main input control of a scaffold item. |
| `NULL_ID` | `'scaffold_null'` | The ID of the `null` check box of an input. |

| Method | Description |
|---|---|
| `static createInputBuilder($record)` | Creates a database-specific scaffold input builder based on the active record's database driver. |
| `createScaffoldInput($parent, $item, $column, $record)` | Creates the scaffold input control and label for a given column. |
| `loadScaffoldInput($parent, $item, $column, $record)` | Loads the input control value back into the active record. |

### TScaffoldInputCommon

Class, extends `TScaffoldInputBase`. Guide: [Scaffold: Input Builders](scaffold.md#input-builders).

TScaffoldInputCommon holds the control factories that the driver input builders share: check box, text box, multi-line text box, integer and decimal inputs with validators, date, time, and date-time inputs, and the lists of enumerated values. A driver class extends it and maps each column type to one factory in `createControl()`.

### TSqlSrvScaffoldInput

Class, extends `TScaffoldInputCommon`. Guide: [Scaffold: Input Builders](scaffold.md#input-builders).

Maps Microsoft SQL Server column types to Prado scaffold input controls for the `sqlsrv` and `dblib` drivers and the `mssql` extension.

### TSqliteScaffoldInput

Class, extends `TScaffoldInputCommon`. Guide: [Scaffold: Input Builders](scaffold.md#input-builders).

TSqliteScaffoldInput builds the Scaffold inputs for the columns of an SQLite table. It chooses the control from the declared column type.

---

## Exceptions

Namespace `Prado\Data\ActiveRecord\Exceptions`.

### TActiveRecordConfigurationException

Class, extends `TActiveRecordException`. Guide: [Error Reference](errors.md).

TActiveRecordConfigurationException reports a mistake in the declaration of a record class or in the module configuration, such as two version properties on one class or an event handler attribute on a static method.

### TActiveRecordException

Class, extends `TDbException`. Guide: [Error Reference](errors.md).

Base exception class for Active Records.

### TActiveRecordStaleException

Class, extends `TActiveRecordException`. Guide: [Error Reference](errors.md).

TActiveRecordStaleException is thrown when a record with a version property (`Prado\Data\ActiveRecord\Attributes\TRecordVersion`) is updated or deleted and no row has its key and the version it read. Another writer changed or deleted the row. The record keeps its values and its state; the application reads the row again and decides what to write.

---

## Shell Actions

Namespace `Prado\Shell\Actions`.

### TActiveRecordAction

Class, extends `TShellAction`. Guide: [Command Line](cli.md).

Create active record skeleton

| Method | Description |
|---|---|
| `getAttributes(): bool` | Returns whether a class is written with typed properties and mapping attributes. |
| `setAttributes($value): void` | Sets the `--attributes` option; the bare option is true. |
| `getNamespace(): string` | Returns the namespace of a class written with attributes; empty for the global namespace. |
| `setNamespace($value): void` | Sets the `--namespace` option, such as `App\Records`. |
| `options($methodID): array` | Returns the options of both methods: `attributes` and `namespace`. |
| `optionAliases(): array` | Returns `a` for `attributes` and `n` for `namespace`. |
| `actionGenerateAll($args)` | This is the Shell Command for Generating all Action Record table skeletons |
| `generate($l)` | Runs `actionGenerate()` from a command line string. |
| `actionGenerate($args)` | This is the Shell Command for Generating a specific Action Record table skeleton |

### TActiveRecordMigrationAction

Class, extends `TShellAction`. Guide: [Migrations](migrations.md#the-command).

The `migrate` command of `prado-cli`. It runs the `Prado\Data\ActiveRecord\Migrations\TMigration` files of the application through a `TMigrationManager` on the connection of the Active Record module.

| Constant | Value | Description |
|---|---|---|
| `EXIT_FAILURE` | `1` | The exit status of the process after a command wrote an error. |

| Method | Description |
|---|---|
| `getConnection(): string` | Returns the `--connection` option; empty uses the default connection. |
| `setConnection($value): void` | Sets the name of a connection of the record manager. |
| `getPath(): string` | Returns the `--path` option; empty uses the module's `MigrationPath`. |
| `setPath($value): void` | Sets the directory of the migration files, as a dot namespace or a path. |
| `getTable(): string` | Returns the `--table` option; empty uses the module's `MigrationTable`. |
| `setTable($value): void` | Sets the version table. |
| `options($methodID): array` | Returns the options of every method: `path`, `table`, and `connection`. |
| `optionAliases(): array` | Returns `p` for `path`, `t` for `table`, and `c` for `connection`. |
| `actionStatus($args)` | Lists every migration with the time it was applied. |
| `actionUp($args)` | Applies the pending migrations. |
| `actionDown($args)` | Takes back the newest applied migrations. |
| `actionCreate($args)` | Writes a new migration file. The directory is created when it is missing. |

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> API Index

## See Also

- [ActiveRecord Documentation](README.md)
- [Error Reference](errors.md)
