[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Events

# Events

Active Record raises eleven events. Four change events run before a write and can stop it. Five lifecycle events follow a write, a delete, or a read. Two command events expose the SQL command before it runs and the result after it runs. This page lists each event, its parameter class, where handlers attach, and the order in which they fire during `save()` and `delete()`.

---

## Event Summary

| Event | Raised on | Parameter | When |
|---|---|---|---|
| `OnSaving` (2.0) | the record, then its finder | `TActiveRecordChangeEventParameter` | `save()`, `insertOrIgnore()`, and `upsert()`, before `OnInsert` or `OnUpdate` |
| `OnInsert` | the record, then its finder | `TActiveRecordChangeEventParameter` | `save()` on a new record, `insertOrIgnore()`, and `upsert()`, before the statement |
| `OnUpdate` | the record, then its finder | `TActiveRecordChangeEventParameter` | `save()` on a loaded record, before the `UPDATE` |
| `OnDelete` | the record, then its finder | `TActiveRecordChangeEventParameter` | `delete()`, before the `DELETE` |
| `OnInserted` (2.0) | the record, then its finder | `TActiveRecordSavedEventParameter` | after `save()` or `insertOrIgnore()` inserted the row |
| `OnUpdated` (2.0) | the record, then its finder | `TActiveRecordSavedEventParameter` | after `save()` updated the row |
| `OnSaved` (2.0) | the record, then its finder | `TActiveRecordSavedEventParameter` | after `OnInserted` or `OnUpdated`, and after `upsert()` wrote the row |
| `OnDeleted` (2.0) | the record, then its finder | `TEventParameter` | after `delete()` deleted the row |
| `OnLoaded` (2.0) | the record, then its finder | `TEventParameter` | after a finder or a query built the record from a row |
| `OnCreateCommand` | the gateway, then the record that made the call | `TDataGatewayEventParameter` | after the command is built and its parameters are bound, before it runs |
| `OnExecuteCommand` | the gateway, then the record that made the call | `TDataGatewayResultEventParameter` | after the command runs, before the result is used; not raised by `deleteAll()` |

The sender of a record event is the record, on the record and on the finder.

---

## Change Events

### `TActiveRecordChangeEventParameter`

**Class:** `Prado\Data\ActiveRecord\TActiveRecordChangeEventParameter`

| Property | Default | Effect |
|---|---|---|
| `IsValid` | `true` | `false` → the statement is not sent; `save()` or `delete()` returns `false` and the record state is unchanged. |

### Handling in the record class

The event methods are public on `TActiveRecord`. Override them in the record class and call the parent so that attached handlers still run.

```php
class UserRecord extends TActiveRecord
{
    const TABLE = 'users';
    public $username;
    public $password;
    public $nounce;

    public function onInsert($param)
    {
        parent::onInsert($param);
        $this->nounce = bin2hex(random_bytes(8));
        $this->password = sha1($this->password . $this->nounce);
    }

    public function onUpdate($param)
    {
        parent::onUpdate($param);
        if ($this->username === '') {
            $param->setIsValid(false);   // save() returns false, no UPDATE
        }
    }

    public function onDelete($param)
    {
        parent::onDelete($param);
        if ($this->username === 'admin') {
            $param->setIsValid(false);   // delete() returns false, no DELETE
        }
    }
}
```

Values changed in `onInsert()` and `onUpdate()` are written, because the gateway reads the column values after the event.

### Attaching handlers

A record event is raised on the record instance, then on the finder of its class. The sender is the record both times.

| Handler on | Fires for |
|---|---|
| the record instance | that record |
| `RecordClass::finder()` | every record of the class, for the rest of the request |
| an override of the event method | every record of the class and of its subclasses |

```php
// one record
$user = UserRecord::finder()->findByPk('admin');
$user->OnUpdate[] = function ($sender, $param) {
    $param->IsValid = $sender->email !== '';
};
$user->save();

// every UserRecord; attach once, for example in a module's init()
UserRecord::finder()->OnSaving[] = function ($record, $param) {
    $param->IsValid = $record->email !== '';
};
```

- The finder is the object `RecordClass::finder()` returns for the exact class of the record. A handler on the finder of a parent class does not fire for a subclass.
- The handlers of the record run before the handlers of the finder. A handler that sets `IsValid` to `false` does not stop the handlers after it.
- In version 1 the change events were raised on the record only.

### Handler methods by attribute

`#[TRecordEventHandler]` marks a method of the record class as a handler of a record event. It is new in 2.0. The record calls the method with the event parameter, before the handlers attached to the record and to the finder.

```php
use Prado\Data\ActiveRecord\Attributes\TRecordEventHandler;

class ArticleRecord extends TActiveRecord
{
    #[TRecordEventHandler('OnSaving')]
    protected function makeSlug($param): void
    {
        $this->slug = strtolower(str_replace(' ', '-', $this->title));
    }

    #[TRecordEventHandler('OnSaving')]
    protected function refuseEmptyTitle($param): void
    {
        if ($this->title === '') {
            $param->setIsValid(false);    // save() returns false
        }
    }

    #[TRecordEventHandler('OnInserted')]
    #[TRecordEventHandler('OnUpdated')]
    protected function clearCache($param): void
    {
    }
}
```

| Rule | Detail |
|---|---|
| Events | `OnInsert`, `OnUpdate`, `OnDelete`, `OnSaving`, `OnInserted`, `OnUpdated`, `OnSaved`, `OnDeleted`, `OnLoaded`; the name matches without regard to case |
| Method | public or protected, not static; it receives the event parameter |
| Order | methods of a parent class first, then in the order the class declares them |
| Inheritance | a subclass inherits the handlers; an override handles the event only when it carries the attribute |
| Errors | another event name throws `ar_event_handler_unknown`, a private or static method `ar_event_handler_method`, when the class is first used |

An override of `onSaving()` and the other event methods works as before. `TActiveRecordDefinition::getEventHandlers()` lists the methods by event.

---

## Lifecycle Events

`OnSaving` runs before every insert and update. The other lifecycle events run after the statement.

```php
class ArticleRecord extends TActiveRecord
{
    public function onSaving($param)
    {
        parent::onSaving($param);
        $this->slug = strtolower(str_replace(' ', '-', $this->title));
    }

    public function onSaved($param)
    {
        parent::onSaved($param);
        if ($param->getIsPropertyModified('title')) {
            SearchIndex::update($this);
        }
    }
}

ArticleRecord::finder()->OnDeleted[] = fn ($article) => SearchIndex::remove($article->id);
ArticleRecord::finder()->OnLoaded[] = fn ($article) => $article->readAt = time();
```

### `TActiveRecordSavedEventParameter`

**Class:** `Prado\Data\ActiveRecord\TActiveRecordSavedEventParameter`

| Property | Description |
|---|---|
| `Operation` | `insert` for `save()` of a new record and `insertOrIgnore()`, `update` for `save()` of a loaded record, `upsert` for `upsert()`. The class has the constants `INSERT`, `UPDATE`, and `UPSERT`. |
| `IsInsert` | `true` when `Operation` is `insert` |
| `ModifiedPropertyNames` | the column properties that differed from the loaded row before the write; every column property for a record that was new |

`getIsPropertyModified($name)` tests one property. `OnInserted` or `OnUpdated` and the `OnSaved` that follows receive the same parameter object.

### Rules

- An after event is raised when the statement wrote a row. A write that an event stops, an `insertOrIgnore()` that meets a conflict, and an update that matches no row raise none.
- `save()` of a loaded record without a modified column runs no statement, returns `true`, and raises `OnSaving`, `OnUpdate`, `OnUpdated`, and `OnSaved` with an empty `ModifiedPropertyNames`.
- When an after event runs, the record is loaded, holds its generated key, and reads as unmodified.
- An after event runs before the transaction of the write ends. A handler that must wait for the commit attaches to the `OnCommit` event of `getDbConnection()->getCurrentTransaction()`.
- An exception from an after handler leaves `save()` or `delete()` after the row is written. Inside `transaction()` it rolls the write back.
- `upsert()` raises `OnSaved` without `OnInserted` or `OnUpdated`, because the statement does not report which one it did.
- `OnLoaded` is raised for every record a finder, a query, or a relation load builds. A record made with `new` raises none. A record built from a row has no handlers of its own, so a handler attaches to the finder or overrides `onLoaded()`.
- `deleteByPk()`, `deleteAll()`, and `TActiveRecordQuery::delete()` run on the finder and raise no `OnDelete` and no `OnDeleted`.

---

## Command Events

### Parameter classes

Both classes live in `Prado\Data\DataGateway`.

| Class | Property | Description |
|---|---|---|
| `TDataGatewayEventParameter` | `Command` | The `TDbCommand` about to run. Read `getText()` for the SQL. Do not rebind its parameters or change its text. |
| | `Criteria` | The `TSqlCriteria` used to build the command. |
| `TDataGatewayResultEventParameter` | `Command` | The `TDbCommand` that ran. |
| | `Result` | The value returned by the database: a row array, a `TDbDataReader`, a row count, or a last insert id. Writable. |

Setting `Result` in an `OnExecuteCommand` handler changes what the finder populates or what `save()` and `delete()` see as the row count.

### Where the events fire

`TDataGatewayCommand` raises the two events on itself. `TActiveRecordGateway` listens and re-raises each one twice with the same parameter object:

1. On the gateway, with the gateway as sender. Fires for every command of every record class.
2. On the record that made the call, with that record as sender.

Which record is "the record that made the call":

| Call | Record |
|---|---|
| `find()`, `findAll()`, `findByPk()`, `count()`, `deleteAll()`, `deleteByPk()`, dynamic finders | the finder instance the method was called on |
| `save()`, `delete()` | the record instance |
| `with<Relation>()` loading | the related class's finder, or for `MANY_TO_MANY` the source record or finder |

Handlers attached to `UserRecord::finder()` fire for that class's finder queries. Handlers attached to the gateway fire for everything.

```php
// Every command of every record class
$gateway = TActiveRecordManager::getInstance()->getRecordGateway();
$gateway->OnCreateCommand[] = function ($sender, $param) {
    \Prado\Prado::trace($param->getCommand()->getText(), 'sql');
};

// Finder queries of one class
UserRecord::finder()->OnExecuteCommand[] = [$logger, 'log'];

// One record's own save() and delete()
$user->OnExecuteCommand[] = function ($sender, $param) {
    // $param->getResult() is the row count or the last insert id
};
```

Handlers on the finder are class-wide and live for the request. Attach them once, for example in a module's `init()` or a base record class constructor.

---

## Order During `save()`

A new record (`STATE_NEW`):

1. `onSaving($param)` → `OnSaving` handlers, then `onInsert($param)` → `OnInsert` handlers. `OnInsert` is skipped when `OnSaving` set `IsValid` to `false`.
2. `$param->IsValid` is `false` → `save()` returns `false`. Stop.
3. The gateway collects insert values. A `NOT NULL` column without a value, default, or sequence → `TActiveRecordException` `ar_value_must_not_be_null`.
4. `OnCreateCommand` on the gateway, then on the record.
5. The `INSERT` runs.
6. `OnExecuteCommand` on the gateway, then on the record. `Result` is the row count.
7. Columns with a sequence receive the last insert id.
8. The row count is greater than zero → state becomes `STATE_LOADED`, `OnInserted` and `OnSaved` are raised, and `save()` returns `true`. Otherwise `save()` returns `false`.

A loaded record (`STATE_LOADED`):

1. `onSaving($param)` → `OnSaving` handlers, then `onUpdate($param)` → `OnUpdate` handlers. `OnUpdate` is skipped when `OnSaving` set `IsValid` to `false`.
2. `$param->IsValid` is `false` → `save()` returns `false`. Stop.
3. The gateway collects update values and the primary key values. The same `NOT NULL` check applies.
4. `OnCreateCommand` on the gateway, then on the record.
5. The `UPDATE ... WHERE <primary key>` runs.
6. `OnExecuteCommand` on the gateway, then on the record. `Result` is the row count.
7. The row count is greater than zero → `OnUpdated` and `OnSaved` are raised, and `save()` returns `true`. Otherwise `false`.

A deleted record → `TActiveRecordException` `ar_save_invalid` before any event.

The row count in step 7 is what the driver reports. A driver that reports zero for an `UPDATE` that changes no values makes `save()` return `false` for an unchanged record.

---

## Order During `delete()`

A loaded record:

1. `onDelete($param)` → `OnDelete` handlers.
2. `$param->IsValid` is `false` → `delete()` returns `false`. Stop.
3. `OnCreateCommand` on the gateway, then on the record.
4. The `DELETE ... WHERE <primary key>` runs.
5. `OnExecuteCommand` on the gateway, then on the record. `Result` is the row count.
6. The row count is greater than zero → state becomes `STATE_DELETED`, `OnDeleted` is raised, and `delete()` returns `true`. Otherwise `false`.

A new or deleted record → `TActiveRecordException` `ar_delete_invalid` before any event.

`deleteByPk()` and `deleteAll()` run on the finder and raise no `OnDelete`. `deleteByPk()` raises both command events. `deleteAll()`, and the dynamic `deleteBy*()` finders built on it, raise `OnCreateCommand` only; `TDataGatewayCommand::delete()` returns the row count without raising `OnExecuteCommand`.

---

## Logging Example

```php
abstract class LoggedRecord extends TActiveRecord
{
    public function __construct($data = [], $connection = null)
    {
        parent::__construct($data, $connection);
        $this->OnExecuteCommand[] = [$this, 'logCommand'];
    }

    public function logCommand($sender, $param)
    {
        \Prado\Prado::trace($param->getCommand()->getText(), static::class);
    }
}
```

Every record and finder of a class that extends `LoggedRecord` logs the commands it runs. A gateway handler, shown above, does the same for all classes with one attachment.

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Events

## See Also

- [Record Classes](records.md): record state and `save()`/`delete()` return values
- [Transactions](transactions.md): `transaction()` and savepoints
- [Prado Integration](integration.md): reaching the gateway through the manager
- [Finders](finders.md): the calls that raise command events
- [Testing Records](testing.md): counting statements through the command events
