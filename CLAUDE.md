# CLAUDE.md

This file provides guidance to Agents when working with code in this repository.

## What This Is

**prado-activerecord** is a PRADO 4 composer extension (`prado4-extension`) that provides the Active Record ORM, the Scaffold controls, and the `prado-cli activerecord` command for the PRADO PHP framework. Source lives under `src/Data/ActiveRecord/` (PSR-4 namespace `Prado\Data\ActiveRecord\`) and `src/Shell/Actions/TActiveRecordAction.php` (`Prado\Shell\Actions\`). Tests live under `tests/unit/Data/ActiveRecord/` and `tests/unit/Shell/Actions/`.

## Commands

```bash
# Code style check (dry-run)
vendor/bin/php-cs-fixer fix --dry-run src/

# Code style fix (apply)
vendor/bin/php-cs-fixer fix src/

# Static analysis
vendor/bin/phpstan analyse --memory-limit=512M

# Run pure unit tests (no database required)
composer test
# or:
vendor/bin/phpunit --testsuite unit

# Run unit + SQLite + MySQL together in one run
composer dbtest
# or:
vendor/bin/phpunit --testsuite unit,db-sqlite,db-mysql

# Run a single database suite (db-sqlite, db-mysql, db-pgsql, db-sqlsrv, db-firebird, db-oracle, db-ibm)
composer db-sqlite
composer db-mysql
# or:
vendor/bin/phpunit --testsuite db-sqlite
vendor/bin/phpunit --testsuite db-mysql

# Filter to a specific test class or method
vendor/bin/phpunit --testsuite unit --filter <File, ClassName, or methodName>
```

### Mutation Testing

`composer mutation` runs [Infection](https://infection.github.io) over `src/` with the `unit` and `db-sqlite` suites (`infection.json5`). Infection is not a Composer dependency: install its phar or a global copy, with Xdebug or pcov for coverage. `.github/workflows/mutation.yml` runs it weekly and on request once the workflow is on the default branch, and on a push whose commit message holds `[mutation]`. Logs go to `build/infection/`. The run fails when fewer than `minMsi` percent of the mutants are killed (89). The two visibility mutators are off, because a method made private changes no result a test can read. An escaped mutant is listed in `build/infection/infection.log` with its file, line, and diff; write the test that tells the two versions apart, or leave it when both versions behave the same.

### Full Check (required before git commit)

```bash
composer fulltest
```

Runs in order. All must pass:

1. PHP compile check: `find src -name '*.php' | xargs php -l`
2. `vendor/bin/php-cs-fixer fix --dry-run src/`
3. `vendor/bin/phpstan analyse --memory-limit=512M`
4. `vendor/bin/phpunit --testsuite unit`

Run `composer fix` first to auto-apply style fixes before the dry-run check.

> **Never add or change phpunit command options** when unit testing. Only run project unit tests as specified above. phpunit does NOT have a `--verbose` CLI option.

## Architecture

### Extension Entry Point

**`TActiveRecordConfig`** (`src/Data/ActiveRecord/TActiveRecordConfig.php`) is the `TDataSourceConfig` subclass that bootstraps the extension. It is the `extra.prado.bootstrap` module in `composer.json`. `init()` creates the `TActiveRecordManager` singleton, hands it the connection (from `ConnectionID` or the inline `<database>` element), the application cache when `EnableCache` is true, the `GatewayClass`, and the `InvalidFinderResult` setting, then registers `TActiveRecordAction` when the application is a `TShellApplication`.

### Source Layout

```
src/
├── Data/ActiveRecord/
│   ├── TActiveRecordConfig.php       — application module; extension entry point
│   ├── TActiveRecord.php             — base record class: finders, save/delete, relations, events
│   ├── TActiveRecordManager.php      — singleton: default and named connections, cache, gateway, InvalidFinderResult
│   ├── TActiveRecordGateway.php      — SQL execution over TDataGatewayCommand; table info cache
│   ├── TActiveRecordCriteria.php     — Condition, Parameters, OrdersBy, Limit, Offset
│   ├── TActiveRecordResultSet.php    — weak list of the records one query read; batch lazy loading reads it
│   ├── TActiveRecordSession.php      — opt-in identity map: one record object per row while it is the manager's session
│   ├── TActiveRecordDeletedRows.php  — enum: Exclude | Include | Only, the rows of a soft-deleting class a criteria or query reads
│   ├── TActiveRecordLazyLoading.php  — enum: Batch | Single | Log | Exception
│   ├── TActiveRecordQuery.php        — fluent query: where forms, orderBy, limit, with(), all/one/count/aggregates/delete, toCriteria
│   ├── TActiveRecordDefinition.php   — per class: table, column mapping, relations, from attributes and the version 1 members
│   ├── Attributes/                   — TRecordTable, TRecordColumn, TRecordVersion, TRecordRelation and THasMany, THasOne, TBelongsTo, TManyToMany, THasManyThrough, TMorphTo, TMorphMany, TMorphOne; TRecordConnection, TRecordGenerated, TRecordUuid, TRecordCreatedBy, TRecordUpdatedBy, TRecordEventHandler
│   ├── Casts/                        — IRecordCast and TEnumCast, TDateTimeCast, TJsonCast: database value ↔ property value
│   ├── TActiveRecordChangeEventParameter.php — OnSaving/OnInsert/OnUpdate/OnDelete parameter (IsValid)
│   ├── TActiveRecordSavedEventParameter.php — OnInserted/OnUpdated/OnSaved parameter (Operation, ModifiedPropertyNames)
│   ├── TActiveRecordInvalidFinderResult.php  — enum: Null | Exception
│   ├── Exceptions/                   — TActiveRecordException, TActiveRecordConfigurationException, TActiveRecordStaleException, messages.txt
│   ├── Migrations/                   — TMigration (up/down, execute, getSchema), TMigrationManager (version table, up, down, status, create), TSchemaBuilder with TSchemaTable and TSchemaColumn (driver SQL for create, alter, drop)
│   ├── Relations/                    — TActiveRecordRelation and HasMany, HasOne, BelongsTo, HasManyAssociation, HasManyThrough, MorphTo, RelationContext
│   └── Scaffold/                     — TScaffoldBase, TScaffoldListView, TScaffoldEditView, TScaffoldSearch, TScaffoldView (+ .tpl, style.css)
│       └── InputBuilder/             — TScaffoldInputBase/Common and one T<Driver>ScaffoldInput per driver
└── Shell/Actions/
    ├── TActiveRecordAction.php       — prado-cli `activerecord/generate` / `generate-all`
    └── TActiveRecordMigrationAction.php — prado-cli `migrate/status`, `up`, `down`, `create`
```

### Test Layout

```
tests/
├── test_tools/
│   ├── phpunit_bootstrap.php   — autoloader, Prado.php, TTestApplication, class map, message file
│   └── phpstan-bootstrap.php   — autoloader and Prado.php for phpstan
└── unit/Data/ActiveRecord/
    ├── BaseActiveRecordTest.php, TActiveRecordConfigTest.php   — unit suite
    ├── Exceptions/TActiveRecordExceptionTest.php                — unit suite: every thrown code has message text
    ├── Scaffold/InputBuilder/TScaffoldInputBaseTest.php        — unit suite
    ├── Records/                 — record fixture classes shared by the suites
    ├── DbSpecific/ActiveRecordDbTestCase.php — base of the database cases: connection per class, finder rebinding, feature gates
    ├── DbSpecific/Cases/        — the database cases, abstract, one per concern (finders, criteria, counts, ...)
    ├── DbSpecific/<Driver>/     — one directory per driver: <Driver>ConnectionTrait plus a thin subclass of every case
    │                              Mysql, Sqlite, Pgsql, SqlSrv, Firebird, Oracle, Ibm; Sqlite also holds the relation tests
    ├── sqlite/                  — fk_tests.db, test1.sqlite, blog.db
    └── scripts/<driver>/database.sql — the same schema per driver; CI loads it through .github/scripts/setup-<driver>.sh
tests/unit/Shell/Actions/TActiveRecordActionTest.php — unit suite: prado-cli flag parsing over an in-memory SQLite
```

### Finder Flow

`UserRecord::finder()->findByPk($id)` → `TActiveRecord::getRecordManager()->getRecordGateway()` → `TActiveRecordGateway::findRecordsByPks()` → `TDataGatewayCommand` builds and runs the SQL on the record's `DbConnection` → `TActiveRecord::populateObject()` fills a new record instance.

## Naming Conventions

| Thing | Convention | Example |
|---|---|---|
| Classes | `TPascalCase` | `TActiveRecordManager`, `TScaffoldListView` |
| Methods | `camelCase` | `findByPk`, `getRecordGateway` |
| Variables | `camelCase` | `$tableInfo` |
| Class Constants | `SCREAMING_SNAKE_CASE` | `HAS_MANY`, `BELONGS_TO` |
| Enumerated Constants | `PascalCase` | `Null`, `Exception` |
| Class properties | `_camelCase` | `_recordState`, `_connection` |
| Namespace | `Prado\Data\ActiveRecord\{Sub}` | `Prado\Data\ActiveRecord\Relations\TActiveRecordHasMany` |

## Important Rules

- **No `classes.php`**. This is a standalone extension; the PSR-4 autoloader handles class discovery. Do not create a `classes.php`.
- **`composer.json` `extra.prado`** (Prado 4.4) declares `bootstrap`, `error-messages` (`src/Data/ActiveRecord/Exceptions/messages.txt`), and `class-map` (`config/classes.json`, short name → FQCN for `class="TActiveRecordConfig"` and `<com:TScaffoldListView>` style references). Keep the legacy top-level `extra.bootstrap` for Prado 4.3. Add new classes to `config/classes.json`.
- **Namespaces stay as they were in the framework.** `Prado\Data\ActiveRecord\...` and `Prado\Shell\Actions\TActiveRecordAction` are the public API of applications that upgraded from the bundled copy.
- **`if` statements** always use a block (`{}`), never a single-line body.
- **Backward compatibility**: all changes must be backward compatible for point releases.
- **`@since` tag**: use the next release version of this package when adding new methods or classes, written as `@since 2.0.0 of prado-activerecord` on the `v2` branch (`1.1.0` on `main`) so it is not read as a PRADO version. Omit the method tag when it matches the class tag.
- **Uniform Access Principal / Self Encapsulation** required: access own properties via getters/setters, not raw `$this->_prop`.
- **Error codes** for PRADO exceptions are defined in `src/Data/ActiveRecord/Exceptions/messages.txt` (`ar_*`).
- **`@author` tags**: only Wei Zhuo, Brad Anderson, and Fabio Bas are listed as extension authors.

## Test Bootstrap

The bootstrap (`tests/test_tools/phpunit_bootstrap.php`) loads the Composer autoloader, `Prado.php`, and boots a `TTestApplication` (from the prado vendor harness). `TTestApplication` uses `sys_get_temp_dir()` as its base path and creates its own `runtime/` directory, so no `app/` directory is needed. The bootstrap first declares every class in `config/classes.json` through Composer. `Prado::using()`, which `Prado::createComponent()` calls for a fully qualified name, includes the file from the framework directory when the class is not declared yet, so without this step a test that creates a class by name before Composer has loaded it would run the vendored framework's copy instead of `src/`. The bootstrap also registers `config/classes.json` and the message file, which PRADO does for installed packages but not for the root package under test.

`autoload-dev` maps `Prado\Test\Unit\` to `tests/unit/` first and `vendor/pradosoft/prado/tests/unit/` second, so `PradoUnit`, `PradoUnitDataConnectionTrait`, `TTestApplication`, and `TTestShellApplication` come from the framework harness while the `Records\*` fixtures come from this package.

## Testing

### Test Suite Boundaries

- **`unit` suite**: pure unit tests only (no database). Everything under `tests/unit/Data/ActiveRecord` except `DbSpecific/`, plus `tests/unit/Shell`.
- **Database cases**: `DbSpecific/Cases/*TestCase.php` are abstract and hold the tests once. `DbSpecific/<Driver>/<Driver><Case>Test.php` is a thin subclass that adds `<Driver>ConnectionTrait` (MySQL keeps the original file names). The trait names the `PradoUnit::setup*Connection()` helper, the database, the connection settings, and `getUnsupportedFeatures()`; a case calls `requireFeature()` to skip on a driver that lacks `composite_pk_in` (SQL Server, Firebird, DB2), `identity` (Oracle reports no identity column), `null_parameters` (DB2), `default_text` (DB2 reports a column default as a stream that cannot be read), or `foreign_key_metadata` (Oracle reports a foreign key without the table and columns it references, so the relation case skips there). `deadlock` (SQLite) gates the test that starts `DbSpecific/deadlock_child.php` as a second process to produce a real deadlock. `row_lock_timeout` (SQLite, Firebird) gates the tests that hold a row lock on one connection and wait for it on a second. `merge_transaction` (SQL Server, Oracle, DB2, Firebird) marks a driver whose `insertOrIgnore()` and `upsert()` build a MERGE statement, which needs a transaction; those cases open one there. The fixture records carry a `$COLUMN_MAPPING` from upper case names, because Firebird, Oracle, and DB2 return the unquoted identifiers in upper case. `ActiveRecordDbTestCase` opens one connection per class through `PradoUnitActiveRecordConnectionTrait` (the package's wrapper of the framework's `PradoUnitDataConnectionTrait`, which sets the record manager's connection), which fails the first test and skips the rest when the server or a table is missing, and rebinds the fixture finders to it.
- **`db-sqlite`**: `DbSpecific/Sqlite`. `SqliteTestDatabase` builds the database from `scripts/sqlite/database.sql` in the system temporary directory and removes it when the process ends; the relation tests read the committed files in `tests/unit/Data/ActiveRecord/sqlite/`. Needs `pdo_sqlite` and nothing else.
- **`db-mysql`**: `DbSpecific/Mysql`. Needs a MySQL server with the `prado_unitest` database, user `prado_unitest` / `prado_unitest`, loaded from `scripts/mysql/database.sql`.
- **`db-pgsql`, `db-sqlsrv`, `db-firebird`, `db-oracle`, `db-ibm`**: the same cases over the other servers, with the credentials the framework's `PradoUnit` helpers use. Each has a CI job; the PostgreSQL database is created with the C locale because the ordering tests expect a binary sort.

### Adding a New Test

- A test that needs no database goes next to `BaseActiveRecordTest.php` or under a subdirectory mirroring `src/` (as `Scaffold/InputBuilder/` does).
- A test that needs a database goes into an abstract case under `DbSpecific/Cases/` (extend `ActiveRecordDbTestCase`), with a thin subclass in every driver directory. Add any new table to every `scripts/<driver>/database.sql`; keep column and table names lower case, free of reserved words (Oracle metadata never quotes column names); add every column to the record's `$COLUMN_MAPPING`. Gate a driver-specific gap with `requireFeature()` and list it in that driver's trait.
- A test that needs only a SQLite file goes in `DbSpecific/Sqlite/` and gives its records a `getDbConnection()` override pointing at a file in `tests/unit/Data/ActiveRecord/sqlite/`.

### PradoUnit Infrastructure

- `PradoUnit::snapshot($obj)` / `PradoUnit::restore($obj, $snap)`: save/restore all properties including private ancestors.
- `PradoUnit::getProp($obj, 'name')` / `PradoUnit::setProp($obj, 'name', $val)`: reflection access to private properties.
- `PradoUnit::snapshotStatic(Cls::class)` / `PradoUnit::restoreStatic(Cls::class, $snap)`: same for static state.
- `TActiveRecordManager::getInstance()` keeps its singleton in a function-static variable. A test that replaces it (any `TActiveRecordConfig::init()` call does) must capture the previous instance and pass it back to `getInstance($previous)` in a `finally` block.

## Documentation Pages

`docs/` holds the guide. `tests/unit/Data/ActiveRecord/Docs/DocumentationTest.php` (unit suite) fails when a page falls out of step with the code:

- `docs/api.md` is generated. After a change of a public signature, a constant, or the first sentence of a docblock, run `composer docs`. Every public constant and method needs a docblock description.
- `docs/errors.md` has a row for every code of `messages.txt`. Add the row with the code.
- Every relative link and `#anchor` resolves, `docs/README.md` links every page, and every page starts with the breadcrumb line and one `#` title.
- Every ```` ```php ```` block parses as statements, class members, or a method signature. A template example uses ```` ```xml ````.

## Code Style

- Indentation: **tabs** (not spaces)
- Line endings: Unix (`\n`)
- PHP minimum: **8.2**, as PRADO 4.4 requires (CI tests 8.2, 8.3, 8.4, 8.5)
- PSR-12 enforced via php-cs-fixer
- Every file of `src/` declares `strict_types=1`; php-cs-fixer adds it (`declare_strict_types`). A value read from a driver is converted to the declared scalar type of its property in `TActiveRecord::convertScalarValue()`.
- PHPStan runs at level 5 with `treatPhpDocTypesAsCertain: false`. `phpstan.neon.dist` lists each ignored message with its reason; every one is a docblock of the framework that names a narrower type than the method takes. Do not add an ignore for a finding in this package.
- Use `?` for single nullable types and in doc blocks

### Documentation Style (enforced)

Docblocks are technical documentation written with direct technical statements.
Language and National Variety: English — American
Qualities of the writing: clear, thorough, easy to comprehend, not verbose (brevity), timeless/always was, integrated, wholistic
Tense: Present — tune for ease of comprehension

_Banned constructions_:
- **Antithesis / "not merely X — it Ys"**: no "does not just X, it Ys", "is not a Y, it's a Z", "rather than X, it Ys". State what it does, once.
- **Em-dash dramatic asides** used for emphasis or reveal ("— and that's the point", "— never stronger"). Use a period or plain clause.
- **Editorializing / filler** is unnecessary.
- **Rule-of-three rhetorical lists** and build-up sentences. One fact per sentence.

Prefer: subject–verb–object declaratives, tables and bullet lists of `condition → result` where appropriate.
Docblocks inform and describe; persuasive writing is not the goal.

## Anti-Patterns (Required Safeguards)

- **Never** run `rm` on any path without developer approval first; except to clean up prior work.
- **Never** remove `composer --dev` dependencies.
- **Never** erase or overwrite files during unit testing. The file changes being tested must be preserved.
