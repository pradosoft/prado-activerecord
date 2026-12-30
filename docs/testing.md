[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Testing Records

# Testing Records

A test of code that uses records runs against a database that the test creates. SQLite in memory needs no server. This page covers the connection and schema of a test, the state to reset between tests, fixed times and UUIDs, events and statement counts, a real server, and migrations. It applies to version 2.0.

---

## A Test Class

The examples use this record class.

```php
use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordCreatedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Attributes\TRecordUpdatedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordUuid;
use Prado\Data\ActiveRecord\TActiveRecord;

#[TRecordTable('notes')]
class NoteRecord extends TActiveRecord
{
    public ?int $id = null;
    public ?string $title = null;

    #[TRecordUuid]
    public ?string $uuid = null;

    #[TRecordCreatedAt]
    #[TRecordColumn('created_at')]
    public ?int $created = null;

    #[TRecordUpdatedAt]
    #[TRecordColumn('updated_at')]
    public ?int $updated = null;

    /** @var ?int the time the record reads as now; null reads the system clock. */
    public static ?int $now = null;

    /** @var ?string the UUID of the next record; null generates one. */
    public static ?string $nextUuid = null;

    public function createRecordTimestamp(string $property, bool $database = false): mixed
    {
        return self::$now ?? parent::createRecordTimestamp($property, $database);
    }

    public function createRecordUuid(string $property): string
    {
        return self::$nextUuid ?? parent::createRecordUuid($property);
    }
}
```

The base class of the tests gives each test its own record manager and database.

```php
use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Migrations\TSchemaBuilder;
use Prado\Data\ActiveRecord\Migrations\TSchemaTable;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;

abstract class RecordTestCase extends TestCase
{
    protected TDbConnection $connection;
    private TActiveRecordManager $previous;

    protected function setUp(): void
    {
        $this->previous = TActiveRecordManager::getInstance();
        $manager = new TActiveRecordManager();
        TActiveRecordManager::getInstance($manager);

        $this->connection = new TDbConnection('sqlite::memory:');
        $this->connection->setActive(true);
        $manager->setDbConnection($this->connection);

        $this->createSchema();
    }

    protected function createSchema(): void
    {
        (new TSchemaBuilder($this->connection))->createTable('notes', function (TSchemaTable $table) {
            $table->id();
            $table->string('title');
            $table->string('uuid', 36)->nullable();
            $table->integer('created_at')->nullable();
            $table->integer('updated_at')->nullable();
        });
    }

    protected function tearDown(): void
    {
        NoteRecord::$now = null;
        NoteRecord::$nextUuid = null;
        TActiveRecordManager::getInstance($this->previous);
        $this->connection->setActive(false);
    }
}
```

`createSchema()` can also run SQL with `$this->connection->createCommand($sql)->execute()`.

The autoloader of Composer, `vendor/autoload.php`, is enough for these tests. Code that reads the Prado application, its modules, or its user needs an application.

---

## State Between Tests

`TActiveRecordManager::getInstance()` keeps one manager for the process. `getInstance($manager)` replaces it. Some state belongs to the manager, and some to other objects.

| State | Belongs to | Reset |
|---|---|---|
| default connection | the manager | a new manager |
| named connections, `addConnection()` | the manager | a new manager, or `removeConnection($name)` |
| identity map session, `setSession()` | the manager | a new manager, or `setSession(null)` |
| user id provider, `setUserIdProvider()` | the manager | a new manager, or `setUserIdProvider(null)` |
| gateway and its event handlers | the manager | a new manager |
| table metadata | the connection object | a new connection |
| `RecordClass::finder()->setDbConnection()` | the shared finder | `setDbConnection(null)` on the finder |
| handlers on `RecordClass::finder()` | the shared finder | `detachEventHandler()` |
| static properties of record classes | the class | the test restores them |

- A schema change on a connection that has read a table is not seen on that connection. Create the schema before the first read.
- The manager's cache, when set, keys the table metadata by connection string. Every `sqlite::memory:` database has the same string. Leave the cache unset in tests.

### A connection per record class

`NoteRecord::finder()->setDbConnection($connection)` sets the connection of the finder and of the records it reads. A record made with `new` takes the connection of the manager. Set the manager's connection when a test creates records.

---

## Fixed Times and UUIDs

`createRecordTimestamp(string $property, bool $database = false)` creates the value of a created, updated, or deleted time. A record class overrides it. `createRecordUuid(string $property)` creates the value of a `TRecordUuid` property in the same way. `NoteRecord` above reads a static property in each.

```php
class NoteTimeTest extends RecordTestCase
{
    public function testSaveSetsTheTimesAndTheUuid(): void
    {
        NoteRecord::$now = 1700000000;
        NoteRecord::$nextUuid = '00000000-0000-4000-8000-000000000001';

        $note = new NoteRecord(['title' => 'first']);
        $this->assertTrue($note->save());

        NoteRecord::$now = 1700000060;
        $note->title = 'second';
        $note->save();

        $read = NoteRecord::finder()->findByPk($note->id);
        $this->assertSame(1700000000, $read->created);
        $this->assertSame(1700000060, $read->updated);
        $this->assertSame('00000000-0000-4000-8000-000000000001', $read->uuid);
    }
}
```

- The override returns the type of the property. This example uses `int` times.
- A set-based soft delete, such as `deleteByPk()` or `deleteAll()`, calls `createRecordTimestamp()` with `$database` set to `true`. The override of a date and time property then returns the value in the form of its column; see [Timestamps and Soft Delete](timestamps.md).
- A time or UUID that the test assigns before the write is kept.

---

## Events and Writes

A handler on a record shows that an event is raised. `OnCreateCommand` on the gateway receives the command of each write, so a test can count them; see [Events](events.md).

```php
class NoteWriteTest extends RecordTestCase
{
    public function testSaveOfAnUnchangedRecordRunsNoStatement(): void
    {
        (new NoteRecord(['title' => 'first']))->save();
        $note = NoteRecord::finder()->find('title = ?', 'first');

        $statements = [];
        TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] =
            function ($sender, $param) use (&$statements) {
                $statements[] = $param->getCommand()->getText();
            };

        $this->assertTrue($note->save());
        $this->assertCount(0, $statements);

        $note->title = 'second';
        $this->assertTrue($note->save());
        $this->assertCount(1, $statements);
        $this->assertStringStartsWith('UPDATE', $statements[0]);
    }

    public function testAHandlerCanStopTheInsert(): void
    {
        $note = new NoteRecord(['title' => '']);
        $note->OnInsert[] = function ($sender, $param) {
            $param->setIsValid($sender->title !== '');
        };

        $this->assertFalse($note->save());
        $this->assertSame(0, NoteRecord::finder()->count());
    }
}
```

The gateway handler goes away with the manager of the test. `count()` without a condition raises no command event.

---

## A Real Server

SQLite differs from a server database in types, constraints, locking, and SQL. Run the same tests against the server the application uses by changing the connection in `setUp()`.

```php
$this->connection = new TDbConnection(
    getenv('TEST_DB_DSN') ?: 'sqlite::memory:',
    getenv('TEST_DB_USER') ?: '',
    getenv('TEST_DB_PASSWORD') ?: ''
);
```

- A server keeps its tables. Use a database for tests only, and drop the tables with `dropTableIfExists()` before `createSchema()` creates them.
- `TSchemaBuilder` writes the column types of the connection's driver.
- [Database Support](databases.md) lists the differences per driver.

---

## Testing Migrations

`new TMigrationManager($connection, $path, $tableName)` runs the migration files of a directory. `up()` applies the pending migrations and returns their names. `down($steps)` takes back the newest ones; `$steps` is 1 without an argument. A test applies all of them, takes all of them back, and applies them again.

```php
use Prado\Data\ActiveRecord\Migrations\TMigrationManager;

class MigrationTest extends RecordTestCase
{
    protected function createSchema(): void
    {
        // The migrations create the schema.
    }

    public function testMigrationsRunBothWays(): void
    {
        $manager = new TMigrationManager($this->connection, __DIR__ . '/../protected/migrations');

        $applied = $manager->up();
        $this->assertSame([], $manager->getPendingMigrations());

        $this->assertSame(array_reverse($applied), $manager->down(count($applied)));
        $this->assertSame($applied, $manager->getPendingMigrations());

        $this->assertSame($applied, $manager->up());
    }
}
```

- A migration without a way back throws `ar_migration_irreversible` from `down()`.
- SQLite runs each migration in a transaction. MySQL and Oracle commit at each schema statement, so run this test on the server too.

See [Migrations](migrations.md).

---

[prado-activerecord](../README.md) -> [ActiveRecord Docs](README.md) -> Testing Records

## See Also

- [Events](events.md): the record events and command events
- [Timestamps and Soft Delete](timestamps.md): the time attributes
- [Identity Map Session](session.md): the session of the manager
- [Migrations](migrations.md): `TMigration` and the schema builder
- [Prado Integration](integration.md): the record manager
- [Database Support](databases.md): the drivers
