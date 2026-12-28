# Mapping Attributes

Version 2.0 declares a record class with PHP attributes and typed properties. The attributes are in `Prado\Data\ActiveRecord\Attributes`. A class written for version 1, with the `TABLE` constant, `$COLUMN_MAPPING`, and `$RELATIONS`, runs unchanged, and one class can use both forms.

```php
use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;

#[TRecordTable('teams')]
class TeamRecord extends TActiveRecord
{
    public ?int $id = null;

    #[TRecordColumn('team_name')]
    public string $name;

    /** @var PlayerRecord[] */
    #[THasMany(PlayerRecord::class, 'team_id')]
    public array $players;
}

#[TRecordTable('players')]
class PlayerRecord extends TActiveRecord
{
    public ?int $id = null;
    public ?int $team_id = null;
    public string $name;

    #[TBelongsTo(TeamRecord::class, 'team_id')]
    public ?TeamRecord $team;
}

$team = TeamRecord::finder()->findByPk(1);
$team->name;        // string, from the team_name column
$team->players;     // PlayerRecord[], one query on the first read
```

## Attributes

| Attribute | Target | Arguments | Version 1 member |
|---|---|---|---|
| `TRecordTable` | class | table name | `TABLE` constant, `table()` method |
| `TRecordColumn` | public property | column name | `$COLUMN_MAPPING` entry |
| `THasMany` | public property | record class, foreign key, condition, parameters | `$RELATIONS` entry with `HAS_MANY` |
| `THasOne` | public property | record class, foreign key, condition, parameters | `$RELATIONS` entry with `HAS_ONE` |
| `TBelongsTo` | public property | record class, foreign key, condition, parameters | `$RELATIONS` entry with `BELONGS_TO` |
| `TManyToMany` | public property | record class, association table, condition, parameters | `$RELATIONS` entry with `MANY_TO_MANY` |

Every argument after the record class is optional. The foreign key and association table arguments take the same strings as the third element of a `$RELATIONS` entry (see [Relations](relations.md)).

## Precedence

| Part | Order |
|---|---|
| table name | `TRecordTable` on the class or its nearest parent → `TABLE` constant → `table()` method → lower case class name |
| column of a property | `$COLUMN_MAPPING` entry → `TRecordColumn` → the property name, without regard to case |
| relation of a name | relation attribute → `$RELATIONS` entry |

An empty `TRecordTable` name throws `TActiveRecordException` (`ar_invalid_tablename_attribute`).

## Typed Properties

| Declaration | New record | Loaded record |
|---|---|---|
| `public ?int $id = null;` | `null` | the column value, converted by PHP to `int` |
| `public string $name;` | unassigned; reads as `null` in `save()`, `toArray()`, and `getViewData()` | the column value |
| `public bool $active = true;` | `true` | the column value, converted by PHP to `bool` |

- PHP converts a scalar column value to a scalar property type. MySQL returns `"5"` for an integer column, and an `int` property receives `5`.
- A `NULL` column value needs a nullable property type. A non-nullable property throws `TypeError` when a row with `NULL` loads.
- An unassigned property of a `NOT NULL` column without a default throws `TActiveRecordException` (`ar_value_must_not_be_null`) on `save()`.
- Enum, date-time, and JSON property types are not converted yet.

## Relation Properties

| Property declaration | Loading |
|---|---|
| typed, without a default value: `public array $players;` | on the first read, and by `with<Property>()` |
| with a default value: `public array $players = [];` | by `with<Property>()` and `fetchResultsFor()` only |
| untyped: `public $players;` | by `with<Property>()` and `fetchResultsFor()` only |

- A relation that loads on the first read keeps its result. `isset()` reports whether it is loaded and not null, without loading it. `unset()` discards the result.
- Assigning the property sets the value and no query runs.
- `with<Property>()` without arguments uses the condition and parameters the relation declares. A criteria argument replaces them. Version 1 ignored the declared condition in `with<Property>()`.
- The property type documents the value. PHP does not check it for a relation that loads on the first read, because the record keeps the value outside the property.

## Reading a Definition

`TActiveRecordDefinition` holds what a record class states. One definition is built per class per process.

```php
$definition = TeamRecord::getRecordDefinition();
$definition->getTableName();                 // 'teams'; null without TRecordTable
$definition->getColumnMapping();             // ['id' => 'id', 'name' => 'name', 'team_name' => 'name', 'players' => 'players']
$definition->getRelations();                 // ['players' => ['players', ['HAS_MANY', PlayerRecord::class, 'team_id']]]
$definition->getLazyRelationProperties();    // ['players']
```
