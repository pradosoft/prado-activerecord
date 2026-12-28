<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Attributes;

use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Attributes\TRecordVersion;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordConfigurationException;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordStaleException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;

abstract class LockRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE lock_article (
			id integer PRIMARY KEY AUTOINCREMENT,
			title varchar(30) NOT NULL,
			body varchar(50),
			version integer,
			rev integer
		);
		INSERT INTO lock_article VALUES (1, 'first', 'one', 3, 7);
		INSERT INTO lock_article VALUES (2, 'second', 'two', NULL, NULL);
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

#[TRecordTable('lock_article')]
class LockArticle extends LockRecord
{
	public ?int $id = null;
	public ?string $title = null;
	public ?string $body = null;

	#[TRecordVersion]
	public ?int $version = null;
}

/** The version property maps to a column of another name. */
#[TRecordTable('lock_article')]
class LockMappedArticle extends LockRecord
{
	public ?int $id = null;
	public ?string $title = null;

	#[TRecordVersion]
	#[TRecordColumn('rev')]
	public ?int $revision = null;
}

/** A version 1 style class: TABLE constant, untyped properties. */
class LockLegacyArticle extends LockRecord
{
	public const TABLE = 'lock_article';
	public $id;
	public $title;
	#[TRecordVersion]
	public $version;
}

/** No version property: the table's version column is an ordinary column. */
#[TRecordTable('lock_article')]
class LockPlainArticle extends LockRecord
{
	public ?int $id = null;
	public ?string $title = null;
	public ?int $version = null;
}

#[TRecordTable('lock_article')]
class LockTwoVersions extends LockRecord
{
	public ?int $id = null;
	#[TRecordVersion]
	public ?int $version = null;
	#[TRecordVersion]
	public ?int $rev = null;
}

/**
 * Optimistic locking with {@see TRecordVersion}: the version an insert writes, the
 * version condition and increment of an update, the version condition of a delete,
 * and the exception when another writer changed or deleted the row.
 */
class OptimisticLockingTest extends \PHPUnit\Framework\TestCase
{
	private array $sql = [];
	private $handler;

	protected function setUp(): void
	{
		LockRecord::resetDatabase();
		$this->sql = [];
		$this->handler = function ($sender, $param) {
			$this->sql[] = $param->getCommand()->getText();
		};
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
	}

	protected function tearDown(): void
	{
		TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
		LockRecord::closeDatabase();
	}

	private function row(int $id): array|false
	{
		return LockRecord::connection()->getPdoInstance()->query('SELECT * FROM lock_article WHERE id = ' . $id)->fetch(\PDO::FETCH_ASSOC);
	}

	public function testDefinition_namesTheVersionProperty()
	{
		$this->assertSame('version', LockArticle::getRecordDefinition()->getVersionProperty());
		$this->assertSame('revision', LockMappedArticle::getRecordDefinition()->getVersionProperty());
		$this->assertNull(LockPlainArticle::getRecordDefinition()->getVersionProperty());
	}

	public function testDefinition_rejectsTwoVersionProperties()
	{
		$this->expectException(TActiveRecordConfigurationException::class);
		$this->expectExceptionMessage("declares TRecordVersion on 'version' and 'rev'");
		LockTwoVersions::getRecordDefinition();
	}

	public function testInsert_writesVersionOne()
	{
		$article = new LockArticle(['title' => 'new']);
		$this->assertTrue($article->save());

		$this->assertSame(1, $article->version);
		$this->assertEquals(1, $this->row($article->id)['version']);
		$this->assertFalse($article->getIsModified());
	}

	public function testInsert_keepsAGivenVersion()
	{
		$article = new LockArticle(['title' => 'new', 'version' => 10]);
		$article->save();
		$this->assertEquals(10, $this->row($article->id)['version']);
	}

	public function testUpdate_matchesAndIncrementsTheVersion()
	{
		$article = LockArticle::finder()->findByPk(1);
		$article->title = 'changed';
		$this->sql = [];
		$this->assertTrue((bool) $article->save());

		$this->assertCount(1, $this->sql);
		$this->assertStringContainsString('"version" = ?', $this->sql[0]);
		$this->assertSame(4, $article->version);
		$this->assertSame(['id' => 1, 'title' => 'changed', 'body' => 'one', 'version' => 4, 'rev' => 7], array_map(fn ($v) => is_numeric($v) ? (int) $v : $v, $this->row(1)));
		$this->assertFalse($article->getIsModified());

		// The saved record holds the new version, so its next save succeeds.
		$article->body = 'again';
		$article->save();
		$this->assertEquals(5, $this->row(1)['version']);
	}

	public function testUpdate_withoutAChangeRunsNoStatementAndKeepsTheVersion()
	{
		$article = LockArticle::finder()->findByPk(1);
		$this->sql = [];
		$this->assertTrue($article->save());
		$this->assertSame([], $this->sql);
		$this->assertSame(3, $article->version);
	}

	public function testUpdate_ignoresAVersionTheApplicationAssigned()
	{
		$article = LockArticle::finder()->findByPk(1);
		$article->version = 99;
		$this->sql = [];
		$article->save();
		$this->assertSame([], $this->sql);

		$article->title = 'changed';
		$article->save();
		$this->assertSame(4, $article->version);
		$this->assertEquals(4, $this->row(1)['version']);
	}

	public function testUpdate_ofARowAnotherWriterChangedThrows()
	{
		$mine = LockArticle::finder()->findByPk(1);
		$theirs = LockArticle::finder()->findByPk(1);
		$theirs->body = 'theirs';
		$theirs->save();

		$mine->title = 'mine';
		try {
			$mine->save();
			$this->fail('A stale record is not saved');
		} catch (TActiveRecordStaleException $e) {
			$this->assertStringContainsString('LockArticle', $e->getMessage());
			$this->assertStringContainsString('version 3', $e->getMessage());
		}
		$row = $this->row(1);
		$this->assertSame('first', $row['title']);
		$this->assertSame('theirs', $row['body']);
		$this->assertEquals(4, $row['version']);
		// The record keeps its values and its changes.
		$this->assertSame('mine', $mine->title);
		$this->assertSame(3, $mine->version);
		$this->assertSame(['title'], $mine->getModifiedPropertyNames());
	}

	public function testUpdate_ofADeletedRowThrows()
	{
		$article = LockArticle::finder()->findByPk(1);
		LockArticle::finder()->deleteByPk(1);
		$article->title = 'late';
		$this->expectException(TActiveRecordStaleException::class);
		$article->save();
	}

	public function testUpdate_ofARowWithoutAVersionMatchesNullAndWritesOne()
	{
		$article = LockArticle::finder()->findByPk(2);
		$this->assertNull($article->version);
		$article->title = 'changed';
		$this->sql = [];
		$article->save();

		$this->assertStringContainsString('"version" IS NULL', $this->sql[0]);
		$this->assertSame(1, $article->version);
		$this->assertEquals(1, $this->row(2)['version']);
	}

	public function testUpdate_withAChangedPrimaryKeyMatchesTheLoadedKeyAndVersion()
	{
		$article = LockArticle::finder()->findByPk(1);
		$article->id = 50;
		$article->save();

		$this->assertFalse($this->row(1));
		$this->assertEquals(4, $this->row(50)['version']);
	}

	public function testDelete_matchesTheVersion()
	{
		$article = LockArticle::finder()->findByPk(1);
		$this->sql = [];
		$this->assertTrue($article->delete());
		$this->assertStringContainsString('"version" = ?', $this->sql[0]);
		$this->assertFalse($this->row(1));
	}

	public function testDelete_ofARowAnotherWriterChangedThrows()
	{
		$mine = LockArticle::finder()->findByPk(1);
		$theirs = LockArticle::finder()->findByPk(1);
		$theirs->body = 'theirs';
		$theirs->save();

		try {
			$mine->delete();
			$this->fail('A stale record is not deleted');
		} catch (TActiveRecordStaleException $e) {
			$this->assertStringContainsString('version 3', $e->getMessage());
		}
		$this->assertNotFalse($this->row(1));
		$this->assertSame(TActiveRecord::STATE_LOADED, \Prado\Test\Unit\PradoUnit::getProp($mine, '_recordState'));
	}

	public function testVersionProperty_mapsToAColumnOfAnotherName()
	{
		$article = LockMappedArticle::finder()->findByPk(1);
		$this->assertSame(7, $article->revision);
		$article->title = 'changed';
		$this->sql = [];
		$article->save();

		$this->assertStringContainsString('"rev" = ?', $this->sql[0]);
		$this->assertSame(8, $article->revision);
		$row = $this->row(1);
		$this->assertEquals(8, $row['rev']);
		$this->assertEquals(3, $row['version']);
	}

	public function testVersionProperty_worksOnAVersionOneStyleClass()
	{
		$mine = LockLegacyArticle::finder()->findByPk(1);
		$theirs = LockLegacyArticle::finder()->findByPk(1);
		$theirs->title = 'theirs';
		$theirs->save();
		$this->assertEquals(4, $this->row(1)['version']);

		$mine->title = 'mine';
		$this->expectException(TActiveRecordStaleException::class);
		$mine->save();
	}

	public function testClassWithoutVersionProperty_writesTheColumnAsData()
	{
		$mine = LockPlainArticle::finder()->findByPk(1);
		$theirs = LockPlainArticle::finder()->findByPk(1);
		$theirs->title = 'theirs';
		$theirs->save();
		$mine->version = 20;
		$mine->save();

		$row = $this->row(1);
		$this->assertSame('theirs', $row['title']);
		$this->assertEquals(20, $row['version']);
	}

	public function testRecordWithoutSnapshot_matchesItsCurrentVersion()
	{
		$article = LockArticle::finder()->findByPk(1);
		$article->setRecordSnapshot(null);
		$article->title = 'changed';
		$article->save();
		$this->assertEquals(4, $this->row(1)['version']);

		$stale = LockArticle::finder()->findByPk(1);
		$stale->setRecordSnapshot(null);
		$stale->version = 2;
		$this->expectException(TActiveRecordStaleException::class);
		$stale->save();
	}
}
