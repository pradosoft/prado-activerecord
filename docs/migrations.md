[← Documentation index](README.md)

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

The statements are SQL of the application's database. The package has no schema builder; a migration that serves several databases branches on `getDriverName()`.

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

## See Also

- [Command Line](cli.md) for `activerecord/generate`, which writes record classes from the tables a migration creates
- [Transactions](transactions.md)
