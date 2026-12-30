[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Relations

# Relations

A record class declares its related records in a static `$RELATIONS` array. The package reads the foreign key constraints from the table metadata to join the tables, loads related records eagerly through `with<Relation>()` or lazily on property access, and can write related records back. The database must declare foreign key constraints (MySQL InnoDB, PostgreSQL, SQLite with `REFERENCES` clauses, and so on). SQLite does not enforce its constraints, but it reports them, which is what the package needs.

---

## The `$RELATIONS` Array

Each key is the property name that receives the related record or records. Each value is an array:

| Index | Content | Required |
|---|---|---|
| 0 | Relation type: `self::HAS_MANY`, `self::HAS_ONE`, `self::BELONGS_TO`, or `self::MANY_TO_MANY` | yes |
| 1 | Related record class name (`PlayerRecord::class` or `'PlayerRecord'`) | yes |
| 2 | Foreign key column name, or the association table for `MANY_TO_MANY` | `MANY_TO_MANY`: yes; others: when the table has more than one foreign key to the related table |
| 3 | Condition string for the related query | no |
| 4 | Parameters for that condition | no |

```php
class TeamRecord extends TActiveRecord
{
    const TABLE = 'teams';
    public $name;        // primary key
    public $location;

    public static $RELATIONS = [
        'players' => [self::HAS_MANY, PlayerRecord::class, 'team_name', 'age > :age', [':age' => 16]],
    ];

    public static function finder($className = __CLASS__)
    {
        return parent::finder($className);
    }
}

class PlayerRecord extends TActiveRecord
{
    const TABLE = 'players';
    public $player_id;   // primary key
    public $age;
    public $team_name;   // foreign key -> teams.name

    public static $RELATIONS = [
        'team' => [self::BELONGS_TO, TeamRecord::class, 'team_name'],
        'skills' => [self::MANY_TO_MANY, SkillRecord::class, 'player_skills'],
        'profile' => [self::HAS_ONE, ProfileRecord::class],
    ];

    public static function finder($className = __CLASS__)
    {
        return parent::finder($className);
    }
}
```

Relation names are looked up case-insensitively. The property that receives the result keeps the spelling of the array key.

---

## Relation Types

| Type | Where the foreign key lives | Property value | Handler class |
|---|---|---|---|
| `HAS_MANY` | In the related table, pointing at this table | array of records; `[]` when none | `TActiveRecordHasMany` |
| `HAS_ONE` | In the related table, pointing at this table | one record, or `null` when none | `TActiveRecordHasOne` |
| `BELONGS_TO` | In this table, pointing at the related table | one record, or `null` when none | `TActiveRecordBelongsTo` |
| `MANY_TO_MANY` | In an association table, pointing at both tables | array of records; `[]` when none | `TActiveRecordHasManyAssociation` |
| `MORPH_TO` (2.0) | In this table: a type column and an id column | one record of any of several classes, or `null` | `TActiveRecordMorphTo` |
| `HAS_MANY_THROUGH` (2.0) | None of its own; it follows a path of other relations | array of records; `[]` when none | `TActiveRecordHasManyThrough` |

`HAS_ONE` and `BELONGS_TO` throw `TActiveRecordException` (`ar_belongs_to_multiple_result`) when the query returns more than one related row for a record.

A one-to-many table relationship is declared from both sides: `HAS_MANY` on the parent and `BELONGS_TO` on the child.

---

## Foreign Key Detection

`TDbTableInfo::getForeignKeys()` lists each constraint as `['table' => <referenced table>, 'keys' => [<column> => <referenced column>]]`. The handler inspects one table and keeps the first constraint that references the other table:

| Type | Table inspected | Must reference |
|---|---|---|
| `HAS_MANY`, `HAS_ONE` | related record's table | this record's table |
| `BELONGS_TO` | this record's table | related record's table |
| `MANY_TO_MANY` | association table | this record's table, and separately the related record's table |

No matching constraint → `TActiveRecordException` `ar_relations_missing_fk`.

### Naming the foreign key column

When the inspected table has two or more constraints to the same table, index 2 names the column (or columns, separated by commas) of the constraint to use. The column belongs to the table that holds the constraint: the related table for `HAS_MANY` and `HAS_ONE`, this table for `BELONGS_TO`.

```php
class TicketRecord extends TActiveRecord
{
    const TABLE = 'tickets';
    public $ticket_id;
    public $owner_id;     // -> users.user_id
    public $reporter_id;  // -> users.user_id

    public static $RELATIONS = [
        'owner' => [self::BELONGS_TO, UserRecord::class, 'owner_id'],
        'reporter' => [self::BELONGS_TO, UserRecord::class, 'reporter_id'],
    ];
}
```

### Naming the association table

For `MANY_TO_MANY`, index 2 is the association table. The table needs one constraint to each side. Its columns are not part of either record class.

```sql
CREATE TABLE player_skills (
    player_id INTEGER NOT NULL REFERENCES players(player_id),
    skill_id  INTEGER NOT NULL REFERENCES skills(skill_id),
    PRIMARY KEY (player_id, skill_id)
);
```

### Tables without foreign key metadata

A store whose metadata lists no foreign keys, such as a document store or a table created without constraints, relates records through the columns the relation names.

| Relation | Index 2 | Key |
|---|---|---|
| `HAS_MANY`, `HAS_ONE`, `BELONGS_TO` | `'author_id'` | the named column, matched to the primary key of the referenced table by position |
| `MANY_TO_MANY` | `'post_tags.(post_id, tag_id)'` | the association column to this record's table, then the one to the related table; each matches a single-column primary key |

The metadata keys take precedence; the named columns apply when the metadata holds no matching key. An association table whose metadata reports itself schemaless (`IDataSchemalessTableInfo`) always uses the two named columns, and a relation that does not name both throws `TActiveRecordException` (`ar_mn_relation_keys_required`). A schemaless association table, or a command builder that cannot build a join, loads `MANY_TO_MANY` records with two queries joined in PHP: the association rows, then the related rows.

---

## Declared and Undeclared Relation Properties

| Relation key | Read `$record->players` | Loading |
|---|---|---|
| Not a declared property | `__get()` runs the relation query on the first read and returns the kept result on later reads | lazy, once per record |
| Declared `public $players = [];` | PHP reads the property directly | only through `with<Relation>()` or `fetchResultsFor()` |

An undeclared relation property runs its query on the first read of each record and keeps the result. `unset($record->players)` discards it, so the next read runs the query again. Reading the relation of every record of a list runs one query per record; `with<Relation>()` loads it for the whole list in one query (see [Lazy Loading](#lazy-loading)).

---

## Eager Loading

`with<Relation>()` returns a relation handler. Call any finder method on the handler; the handler runs the finder on the record class, then loads the related records for every result with one more query and assigns them.

```php
$teams = TeamRecord::finder()->withPlayers()->findAll();
$team = TeamRecord::finder()->with_players()->findByPk('Team A');   // same relation
$players = PlayerRecord::finder()->withTeam()->withSkills()->findAll('age < ?', 30);
```

- The relation name after `with` is case-insensitive and may follow one underscore.
- Chained `with` calls each run one query after the finder returns. The example above runs three queries: players, teams, skills.
- `HAS_MANY`, `HAS_ONE`, and `BELONGS_TO` load with `(columns) IN (values)` through `findAllByIndex()`. `MANY_TO_MANY` loads with an `INNER JOIN` on the association table, or with two queries when the command builder cannot build a join.
- Every result row of the main query is kept, with or without related rows. There is no outer join and no aggregate across tables.

### Criteria for the related query

`with<Relation>()` takes the same arguments as `findAll()`. They apply to the related query only.

```php
$teams = TeamRecord::finder()->withPlayers('age > ?', 30)->findAll();

$criteria = new TActiveRecordCriteria();
$criteria->OrdersBy['age'] = 'desc';
$teams = TeamRecord::finder()->withPlayers($criteria)->findAll();
```

Indexes 3 and 4 of the `$RELATIONS` entry are the condition and parameters used when the relation loads lazily. A `with<Relation>()` call replaces them with its own arguments; with no arguments it uses them.

`TActiveRecordQuery::with()` loads relations for a query, follows nested paths such as `'players.skills'`, and refines a related query with a function. `$record->players()` returns the related rows of one record as a query. See [Queries](queries.md#eager-loading).

---

## Lazy Loading

The first read of an undeclared relation property calls `fetchResultsFor($name)`, keeps the result, and returns it. Later reads return the kept result:

```php
$team = TeamRecord::finder()->findByPk('Team A');
$players = $team->players;   // one query, condition and parameters from the $RELATIONS entry
```

To combine a relation with a declared property, declare a getter/setter pair and call the protected `fetchResultsFor()` yourself. The relation handler assigns through the setter.

```php
class TeamRecord extends TActiveRecord
{
    const TABLE = 'teams';
    public $name;
    public $location;

    private $_players;

    public static $RELATIONS = [
        'players' => [self::HAS_MANY, PlayerRecord::class],
    ];

    public function getPlayers()
    {
        if ($this->_players === null) {
            $this->fetchResultsFor('players');
        }
        return $this->_players;
    }

    public function setPlayers($value)
    {
        $this->_players = $value;
    }
}

$team = TeamRecord::finder()->findByPk('Team A');
count($team->players);   // first read runs the query
count($team->players);   // cached
```

`fetchResultsFor()` returns `false` when the name is not a relation.

### Records read together

A finder call or a relation query that returns two or more records gives them one `TActiveRecordResultSet` (`$record->getRecordSet()`). The first read of a relation property on one of them loads the relation for every record of the set that has not loaded it, with one query (2.0).

```php
$teams = TeamRecord::finder()->findAll();   // 1 query
foreach ($teams as $team) {
    count($team->players);                   // 1 query on the first team, none after it
}
```

- The read covers an undeclared relation property and a typed relation property without a default value ([Mapping Attributes](attributes.md)). A getter that calls `fetchResultsFor()` loads for its own record.
- A record that holds a loaded or assigned relation keeps it. `getIsRelationLoaded($name)` reports it.
- The related records of one load form a set of their own, so a read of their relations is batched too.
- The set refers to its records weakly and is not serialized. A record that was read alone, a new record, and an unserialized record have no set and load for themselves. `setRecordSet(null)` takes a record out of its set.

`LazyLoading` on `TActiveRecordConfig` or `TActiveRecordManager` selects what the read does when several records of the set wait for the relation:

| `LazyLoading` | The first read |
|---|---|
| `Batch` (default) | loads the relation for those records with one query |
| `Single` | loads the relation for the one record, as version 1 does |
| `Log` | loads as `Batch` and logs a warning that names the class and the relation |
| `Exception` | throws `TActiveRecordException` (`ar_lazy_load_guard`) |

`Log` and `Exception` find the places where a relation should be loaded with `with()`. A record that was read alone loads its relation in every mode.

### Inverse relations

`inverse` on a `HAS_MANY` or `HAS_ONE` relation names the relation of the related class that points back. A load sets it on every related record to the record that owns them, so reading it runs no query. It is new in 2.0.

```php
class TeamRecord extends TActiveRecord
{
    #[THasMany(PlayerRecord::class, 'team_id', inverse: 'team')]
    public array $players;
}

$team->players[0]->team === $team;    // true, without a query
```

The `$RELATIONS` form takes the name as the sixth element: `[self::HAS_MANY, PlayerRecord::class, 'team_id', null, [], 'team']`.

| Rule | Detail |
|---|---|
| Set by | a lazy read, a batch read, `with<Property>()`, and `with()` |
| Not set by | a relation query such as `$team->players()->all()` |
| Relation types | `HAS_MANY` and `HAS_ONE`; any other throws `ar_relation_inverse_type` when the class is first used |
| A name the related class does not declare | `ar_relation_inverse_unknown` when the relation loads |

---

## Self-Referencing Relations

A table that references itself uses the same two declarations, with the foreign key column named on both.

```php
class Category extends TActiveRecord
{
    const TABLE = 'categories';
    public $cat_id;
    public $category_name;
    public $parent_cat_id;   // -> categories.cat_id

    public static $RELATIONS = [
        'parent_category' => [self::BELONGS_TO, Category::class, 'parent_cat_id'],
        'child_categories' => [self::HAS_MANY, Category::class, 'parent_cat_id'],
    ];
}

$category = Category::finder()->withChild_Categories()->withParent_Category()->findByPk(2);
```

A self-referencing `MANY_TO_MANY` association table has two constraints to the same table. Append the column that points at the related side to the association table name, and declare that column as a property on the record class. The handler stores the association column value in it. Naming both columns, as in `'related_items.(item_id, related_item_id)'`, also picks the related side; the handler then stores no association value.

```sql
CREATE TABLE related_items (
    item_id         INTEGER NOT NULL REFERENCES items(item_id),
    related_item_id INTEGER NOT NULL REFERENCES items(item_id),
    PRIMARY KEY (item_id, related_item_id)
);
```

```php
class ItemRecord extends TActiveRecord
{
    const TABLE = 'items';
    public $item_id;
    public $name;

    public $related_items = [];
    public $related_item_id;   // column of the association table

    public static $RELATIONS = [
        'related_items' => [self::MANY_TO_MANY, ItemRecord::class, 'related_items.related_item_id'],
    ];
}
```

---

## Saving Related Records

`save()` writes the record's own row, and the related records of a relation that states `cascade: true` ([Cascade on save](#cascade-on-save)). Other related records are saved one by one, with `saveWith()`, or through the relation handler's `updateAssociatedRecords()`.

### One by one

```php
$team = TeamRecord::finder()->findByPk('Team A');

$player = new PlayerRecord(['age' => 20]);
$player->team_name = $team->name;
$player->save();
```

### Through the relation handler

`$record->with<Relation>()` on a record instance returns a handler whose source is that instance. `updateAssociatedRecords()` copies the key values and saves the related records.

| Type | `updateAssociatedRecords()` |
|---|---|
| `HAS_MANY` | Sets the foreign key columns of each record in the array from this record, then calls `save()` on each. |
| `HAS_ONE` | Sets the foreign key columns of the related record from this record, then calls `save()` on it. |
| `BELONGS_TO` | Calls `save()` on the related record, then copies its key into this record's foreign key columns. This record is not saved. |
| `MANY_TO_MANY` | Calls `save()` on each related record, then inserts the association rows that do not exist yet. |

```php
$team = TeamRecord::finder()->findByPk('Team A');
$team->players = [new PlayerRecord(['age' => 20]), new PlayerRecord(['age' => 25])];
$team->withPlayers()->updateAssociatedRecords();   // sets team_name on each, saves each

$player = new PlayerRecord(['age' => 27]);
$player->team = new TeamRecord(['name' => 'Team C', 'location' => 'Sydney']);
$player->withTeam()->updateAssociatedRecords();    // saves the team, sets $player->team_name
$player->save();
```

Removing a record from a relation array does not delete its row, and setting a `BELONGS_TO` property to `null` does not clear the foreign key. Delete rows with `delete()`, `deleteByPk()`, or `deleteAll()`, or with `ON DELETE CASCADE` constraints. An association row is removed with `unlinkRelation()` or `syncRelation()`.

### Cascade on save

A relation attribute with `cascade: true` makes `save()` save the related records the record holds (2.0). `saveWith()` does the same for the relations it names, on any record class.

```php
class TeamRecord extends TActiveRecord
{
    public ?int $id = null;
    public ?string $name = null;

    #[THasMany(PlayerRecord::class, 'team_id', cascade: true)]
    public array $players = [];
}

$team = new TeamRecord(['name' => 'Blues']);
$team->players = [new PlayerRecord(['name' => 'Ann'])];
$team->save();                          // inserts the team, then the player with its team_id

$player->saveWith('profile', 'skills'); // relations without cascade, or of a $RELATIONS class
```

| Relation | Order | Write |
|---|---|---|
| `BELONGS_TO` | before the record | saves the related record, then copies its key to the foreign key of the record |
| `HAS_ONE`, `HAS_MANY` | after the record | copies the key of the record to the foreign key of each related record, then saves it |
| `MANY_TO_MANY` | after the record | saves each related record, then adds the association rows that are missing |

- A relation that is not loaded, or holds `null` or an empty list, is skipped. The save does not load it.
- A related record is saved with its own `save()`: it raises its events, writes its modified columns, and cascades its own `cascade: true` relations. Two records that refer to each other are each saved once.
- A record that was removed from a relation list keeps its row and its association row. `unlinkRelation()` and `syncRelation()` delete association rows.
- The saves run in one transaction. A transaction that is active on the connection is used and left open. Otherwise the save begins one, commits it when every save returns `true`, and rolls it back when one returns `false` or throws.
- After a rollback the records keep the keys and states the saves gave them. Read them again before another save.
- `save()` of a class without a `cascade: true` relation runs as in version 1, without a transaction.

### Writing a many-to-many relation

`linkRelation()`, `unlinkRelation()`, and `syncRelation()` write the association table of a `MANY_TO_MANY` relation (2.0). They do not save the related records.

```php
$player = PlayerRecord::finder()->findByPk(1);

$player->linkRelation('skills', $skill);          // one record
$player->linkRelation('skills', [3, 4]);          // key values
$player->unlinkRelation('skills', $skill);
$player->unlinkRelation('skills');                // every skill of the player
$changes = $player->syncRelation('skills', [1, 4]);
```

| Method | Writes | Returns |
|---|---|---|
| `linkRelation($name, $targets)` | adds the pairs the association table does not hold | `int` rows added |
| `unlinkRelation($name, $targets = null)` | deletes the given pairs; every pair of the record for `null` | `int` rows deleted |
| `syncRelation($name, $targets)` | adds the missing pairs and deletes the pairs the list leaves out | `['linked' => [...], 'unlinked' => [...]]`, each pair as association column => key value |

A target is a record of the related class or its key value. A list holds several.

| Related key | Target forms |
|---|---|
| one column | a record, or a scalar such as `3` |
| several columns | a record, an array in key order such as `['rome', 'a']`, or an array of key column => value |

- `syncRelation()` runs its statements in one transaction. A transaction that is active on the connection is used and left open.
- The record and every target need key values. A new record throws `ar_relation_write_no_key`; save it first.
- A relation of another type throws `ar_relation_write_type`.
- No `OnInsert` or `OnDelete` event is raised for the association rows.
- A relation value that loads on a read is discarded, so the next read loads it again. A declared relation property with a value keeps that value.

---

## Polymorphic Relations

A polymorphic relation lets rows of one table belong to records of several classes. A type column names the class and an id column holds the primary key. It is new in 2.0.

```php
class CommentRecord extends TActiveRecord
{
    public ?int $id = null;
    public ?string $subject_type = null;
    public ?int $subject_id = null;

    #[TMorphTo('subject', ['post' => PostRecord::class, 'video' => VideoRecord::class])]
    public ?TActiveRecord $subject;
}

class PostRecord extends TActiveRecord
{
    #[TMorphMany(CommentRecord::class, 'subject', 'post', inverse: 'subject')]
    public array $comments;
}

class VideoRecord extends TActiveRecord
{
    #[TMorphOne(CommentRecord::class, 'subject', 'video')]
    public ?CommentRecord $pinned;
}

$comment->subject;                              // a PostRecord or a VideoRecord
CommentRecord::query()->with('subject')->all(); // one query per class among the comments
$post->comments;                                // the comments whose type is 'post'
```

| Attribute | Arguments | Relation |
|---|---|---|
| `TMorphTo` | name, map of type value to record class | `MORPH_TO`: `[self::MORPH_TO, TActiveRecord::class, 'subject', null, ['post' => PostRecord::class]]` |
| `TMorphMany` | related class, name, type value, `inverse` | `HAS_MANY` on the id column with the condition `subject_type = ?` |
| `TMorphOne` | related class, name, type value, `inverse` | `HAS_ONE` on the id column with the same condition |

| Rule | Detail |
|---|---|
| Columns | the name `subject` reads `subject_type` and `subject_id`; `'kind, ref'` names the type column and the id column |
| Type value | a key of the map; without a map, the record class name |
| `TMorphMany` and `TMorphOne` without a type | the class name of the record class that declares them |
| Load of `MORPH_TO` | one query per class among the records of the result, by primary key |
| A type or an id that is `null`, or an id without a row | the property is `null` |
| A type that names no class of the relation | `ar_relation_morph_type` |
| Related class of `MORPH_TO` | one primary key column (`ar_relation_morph_key`) |
| Queries over `MORPH_TO` | `$comment->subject()`, `join()`, `withCount()`, a function in `with()`, and a nested name such as `with('subject.author')` throw `ar_relation_morph_query` |
| Writes | none; set the type and id properties and save the record. Cascade does not apply to the three attributes |

`TMorphMany` and `TMorphOne` are `HAS_MANY` and `HAS_ONE` relations, so `with()`, `withCount()`, `join()`, and relation queries work on them. Without a map the type column holds a class name, and only a subclass of `TActiveRecord` is accepted. A map keeps class names out of the table and survives a renamed class.

---

## Relations Through Other Relations

A `HAS_MANY_THROUGH` relation reads the records that a path of relations reaches. The path names a relation of the class, then a relation of each class it reaches. It is new in 2.0.

```php
class CountryRecord extends TActiveRecord
{
    #[THasMany(UserRecord::class, 'country_id')]
    public array $users;

    // UserRecord declares the relation `posts`.
    #[THasManyThrough(PostRecord::class, 'users.posts')]
    public array $posts;
}

$country->posts;                                  // every post of the country's users
CountryRecord::query()->with('posts')->all();     // two queries for any number of countries
```

The `$RELATIONS` form is `'posts' => [self::HAS_MANY_THROUGH, PostRecord::class, 'users.posts']`.

| Behavior | Detail |
|---|---|
| Path | two or more relation names of any type, such as `'user.country.users'` |
| Queries | one per relation of the path, for all the records of the result |
| Records on the path | a relation that a record holds is used as it is; one that is not loaded is loaded into the record |
| Result | a row that is reached twice appears once, in the order it is first reached |
| Conditions | the conditions the relations of the path declare; the through relation takes none of its own |
| Writes | none; `save()`, cascade, `linkRelation()`, and `syncRelation()` do not apply |
| Queries over it | `$record->posts()`, `getRelationQuery()`, `join()`, `withCount()`, and a function in `with()` throw `ar_relation_through_query` |

A path with fewer than two names throws `ar_relation_through_path`. A name that is no relation of the class it is read on throws `ar_relation_through_unknown`.

---

## Relation Classes

All classes live in `Prado\Data\ActiveRecord\Relations`.

| Class | Role |
|---|---|
| `TActiveRecordRelationContext` | Holds the source record, the property name, and the `$RELATIONS` entry. `getRelationHandler($criteria)` creates the handler for the entry's type. |
| `TActiveRecordRelation` | Abstract handler. `__call()` forwards finder calls to the source record and then collects related records; `fetchResultsInto($record)` loads one record's relation; `getRelationForeignKeys()` returns the matched constraint; `updateAssociatedRecords()` writes related records. |
| `TActiveRecordHasMany` | `HAS_MANY`. |
| `TActiveRecordHasOne` | `HAS_ONE`. |
| `TActiveRecordBelongsTo` | `BELONGS_TO`. |
| `TActiveRecordHasManyAssociation` | `MANY_TO_MANY`. Builds the `INNER JOIN` query and maintains the association table. |
| `TActiveRecordMorphTo` | `MORPH_TO`. Groups the records by type and loads each class by primary key. |
| `TActiveRecordHasManyThrough` | `HAS_MANY_THROUGH`. Loads each relation of the path for the whole result and collects the records at its end. |

`TActiveRecord` exposes the relation table through `getRecordRelation($name)`, `getRecordRelations()`, and `hasRecordRelation($name)`.

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Relations

## See Also

- [Finders](finders.md): the finder methods that `with<Relation>()` wraps
- [Queries](queries.md): `with()`, nested eager loading, and relations as queries
- [Record Classes](records.md): declared properties and `__get()`
- [Events](events.md): the commands relation queries raise
- [Database Support](databases.md): foreign key metadata per database
- [Error Reference](errors.md): the relation error codes
