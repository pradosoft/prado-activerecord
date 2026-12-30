<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TRecordCreatedBy;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Attributes\TRecordUpdatedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordUpdatedBy;
use Prado\Data\ActiveRecord\Attributes\TRecordUuid;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordConfigurationException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordDefinition;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;

#[TRecordTable('gv_doc')]
class GvDoc extends TActiveRecord
{
	public static ?TDbConnection $conn = null;

	#[TRecordUuid]
	public ?string $id = null;

	#[TRecordUuid(version: 7)]
	public ?string $public_id = null;

	public ?string $title = null;

	#[TRecordCreatedBy]
	public ?string $created_by = null;

	#[TRecordUpdatedBy]
	public ?string $updated_by = null;

	#[TRecordUpdatedAt]
	public ?int $updated_at = null;

	public function getDbConnection()
	{
		return self::$conn;
	}
}

#[TRecordTable('gv_note')]
class GvNote extends TActiveRecord
{
	public ?int $id = null;
	public ?string $body = null;

	#[TRecordCreatedBy]
	public ?int $author = null;

	#[TRecordUpdatedBy]
	public ?int $editor = null;

	public function getDbConnection()
	{
		return GvDoc::$conn;
	}

	public function createRecordUuid(string $property): string
	{
		return 'unused';
	}
}

#[TRecordTable('gv_note')]
class GvOwnUser extends TActiveRecord
{
	public ?int $id = null;
	public ?string $body = null;

	#[TRecordCreatedBy]
	public ?int $author = null;

	public function getDbConnection()
	{
		return GvDoc::$conn;
	}

	public function getRecordUserId(): mixed
	{
		return 99;
	}
}

#[TRecordTable('gv_doc')]
class GvFixedUuid extends TActiveRecord
{
	#[TRecordUuid]
	public ?string $id = null;
	public ?string $title = null;

	public function getDbConnection()
	{
		return GvDoc::$conn;
	}

	public function createRecordUuid(string $property): string
	{
		return 'fixed-' . $property;
	}
}

class GvUser implements \Prado\Security\IUser
{
	private bool $guest = true;

	public function getName()
	{
		return 'joe';
	}

	public function setName($value)
	{
	}

	public function getIsGuest()
	{
		return $this->guest;
	}

	public function setIsGuest($value)
	{
		$this->guest = $value;
	}

	public function getRoles()
	{
		return [];
	}

	public function setRoles($value)
	{
	}

	public function isInRole($role)
	{
		return false;
	}

	public function saveToString()
	{
		return '';
	}

	public function loadFromString($string)
	{
		return $this;
	}
}

class GvBadVersion extends TActiveRecord
{
	public const TABLE = 'gv_doc';

	#[TRecordUuid(version: 5)]
	public ?string $id = null;
}

class GvTwoAuthors extends TActiveRecord
{
	public const TABLE = 'gv_note';

	#[TRecordCreatedBy]
	public ?int $author = null;

	#[TRecordCreatedBy]
	public ?int $editor = null;
}

/**
 * Covers the values a record generates before a write: UUIDs and the identity of the current user.
 */
class TActiveRecordGeneratedValueTest extends TestCase
{
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-%d[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

	private mixed $user = 'ann';

	protected function setUp(): void
	{
		GvDoc::$conn = new TDbConnection('sqlite::memory:');
		GvDoc::$conn->setActive(true);
		GvDoc::$conn->getPdoInstance()->exec(<<<'SQL'
			CREATE TABLE gv_doc (id varchar(36) PRIMARY KEY, public_id varchar(36), title varchar(20), created_by varchar(20), updated_by varchar(20), updated_at integer);
			CREATE TABLE gv_note (id integer PRIMARY KEY AUTOINCREMENT, body varchar(20), author integer, editor integer);
			SQL);
		$this->user = 'ann';
		TActiveRecordManager::getInstance()->setUserIdProvider(fn () => $this->user);
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->setUserIdProvider(null);
		GvDoc::$conn->setActive(false);
		GvDoc::$conn = null;
	}

	private function row(string $sql): array
	{
		return GvDoc::$conn->createCommand($sql)->queryRow();
	}

	// ----- UUID -----

	public function testGenerateUuid_versionFourAndSeven()
	{
		$four = TActiveRecord::generateUuid();
		$seven = TActiveRecord::generateUuid(7);

		$this->assertMatchesRegularExpression(sprintf(self::UUID, 4), $four);
		$this->assertMatchesRegularExpression(sprintf(self::UUID, 4), TActiveRecord::generateUuid(4));
		$this->assertMatchesRegularExpression(sprintf(self::UUID, 7), $seven);
		$this->assertNotSame($four, TActiveRecord::generateUuid());
		$this->assertSame(36, strlen($seven));

		$milliseconds = hexdec(substr(str_replace('-', '', $seven), 0, 12));
		$this->assertEqualsWithDelta(microtime(true) * 1000, $milliseconds, 2000, 'The first 48 bits are the time in milliseconds.');
		$values = [];
		for ($i = 0; $i < 200; $i++) {
			$values[TActiveRecord::generateUuid($i % 2 === 0 ? 4 : 7)] = true;
		}
		$this->assertCount(200, $values);
	}

	public function testGenerateUuid_everyOtherBitIsRandom()
	{
		foreach ([4, 7] as $version) {
			$afterVersion = [];
			$variant = [];
			$afterVariant = [];
			for ($i = 0; $i < 600; $i++) {
				$uuid = TActiveRecord::generateUuid($version);
				$afterVersion[$uuid[15]] = true;
				$variant[$uuid[19]] = true;
				$afterVariant[$uuid[20]] = true;
			}
			ksort($variant);
			$this->assertCount(16, $afterVersion, 'The digit after the version takes every value.');
			$this->assertSame(['8', '9', 'a', 'b'], array_map('strval', array_keys($variant)));
			$this->assertCount(16, $afterVariant, 'The digit after the variant takes every value.');
		}
	}

	public function testGenerateUuid_versionSevenSortsByTime()
	{
		$first = TActiveRecord::generateUuid(7);
		usleep(3000);
		$second = TActiveRecord::generateUuid(7);

		$this->assertLessThan(0, strcmp(substr($first, 0, 13), substr($second, 0, 13)));
	}

	public function testInsert_setsTheUuidPropertiesThatAreNull()
	{
		$doc = new GvDoc(['title' => 'one']);
		$this->assertTrue($doc->save());

		$this->assertMatchesRegularExpression(sprintf(self::UUID, 4), $doc->id);
		$this->assertMatchesRegularExpression(sprintf(self::UUID, 7), $doc->public_id);
		$this->assertSame($doc->id, $this->row('SELECT id FROM gv_doc')['id']);
		$this->assertSame('one', GvDoc::finder()->findByPk($doc->id)->title);

		$id = $doc->id;
		$doc->title = 'two';
		$this->assertTrue($doc->save());
		$this->assertSame($id, $doc->id, 'An update keeps the value.');

		$given = new GvDoc(['id' => 'mine', 'title' => 'three']);
		$given->save();
		$this->assertSame('mine', $given->id);
		$this->assertMatchesRegularExpression(sprintf(self::UUID, 7), $given->public_id);
	}

	public function testInsert_recordClassCanMakeItsOwnUuid()
	{
		$doc = new GvFixedUuid(['title' => 'x']);
		$doc->save();

		$this->assertSame('fixed-id', $doc->id);
		$this->assertSame(['id' => 4, 'public_id' => 7], TActiveRecordDefinition::of(GvDoc::class)->getUuidProperties());
	}

	public function testInsertOrIgnoreAndUpsert_setTheUuid()
	{
		$doc = new GvDoc(['title' => 'ignored']);
		$doc->insertOrIgnore();
		$this->assertMatchesRegularExpression(sprintf(self::UUID, 4), $doc->id);

		$other = new GvDoc(['title' => 'upserted']);
		$other->upsert(null, ['id']);
		$this->assertMatchesRegularExpression(sprintf(self::UUID, 4), $other->id);
		$this->assertEquals(2, GvDoc::$conn->createCommand('SELECT COUNT(*) FROM gv_doc')->queryScalar());
	}

	public function testQueryInsert_givesEachRowItsOwnUuid()
	{
		$this->assertSame(3, GvDoc::query()->insert([['title' => 'a'], ['title' => 'b'], ['title' => 'c']]));

		$rows = GvDoc::$conn->createCommand('SELECT id, public_id, created_by, updated_by FROM gv_doc ORDER BY title')->queryAll();
		$this->assertCount(3, array_unique(array_column($rows, 'id')));
		$this->assertCount(3, array_unique(array_column($rows, 'public_id')));
		foreach ($rows as $row) {
			$this->assertMatchesRegularExpression(sprintf(self::UUID, 4), $row['id']);
			$this->assertMatchesRegularExpression(sprintf(self::UUID, 7), $row['public_id']);
			$this->assertSame('ann', $row['created_by']);
			$this->assertSame('ann', $row['updated_by']);
		}

		GvDoc::query()->insert([['id' => 'given', 'title' => 'd', 'created_by' => 'zed']]);
		$row = $this->row("SELECT * FROM gv_doc WHERE id = 'given'");
		$this->assertSame('zed', $row['created_by']);
		$this->assertSame('ann', $row['updated_by']);
		$this->assertMatchesRegularExpression(sprintf(self::UUID, 7), $row['public_id']);
	}

	public function testQueryInsert_ofAClassWithoutUserPropertiesAndWithAGivenUuid()
	{
		$this->assertSame(1, GvFixedUuid::query()->insert([['title' => 'a']]));
		$this->assertSame('fixed-id', $this->row('SELECT id FROM gv_doc')['id']);

		$sql = [];
		$handler = function ($sender, $param) use (&$sql) {
			$sql[] = $param->getCommand()->getText();
		};
		$gateway = TActiveRecordManager::getInstance()->getRecordGateway();
		$gateway->OnCreateCommand[] = $handler;
		try {
			GvDoc::query()->insert([['id' => 'given', 'title' => 'b', 'created_by' => 'zed']]);
		} finally {
			$gateway->OnCreateCommand->remove($handler);
		}
		$this->assertCount(1, $sql);
		$columns = substr($sql[0], 0, (int) stripos($sql[0], 'VALUES'));
		$this->assertSame(1, preg_match_all('/\bid\b/', $columns), 'A named UUID column is written once.');
		$this->assertSame(1, preg_match_all('/\bcreated_by\b/', $columns));
		$this->assertSame(1, preg_match_all('/\bpublic_id\b/', $columns));
	}

	public function testManager_fallsBackToTheApplicationUser()
	{
		$manager = TActiveRecordManager::getInstance();
		$manager->setUserIdProvider(null);
		$application = \Prado\Prado::getApplication();
		$previous = \Prado\Test\Unit\PradoUnit::getProp($application, '_user');
		$user = new GvUser();
		try {
			$application->setUser($user);
			$this->assertNull($manager->getCurrentUserId(), 'A guest is no user.');

			$user->setIsGuest(false);
			$this->assertSame('joe', $manager->getCurrentUserId());
			$doc = new GvDoc(['title' => 'one']);
			$doc->save();
			$this->assertSame('joe', $doc->created_by);

			$manager->setUserIdProvider(fn () => 'provider');
			$this->assertSame('provider', $manager->getCurrentUserId());
		} finally {
			\Prado\Test\Unit\PradoUnit::setProp($application, '_user', $previous);
		}
	}

	public function testInvalidVersion_throws()
	{
		try {
			new GvBadVersion();
			$this->fail('Version 5 is not generated.');
		} catch (TActiveRecordConfigurationException $e) {
			$this->assertSame('ar_uuid_version', $e->getErrorCode());
		}
	}

	// ----- current user -----

	public function testInsert_setsCreatedByAndUpdatedBy()
	{
		$doc = new GvDoc(['title' => 'one']);
		$doc->save();

		$this->assertSame('ann', $doc->created_by);
		$this->assertSame('ann', $doc->updated_by);
		$this->assertSame('created_by', TActiveRecordDefinition::of(GvDoc::class)->getCreatedByProperty());
		$this->assertSame('updated_by', TActiveRecordDefinition::of(GvDoc::class)->getUpdatedByProperty());
		$this->assertNull(TActiveRecordDefinition::of(GvFixedUuid::class)->getCreatedByProperty());

		$given = new GvDoc(['title' => 'two', 'created_by' => 'zed', 'updated_by' => 'yan']);
		$given->save();
		$this->assertSame(['created_by' => 'zed', 'updated_by' => 'yan'], $this->row("SELECT created_by, updated_by FROM gv_doc WHERE title = 'two'"));
	}

	public function testUpdate_setsUpdatedByWhenAnotherColumnIsModified()
	{
		$doc = new GvDoc(['title' => 'one']);
		$doc->save();
		$this->user = 'ben';

		$this->assertTrue($doc->save());
		$this->assertSame('ann', $doc->updated_by, 'A save that writes nothing keeps the user.');

		$doc->title = 'two';
		$doc->save();
		$this->assertSame('ben', $doc->updated_by);
		$this->assertSame('ann', $doc->created_by);
		$this->assertSame(['created_by' => 'ann', 'updated_by' => 'ben'], $this->row('SELECT created_by, updated_by FROM gv_doc'));

		$this->user = 'cat';
		$doc->title = 'three';
		$doc->updated_by = 'manual';
		$doc->save();
		$this->assertSame('manual', $this->row('SELECT updated_by FROM gv_doc')['updated_by']);

		$doc->updated_by = 'only';
		$doc->save();
		$this->assertSame('only', $this->row('SELECT updated_by FROM gv_doc')['updated_by']);
	}

	public function testUpdate_ofTheTimeAloneSetsNoUser()
	{
		$doc = new GvDoc(['title' => 'one']);
		$doc->save();
		$this->user = 'ben';
		$doc->updated_at = 5;
		$doc->save();

		$this->assertSame(['updated_by' => 'ann', 'updated_at' => 5], array_map(fn ($value) => is_numeric($value) ? (int) $value : $value, $this->row('SELECT updated_by, updated_at FROM gv_doc')));

		$doc->updated_by = 'cat';
		$doc->updated_at = 6;
		$doc->save();
		$this->assertSame('cat', $this->row('SELECT updated_by FROM gv_doc')['updated_by']);
	}

	public function testUpdate_ofARecordWithoutASnapshotSetsTheUser()
	{
		$doc = new GvDoc(['title' => 'one']);
		$doc->save();
		$this->user = 'ben';
		$doc->setRecordSnapshot(null);
		$doc->save();

		$this->assertSame('ben', $doc->updated_by);
	}

	public function testWithoutAUser_thePropertiesKeepTheirValues()
	{
		$this->user = null;
		$doc = new GvDoc(['title' => 'one']);
		$doc->save();
		$this->assertNull($doc->created_by);
		$this->assertNull($doc->updated_by);

		$this->user = 'ann';
		$doc->title = 'two';
		$doc->save();
		$this->user = null;
		$doc->title = 'three';
		$doc->save();
		$this->assertSame('ann', $doc->updated_by);

		GvDoc::query()->insert([['title' => 'q']]);
		$this->assertNull($this->row("SELECT created_by FROM gv_doc WHERE title = 'q'")['created_by']);
		$this->assertSame(1, GvDoc::query()->where('title', 'q')->update(['title' => 'r']));
		$this->assertNull($this->row("SELECT updated_by FROM gv_doc WHERE title = 'r'")['updated_by']);
	}

	public function testIdentity_isConvertedToTheDeclaredType()
	{
		$this->user = '42';
		$note = new GvNote(['body' => 'x']);
		$note->save();

		$this->assertSame(42, $note->author);
		$this->assertSame(42, $note->editor);
	}

	public function testRecordClass_canNameTheUserItself()
	{
		$note = new GvOwnUser(['body' => 'x']);
		$note->save();

		$this->assertSame(99, $note->author);
	}

	public function testQueryUpdate_setsUpdatedBy()
	{
		GvDoc::query()->insert([['title' => 'a'], ['title' => 'b']]);
		$this->user = 'ben';

		GvDoc::query()->where('title', 'a')->update(['title' => 'a2']);
		$this->assertSame('ben', $this->row("SELECT updated_by FROM gv_doc WHERE title = 'a2'")['updated_by']);
		$this->assertSame('ann', $this->row("SELECT updated_by FROM gv_doc WHERE title = 'b'")['updated_by']);

		GvDoc::query()->where('title', 'b')->update(['title' => 'b2', 'updated_by' => 'manual']);
		$this->assertSame('manual', $this->row("SELECT updated_by FROM gv_doc WHERE title = 'b2'")['updated_by']);
	}

	public function testManager_currentUserId()
	{
		$manager = TActiveRecordManager::getInstance();
		$this->assertSame('ann', $manager->getCurrentUserId());
		$this->assertIsCallable($manager->getUserIdProvider());

		$manager->setUserIdProvider(null);
		$this->assertNull($manager->getUserIdProvider());
		$this->assertNull($manager->getCurrentUserId(), 'The test application has no user.');
	}

	public function testTwoPropertiesWithTheSameAttribute_throw()
	{
		$this->expectException(TActiveRecordConfigurationException::class);
		new GvTwoAuthors();
	}
}
