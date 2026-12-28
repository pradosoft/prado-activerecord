<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Attributes;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Casts\IRecordCast;
use Prado\Data\ActiveRecord\Casts\TDateTimeCast;
use Prado\Data\ActiveRecord\Casts\TEnumCast;
use Prado\Data\ActiveRecord\Casts\TJsonCast;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;

enum CastStatus: string
{
	case Active = 'active';
	case Banned = 'banned';
}

enum CastLevel: int
{
	case Low = 1;
	case High = 2;
}

enum CastPlain
{
	case One;
}

/** A cast that stores a list as comma separated text. */
class CastCsv implements IRecordCast
{
	public function fromDatabase(mixed $value): mixed
	{
		return is_array($value) ? $value : explode(',', (string) $value);
	}

	public function toDatabase(mixed $value): mixed
	{
		return is_array($value) ? implode(',', $value) : $value;
	}
}

abstract class CastRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE cast_user (
			id integer PRIMARY KEY AUTOINCREMENT,
			name varchar(20) NOT NULL,
			status varchar(10) NOT NULL DEFAULT 'active',
			level integer,
			created varchar(30),
			born varchar(10),
			seen varchar(30),
			settings text,
			tags varchar(50),
			note varchar(50) DEFAULT 'none'
		);
		INSERT INTO cast_user VALUES (1, 'ann', 'banned', 2, '2024-03-05 10:20:30', '1990-12-31', NULL, '{"theme":"dark","n":[1,2]}', 'a,b', 'first');
		INSERT INTO cast_user VALUES (2, 'ben', 'active', NULL, NULL, NULL, NULL, NULL, NULL, NULL);
		SQL;

	protected static $conn;

	public static function resetDatabase(): void
	{
		self::closeDatabase();
		self::connection()->getPdoInstance()->exec(self::SCHEMA);
	}

	public static function closeDatabase(): void
	{
		if (self::$conn !== null) {
			self::$conn->setActive(false);
			self::$conn = null;
		}
	}

	public static function connection()
	{
		if (self::$conn === null) {
			self::$conn = new TDbConnection('sqlite::memory:');
			self::$conn->setActive(true);
		}
		return self::$conn;
	}

	public function getDbConnection()
	{
		return self::connection();
	}
}

#[TRecordTable('cast_user')]
class CastUser extends CastRecord
{
	public ?int $id = null;
	public string $name;
	public CastStatus $status = CastStatus::Active;
	public ?CastLevel $level = null;
	public ?DateTimeImmutable $created = null;

	#[TRecordColumn('born', cast: new TDateTimeCast(format: TDateTimeCast::FORMAT_DATE))]
	public ?DateTimeImmutable $birthday = null;

	public ?DateTime $seen = null;

	#[TRecordColumn(cast: TJsonCast::class)]
	public ?array $settings = null;

	#[TRecordColumn(cast: CastCsv::class)]
	public ?array $tags = null;

	public ?string $note = null;
}

/** A version 1 record of the same table: untyped properties, no casts. */
class CastLegacyUser extends CastRecord
{
	public const TABLE = 'cast_user';

	public $id;
	public $name;
	public $status;
	public $level;
	public $created;
	public $born;
	public $seen;
	public $settings;
	public $tags;
	public $note;
}

#[TRecordTable('cast_user')]
class CastBadCastUser extends CastRecord
{
	public $id;

	#[TRecordColumn(cast: \stdClass::class)]
	public $name;
}

/**
 * Covers the column casts and the change tracking of a record over an in-memory
 * SQLite database.
 */
class CastAndChangeTrackingTest extends \PHPUnit\Framework\TestCase
{
	/** @var string[] the SQL of the commands created since the last reset */
	private array $sql = [];
	private $handler;

	protected function setUp(): void
	{
		CastRecord::resetDatabase();
		$this->sql = [];
		$this->handler = function ($sender, $param) {
			$this->sql[] = $param->getCommand()->getText();
		};
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
		CastRecord::closeDatabase();
	}

	/** @return array the row as the database holds it */
	private function row(int $id): array
	{
		$statement = CastRecord::connection()->getPdoInstance()->query('SELECT * FROM cast_user WHERE id = ' . $id);
		return $statement->fetch(\PDO::FETCH_ASSOC);
	}

	/** @return string[] the UPDATE statements run since the last reset */
	private function updates(): array
	{
		return array_values(array_filter($this->sql, fn ($sql) => str_starts_with($sql, 'UPDATE')));
	}

	// ----- cast classes -----

	public function testEnumCast_convertsBothWays()
	{
		$cast = new TEnumCast(CastStatus::class);
		$this->assertSame(CastStatus::class, $cast->getEnumClass());
		$this->assertSame(CastStatus::Banned, $cast->fromDatabase('banned'));
		$this->assertSame(CastStatus::Banned, $cast->fromDatabase(CastStatus::Banned));
		$this->assertSame('banned', $cast->toDatabase(CastStatus::Banned));
		$this->assertSame('raw', $cast->toDatabase('raw'));

		$int = new TEnumCast(CastLevel::class);
		$this->assertSame(CastLevel::High, $int->fromDatabase(2));
		$this->assertSame(CastLevel::High, $int->fromDatabase('2'));
		$this->assertSame(2, $int->toDatabase(CastLevel::High));
	}

	public static function invalidEnumValues(): array
	{
		return [[CastStatus::class, 'nope'], [CastStatus::class, 1.5], [CastLevel::class, '2x'], [CastLevel::class, 9], [CastLevel::class, []]];
	}

	/** @dataProvider invalidEnumValues */
	public function testEnumCast_invalidValueThrows(string $enum, mixed $value)
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessage('is not a backing value of enum');
		(new TEnumCast($enum))->fromDatabase($value);
	}

	public function testEnumCast_needsABackedEnum()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessage('TEnumCast needs a backed enum class');
		new TEnumCast(CastPlain::class);
	}

	public function testDateTimeCast_convertsBothWays()
	{
		$cast = new TDateTimeCast();
		$this->assertSame(DateTimeImmutable::class, $cast->getDateTimeClass());
		$this->assertSame('Y-m-d H:i:s', $cast->getFormat());

		$date = $cast->fromDatabase('2024-03-05 10:20:30');
		$this->assertInstanceOf(DateTimeImmutable::class, $date);
		$this->assertSame('2024-03-05 10:20:30', $cast->toDatabase($date));
		$this->assertSame($date, $cast->fromDatabase($date));
		$this->assertSame('2024-03-05 10:20:30', $cast->fromDatabase('2024-03-05T10:20:30.250')->format('Y-m-d H:i:s'));
		$this->assertSame(86400, $cast->fromDatabase(86400)->getTimestamp());
		$this->assertSame('text', $cast->toDatabase('text'));

		$mutable = new TDateTimeCast(DateTime::class, TDateTimeCast::FORMAT_DATE);
		$this->assertInstanceOf(DateTime::class, $mutable->fromDatabase('2024-03-05'));
		$this->assertInstanceOf(DateTime::class, $mutable->fromDatabase($date));
		$this->assertSame('2024-03-05', $mutable->toDatabase($date));

		$this->assertSame(DateTimeImmutable::class, (new TDateTimeCast(DateTimeInterface::class))->getDateTimeClass());
	}

	public static function invalidDateTimeValues(): array
	{
		return [['not a date'], [''], [1.5], [[]]];
	}

	/** @dataProvider invalidDateTimeValues */
	public function testDateTimeCast_invalidValueThrows(mixed $value)
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessage('cannot be read as a');
		(new TDateTimeCast())->fromDatabase($value);
	}

	public function testDateTimeCast_needsADateTimeClass()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessage('TDateTimeCast needs a date-time class');
		new TDateTimeCast(\stdClass::class);
	}

	public function testJsonCast_convertsBothWays()
	{
		$cast = new TJsonCast();
		$this->assertTrue($cast->getAssociative());
		$this->assertSame(['a' => 1, 'b' => [true, null]], $cast->fromDatabase('{"a":1,"b":[true,null]}'));
		$this->assertSame(['kept'], $cast->fromDatabase(['kept']));
		$this->assertSame('{"a":"x/y","b":1.0,"c":"é"}', $cast->toDatabase(['a' => 'x/y', 'b' => 1.0, 'c' => 'é']));
		$this->assertSame('"text"', $cast->toDatabase('text'));

		$object = (new TJsonCast(associative: false))->fromDatabase('{"a":1}');
		$this->assertInstanceOf(\stdClass::class, $object);
		$this->assertSame(1, $object->a);
		$this->assertSame(0, (new TJsonCast(encodeFlags: 0))->getEncodeFlags());
	}

	public function testJsonCast_invalidTextThrows()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessage('Invalid JSON value');
		(new TJsonCast())->fromDatabase('{not json');
	}

	public function testJsonCast_unencodableValueThrows()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessage('Invalid JSON value');
		(new TJsonCast())->toDatabase(NAN);
	}

	// ----- definition -----

	public function testDefinition_selectsCastsFromTypesAndAttributes()
	{
		$casts = CastUser::getRecordDefinition()->getCasts();

		$this->assertSame(['status', 'level', 'created', 'birthday', 'seen', 'settings', 'tags'], array_keys($casts));
		$this->assertSame(CastStatus::class, $casts['status']->getEnumClass());
		$this->assertSame(CastLevel::class, $casts['level']->getEnumClass());
		$this->assertSame('Y-m-d H:i:s', $casts['created']->getFormat());
		$this->assertSame('Y-m-d', $casts['birthday']->getFormat());
		$this->assertSame(DateTime::class, $casts['seen']->getDateTimeClass());
		$this->assertInstanceOf(TJsonCast::class, $casts['settings']);
		$this->assertInstanceOf(CastCsv::class, $casts['tags']);
		$this->assertSame('birthday', CastUser::getRecordDefinition()->getColumnMapping()['born']);
		$this->assertSame([], CastLegacyUser::getRecordDefinition()->getCasts());
	}

	public function testDefinition_castClassMustImplementTheInterface()
	{
		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessage('must be a class that implements');
		new CastBadCastUser();
	}

	// ----- casts on a record -----

	public function testFind_convertsColumnValuesToPropertyValues()
	{
		$user = CastUser::finder()->findByPk(1);

		$this->assertSame(CastStatus::Banned, $user->status);
		$this->assertSame(CastLevel::High, $user->level);
		$this->assertSame('2024-03-05 10:20:30', $user->created->format('Y-m-d H:i:s'));
		$this->assertSame('1990-12-31', $user->birthday->format('Y-m-d'));
		$this->assertNull($user->seen);
		$this->assertSame(['theme' => 'dark', 'n' => [1, 2]], $user->settings);
		$this->assertSame(['a', 'b'], $user->tags);

		$empty = CastUser::finder()->findByPk(2);
		$this->assertSame(CastStatus::Active, $empty->status);
		$this->assertNull($empty->level);
		$this->assertNull($empty->created);
		$this->assertNull($empty->settings);
	}

	public function testColumnValue_isTheDatabaseValue()
	{
		$user = CastUser::finder()->findByPk(1);

		$this->assertSame('banned', $user->getColumnValue('status'));
		$this->assertSame(2, $user->getColumnValue('level'));
		$this->assertSame('1990-12-31', $user->getColumnValue('born'));
		$this->assertSame('{"theme":"dark","n":[1,2]}', $user->getColumnValue('settings'));
		$this->assertSame('a,b', $user->toArray()['tags']);
		$this->assertSame('{"id":1,"name":"ann","status":"banned"', substr($user->toJSON(), 0, 38));

		$user->setColumnValue('status', 'active');
		$user->setColumnValue('born', '2000-01-02');
		$this->assertSame(CastStatus::Active, $user->status);
		$this->assertSame('2000-01-02', $user->birthday->format('Y-m-d'));
	}

	public function testSave_writesDatabaseValues()
	{
		$user = new CastUser([
			'name' => 'cat',
			'status' => 'banned',
			'level' => CastLevel::Low,
			'created' => '2025-01-02 03:04:05',
			'settings' => ['a' => 1],
		]);
		$user->birthday = new DateTimeImmutable('2001-02-03 23:59:59');
		$user->seen = new DateTime('2025-06-07 08:09:10');
		$user->tags = ['x', 'y'];
		$this->assertSame(CastStatus::Banned, $user->status);
		$this->assertInstanceOf(DateTimeImmutable::class, $user->created);
		$this->assertTrue($user->save());

		$this->assertSame(
			['id' => 3, 'name' => 'cat', 'status' => 'banned', 'level' => 1, 'created' => '2025-01-02 03:04:05', 'born' => '2001-02-03', 'seen' => '2025-06-07 08:09:10', 'settings' => '{"a":1}', 'tags' => 'x,y', 'note' => 'none'],
			$this->row(3)
		);
	}

	public function testFind_invalidEnumValueThrows()
	{
		CastRecord::connection()->getPdoInstance()->exec("UPDATE cast_user SET status = 'gone' WHERE id = 1");

		$this->expectException(TActiveRecordException::class);
		$this->expectExceptionMessage("'gone' is not a backing value of enum");
		CastUser::finder()->findByPk(1);
	}

	public function testViewData_holdsPropertyValuesAndTakesFormValues()
	{
		$user = CastUser::finder()->findByPk(1);
		$this->assertSame(CastStatus::Banned, $user->getViewData()['status']);

		$user->setViewData(['status' => 'active', 'level' => '1', 'created' => '2026-01-01 00:00:00']);
		$this->assertSame(CastStatus::Active, $user->status);
		$this->assertSame(CastLevel::Low, $user->level);
		$this->assertSame('2026', $user->created->format('Y'));
	}

	public function testSerialize_keepsCastValuesAndSnapshot()
	{
		$copy = unserialize(serialize(CastUser::finder()->findByPk(1)));

		$this->assertSame(CastStatus::Banned, $copy->status);
		$this->assertSame('1990-12-31', $copy->birthday->format('Y-m-d'));
		$this->assertFalse($copy->getIsModified());
	}

	// ----- change tracking -----

	public function testLoadedRecord_isNotModified()
	{
		$user = CastUser::finder()->findByPk(1);

		$this->assertFalse($user->getIsModified());
		$this->assertSame([], $user->getModifiedPropertyNames());
		$this->assertFalse($user->getIsColumnModified('status'));
		$this->assertSame('banned', $user->getOriginalColumnValue('status'));
		$this->assertSame('1990-12-31', $user->getOriginalColumnValue('born'));
		$this->assertSame('1990-12-31', $user->getRecordSnapshot()['birthday']);
		$this->assertCount(2, CastUser::finder()->findAll());
		$this->assertFalse(CastUser::finder()->find('id = ?', 2)->getIsModified());
	}

	public function testNewRecord_isModifiedUntilSaved()
	{
		$user = new CastUser(['name' => 'new']);
		$this->assertTrue($user->getIsModified());
		$this->assertNull($user->getRecordSnapshot());
		$this->assertTrue($user->getIsColumnModified('name'));
		$this->assertNull($user->getOriginalColumnValue('name'));

		$this->assertTrue($user->save());
		$this->assertFalse($user->getIsModified());
		$this->assertSame('new', $user->getOriginalColumnValue('name'));
	}

	public function testSave_updatesTheModifiedColumnsOnly()
	{
		$user = CastUser::finder()->findByPk(1);
		$user->status = CastStatus::Active;
		$user->name = 'anna';

		$this->assertSame(['name', 'status'], $user->getModifiedPropertyNames());
		$this->assertTrue($user->getIsColumnModified('status'));
		$this->assertFalse($user->getIsColumnModified('born'));
		$this->assertTrue($user->save());

		$this->assertSame(['UPDATE "cast_user" SET "name" = :name, "status" = :status WHERE "id" = :id'], $this->updates());
		$this->assertFalse($user->getIsModified());
		$this->assertSame('active', $user->getOriginalColumnValue('status'));
		$this->assertSame('active', $this->row(1)['status']);
	}

	public function testSave_withoutAChangeRunsNoStatement()
	{
		$user = CastUser::finder()->findByPk(1);
		$this->sql = [];

		$this->assertTrue($user->save());
		$user->status = CastStatus::Banned;
		$user->created = new DateTimeImmutable('2024-03-05 10:20:30');
		$user->settings = ['theme' => 'dark', 'n' => [1, 2]];
		$this->assertTrue($user->save());

		$this->assertSame([], $this->sql);
	}

	public function testSave_writesValuesChangedInPlace()
	{
		$user = CastUser::finder()->findByPk(1);
		$user->settings['theme'] = 'light';
		$user->seen = new DateTime('2025-01-01 00:00:00');
		$this->assertTrue($user->save());
		$user->seen->modify('+1 day');

		$this->assertSame(['seen'], $user->getModifiedPropertyNames());
		$this->assertTrue($user->save());
		$this->assertSame('2025-01-02 00:00:00', $this->row(1)['seen']);
		$this->assertSame('{"theme":"light","n":[1,2]}', $this->row(1)['settings']);
		$this->assertCount(2, $this->updates());
	}

	public function testSave_keepsColumnsAnotherRecordChanged()
	{
		$first = CastUser::finder()->findByPk(1);
		$second = CastUser::finder()->findByPk(1);

		$first->name = 'first writer';
		$second->note = 'second writer';
		$this->assertTrue($first->save());
		$this->assertTrue($second->save());

		$this->assertSame('first writer', $this->row(1)['name']);
		$this->assertSame('second writer', $this->row(1)['note']);
	}

	public function testInsert_leavesTheDatabaseDefaultOfAnUnassignedColumn()
	{
		$user = new CastUser(['name' => 'dee']);
		$this->assertTrue($user->save());
		$user->name = 'dee two';
		$this->assertTrue($user->save());

		$this->assertSame('none', $this->row(3)['note']);
	}

	public function testVersionOneRecord_updatesTheModifiedColumnsOnly()
	{
		$user = CastLegacyUser::finder()->findByPk(1);
		$this->assertSame('banned', $user->status);
		$user->note = 'changed';
		$this->assertTrue($user->save());

		$this->assertSame(['UPDATE "cast_user" SET "note" = :note WHERE "id" = :id'], $this->updates());
	}

	public function testRecordWithoutSnapshot_updatesEveryColumn()
	{
		$user = CastLegacyUser::finder()->findByPk(1);
		$user->setRecordSnapshot(null);
		$this->assertTrue($user->getIsModified());
		$this->assertTrue($user->save());

		$this->assertStringContainsString('"name" = :name, "status" = :status, "level" = :level', $this->updates()[0]);
		$this->assertFalse($user->getIsModified());
	}

	public function testAcceptRecordChanges_takesTheCurrentValuesAsTheRow()
	{
		$user = CastUser::finder()->findByPk(1);
		$user->name = 'kept in memory';
		$user->acceptRecordChanges();

		$this->assertFalse($user->getIsModified());
		$this->assertTrue($user->save());
		$this->assertSame('ann', $this->row(1)['name']);
	}

	public function testUpsert_clearsTheSnapshot()
	{
		$user = CastUser::finder()->findByPk(1);
		$user->note = 'upserted';
		$this->assertNotFalse($user->upsert());

		$this->assertNull($user->getRecordSnapshot());
		$this->assertSame('upserted', $this->row(1)['note']);
	}
}
