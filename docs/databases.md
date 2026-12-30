[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Database Support

# Database Support

The package supports MySQL and MariaDB, PostgreSQL, SQLite, SQL Server, Oracle, Firebird, and IBM DB2. This page lists the driver names, the features that differ between the databases, the column types of the schema builder, the Scaffold controls, and notes on each database. It applies to version 2.0.

---

## Drivers

| Database | PDO driver name | DSN prefix | CI job |
|---|---|---|---|
| MySQL, MariaDB | `mysql` | `mysql:` | `db-mysql` (MySQL; MariaDB has no job) |
| PostgreSQL | `pgsql` | `pgsql:` | `db-pgsql` |
| SQLite | `sqlite` | `sqlite:` | `db-sqlite` |
| SQL Server | `sqlsrv`, `dblib` | `sqlsrv:`, `dblib:` | `db-sqlsrv` (`sqlsrv`; `dblib` has no job) |
| Oracle | `oci` | `oci:` | `db-oracle` |
| Firebird | `firebird` | `firebird:` | `db-firebird` |
| IBM DB2 | `ibm` | `ibm:` | `db-ibm` |

The jobs are in `.github/workflows/prado-activerecord.yml`.

Some parts of the package also match other driver names.

| Name | Scaffold inputs and `activerecord/generate-all` | Schema builder | `lockForUpdate()` |
|---|---|---|---|
| `mssql` | SQL Server | SQL Server | SQL Server |
| `mysqli` | MySQL | throws `ar_schema_driver` | `FOR UPDATE` |
| `sqlite2` | SQLite | throws `ar_schema_driver` | `FOR UPDATE` |
| `interbase` | Firebird | throws `ar_schema_driver` | `FOR UPDATE` |

A connection with another driver name can supply its own Scaffold input builder. See [Scaffold](scaffold.md).

---

## Feature Matrix

| Feature | MySQL | PostgreSQL | SQLite | SQL Server | Oracle | Firebird | DB2 |
|---|---|---|---|---|---|---|---|
| Generated key read after an insert | yes | yes | yes | yes | no | yes | yes |
| `#[TRecordGenerated]` read on insert | `SELECT` | `RETURNING` | `RETURNING` from 3.35 | `SELECT` | `SELECT` | `SELECT` | `SELECT` |
| `insertOrIgnore()`, `upsert()` need a transaction | no | no | no | yes | yes | yes | yes |
| `lockForUpdate()` locks rows | yes | yes | no | yes | yes | yes | yes |
| `lockForUpdate()` with `limit()` | yes | yes | yes | yes | no | yes | yes |
| Retry after a lock timeout | yes | no | yes | no | no | not tested | yes |
| Migration runs in a transaction | no | yes | yes | yes | no | yes | yes |
| Query `insert()` writes several rows per statement | yes | yes | yes | yes | no | no | no |
| Composite key lists tested | yes | yes | yes | no | yes | no | no |
| Relations from foreign key metadata | yes | yes | yes | yes | no | yes | yes |
| `NULL` bound as a parameter | yes | yes | yes | yes | yes | yes | no |
| Unused bound parameter raises an error | yes | yes | yes | no | no | yes | yes |
| Scaffold shows a column default | yes | yes | yes | yes | yes | yes | no |
| Schema builder `renameTable()` | yes | yes | yes | yes | yes | no | yes |
| Schema builder foreign keys on an existing table | yes | yes | no | yes | yes | yes | yes |

### Generated keys

The gateway reads the key of an identity, auto-increment, or sequence column after an insert. The Oracle metadata reports no column as such. On Oracle:

- `save()` does not set the key property from the database.
- `insertOrIgnore()` and `upsert()` return `true` in place of the key.

Columns marked `#[TRecordGenerated]` are read back by primary key. On Oracle the application sets the key of such a record before the insert. See [Record Classes](records.md).

### Insert or ignore, and upsert

PRADO's command builder writes the statement of each driver.

| Database | `insertOrIgnore()` | `upsert()` |
|---|---|---|
| MySQL | `INSERT IGNORE` | `INSERT ... ON DUPLICATE KEY UPDATE` |
| PostgreSQL | `INSERT ... ON CONFLICT DO NOTHING` | `INSERT ... ON CONFLICT (...) DO UPDATE` |
| SQLite | `INSERT OR IGNORE`; `ON CONFLICT (...) DO NOTHING` with conflict columns | `INSERT ... ON CONFLICT (...) DO UPDATE` |
| SQL Server, Oracle, Firebird, DB2 | `MERGE` | `MERGE` |

- The MySQL statements name no conflict columns. Every unique key of the table detects a conflict.
- The other databases use the conflict columns, and the primary key when `upsert()` receives none.
- A `MERGE` statement outside a transaction throws.

```php
UserRecord::transaction(fn () => $user->upsert(conflictColumns: ['email']));
```

See [Record Classes](records.md#insert-or-ignore-and-upsert).

### Locks, savepoints, and retries

| Database | Lock clause | Savepoint release |
|---|---|---|
| MySQL, PostgreSQL | `FOR UPDATE` | `RELEASE SAVEPOINT` |
| SQLite | none; a write transaction locks the whole database | `RELEASE SAVEPOINT` |
| SQL Server | `WITH (UPDLOCK, ROWLOCK)` | none |
| Oracle | `FOR UPDATE` | none |
| Firebird | `WITH LOCK` | `RELEASE SAVEPOINT` |
| DB2 | `WITH RS USE AND KEEP UPDATE LOCKS` | `RELEASE SAVEPOINT` |

- `transaction()` with `$retries` runs the function again after a deadlock or a serialization failure.
- A lock timeout is retried on MySQL, SQLite, and DB2.
- The test suite runs no row lock timeout case on SQLite or Firebird, and no deadlock case on SQLite.

See [Transactions](transactions.md).

### Composite keys

PRADO builds a composite key condition from equalities, such as `((a = '1' AND b = '2') OR (a = '3' AND b = '4'))`. The database test suite does not run the composite key list cases on SQL Server, Firebird, or DB2. These cases cover `findAllByPks()`, `deleteByPk()`, and a `save()` that changes a composite primary key.

### NULL and unused parameters

- The DB2 driver rejects a value bound as `PDO::PARAM_NULL`. A `save()` that sets a column to `NULL` fails there, as does a finder with a `null` parameter. An insert leaves out `null` values.
- A finder that receives more parameters than its condition uses raises an error on most drivers. SQL Server and Oracle ignore the extra value.

---

## Schema Builder

`TSchemaBuilder` writes the DDL of [migrations](migrations.md#the-schema-builder).

| Type | MySQL | SQLite | PostgreSQL | SQL Server | Firebird | Oracle | DB2 |
|---|---|---|---|---|---|---|---|
| `integer` | INT | INTEGER | INTEGER | INT | INTEGER | NUMBER(10) | INTEGER |
| `bigInteger` | BIGINT | INTEGER | BIGINT | BIGINT | BIGINT | NUMBER(19) | BIGINT |
| `string` | VARCHAR(n) | VARCHAR(n) | VARCHAR(n) | NVARCHAR(n) | VARCHAR(n) | VARCHAR2(n) | VARCHAR(n) |
| `text` | TEXT | TEXT | TEXT | NVARCHAR(MAX) | BLOB SUB_TYPE TEXT | CLOB | CLOB |
| `boolean` | TINYINT(1) | BOOLEAN | BOOLEAN | BIT | BOOLEAN | NUMBER(1) | SMALLINT |
| `decimal` | DECIMAL(p,s) | NUMERIC(p,s) | NUMERIC(p,s) | DECIMAL(p,s) | DECIMAL(p,s) | NUMBER(p,s) | DECIMAL(p,s) |
| `float` | DOUBLE | REAL | DOUBLE PRECISION | FLOAT | DOUBLE PRECISION | BINARY_DOUBLE | DOUBLE |
| `date` | DATE | DATE | DATE | DATE | DATE | DATE | DATE |
| `dateTime` | DATETIME | DATETIME | TIMESTAMP | DATETIME2 | TIMESTAMP | TIMESTAMP | TIMESTAMP |
| `binary` | LONGBLOB | BLOB | BYTEA | VARBINARY(MAX) | BLOB | BLOB | BLOB |

| Database | `id()` column |
|---|---|
| MySQL | `INT NOT NULL AUTO_INCREMENT PRIMARY KEY` |
| SQLite | `INTEGER PRIMARY KEY AUTOINCREMENT` |
| PostgreSQL | `SERIAL PRIMARY KEY` |
| SQL Server | `INT IDENTITY(1,1) NOT NULL PRIMARY KEY` |
| Firebird | `INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY` |
| Oracle | `NUMBER(10) GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY` |
| DB2 | `INTEGER NOT NULL GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY` |

A boolean default is `TRUE` or `FALSE` for a `boolean` column on PostgreSQL and Firebird. It is `1` or `0` elsewhere.

| Operation | Statement |
|---|---|
| `renameTable()` | MySQL, DB2: `RENAME TABLE`. SQL Server: `sp_rename`. SQLite, PostgreSQL, Oracle: `ALTER TABLE ... RENAME TO`. Firebird: throws `ar_schema_unsupported`. |
| `renameColumn()` | SQL Server: `sp_rename`. Firebird: `ALTER TABLE ... ALTER COLUMN ... TO`. Others: `ALTER TABLE ... RENAME COLUMN`. |
| `addColumn()` | SQL Server, Firebird, Oracle: `ADD`. Others: `ADD COLUMN`. |
| `dropColumn()` | Firebird: `ALTER TABLE ... DROP`. DB2: `DROP COLUMN`, then a table reorganization. Others: `DROP COLUMN`. |
| `dropIndex()` | MySQL, SQL Server: `DROP INDEX name ON table`. Others: `DROP INDEX name`. |
| `addForeignKey()` | SQLite: throws `ar_schema_unsupported`; declare the key in `createTable()`. Others: `ALTER TABLE ... ADD CONSTRAINT`. |
| `dropForeignKey()` | SQLite: throws `ar_schema_unsupported`. MySQL: `DROP FOREIGN KEY`. Others: `DROP CONSTRAINT`. |

---

## Scaffold Inputs

Each database has an input builder class. The class selects a control from the column type that the metadata reports. [Scaffold](scaffold.md) lists the type names of each builder.

A column that the schema builder creates gets these controls. Here "text" is a one-line text box, "lines" is a multi-line text box, and "integer" and "decimal" are text boxes with a validator.

| Type | MySQL | SQLite | PostgreSQL | SQL Server | Firebird | Oracle | DB2 |
|---|---|---|---|---|---|---|---|
| `integer`, `bigInteger` | integer | integer | integer | integer | integer | integer | integer |
| `string` | text | text | text | text | lines | text | lines |
| `text` | lines | lines | lines | lines | lines | lines | lines |
| `boolean` | check box | check box | check box | check box | check box | integer | integer |
| `decimal` | decimal | decimal | decimal | decimal | integer; see below | decimal | decimal |
| `float` | decimal | decimal | decimal | decimal | decimal | decimal | decimal |
| `date` | date | date | date | date | date | date and time | date |
| `dateTime` | date and time | date and time | date and time | date and time | date and time | date and time | date and time |
| `binary` | lines | lines | text | text | lines | lines | text |

The Firebird metadata names a column by its storage type. It reports a `DECIMAL` or `NUMERIC` column as `SMALLINT`, `INTEGER`, or `BIGINT`, without the scale, so the input takes whole numbers only.

The `DbSpecific` test case `ScaffoldTypeTestCase` creates one column of each type on every database and checks these controls, except `binary`.

### Column defaults

An input shows the column default when the record value is `null`.

| Database | Metadata reports a text default as | Input shows |
|---|---|---|
| MySQL | text without quotes | the text |
| PostgreSQL | SQL text with a type, such as `'draft'::character varying` | `draft` |
| SQLite, Firebird | SQL text, such as `'draft'` | `draft` |
| SQL Server | SQL text in parentheses | the value without quotes and parentheses |
| Oracle | | the value |
| DB2 | a stream, for every default | nothing |

A default that is an SQL expression leaves the input empty. MySQL reports text without quotes, so a text default such as `CURRENT_DATE` counts as an expression there.

---

## MySQL and MariaDB

- A column value is returned as a string. A scalar property type converts it. See [Attributes](attributes.md).
- An `UPDATE` counts only changed rows unless the connection sets `PDO::MYSQL_ATTR_FOUND_ROWS`. `save()` checks that the row exists and succeeds. A [query](queries.md) `update()` returns the driver's count.
- A schema statement commits the open transaction. See [Migrations](migrations.md#transactions).
- A table of an engine without transactions keeps its rows after a rollback. See [Transactions](transactions.md).
- `stream()` buffers the rows in the client unless `PDO::MYSQL_ATTR_USE_BUFFERED_QUERY` is `false`. See [Queries](queries.md).

---

## PostgreSQL

- Unquoted identifiers are stored in lower case. See [Migrations](migrations.md).
- `activerecord/generate-all` lists the tables of the `public` schema. See [Command Line](cli.md).
- A statement that cannot run in a transaction needs a migration whose `getUseTransaction()` returns `false`. See [Migrations](migrations.md#transactions).
- The metadata reports `real` as an integer type, and `bigint` and `numeric` as float types. Check the property types of generated classes.

---

## SQLite

- A write transaction locks the whole database. `lockForUpdate()` adds no clause. See [Transactions](transactions.md).
- `transaction()` with `$retries` retries `database is locked`.
- The schema builder declares `boolean()` as `BOOLEAN`, which SQLite stores as an integer. The Scaffold shows a check box for it. A column that another tool declared as `INTEGER` gets an integer box.
- Foreign keys are declared in `createTable()` only. See [Migrations](migrations.md#the-schema-builder).
- SQLite reports declared foreign keys also when it does not enforce them. [Relations](relations.md) use them.
- `RETURNING` needs version 3.35.

---

## SQL Server

- `insertOrIgnore()` and `upsert()` need a transaction.
- A savepoint is set with `SAVE TRANSACTION` and has no release. See [Transactions](transactions.md).
- The Scaffold shows a text box for a `datetimeoffset` column.
- A blank Scaffold text box is saved as `NULL` for every column that allows it, string columns included. See [Scaffold](scaffold.md).
- The metadata reports every column as a string type. Generated record classes declare string properties.
- An ordering by a joined column with `distinct()` is rejected. See [Queries](queries.md).

---

## Oracle

- Unquoted identifiers are stored in upper case. A lower case property receives the column. See [Record Classes](records.md).
- The metadata never quotes column names, so a reserved word cannot name a column.
- The gateway reads no generated key after an insert.
- The metadata reports a foreign key without the table it references. Relations do not resolve keys on tables with foreign key constraints, and `activerecord/generate` writes no relations. See [Relations](relations.md) and [Command Line](cli.md).
- Set `NLS_TIMESTAMP_FORMAT` and `NLS_DATE_FORMAT` when the connection opens, for date and time casts. See [Column Types on the Servers](attributes.md#column-types-on-the-servers).
- `lockForUpdate()` takes no `limit()` or `offset()` (`ar_query_lock_limit`). `one()` locks every matching row.
- `limit()` and `offset()` need version 12c or later, as identity columns do.
- One `IN` list takes at most 1000 values. A query splits longer lists. See [Queries](queries.md).
- A schema statement commits the open transaction. See [Migrations](migrations.md#transactions).

---

## Firebird

- Unquoted identifiers are stored in upper case. A lower case property receives the column.
- Leave the connection's `ColumnCase` at `Preserved`. The metadata reads its result rows by upper case keys.
- `insertOrIgnore()` and `upsert()` need a transaction.
- A migration cannot use a table in the transaction that creates it. Use two migrations. See [Migrations](migrations.md#transactions).
- The schema builder cannot rename a table.
- The `id()` and `boolean` column types need Firebird 3.
- `lockForUpdate()` uses `WITH LOCK`.

---

## IBM DB2

- Unquoted identifiers are stored in upper case. A lower case property receives the column.
- Leave the connection's `ColumnCase` at `Preserved`. The metadata reads its result rows by upper case keys.
- The driver rejects a `NULL` bound as a parameter.
- `insertOrIgnore()` and `upsert()` need a transaction.
- The metadata reports a column default as a stream. The Scaffold shows no default. Do not read the stream.
- `dropColumn()` in the schema builder also reorganizes the table.
- Give primary key constraints explicit names that are unique in the schema. See [Framework Issues](#framework-issues).
- The connection's `Charset` property is not applied. See [Prado Integration](integration.md).

---

## Framework Issues

The PRADO framework supplies the metadata and the command builders. These issues affect particular drivers.

| Tracked in | Database | Effect |
|---|---|---|
| [prado#1801](https://github.com/pradosoft/prado/issues/1801) | Oracle | `findAllByPks()` and `deleteByPk()` do not split a key list, so more than 1000 keys exceed the limit of one `IN` list. |
| [prado#1802](https://github.com/pradosoft/prado/issues/1802) | MySQL, PostgreSQL, SQL Server | The PHP type of a column value or of a generated property differs between these drivers. |
| [prado#1806](https://github.com/pradosoft/prado/issues/1806) | DB2, Firebird | A `MERGE` reports no identity value. The gateway reads it from the row that matches the conflict columns, so pass them to get the key. |
| [prado#1813](https://github.com/pradosoft/prado/issues/1813) | Oracle | Relations cannot read the foreign keys of a table. |
| [prado#1816](https://github.com/pradosoft/prado/issues/1816) | DB2 | A foreign key can report the key columns of another table when two primary key constraints share a name, and a relation query then fails. |
| [prado#1818](https://github.com/pradosoft/prado/issues/1818) | DB2 | A column default is a stream. Reading it ends the PHP process. |

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Database Support

## See Also

- [Record Classes](records.md): column mapping, generated columns, and upsert
- [Transactions](transactions.md): savepoints, retries, and row locks
- [Migrations](migrations.md): the schema builder and the version table
- [Scaffold](scaffold.md): the input builders
- [Command Line](cli.md): generating record classes from tables
