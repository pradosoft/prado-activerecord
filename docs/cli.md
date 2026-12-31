[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Command Line

# Command Line

`prado-cli` gains the `activerecord` command from this package. It generates record class files from the tables of the configured connection. The command is provided by `Prado\Shell\Actions\TActiveRecordAction`.

---

## Availability

`TActiveRecordConfig::init()` registers `TActiveRecordAction` with the application when the application is a `TShellApplication`. The command exists whenever a `TActiveRecordConfig` module is configured, and is absent otherwise.

`prado-cli` loads the application configuration from the first location that holds `application.xml` or `application.php`:

1. The project root above `vendor/`.
2. The current working directory.
3. `protected/` under the current working directory.
4. The directory given with `-d=<folder>` or `--directory=<folder>`, or its `protected/` subdirectory.

The module's connection is the one the command uses, so the credentials in the application configuration must be valid from the shell.

```sh
cd /path/to/app
vendor/bin/prado-cli help activerecord
```

```
usage: php prado-cli.php activerecord/<action>

example: php prado-cli.php activerecord/generate

The following actions are available:

  activerecord/generate <table> <output> [soap] [overwrite]
         Generate Active Record skeleton for <table> to <output>. May also generate [soap] properties. Options: ...

  activerecord/generate-all <output> [soap] [overwrite] [prefix] [suffix]
         Generate Active Record skeleton for all Tables to <output>. ...
```

The action name and the method are separated by a slash. `activerecord` alone runs the first method, `generate`.

---

## Commands

| Command | Arguments | Result |
|---|---|---|
| `activerecord/generate` | `<table> <output> [soap] [overwrite]` | One class file for `<table>` at `<output>`. |
| `activerecord/generate-all` | `<output> [soap] [overwrite] [prefix] [suffix]` | One class file per table under the `<output>` namespace. |

### Named options

Both commands take these options, in any position after the command. Write a value with `=`.

| Option | Result |
|---|---|
| `--soap` | Writes a docblock with `@var` and `@soapproperty` above each generated property. |
| `--overwrite` | Replaces an existing output file. |
| `--relations` | Writes `$RELATIONS` from the foreign keys of the database. See [Generated Relations](#generated-relations). |
| `--prefix=<text>` | Starts the class name of each table. |
| `--suffix=<text>` | Ends the class name of each table. |

`--soap`, `--overwrite`, and `--relations` are on without a value, and take `=false` to turn off. `generate` takes its class name from `<output>`, and uses the prefix and suffix for the class names of related tables. An unknown option prints `Unknown option` and writes nothing.

The optional arguments may also be given by position, except `--relations`. Pass an empty string (`""`) to skip one and give a later one. A named option takes precedence over the argument.

### `activerecord/generate <table> <output>`

```sh
prado-cli activerecord/generate users Application.database.UserRecord
prado-cli activerecord/generate users Application.database.UserRecord --overwrite
```

| Argument | Meaning |
|---|---|
| `<table>` | Table or view name on the module's connection. A name with no columns prints `Unable to find table or view` and writes nothing. |
| `<output>` | Dot namespace of the class file, or an existing file path. |
| `soap` | Writes a docblock with `@var` and `@soapproperty` above each generated property. `true` is accepted in place of `soap`. |
| `overwrite` | Replaces an existing output file. Without it an existing file is skipped with `File ... already exists, skipping`. `true` is accepted in place of `overwrite`. |

The class name is the last segment of `<output>`. The file is written only when the directory exists.

### `activerecord/generate-all <output>`

```sh
prado-cli activerecord/generate-all Application.database
prado-cli activerecord/generate-all Application.database --suffix=Record
```

| Argument | Meaning |
|---|---|
| `<output>` | Dot namespace of the directory that receives the files. |
| `soap`, `overwrite` | As for `generate`. |
| `prefix` | Prepended to each class name. |
| `suffix` | Appended to each class name. |

The command lists the tables with a driver-specific query, then runs `generate` for each with the class name `<prefix>` + table name with its first letter capitalized + `<suffix>`. The second example writes `UsersRecord.php` for a `users` table.

| Driver | Tables listed |
|---|---|
| `mysql`, `mysqli` | `SHOW TABLES` |
| `sqlite`, `sqlite2` | `sqlite_master` entries except `sqlite_sequence` |
| `pgsql` | base tables of the `public` schema |
| `mssql`, `sqlsrv`, `dblib` | `INFORMATION_SCHEMA.TABLES` base tables |
| `oci` | `user_tables` |
| `ibm` | `SYSCAT.TABLES` of the current schema, type `T` |
| `firebird`, `interbase` | user relations that are not views |

Any other driver prints `generateAll is not implemented for <driver>`.

---

## The `<output>` Namespace

`<output>` is a PRADO dot namespace. The first segment is a path alias; `Application` is the application base directory, the one that holds `application.xml`. The remaining segments are directories, and the last segment is the file name without `.php`.

| `<output>` | File |
|---|---|
| `Application.database.UserRecord` | `protected/database/UserRecord.php` |
| `Application.Records.Blog` | `protected/Records/Blog.php` |

The directory must exist and must resolve inside the application base directory. A namespace outside it, or in a missing directory, prints `Output file ... must be within directory ...` and writes nothing. An absolute path to an existing file inside the application directory is accepted in place of the namespace.

Add the directory to the application's `<using>` paths so the generated classes load:

```xml
<paths>
    <using namespace="Application.database.*" />
</paths>
```

---

## The Generated Class

`TActiveRecordAction::generateClass()` writes this skeleton:

```php
<?php
/**
 * Auto generated by prado-cli.php on <generation date and time>.
 */
class UserRecord extends TActiveRecord
{
	const TABLE='users';

	public $username;
	public $email;
	public $first_name;
	public $last_name;

	public static function finder($className=__CLASS__)
	{
		return parent::finder($className);
	}
}
```

| Part | Source |
|---|---|
| Class name | last segment of `<output>`, or the table name with prefix and suffix for `generate-all` |
| `TABLE` | the `<table>` argument as given |
| Properties | one `public` property per column, in table order, named after the column |
| `finder()` | the standard override |

The file has no `namespace` statement and no `use` statement. `TActiveRecord` resolves through the package class map. The timestamp in the header comment is the generation time.

### Generated Relations

`--relations` adds a `$RELATIONS` array. Each entry names its foreign key columns.

```sh
prado-cli activerecord/generate-all Application.database --relations --suffix=Record
```

```php
	public static $RELATIONS = [
		'team' => [self::BELONGS_TO, 'TeamsRecord', 'team_name'],
		'tickets_by_owner' => [self::HAS_MANY, 'TicketsRecord', 'owner_id'],
		'tickets_by_reporter' => [self::HAS_MANY, 'TicketsRecord', 'reporter_id'],
	];
```

| Foreign key | Relation | Property name |
|---|---|---|
| From this table to another | `BELONGS_TO` | The column without `_<referenced column>`, `_id`, or `Id`. The referenced table when that name is taken or the key has several columns. |
| From another table to this table | `HAS_MANY` | The other table. `<table>_by_<column>` when that table has more than one key to this table. |

- A name that a column, another relation, or a `TActiveRecord` property uses is replaced by a longer one or gets a numeric suffix.
- The class names of related tables follow `generate-all`: prefix, table name with its first letter in upper case, suffix. `generate` does not check that those classes exist.
- A foreign key is left out when the command does not list its table, as for a table of another schema, or when it does not name the referenced column, as SQLite allows.
- The command does not detect one-to-one keys and association tables. Change `HAS_MANY` to `HAS_ONE`, or add a `MANY_TO_MANY` entry, by hand.
- The relations are not declared as properties, so they load when read. See [Relations](relations.md#declared-and-undeclared-relation-properties).

Edit the file after generation to change `$RELATIONS`, or to add `$COLUMN_MAPPING`, getters and setters, or a namespace. Without `overwrite`, the command does not touch an existing file, so edits are kept on later runs.

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Command Line

## See Also

- [Prado Integration](integration.md): the module that registers the command
- [Record Classes](records.md): what to add to a generated class
- [Migration](migration.md): how registration changed from the framework-bundled action
