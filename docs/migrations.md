[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Migrations

# Migrations

A migration is one change of the database schema or data, written as a PHP class with an `up()` and a `down()` method. `TMigrationManager` runs the migration files of a directory in the order of their names and records each applied one in a version table. `prado-cli migrate` is its command line. This page covers the migration class, the command, the version table, transactions, and the manager API. It is new in 2.0.

---

## A Migration

```php
<?php
// protected/migrations/m20270115_093000_create_notes.php

use Prado\Data\ActiveRecord\Migrations\TMigration;

class m20270115_093000_create_notes extends TMigration
{
    public function up(): void
    {
        $this->execute('CREATE TABLE notes (note_id INTEGER NOT NULL PRIMARY KEY, title VARCHAR(50))');
        $this->execute('INSERT INTO notes (note_id, title) VALUES (?, ?)', [1, 'first']);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE notes');
    }
}
```

| Rule | Detail |
|---|---|
| File name | `m<yyyymmdd>_<hhmmss>_<name>.php`. A file with another name is no migration. |
| Class | In the global namespace, named as the file, extending `TMigration`. |
| Order | By name, so by the time in the name. |
| `up()` | Applies the change. Required. |
| `down()` | Takes the change back. Without it, `migrate/down` stops with `ar_migration_irreversible`. |

Methods of `TMigration`:

| Method | Result |
|---|---|
| `execute($sql, $parameters = [])` | Runs one statement and returns the number of rows it changed. Parameters are a list for `?` or name => value for `:name`. |
| `queryAll($sql, $parameters = [])` | Runs one query and returns its rows. |
| `getDbConnection()` | The `TDbConnection` the migration runs on. |
| `getDriverName()` | The PDO driver name in lower case, such as `mysql`, `pgsql`, `sqlite`, `sqlsrv`, `oci`, `firebird`, `ibm`. |
| `getUseTransaction()` | Whether the migration runs in a transaction. See [Transactions](#transactions). |

`execute()` runs SQL of the application's database. `getSchema()` returns the schema builder, which writes the statement of each driver; see [The Schema Builder](#the-schema-builder). A statement the builder does not cover branches on `getDriverName()`.

---

## The Schema Builder

`TMigration::getSchema()` returns a `TSchemaBuilder` on the connection of the migration. It creates, changes, and drops tables on MySQL, SQLite, PostgreSQL, SQL Server, Firebird, Oracle, and DB2.

```php
use Prado\Data\ActiveRecord\Migrations\TMigration;
use Prado\Data\ActiveRecord\Migrations\TSchemaTable;

class m20270301_090000_create_notes extends TMigration
{
    public function up(): void
    {
        $this->getSchema()->createTable('notes', function (TSchemaTable $table) {
            $table->id();
            $table->integer('author_id');
            $table->string('title', 120);
            $table->text('body')->nullable();
            $table->boolean('pinned')->default(false);
            $table->timestamps();
            $table->index('author_id');
            $table->foreign('author_id', 'authors', 'id', 'cascade');
        });
    }

    public function down(): void
    {
        $this->getSchema()->dropTable('notes');
    }
}
```

### Columns

| Method of the table | Column |
|---|---|
| `id($name = 'id')` | an integer that the database numbers, as the primary key |
| `integer($name)`, `bigInteger($name)` | a whole number |
| `string($name, $length = 255)` | text of up to `$length` characters |
| `text($name)` | text of any length |
| `boolean($name)` | true or false |
| `decimal($name, $precision = 10, $scale = 2)` | an exact number |
| `float($name)` | a double precision number |
| `date($name)`, `dateTime($name)` | a date, or a date and time |
| `binary($name)` | bytes |
| `timestamps()` | the nullable `dateTime` columns `created_at` and `updated_at` |

| Modifier of a column | Effect |
|---|---|
| `nullable()` | the column holds `NULL`; without it the column is `NOT NULL` |
| `default($value)` | a default value: a string, a number, a boolean, or `null` |
| `unique()` | a unique index on the column |
| `primary()` | the column is part of the primary key |

| Method of the table | Effect |
|---|---|
| `primary($columns)` | the primary key of several columns |
| `index($columns, $name = null)`, `unique($columns, $name = null)` | an index |
| `foreign($columns, $table, $references = 'id', $onDelete = null, $name = null)` | a foreign key; `$onDelete` is `cascade`, `set null`, `restrict`, or `no action` |

### Statements

| Method of the builder | Statement |
|---|---|
| `createTable($name, $define)` | `CREATE TABLE`, then `CREATE INDEX` for each index |
| `dropTable($name)`, `dropTableIfExists($name)` | `DROP TABLE` |
| `renameTable($name, $newName)` | the rename of the driver |
| `addColumn($table, $name, $type, $length, $scale, $modify)` | `ALTER TABLE ... ADD`; `$modify` receives the column for its modifiers |
| `dropColumn($table, $name)`, `renameColumn($table, $name, $newName)` | the statement of the driver |
| `createIndex($table, $columns, $name = null, $unique = false)`, `dropIndex($table, $name)` | `CREATE INDEX`, `DROP INDEX` |
| `addForeignKey($table, $columns, $references, $referenceColumns = 'id', $onDelete = null, $name = null)`, `dropForeignKey($table, $name)` | `ALTER TABLE ... ADD CONSTRAINT`, and its drop |
| `hasTable($name)`, `hasColumn($table, $name)` | read the database; no statement changes it |

```php
$schema = $this->getSchema();
$schema->addColumn('notes', 'rating', 'integer', modify: fn ($column) => $column->default(0));
$schema->createIndex('notes', ['author_id', 'rating']);
$schema->renameColumn('notes', 'rating', 'stars');
$schema->dropIndex('notes', 'notes_author_id_rating_idx');
```

Each statement has a `get...Sql()` method that returns the SQL without running it, such as `getCreateTableSql()` and `getAddColumnSql()`.

### Types by driver

| Type | MySQL | SQLite | PostgreSQL | SQL Server | Firebird | Oracle | DB2 |
|---|---|---|---|---|---|---|---|
| `integer` | INT | INTEGER | INTEGER | INT | INTEGER | NUMBER(10) | INTEGER |
| `bigInteger` | BIGINT | INTEGER | BIGINT | BIGINT | BIGINT | NUMBER(19) | BIGINT |
| `string` | VARCHAR(n) | VARCHAR(n) | VARCHAR(n) | NVARCHAR(n) | VARCHAR(n) | VARCHAR2(n) | VARCHAR(n) |
| `text` | TEXT | TEXT | TEXT | NVARCHAR(MAX) | BLOB SUB_TYPE TEXT | CLOB | CLOB |
| `boolean` | TINYINT(1) | INTEGER | BOOLEAN | BIT | BOOLEAN | NUMBER(1) | SMALLINT |
| `decimal` | DECIMAL(p,s) | NUMERIC(p,s) | NUMERIC(p,s) | DECIMAL(p,s) | DECIMAL(p,s) | NUMBER(p,s) | DECIMAL(p,s) |
| `float` | DOUBLE | REAL | DOUBLE PRECISION | FLOAT | DOUBLE PRECISION | BINARY_DOUBLE | DOUBLE |
| `date` | DATE | DATE | DATE | DATE | DATE | DATE | DATE |
| `dateTime` | DATETIME | DATETIME | TIMESTAMP | DATETIME2 | TIMESTAMP | TIMESTAMP | TIMESTAMP |
| `binary` | LONGBLOB | BLOB | BYTEA | VARBINARY(MAX) | BLOB | BLOB | BLOB |

The `id` column is `AUTO_INCREMENT` on MySQL, `AUTOINCREMENT` on SQLite, `SERIAL` on PostgreSQL, `IDENTITY` on SQL Server, and `GENERATED BY DEFAULT AS IDENTITY` on Firebird 3, Oracle 12c, and DB2.

### Rules

- Names are written without quotes. Firebird, Oracle, and DB2 store them in upper case and PostgreSQL in lower case, and each reads them back without regard to case. A name holds letters, digits, and underscores, and a table name may carry a schema (`ar_schema_name`). A reserved word of the database is no usable name.
- An index or a constraint without a name gets one from the table and the columns: `notes_author_id_idx`, `notes_slug_uq`, `notes_author_id_fk`. A name over 30 characters is cut and ends with a hash, so every driver takes it.
- A column added to a table that holds rows needs `nullable()` or a default.
- `id` is a column of `createTable()` only (`ar_schema_unsupported` in `addColumn()`).
- SQLite adds a foreign key only in `createTable()`; `addForeignKey()` and `dropForeignKey()` throw `ar_schema_unsupported` there. Firebird renames no table.
- On DB2, `dropColumn()` also reorganizes the table, which DB2 requires before the next statement on it.
- The builder changes no column type and no default of an existing column; write those with `execute()`.
- A record class reads the columns of its table once per process. A process that changes a table and then uses its record class reads the old columns.

---

## The Command

`TActiveRecordConfig` registers the `migrate` command with `prado-cli`, as it does `activerecord`.

| Command | Result |
|---|---|
| `migrate/status` | Lists every migration with the time it was applied, or `pending`. `migrate` alone runs it. |
| `migrate/up [steps]` | Applies the pending migrations, oldest first. `steps` limits their number. |
| `migrate/down [steps]` | Takes back the newest applied migration, or the newest `steps`. |
| `migrate/create <name>` | Writes a new migration file with empty methods. `name` has letters, digits, and `_`. |

```sh
prado-cli migrate/create create_notes
prado-cli migrate/up
prado-cli migrate/status
prado-cli migrate/down 2
```

```
  2027-01-15 09:31:02  m20270115_093000_create_notes
  pending              m20270116_101500_add_note_author
  1 applied, 1 pending
```

| Option | Alias | Meaning | Default |
|---|---|---|---|
| `--path=<dir>` | `-p=<dir>` | The directory of the migration files, as a dot namespace or a path. | `MigrationPath` of the module |
| `--table=<name>` | `-t=<name>` | The version table. | `MigrationTable` of the module |
| `--connection=<name>` | `-c=<name>` | A named connection of the record manager; see [Prado Integration](integration.md#named-connections). | the default connection |

`TActiveRecordConfig` properties:

| Property | Default | Meaning |
|---|---|---|
| `MigrationPath` | `Application.migrations` | The directory of the migration files. |
| `MigrationTable` | `ar_migrations` | The version table. |

```xml
<module class="Prado\Data\ActiveRecord\TActiveRecordConfig" ConnectionID="db"
        MigrationPath="Application.database.migrations" MigrationTable="schema_versions" />
```

- The directory lies inside the application directory. `migrate/create` creates it when it is missing; the other commands report a missing directory.
- The command runs on the connection of the Active Record module, or on the named connection that `--connection` gives. Each connection keeps its own version table, so give each its own `--path`.
- An error of a migration is written to the console and stops the run. The migrations before it stay applied.
- A command that writes an error ends the process with the exit status 1, so a deployment script stops: `prado-cli migrate/up && start-the-application`. A command without an error ends with 0.
- `migrate/status` marks an applied migration whose file is gone with `(file missing)`. `migrate/down` stops at such a migration.
- A file older than the newest applied migration, as one merged from another branch, is pending and `migrate/up` applies it.

---

## The Version Table

```sql
CREATE TABLE ar_migrations (version VARCHAR(180) NOT NULL PRIMARY KEY, applied_at VARCHAR(19) NOT NULL)
```

`version` holds the migration name and `applied_at` the UTC time as `Y-m-d H:i:s`. The manager creates the table on first use, on every supported database. The table name takes letters, digits, and `_`, with an optional schema, as in `app.ar_migrations`.

---

## Transactions

| Database | Default | A migration that fails |
|---|---|---|
| PostgreSQL, SQLite, SQL Server, Firebird, DB2 | the migration and its version row run in one transaction | leaves nothing behind |
| MySQL, MariaDB, Oracle | no transaction, because a schema statement commits the open one | keeps the statements that ran before the failure |

`getUseTransaction()` in a migration overrides the default: `true` for a transaction, `false` for none.

```php
public function getUseTransaction(): ?bool
{
    return false; // CREATE INDEX CONCURRENTLY cannot run in a transaction
}
```

- A transaction that is open on the connection when the manager runs is used as it is; the manager neither commits nor rolls it back.
- Firebird cannot read or write a table in the transaction that creates it. Put the `CREATE TABLE` and the statements that use the table in two migrations.
- On MySQL and Oracle, write a migration so that it can run again after a failure, or keep one schema statement per migration.

---

## The Manager

```php
use Prado\Data\ActiveRecord\Migrations\TMigrationManager;

$manager = new TMigrationManager($connection, '/app/protected/migrations', 'ar_migrations');
$applied = $manager->up();
```

| Method | Result |
|---|---|
| `getMigrationNames()` | The migration files of the directory, oldest first. |
| `getAppliedMigrations()` | Name => time applied. |
| `getPendingMigrations()` | The files that are not applied. |
| `getStatus()` | Name => `['applied' => ?string, 'file' => bool]` for every migration of the directory and the table. |
| `up(?int $limit = null, ?callable $report = null)` | Applies pending migrations and returns their names. `$report` receives each name after it is applied. |
| `down(int $steps = 1, ?callable $report = null)` | Takes back the newest applied migrations and returns their names. |
| `create(string $name)` | Writes a migration file and returns its path. |
| `createMigration(string $name)` | Loads a migration file and returns its object. |

A deployment script or a test can run the manager without the command line. Exceptions carry the codes `ar_migration_table_invalid`, `ar_migration_name_invalid`, `ar_migration_file_unwritable`, `ar_migration_file_missing`, `ar_migration_class_invalid`, and `ar_migration_irreversible`.

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Migrations

## See Also

- [Command Line](cli.md) for `activerecord/generate`, which writes record classes from the tables a migration creates
- [Transactions](transactions.md)
- [Database Support](databases.md): the column types and the operations per database
- [Tutorial](tutorial.md): migrations in a complete application
- [Testing Records](testing.md): migrations in a test
