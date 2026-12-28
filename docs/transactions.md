[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Transactions

# Transactions

`RecordClass::transaction()` runs a function inside a database transaction on the connection of the record class. A call inside a running transaction uses a savepoint. This page covers the commit and rollback rules, nested calls, the savepoint statement of each driver, and the gateway methods behind the call. It applies to version 2.0.

---

## Running a Function in a Transaction

```php
$order = OrderRecord::transaction(function ($connection) use ($data) {
    $order = new OrderRecord($data);
    $order->save();
    foreach ($data['lines'] as $line) {
        (new OrderLineRecord($line + ['order_id' => $order->id]))->save();
    }
    return $order;
});
```

| Function | Result |
|---|---|
| returns | the transaction commits; `transaction()` returns the value of the function |
| throws | the transaction rolls back; the exception is thrown again |

- The function receives the `TDbConnection`.
- A return value never rolls back. `false` commits. A function throws to undo its writes, for example when `save()` returns `false`.
- The connection is the one `RecordClass::finder()->getDbConnection()` returns. `TActiveRecord::transaction()` uses the connection of the record manager.
- A transaction that the function commits or rolls back itself is left as it is.
- The records keep the property values and states the function gave them. A rollback restores rows, not objects.

---

## Nested Calls and Savepoints

A call while a transaction is active on the connection sets a savepoint. The transaction can be one that `transaction()` began or one the caller began with `beginTransaction()`.

| Function | Result |
|---|---|
| returns | the savepoint is released; the outer transaction stays open |
| throws | the transaction rolls back to the savepoint and stays open; the exception is thrown again |

```php
OrderRecord::transaction(function () use ($order, $coupon) {
    $order->save();
    try {
        CouponRecord::transaction(fn () => $coupon->redeemFor($order));
    } catch (CouponException $e) {
        // the coupon writes are undone; the order is kept
    }
});
```

An exception that the outer function does not catch passes through it and rolls back the whole transaction.

| Driver | Set | Release | Roll back |
|---|---|---|---|
| MySQL, PostgreSQL, SQLite, Firebird | `SAVEPOINT name` | `RELEASE SAVEPOINT name` | `ROLLBACK TO SAVEPOINT name` |
| IBM DB2 | `SAVEPOINT name ON ROLLBACK RETAIN CURSORS` | `RELEASE SAVEPOINT name` | `ROLLBACK TO SAVEPOINT name` |
| Oracle | `SAVEPOINT name` | none; the savepoint lasts until the transaction ends | `ROLLBACK TO SAVEPOINT name` |
| SQL Server | `SAVE TRANSACTION name` | none | `ROLLBACK TRANSACTION name` |

- The names are `arsp1`, `arsp2`, and so on by depth.
- The statements run on the PDO instance and raise no command event.
- MySQL ends a transaction, with its savepoints, at a statement that changes the schema.
- A MySQL table of an engine without transactions, such as MyISAM, keeps its rows after a rollback.

---

## Other Writes in a Transaction

| Call | Transaction |
|---|---|
| `saveWith()`, `save()` with a `cascade: true` relation, `syncRelation()` | uses the active transaction and leaves it open; begins its own otherwise |
| `insertOrIgnore()`, `upsert()` on SQL Server, Oracle, DB2, and Firebird | the `MERGE` statement needs a transaction; `transaction()` provides it |
| `TDbConnection::beginTransaction()` while a transaction is active | throws; call `transaction()` for a nested unit |

The record events `OnSaved`, `OnInserted`, `OnUpdated`, and `OnDeleted` are raised right after the statement, before the transaction ends. See [Events](events.md).

---

## Gateway Methods

`TActiveRecord::transaction()` calls the record gateway. A gateway subclass (`GatewayClass` on `TActiveRecordConfig`) changes the statements of a driver.

| Method | Role |
|---|---|
| `transaction(TDbConnection $connection, callable $work)` | begins a transaction or sets a savepoint, runs the function, and ends it |
| `createSavepoint($connection, $name)` | sets a savepoint |
| `releaseSavepoint($connection, $name)` | releases it |
| `rollbackSavepoint($connection, $name)` | rolls back to it |

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Transactions

## See Also

- [Events](events.md): the events around a write
- [Relations](relations.md): cascade on save and relation writes
- [Record Classes](records.md): `save()`, `insertOrIgnore()`, and `upsert()`
