<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use DateTime;
use DateTimeImmutable;
use Prado\Data\ActiveRecord\Attributes\TBelongsTo;
use Prado\Data\ActiveRecord\Attributes\THasMany;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordCreatedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Attributes\TRecordUpdatedAt;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordConfigurationException;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordCriteria;
use Prado\Data\ActiveRecord\TActiveRecordDeletedRows;
use Prado\Data\TDbConnection;
use PHPUnit\Framework\TestCase;

abstract class TsRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE ts_author (id integer PRIMARY KEY AUTOINCREMENT, name varchar(20) NOT NULL, deleted_at integer);
		CREATE TABLE ts_post (id integer PRIMARY KEY AUTOINCREMENT, author_id integer, title varchar(20) NOT NULL, hits integer, created_at datetime, updated_at datetime, deleted_at datetime);
		CREATE TABLE ts_tag (id integer PRIMARY KEY AUTOINCREMENT, name varchar(20) NOT NULL);
		CREATE TABLE ts_post_tag (post_id integer NOT NULL REFERENCES ts_post(id), tag_id integer NOT NULL REFERENCES ts_tag(id), PRIMARY KEY (post_id, tag_id));
		CREATE TABLE ts_plain (id integer PRIMARY KEY AUTOINCREMENT, name varchar(20), made varchar(19), changed varchar(19));
		INSERT INTO ts_author VALUES (1, 'ann', NULL);
		INSERT INTO ts_author VALUES (2, 'ben', 1600000000);
		INSERT INTO ts_post VALUES (1, 1, 'first', 1, '2020-01-01 00:00:00', '2020-01-01 00:00:00', NULL);
		INSERT INTO ts_post VALUES (2, 1, 'second', 2, '2020-01-02 00:00:00', '2020-01-02 00:00:00', '2021-01-01 00:00:00');
		INSERT INTO ts_post VALUES (3, 2, 'third', 3, '2020-01-03 00:00:00', '2020-01-03 00:00:00', NULL);
		INSERT INTO ts_tag VALUES (1, 'php');
		INSERT INTO ts_post_tag VALUES (1, 1);
		INSERT INTO ts_post_tag VALUES (2, 1);
		INSERT INTO ts_post_tag VALUES (3, 1);
		SQL;

	/** @var int the Unix time the records read as now. */
	public static int $now = 1700000000;

	protected static $conn;

	public static function resetDatabase(): void
	{
		self::closeDatabase();
		self::connection()->getPdoInstance()->exec(self::SCHEMA);
		self::$now = 1700000000;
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

#[TRecordTable('ts_author')]
class TsAuthor extends TsRecord
{
	public ?int $id = null;
	public ?string $name = null;

	#[TRecordDeletedAt]
	#[TRecordColumn('deleted_at')]
	public ?int $deleted = null;

	/** @var TsPost[] */
	#[THasMany(TsPost::class, 'author_id')]
	public array $posts;
}

#[TRecordTable('ts_post')]
class TsPost extends TsRecord
{
	public ?int $id = null;
	public ?int $author_id = null;
	public ?string $title = null;
	public ?int $hits = null;

	#[TRecordCreatedAt]
	#[TRecordColumn('created_at')]
	public ?DateTimeImmutable $created = null;

	#[TRecordUpdatedAt]
	#[TRecordColumn('updated_at')]
	public ?DateTime $updated = null;

	#[TRecordDeletedAt]
	#[TRecordColumn('deleted_at')]
	public ?DateTimeImmutable $deleted = null;

	#[TBelongsTo(TsAuthor::class, 'author_id')]
	public ?TsAuthor $author;

	/** @var string[] the events raised, in order. */
	public static array $events = [];

	public function onDelete($param)
	{
		self::$events[] = 'delete';
		parent::onDelete($param);
		if ($this->title === 'keep') {
			$param->setIsValid(false);
		}
	}

	public function onDeleted($param)
	{
		self::$events[] = 'deleted';
		parent::onDeleted($param);
	}

	public function onUpdated($param)
	{
		self::$events[] = 'updated';
		parent::onUpdated($param);
	}
}

#[TRecordTable('ts_tag')]
class TsTag extends TsRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var TsPost[] */
	#[TManyToMany(TsPost::class, 'ts_post_tag')]
	public array $posts;
}

/** Untyped time properties hold text. */
#[TRecordTable('ts_plain')]
class TsPlain extends TsRecord
{
	public $id;
	public $name;

	#[TRecordCreatedAt]
	public $made;

	#[TRecordUpdatedAt]
	public $changed;
}

#[TRecordTable('ts_plain')]
class TsTwoCreated extends TsRecord
{
	public $id;

	#[TRecordCreatedAt]
	public $made;

	#[TRecordCreatedAt]
	public $changed;
}

/**
 * Covers TRecordCreatedAt, TRecordUpdatedAt, and TRecordDeletedAt over an in-memory
 * SQLite database: the value per property type, the writes that set a time, soft
 * delete, restore, forceDelete, and the rows the finders, queries, relations, and
 * joins read.
 */
class TActiveRecordTimestampTest extends TestCase
{
	protected function setUp(): void
	{
		TsRecord::resetDatabase();
		TsPost::$events = [];
	}

	protected function tearDown(): void
	{
		TsRecord::closeDatabase();
	}

	private function titles(array $posts): array
	{
		return array_map(fn ($post) => $post->title, $posts);
	}

	private function column(string $sql)
	{
		return TsRecord::connection()->createCommand($sql)->queryScalar();
	}

	// ----- timestamps -----

	public function testInsert_setsTheTimesInTheTypeOfEachProperty()
	{
		$before = time();
		$post = new TsPost(['title' => 'new']);
		$this->assertTrue($post->save());

		$this->assertInstanceOf(DateTimeImmutable::class, $post->created);
		$this->assertInstanceOf(DateTime::class, $post->updated);
		$this->assertGreaterThanOrEqual($before, $post->created->getTimestamp());
		$this->assertSame($post->created->format('Y-m-d H:i:s'), $this->column('SELECT created_at FROM ts_post WHERE id = 4'));
		$this->assertSame($post->updated->format('Y-m-d H:i:s'), $this->column('SELECT updated_at FROM ts_post WHERE id = 4'));
		$this->assertNull($post->deleted);
		$this->assertFalse($post->getIsModified());

		$plain = new TsPlain(['name' => 'p']);
		$plain->save();
		$this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $plain->made);
		$this->assertSame($plain->made, $plain->changed);
	}

	public function testInsert_keepsATimeTheApplicationAssigned()
	{
		$created = new DateTimeImmutable('2019-05-05 10:00:00');
		$post = new TsPost(['title' => 'old']);
		$post->created = $created;
		$post->save();

		$this->assertSame($created, $post->created);
		$this->assertSame('2019-05-05 10:00:00', $this->column('SELECT created_at FROM ts_post WHERE id = 4'));
		$this->assertNotSame('2019-05-05 10:00:00', $this->column('SELECT updated_at FROM ts_post WHERE id = 4'));
	}

	public function testUpdate_setsTheUpdatedTimeWhenAnotherColumnChanged()
	{
		$post = TsPost::finder()->findByPk(1);
		$this->assertTrue($post->save());
		$this->assertSame('2020-01-01 00:00:00', $this->column('SELECT updated_at FROM ts_post WHERE id = 1'), 'No column changed.');

		$post->hits = 9;
		$post->save();
		$this->assertGreaterThan(new DateTime('2023-01-01'), $post->updated);
		$this->assertSame($post->updated->format('Y-m-d H:i:s'), $this->column('SELECT updated_at FROM ts_post WHERE id = 1'));
		$this->assertSame('2020-01-01 00:00:00', $this->column('SELECT created_at FROM ts_post WHERE id = 1'));

		$post->hits = 10;
		$post->updated = new DateTime('2022-02-02 02:02:02');
		$post->save();
		$this->assertSame('2022-02-02 02:02:02', $this->column('SELECT updated_at FROM ts_post WHERE id = 1'), 'An assigned time is kept.');
	}

	public function testUpdate_withoutASnapshotSetsTheUpdatedTime()
	{
		$post = TsPost::finder()->findByPk(1);
		$post->setRecordSnapshot(null);
		$post->save();

		$this->assertNotSame('2020-01-01 00:00:00', $this->column('SELECT updated_at FROM ts_post WHERE id = 1'));
	}

	public function testInsertOrIgnoreAndUpsert_setTheTimes()
	{
		$post = new TsPost(['title' => 'ignore']);
		$this->assertNotFalse($post->insertOrIgnore());
		$this->assertNotNull($post->created);

		$upsert = new TsPost(['id' => 9, 'title' => 'upsert']);
		$this->assertNotFalse($upsert->upsert());
		$this->assertNotNull($this->column('SELECT created_at FROM ts_post WHERE id = 9'));
	}

	public function testDefinition_twoPropertiesWithOneAttributeThrow()
	{
		$this->expectException(TActiveRecordConfigurationException::class);
		TsTwoCreated::getRecordDefinition();
	}

	public function testQueryWrites_addTheTimesTheValuesDoNotName()
	{
		TsPost::query()->insert([['title' => 'a', 'hits' => 1], ['title' => 'b', 'hits' => 2]]);
		$this->assertSame(2, (int) $this->column("SELECT COUNT(*) FROM ts_post WHERE id > 3 AND created_at IS NOT NULL AND updated_at = created_at"));

		TsPost::query()->insert([['title' => 'c', 'created' => new DateTimeImmutable('2018-01-01 00:00:00')]]);
		$this->assertSame('2018-01-01 00:00:00', $this->column("SELECT created_at FROM ts_post WHERE title = 'c'"));
		$this->assertNotNull($this->column("SELECT updated_at FROM ts_post WHERE title = 'c'"));

		$this->assertSame(1, TsPost::query()->where('id', 1)->update(['hits' => 50]));
		$this->assertNotSame('2020-01-01 00:00:00', $this->column('SELECT updated_at FROM ts_post WHERE id = 1'));
		TsPost::query()->where('id', 3)->update(['hits' => 50, 'updated_at' => '2011-01-01 00:00:00']);
		$this->assertSame('2011-01-01 00:00:00', $this->column('SELECT updated_at FROM ts_post WHERE id = 3'));
	}

	// ----- soft delete -----

	public function testDelete_writesTheTimeKeepsTheRowAndRaisesTheDeleteEvents()
	{
		$post = TsPost::finder()->findByPk(1);
		$this->assertFalse($post->getIsSoftDeleted());

		$this->assertTrue($post->delete());
		$this->assertSame(['delete', 'deleted'], TsPost::$events);
		$this->assertTrue($post->getIsSoftDeleted());
		$this->assertInstanceOf(DateTimeImmutable::class, $post->deleted);
		$this->assertSame($post->deleted->format('Y-m-d H:i:s'), $this->column('SELECT deleted_at FROM ts_post WHERE id = 1'));
		$this->assertSame('2020-01-01 00:00:00', $this->column('SELECT updated_at FROM ts_post WHERE id = 1'), 'A soft delete is not an update.');
		$this->assertFalse($post->getIsModified());

		TsPost::$events = [];
		$this->assertTrue($post->delete(), 'A deleted record is unchanged.');
		$this->assertSame([], TsPost::$events);
	}

	public function testDelete_vetoLeavesTheRecord()
	{
		$post = TsPost::finder()->findByPk(1);
		$post->title = 'keep';

		$this->assertFalse($post->delete());
		$this->assertNull($post->deleted);
		$this->assertNull($this->column('SELECT deleted_at FROM ts_post WHERE id = 1'));
	}

	public function testRestore_clearsTheTimeThroughSave()
	{
		$post = TsPost::query()->onlyDeleted()->one();
		$this->assertSame('second', $post->title);
		TsPost::$events = [];

		$this->assertTrue($post->restore());
		$this->assertSame(['updated'], TsPost::$events);
		$this->assertFalse($post->getIsSoftDeleted());
		$this->assertNull($this->column('SELECT deleted_at FROM ts_post WHERE id = 2'));
		$this->assertNotSame('2020-01-02 00:00:00', $this->column('SELECT updated_at FROM ts_post WHERE id = 2'));
		$this->assertTrue($post->restore());

		$this->expectException(TActiveRecordException::class);
		(new TsPlain())->restore();
	}

	public function testForceDelete_removesTheRow()
	{
		TsRecord::connection()->getPdoInstance()->exec('DELETE FROM ts_post_tag');
		$post = TsPost::finder()->findByPk(1);

		$this->assertTrue($post->forceDelete());
		$this->assertSame(['delete', 'deleted'], TsPost::$events);
		$this->assertSame(0, (int) $this->column('SELECT COUNT(*) FROM ts_post WHERE id = 1'));
		$this->expectException(TActiveRecordException::class);
		$post->save();
	}

	public function testFinders_leaveOutDeletedRowsUnlessTheCriteriaAsks()
	{
		$finder = TsPost::finder();
		$previous = $finder->getInvalidFinderResult();
		$finder->setInvalidFinderResult('Null');
		try {
			$this->assertNull($finder->findByPk(2));
			$this->assertNull($finder->find('title = ?', 'second'));
			$this->assertNull($finder->findByTitle('second'));
		} finally {
			$finder->setInvalidFinderResult($previous);
		}
		$this->assertSame(['first', 'third'], $this->titles($finder->findAll()));
		$this->assertSame(['first', 'third'], $this->titles($finder->findAllByPks(1, 2, 3)));
		$this->assertSame(['first'], $this->titles($finder->findAll('author_id = ? OR hits = ?', 1, 2)));
		$this->assertEquals(2, $finder->count());
		$this->assertEquals(1, $finder->count('author_id = ?', 1));
		$this->assertSame(['second'], $this->titles($finder->findAllBySql('SELECT * FROM ts_post WHERE id = 2')), 'SQL of the application is not changed.');

		$criteria = new TActiveRecordCriteria('author_id = ?', 1);
		$criteria->setDeletedRows('include');
		$this->assertSame(['first', 'second'], $this->titles($finder->findAll($criteria)));
		$this->assertEquals(2, $finder->count($criteria));
		$criteria->setDeletedRows(TActiveRecordDeletedRows::Only);
		$this->assertSame(['second'], $this->titles($finder->findAll($criteria)));
		$this->assertSame(TActiveRecordDeletedRows::Only, $criteria->getDeletedRows());
	}

	public function testQuery_leavesOutDeletedRowsInEveryRun()
	{
		$this->assertSame(['first', 'third'], $this->titles(TsPost::query()->orderBy('id')->all()));
		$this->assertSame(['first', 'second', 'third'], $this->titles(TsPost::query()->withDeleted()->orderBy('id')->all()));
		$this->assertSame(['second'], $this->titles(TsPost::query()->onlyDeleted()->all()));
		$this->assertSame(TActiveRecordDeletedRows::Only, TsPost::query()->onlyDeleted()->getDeletedRows());
		$this->assertNull(TsPost::query()->where('id', 2)->one());
		$this->assertSame(2, TsPost::query()->count());
		$this->assertSame(3, TsPost::query()->withDeleted()->count());
		$this->assertFalse(TsPost::query()->where('title', 'second')->exists());
		$this->assertEquals(4, TsPost::query()->sum('hits'));
		$this->assertSame(['first'], $this->titles(TsPost::query()->where('author_id', 1)->orWhere('hits', 2)->all()));
		$this->assertSame(['first', 'third'], array_column(TsPost::query()->select('title')->orderBy('id')->rows(), 'title'));
		$this->assertSame(['first', 'third'], $this->titles(TsPost::query()->distinct()->orderBy('id')->all()));
		$this->assertSame(['first', 'third'], $this->titles(iterator_to_array(TsPost::query()->each(1))));
		$this->assertSame(['first', 'third'], $this->titles(iterator_to_array(TsPost::query()->orderBy('id')->stream())));
		$this->assertEquals([['author_id' => 1, 'n' => 1], ['author_id' => 2, 'n' => 1]], TsPost::query()->select('author_id')->selectAggregate('COUNT', '*', 'n')->groupBy('author_id')->orderBy('author_id')->rows());
	}

	public function testRelationsAndJoins_leaveOutDeletedRelatedRows()
	{
		$ann = TsAuthor::finder()->findByPk(1);
		$this->assertSame(['first'], $this->titles($ann->posts));
		$this->assertSame(['first'], $this->titles($ann->posts()->all()));
		$this->assertSame(['first', 'second'], $this->titles($ann->posts()->withDeleted()->all()));
		$this->assertSame(['first'], $this->titles(TsAuthor::query()->where('id', 1)->with('posts')->one()->posts));

		$third = TsPost::finder()->findByPk(3);
		$this->assertNull($third->author, 'The author of the third post is deleted.');
		$this->assertSame('ann', TsPost::finder()->findByPk(1)->author->name);

		$tag = TsTag::finder()->findByPk(1);
		$this->assertSame(['first', 'third'], $this->titles($tag->posts));
		$this->assertSame(['first', 'third'], $this->titles($tag->posts()->orderBy('id')->all()));

		$this->assertSame(['first'], $this->titles(TsPost::query()->join('author')->all()));
		$this->assertSame(['first', 'third'], $this->titles(TsPost::query()->leftJoin('author')->orderBy('id')->all()));
		$this->assertSame(['third'], $this->titles(TsPost::query()->leftJoin('author')->whereNull('author.id')->all()));
		$this->assertSame(['ann'], array_map(fn ($a) => $a->name, TsAuthor::query()->join('posts')->all()));
		$this->assertSame(['php'], array_map(fn ($t) => $t->name, TsTag::query()->join('posts')->where('posts.title', 'first')->all()));
		$this->assertSame([], TsTag::query()->join('posts')->where('posts.title', 'second')->all());
	}

	public function testFinderAndQueryDeletes_writeTheTime()
	{
		$this->assertEquals(1, TsPost::finder()->deleteByPk(1));
		$this->assertEquals(0, TsPost::finder()->deleteByPk(1, 2));
		$this->assertEquals(1, TsPost::finder()->deleteAll('hits = ?', 3));
		$this->assertSame(3, (int) $this->column('SELECT COUNT(*) FROM ts_post WHERE deleted_at IS NOT NULL'));
		$this->assertSame('2021-01-01 00:00:00', $this->column('SELECT deleted_at FROM ts_post WHERE id = 2'), 'A deleted row keeps its time.');

		$this->assertEquals(0, TsPost::finder()->deleteAllRecords());
		$this->assertSame(3, (int) $this->column('SELECT COUNT(*) FROM ts_post'));
		$this->assertSame(1, TsAuthor::query()->where('name', 'ann')->delete());
		$this->assertSame(0, TsAuthor::query()->whereRaw('1=1')->delete());
		$this->assertSame(2, (int) $this->column('SELECT COUNT(*) FROM ts_author WHERE deleted_at IS NOT NULL'));
		$this->assertSame('1600000000', (string) $this->column('SELECT deleted_at FROM ts_author WHERE id = 2'));
	}

	public function testQueryForceDelete_removesTheRowsTheScopeStates()
	{
		TsRecord::connection()->getPdoInstance()->exec('DELETE FROM ts_post_tag');
		$this->assertSame(1, TsPost::query()->where('author_id', 1)->forceDelete());
		$this->assertSame(2, (int) $this->column('SELECT COUNT(*) FROM ts_post'));
		$this->assertSame(1, TsPost::query()->where('author_id', 1)->onlyDeleted()->forceDelete());
		$this->assertSame(1, TsPost::query()->whereRaw('1=1')->withDeleted()->forceDelete());
		$this->assertSame(0, (int) $this->column('SELECT COUNT(*) FROM ts_post'));

		$this->assertSame(1, TsTag::query()->where('id', 1)->forceDelete(), 'A class without soft delete deletes as delete() does.');
		$this->expectException(TActiveRecordException::class);
		TsPost::query()->forceDelete();
	}

	public function testQueryUpdate_leavesDeletedRowsUnlessAsked()
	{
		$this->assertSame(1, TsPost::query()->where('author_id', 1)->update(['hits' => 7]));
		$this->assertSame(2, (int) $this->column('SELECT hits FROM ts_post WHERE id = 2'));
		$this->assertSame(2, TsPost::query()->where('author_id', 1)->withDeleted()->update(['hits' => 8]));
		$this->assertSame(1, TsPost::query()->where('author_id', 1)->onlyDeleted()->update(['deleted' => null]));
		$this->assertSame(['first', 'second', 'third'], $this->titles(TsPost::query()->orderBy('id')->all()));
	}
}
