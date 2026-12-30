[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Timestamps and Soft Delete

# Timestamps and Soft Delete

Three attributes mark the column properties that hold the times of a row. `TRecordCreatedAt` and `TRecordUpdatedAt` are set by the writes of the record. `TRecordDeletedAt` makes the class soft-deleting: a delete writes the time and keeps the row, and reads leave the row out. This page covers the value per property type, the writes that set each time, the delete and restore calls, and the rows each read returns. It applies to version 2.0.

---

## Declaring the Properties

```php
use Prado\Data\ActiveRecord\Attributes\{TRecordTable, TRecordColumn, TRecordCreatedAt, TRecordUpdatedAt, TRecordDeletedAt};

#[TRecordTable('articles')]
class ArticleRecord extends TActiveRecord
{
    public ?int $id = null;
    public ?string $title = null;

    #[TRecordCreatedAt]
    #[TRecordColumn('created_at')]
    public ?DateTimeImmutable $created = null;

    #[TRecordUpdatedAt]
    #[TRecordColumn('updated_at')]
    public ?DateTimeImmutable $updated = null;

    #[TRecordDeletedAt]
    #[TRecordColumn('deleted_at')]
    public ?DateTimeImmutable $deleted = null;
}
```

| Property type | Value |
|---|---|
| `DateTimeImmutable`, `DateTimeInterface` | a `DateTimeImmutable` of the current second |
| `DateTime` | a `DateTime` of the current second |
| `int` | the Unix time |
| any other, or no type | `Y-m-d H:i:s` text in the default time zone |

- The three attributes are independent. A class declares any of them.
- A class has at most one property per attribute (`ar_time_property_multiple`).
- `TRecordColumn` names the column when it differs from the property name.
- A date and time property is stored through its [cast](attributes.md); the Oracle note there applies.
- The deleted-at column is nullable. `NULL` means the row is not deleted.
- `createRecordTimestamp(string $property, bool $database = false)` creates the value. A record class overrides it to change the clock, the time zone, or the form.

---

## Created and Updated Times

| Write | `TRecordCreatedAt` | `TRecordUpdatedAt` |
|---|---|---|
| `save()` of a new record, `insertOrIgnore()`, `upsert()` | set when null | set when null |
| `save()` of a loaded record that writes another column | unchanged | set, unless the application assigned it |
| `save()` of a loaded record without a modified column | unchanged | unchanged; no statement runs |
| `save()` of a record without a snapshot | unchanged | set |
| `restore()` | unchanged | set |
| a soft `delete()` | unchanged | unchanged |
| `TActiveRecordQuery::insert()` | added to the rows when the first row does not name it | the same |
| `TActiveRecordQuery::update()` | unchanged | added when the values do not name it |

- The times are set after `OnSaving` and `OnInsert` or `OnUpdate`, so a change a handler makes counts as a modified column. The after events list the time properties in `ModifiedPropertyNames`.
- A time the application assigns before the write is kept.
- `upsert()` writes the created time of the record on both paths. Name the columns to update when the row can exist, so its created time stays.

---

## Soft Delete

```php
$article = ArticleRecord::finder()->findByPk(7);
$article->delete();            // UPDATE articles SET deleted_at = ... WHERE id = 7
$article->getIsSoftDeleted();  // true

ArticleRecord::finder()->findByPk(7);                        // not found
ArticleRecord::query()->withDeleted()->where('id', 7)->one(); // the record
$article->restore();           // deleted_at = NULL
$article->forceDelete();       // DELETE FROM articles WHERE id = 7
```

### Deleting

| Call | Soft-deleting class | Any other class |
|---|---|---|
| `$record->delete()` | `UPDATE` of the deleted-at column; the record stays loaded | `DELETE` |
| `$record->forceDelete()` | `DELETE`; the record is deleted | `DELETE` |
| `$record->restore()` | sets the column to `NULL` through `save()` | throws `ar_soft_delete_undefined` |
| `deleteByPk()`, `deleteAllByPks()`, `deleteAll()`, dynamic `deleteBy*()` | one `UPDATE` of the column on the matching rows that are not deleted | `DELETE` |
| `TActiveRecordQuery::delete()` | the same `UPDATE` | `DELETE` |
| `TActiveRecordQuery::forceDelete()` | `DELETE` of the rows the query states | `DELETE` |
| `deleteAllRecords()` | the same `UPDATE` on every row that is not deleted | `DELETE` of every row |

- `delete()` raises `OnDelete`, which can stop it, and `OnDeleted` after the `UPDATE`. It raises no update event and does not set the updated time.
- `delete()` writes the other modified columns of the record in the same `UPDATE`, and checks and counts up a `TRecordVersion` column.
- `delete()` on a record that is already deleted runs no statement and returns `true`.
- `restore()` raises the update events of `save()`.
- A set-based delete returns the number of rows it marked. A row that is already deleted keeps its time and is not counted.
- `TActiveRecordQuery::forceDelete()` deletes the rows that are not deleted. `withDeleted()` includes the deleted rows and `onlyDeleted()` selects them alone, for example to purge old ones:

```php
ArticleRecord::query()->onlyDeleted()->where('deleted', '<', new DateTimeImmutable('-1 year'))->forceDelete();
```

`query()->whereRaw('1=1')->withDeleted()->forceDelete()` removes every row of a soft-deleting class.

### Reading

A read of a soft-deleting class returns the rows whose deleted-at column is `NULL`.

| Read | Deleted rows |
|---|---|
| `find()`, `findAll()`, `findByPk()`, `findAllByPks()`, `findAllByIndex()`, `count()`, dynamic finders | left out |
| a finder with a `TActiveRecordCriteria` whose `DeletedRows` is `Include` or `Only` | included, or returned alone |
| `findBySql()`, `findAllBySql()` | returned; the SQL of the application is not changed |
| `TActiveRecordQuery`: `all()`, `one()`, `rows()`, `count()`, `exists()`, aggregates, `chunk()`, `each()`, `stream()` | left out |
| a query after `withDeleted()` | included |
| a query after `onlyDeleted()` | returned alone |
| `TActiveRecordQuery::update()` | not updated, unless the query states `withDeleted()` or `onlyDeleted()` |
| a relation: lazy read, `with()`, `$record->relation()` | deleted related records are left out; a `BELONGS_TO` to a deleted record reads `null` |
| `join()`, `leftJoin()` | a deleted related row does not join |

```php
$criteria = new TActiveRecordCriteria('author_id = ?', 3);
$criteria->setDeletedRows('Include');          // or TActiveRecordDeletedRows::Only
$all = ArticleRecord::finder()->findAll($criteria);
```

- The condition is added in the gateway for the finders and in the query for its own SQL. A criteria that is a plain `TSqlCriteria` reads the rows that are not deleted.
- `$record->relation()->withDeleted()` reads the deleted related records too. Eager and lazy loads have no such switch.
- A unique index of the table still covers the deleted rows, so a new row with the key of a deleted row conflicts.
- `findByPk()` of a deleted row follows `InvalidFinderResult`: it returns `null` or throws, as for a row that does not exist.

---

## UUIDs and the Current User

Three more attributes set a property before a write. They are new in 2.0.

```php
class ArticleRecord extends TActiveRecord
{
    #[TRecordUuid]
    public ?string $id = null;

    #[TRecordUuid(version: 7)]
    public ?string $public_id = null;

    #[TRecordCreatedBy]
    public ?string $created_by = null;

    #[TRecordUpdatedBy]
    public ?string $updated_by = null;
}
```

| Attribute | Insert | Update |
|---|---|---|
| `TRecordUuid` | a new UUID when the property is null | unchanged |
| `TRecordCreatedBy` | the current user when the property is null | unchanged |
| `TRecordUpdatedBy` | the current user when the property is null | the current user when another column is modified and this one is not |

- A UUID is 36 characters in lower case. Version 4 is random. Version 7 starts with the Unix time in milliseconds, so new values sort after older ones, which keeps an index on the column compact. Another version throws `ar_uuid_version`.
- `TActiveRecord::generateUuid($version)` returns a UUID. A record class overrides `createRecordUuid($property)` to store another form.
- The current user is what `TActiveRecordManager::getCurrentUserId()` returns: the result of the function given to `setUserIdProvider()`, else the name of the application user who is not a guest, else null. Without a user the properties keep their values.
- The identity is converted to the declared `int` or `string` type of the property. A record class overrides `getRecordUserId()` to name the user in another way.
- A class has one `TRecordCreatedBy` and one `TRecordUpdatedBy` property, and any number of `TRecordUuid` properties.
- `insertOrIgnore()`, `upsert()`, and `TActiveRecordQuery::insert()` set the three as `save()` of a new record does. `insert()` gives each row its own UUID. `TActiveRecordQuery::update()` sets the `TRecordUpdatedBy` column unless the values name it.

```php
TActiveRecordManager::getInstance()->setUserIdProvider(fn () => Prado::getApplication()->getUser()->getUserId());
```

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Timestamps and Soft Delete

## See Also

- [Attributes](attributes.md): the mapping attributes and the casts
- [Queries](queries.md): `withDeleted()`, `onlyDeleted()`, and the set-based writes
- [Events](events.md): the events a delete and a restore raise
- [Testing Records](testing.md): fixed times and UUIDs in a test
