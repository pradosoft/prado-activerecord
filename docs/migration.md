[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Migration

# Migration guide

Active Record shipped inside the PRADO framework from PRADO 3.1. PRADO 4.4 removes `framework/Data/ActiveRecord` from the framework, and this package takes its place. Class names and namespaces are unchanged, so an application adds the dependency and keeps its record classes, module configuration, and templates as they are.

## Install the package

```sh
composer require pradosoft/prado-activerecord
```

The package requires PHP 8.2 or later and PRADO 4.4 or later. Its Composer type is `prado4-extension`.

PRADO reads the package's `extra.prado` section from `composer.json`:

| Key | Value | Effect |
|---|---|---|
| `extra.prado.class-map` | `config/classes.json` | Short class names such as `TActiveRecord` and `TScaffoldListView` resolve to their namespaced classes. PRADO 4.4 registers the map system-wide. |
| `extra.prado.error-messages` | `src/Data/ActiveRecord/Exceptions/messages.txt` | The `ar_*` error codes keep their message text. |
| `extra.prado.bootstrap` (and legacy `extra.bootstrap`) | `Prado\Data\ActiveRecord\TActiveRecordConfig` | In PRADO 4.4, `<module id="pradosoft/prado-activerecord"/>` registers the module by package name. |

Existing module definitions keep working without changes.

### PRADO 4.3

From 1.1.0 the package requires PRADO 4.4, which no longer bundles ActiveRecord. Version 1.0.0 also runs on PRADO 4.3.3, beside the framework's bundled copy. There, the first copy of a class to load wins: a record class that extends `TActiveRecord` and any class reached through Composer's autoloader load the package copy; a class that `Prado::createComponent()` creates by its fully qualified name before Composer has loaded it loads the framework copy.

## What is unchanged

- **Namespaces**: every class keeps its namespace, for example `Prado\Data\ActiveRecord\TActiveRecord`, `Prado\Data\ActiveRecord\TActiveRecordConfig`, `Prado\Data\ActiveRecord\Scaffold\TScaffoldListView`, and `Prado\Shell\Actions\TActiveRecordAction`.
- **Short names** still resolve. `config/classes.json` maps them to their namespaced classes, so `<module class="TActiveRecordConfig">`, `<com:TScaffoldView>`, and `Prado::createComponent('TActiveRecordManager')` work as before.
- **Module configuration**: `TActiveRecordConfig` properties (`ConnectionID`, `EnableCache`, `ManagerClass`, `GatewayClass`, `InvalidFinderResult`) and the inline `<database>` element are unchanged.
- **Record classes**: the `TABLE` constant, the `table()` method, `$COLUMN_MAPPING`, and `$RELATIONS` definitions are unchanged.
- **API**: finder methods, dynamic finders, `TActiveRecordCriteria`, `save()`, `delete()`, and the `with<Relation>()` methods keep their names, arguments, and return values.
- **Events**: `OnInsert`, `OnUpdate`, `OnDelete`, `OnCreateCommand`, and `OnExecuteCommand` are raised at the same points with the same parameter classes.
- **Scaffold**: control properties, templates, input builders, and `style.css` are unchanged.
- **Command line**: `prado-cli activerecord/generate` and `activerecord/generate-all` take the same arguments and write the same class skeleton.
- **Error codes**: existing `ar_*` codes keep their text.

The package code is the framework copy in PRADO `master` at commit `165efc3a8`, with the one change described below.

## What changed

### Shell action registration

In the framework, `TShellApplication::installShellActions()` registered `TActiveRecordAction` itself when the application had a `TActiveRecordConfig` module. In this package, `TActiveRecordConfig::init()` registers the action with the `TShellApplication` when the application is one.

- Application is a `TShellApplication` and the action is not yet registered → `init()` calls `addShellActionClass(TActiveRecordAction::class)`.
- Action already registered → `init()` keeps the existing instance.
- Application is a web application → nothing is registered.

The visible result is the same: `prado-cli activerecord/generate` is available whenever a `TActiveRecordConfig` module is configured. Code that called `TShellApplication::hasActiveRecordConfig()` to decide whether to register the action no longer needs to.

## Upgrading record classes from 1.x to 2.0

A version 1 record class runs on 2.0. These behaviors differ:

| Area | 1.x | 2.0 | To keep the 1.x behavior |
|---|---|---|---|
| Unknown method on a record, such as `$record->sav()` | returns `null` | throws `TActiveRecordException` (`ar_invalid_finder_method`) | `InvalidFinderResult="Null"` on `TActiveRecordConfig` |
| `with<Property>()` that names no relation | returns `null` | throws `TActiveRecordException` (`ar_invalid_relation_method`) | the same setting |
| `deleteAll()` without a condition | deletes every row | throws `TActiveRecordException` (`ar_delete_all_unconditional`) | call `deleteAllRecords()` |
| `save()` of a loaded record | writes every column | writes the modified columns; no statement when none differs | `setRecordSnapshot(null)` before `save()` |
| Finder queries | `SELECT *` | select the declared columns by name | set `Select` on a criteria |
| A table column the class does not declare | every finder throws | the column is not read and not written | declare the property |
| `with<Property>()` and a condition declared on the relation | condition ignored | condition applied | pass a criteria to `with<Property>()` |
| First read of a relation property on a record of a result of several | one query per record | one query for every record of the result | `LazyLoading="Single"` on `TActiveRecordConfig` |
| A method call named as a relation, such as `$team->players()` | returns `null` | returns a `TActiveRecordQuery` over the related rows | none; rename a call that relied on `null` |
| A handler of `OnInsert`, `OnUpdate`, or `OnDelete` attached to `RecordClass::finder()` | never called | called for every record of the class, with the record as sender | attach the handler to the record instance |

New in 2.0 and optional: [mapping attributes, typed properties, casts, and change tracking](attributes.md), and [queries](queries.md).

### Scaffold in 2.0

| Change | To keep the 1.x behavior |
|---|---|
| The edit view adds a `null` check box to check box, date, time, and year inputs of columns that allow null. Blank text of a string column that allows null writes null unless the record holds an empty string. A null value of a loaded record shows as null where 1.x showed the column default. | `NullInputs="false"` on the edit view, or `EditView.NullInputs="false"` on a `TScaffoldView` |
| The `save` command stops and the form stays open when `save()` returns false or the row is stale. 1.x closed the form. | none; handle `OnSaveFailed` |
| `TScaffoldEditView.tpl` has a `_message` label above the buttons. | a custom template without the label shows no message |

`Columns`, `ExcludedColumns`, and `ReadOnlyColumns` are new and empty by default. See [Scaffold](scaffold.md).

## Verifying the move

After installing the package:

1. Confirm `class="TActiveRecordConfig"` and `class="Prado\Data\ActiveRecord\TActiveRecordConfig"` module definitions still resolve.
2. Load a page that uses a record class and a page that uses a Scaffold control.
3. Run `prado-cli help` in the application directory and confirm `activerecord/generate` and `activerecord/generate-all` are listed.
4. Run the application's own tests against its record classes.
