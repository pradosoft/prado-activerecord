[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Identity Map Session

# Identity Map Session

Without a session, every read builds new record objects: two reads of one row give two objects, and a change to one is not seen through the other. A `TActiveRecordSession` is an identity map. While one is active, a row that is read again gives the object that was built for it before. The session is off by default. This page covers how to start one, what it keeps, and when a kept record takes new values. It applies to version 2.0.

---

## Starting a Session

```php
TActiveRecord::session(function (TActiveRecordSession $session) {
    $user = UserRecord::finder()->findByPk(7);
    $post = PostRecord::query()->where('id', 1)->with('author')->one();
    // $post->author === $user when user 7 wrote the post
});
```

| Call | Session |
|---|---|
| `TActiveRecord::session($work)` with no session active | creates one, runs the function, and removes it, also when the function throws |
| `TActiveRecord::session($work)` inside a session | uses the active session and leaves it |
| `TActiveRecordManager::getInstance()->setSession(new TActiveRecordSession())` | active until `setSession(null)`, for example for a whole request |

The function receives the session. `session()` returns the value of the function.

---

## What the Session Keeps

A record is known by its class, its connection, and its primary key values.

| Event | Session |
|---|---|
| a finder, a query, or a relation load builds a record of an unknown row | keeps the record |
| the same for a known row | returns the kept record; see below |
| `save()`, `insertOrIgnore()`, or `upsert()` writes a record | keeps it under its key; a changed key moves it |
| `forceDelete()`, or `delete()` in a class that does not soft-delete | drops the record |
| a soft `delete()` | keeps the record |

- Every way a record is built takes part: `find*()`, `findBySql()`, `TActiveRecordQuery`, `chunk()`, `stream()`, eager and lazy relation loads, and many-to-many loads.
- A table without a primary key, and a record with a `null` key value, are not kept.
- A subclass and its parent class are different classes to the session, also over one table.
- The session holds weak references. A record the application no longer holds is freed, and its row builds a new object on the next read. A loop over `chunk()` does not grow the session.

---

## A Row That Is Read Again

Every read still runs its query. The session decides which object the row gives.

| Kept record | Result of the read |
|---|---|
| not modified | the kept object, with the column values of the new row |
| modified | the kept object as it is; the new row is ignored |

- Only the columns the row carries are set. A query with a narrower select list leaves the other properties.
- The loaded relations of the kept record stay.
- `OnLoaded` is raised once per object, when it is first built.
- A kept record that reads as modified hides later changes of its row until it is saved.

---

## Session Methods

| Method | Description |
|---|---|
| `get(TActiveRecord $finder, mixed $keys)` | the kept record of a key, without a query; `null` when none is kept |
| `contains(TActiveRecord $record)` | whether the session keeps this object |
| `add(TActiveRecord $record)` | keeps a loaded record under its current key |
| `remove(TActiveRecord $record)` | drops one record |
| `clear()` | drops every record |
| `getCount()` | the number of kept records still in use |

```php
$user = $session->get(UserRecord::finder(), 7) ?? UserRecord::finder()->findByPk(7);
```

---

## Limits

- The finders do not answer from the session. `findByPk()` runs its query also for a kept key; `get()` is the read without a query.
- The set-based writes of a query (`update()`, `insert()`, `delete()`) and `deleteByPk()` or `deleteAll()` do not change kept records. An unmodified kept record takes the new values at its next read. A kept record whose row is gone stays until it is freed or removed.
- A transaction that rolls back restores rows, not objects. Call `clear()` after a rollback when kept records were written in it.
- The session of the manager is shared by every record class and connection of the process. A long-running worker starts a session per job.

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Identity Map Session

## See Also

- [Relations](relations.md): the loads that share records in a session
- [Transactions](transactions.md): `transaction()`, which pairs with a session for a unit of work
- [Prado Integration](integration.md): the record manager
- [Testing Records](testing.md): the session in a test
