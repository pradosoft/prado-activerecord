[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Transactions

# Transactions

`RecordClass::transaction()` runs a function inside a database transaction on the connection of the record class. A call inside a running transaction uses a savepoint. This page covers the commit and rollback rules, nested calls, the savepoint statement of each driver, the retry after a deadlock, row locks with `lockForUpdate()`, and the gateway methods behind the call. It applies to version 2.0.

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

## Retry After a Deadlock

A database ends one of two transactions that wait on each other, and a serializable transaction can fail at a write or at the commit. The same work usually succeeds when it runs again. `$retries` states how many more times `transaction()` runs the function.

```php
AccountRecord::transaction(function () use ($from, $to, $amount) {
    $a = AccountRecord::query()->where('id', $from)->lockForUpdate()->one();
    $b = AccountRecord::query()->where('id', $to)->lockForUpdate()->one();
    $a->balance -= $amount;
    $b->balance += $amount;
    $a->save();
    $b->save();
}, retries: 3);
```

| After an exception | Result |
|---|---|
| a deadlock, a serialization failure, or a lock timeout, with a retry left | rollback, a random wait of up to 50 ms times the attempt number, then the function runs again in a new transaction |
| the same, with no retry left | rollback; the exception is thrown again |
| any other exception | rollback; the exception is thrown again |

The exception and its previous exceptions are matched by message, because the framework wraps a driver error in a `TDbException` that keeps the message.

| Match | Reported by |
|---|---|
| `SQLSTATE[40001]` | every driver for a serialization failure; MySQL, SQL Server, DB2, and Firebird for a deadlock |
| `SQLSTATE[40P01]` | PostgreSQL for a deadlock |
| `ORA-00060`, `ORA-08177` | Oracle |
| the word `deadlock` | a driver that reports it without the state |
| `Lock wait timeout` | MySQL |
| `database is locked` | SQLite |

- The function starts from the beginning on each attempt. It reads the records it changes inside itself. A record that was made outside keeps the values and the state of the failed attempt.
- A call inside an active transaction does not retry. The database ended or doomed the outer transaction, so the outermost call is the one that states `$retries`.
- An effect outside the database, such as a sent message, happens once per attempt.

---

## Locking Rows

`lockForUpdate()` on a [query](queries.md) locks the rows it reads until the transaction ends. Another transaction that updates, deletes, or locks one of those rows waits.

```php
$job = JobRecord::transaction(function () {
    $job = JobRecord::query()->where('state', 'ready')->orderBy('id')->lockForUpdate()->one();
    if ($job !== null) {
        $job->state = 'running';
        $job->save();
    }
    return $job;
});
```

| Driver | SQL |
|---|---|
| MySQL, PostgreSQL, Oracle | `FOR UPDATE` after the statement |
| SQL Server | `WITH (UPDLOCK, ROWLOCK)` after the table name |
| IBM DB2 | `WITH RS USE AND KEEP UPDATE LOCKS` after the statement |
| Firebird | `WITH LOCK` after the statement |
| SQLite | none; a write transaction locks the whole database |

- `all()`, `one()`, and `rows()` lock. `count()`, `exists()`, the aggregates, `delete()`, and `toCriteria()` ignore the lock.
- The lock covers the rows of the query's table. The queries of `with()` take no lock.
- A join, a group, a select list, or `distinct()` with the lock throws `ar_query_lock_compound`.
- Oracle takes no row limit with `FOR UPDATE`. `limit()` or `offset()` with the lock throws `ar_query_lock_limit` there, and `one()` reads and locks every matching row, then returns the first.
- A lock outside a transaction ends with the statement.
- The rows a database locks depend on its isolation level and its indexes. MySQL can lock the index range a condition scans.
- A locked read replaces the version check of [optimistic locking](records.md) for the time of the transaction; a record class can use both.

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
| `transaction(TDbConnection $connection, callable $work, int $retries = 0)` | begins a transaction or sets a savepoint, runs the function, and ends it |
| `isRetryableException(\Throwable $exception)` | decides whether the function runs again |
| `waitBeforeRetry(int $attempt)` | waits between two attempts |
| `createSavepoint($connection, $name)` | sets a savepoint |
| `releaseSavepoint($connection, $name)` | releases it |
| `rollbackSavepoint($connection, $name)` | rolls back to it |

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Transactions

## See Also

- [Events](events.md): the events around a write
- [Relations](relations.md): cascade on save and relation writes
- [Record Classes](records.md): `save()`, `insertOrIgnore()`, and `upsert()`
- [Database Support](databases.md): locks, retries, and MERGE per database
