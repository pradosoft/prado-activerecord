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

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Timestamps and Soft Delete

## See Also

- [Attributes](attributes.md): the mapping attributes and the casts
- [Queries](queries.md): `withDeleted()`, `onlyDeleted()`, and the set-based writes
- [Events](events.md): the events a delete and a restore raise
