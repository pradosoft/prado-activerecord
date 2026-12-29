<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TManyToMany;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\TDbConnection;

abstract class MtmRecord extends TActiveRecord
{
	public const SCHEMA = <<<'SQL'
		CREATE TABLE mtm_order (region integer NOT NULL, num integer NOT NULL, label varchar(20), PRIMARY KEY (region, num));
		CREATE TABLE mtm_tag (kind varchar(10) NOT NULL, code integer NOT NULL, title varchar(20), PRIMARY KEY (kind, code));
		CREATE TABLE mtm_order_tag (
			o_region integer NOT NULL, o_num integer NOT NULL, t_kind varchar(10) NOT NULL, t_code integer NOT NULL,
			PRIMARY KEY (o_region, o_num, t_kind, t_code),
			FOREIGN KEY (o_region, o_num) REFERENCES mtm_order (region, num),
			FOREIGN KEY (t_kind, t_code) REFERENCES mtm_tag (kind, code));
		CREATE TABLE mtm_person (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE mtm_club (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE mtm_member (person_id integer NOT NULL, club_id integer NOT NULL);
		CREATE TABLE mtm_node (id integer PRIMARY KEY, name varchar(20));
		CREATE TABLE mtm_edge (to_id integer NOT NULL REFERENCES mtm_node(id), from_id integer NOT NULL REFERENCES mtm_node(id));
		INSERT INTO mtm_node VALUES (1, 'root');
		INSERT INTO mtm_node VALUES (2, 'left');
		INSERT INTO mtm_node VALUES (3, 'right');
		INSERT INTO mtm_edge VALUES (2, 1);
		INSERT INTO mtm_edge VALUES (3, 1);
		INSERT INTO mtm_order VALUES (1, 10, 'north-ten');
		INSERT INTO mtm_order VALUES (1, 11, 'north-eleven');
		INSERT INTO mtm_order VALUES (2, 10, 'south-ten');
		INSERT INTO mtm_tag VALUES ('size', 1, 'small');
		INSERT INTO mtm_tag VALUES ('size', 2, 'large');
		INSERT INTO mtm_tag VALUES ('hue', 1, 'red');
		INSERT INTO mtm_order_tag VALUES (1, 10, 'size', 1);
		INSERT INTO mtm_order_tag VALUES (1, 10, 'hue', 1);
		INSERT INTO mtm_order_tag VALUES (2, 10, 'size', 1);
		INSERT INTO mtm_order_tag VALUES (2, 10, 'size', 2);
		INSERT INTO mtm_person VALUES (1, 'ann');
		INSERT INTO mtm_person VALUES (2, 'ben');
		INSERT INTO mtm_club VALUES (1, 'chess');
		INSERT INTO mtm_club VALUES (2, 'golf');
		INSERT INTO mtm_member VALUES (1, 1);
		INSERT INTO mtm_member VALUES (1, 2);
		INSERT INTO mtm_member VALUES (2, 2);
		SQL;

	public static ?TDbConnection $conn = null;

	public function getDbConnection()
	{
		return self::$conn;
	}
}

#[TRecordTable('mtm_order')]
class MtmOrder extends MtmRecord
{
	public ?int $region = null;
	public ?int $num = null;
	public ?string $label = null;

	/** @var MtmTag[] */
	#[TManyToMany(MtmTag::class, 'mtm_order_tag')]
	public array $tags;
}

#[TRecordTable('mtm_tag')]
class MtmTag extends MtmRecord
{
	public ?string $kind = null;
	public ?int $code = null;
	public ?string $title = null;

	public function onUpdate($param)
	{
		if ($this->title === 'veto') {
			$param->setIsValid(false);
		}
		parent::onUpdate($param);
	}

	/** @var MtmOrder[] */
	#[TManyToMany(MtmOrder::class, 'mtm_order_tag')]
	public array $orders;
}

#[TRecordTable('mtm_node')]
class MtmNode extends MtmRecord
{
	public ?int $id = null;
	public ?string $name = null;
	/** @var mixed the association column of a related record that `children` loaded */
	public $to_id;
	/** @var mixed the association column of a related record that `parents` loaded */
	public $from_id;

	/** @var MtmNode[] */
	#[TManyToMany(MtmNode::class, 'mtm_edge.to_id')]
	public array $children;

	/** @var MtmNode[] */
	#[TManyToMany(MtmNode::class, 'mtm_edge.from_id')]
	public array $parents;
}

#[TRecordTable('mtm_person')]
class MtmPerson extends MtmRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var MtmClub[] */
	#[TManyToMany(MtmClub::class, 'mtm_member. ( person_id , club_id ) ')]
	public array $clubs;
}

#[TRecordTable('mtm_club')]
class MtmClub extends MtmRecord
{
	public ?int $id = null;
	public ?string $name = null;

	/** @var MtmPerson[] */
	#[TManyToMany(MtmPerson::class, 'mtm_member.(club_id, person_id)')]
	public array $people;
}

/**
 * Covers MANY_TO_MANY relations whose keys have two columns on both sides, and
 * relations over an association table without foreign keys that names its two columns.
 */
class TActiveRecordManyToManyTest extends TestCase
{
	protected function setUp(): void
	{
		MtmRecord::$conn = new TDbConnection('sqlite::memory:');
		MtmRecord::$conn->setActive(true);
		MtmRecord::$conn->getPdoInstance()->exec(MtmRecord::SCHEMA);
	}

	protected function tearDown(): void
	{
		MtmRecord::$conn->setActive(false);
		MtmRecord::$conn = null;
	}

	private function titles(array $records): array
	{
		$titles = array_map(fn ($record) => $record->title ?? $record->label ?? $record->name, $records);
		sort($titles);
		return $titles;
	}

	private function links(): array
	{
		return MtmRecord::$conn->createCommand("SELECT o_region || '-' || o_num || ':' || t_kind || '-' || t_code FROM mtm_order_tag ORDER BY 1")->queryColumn();
	}

	private function members(): array
	{
		return MtmRecord::$conn->createCommand("SELECT person_id || ':' || club_id FROM mtm_member ORDER BY 1")->queryColumn();
	}

	// ----- composite keys -----

	public function testCompositeKeys_lazyReadOfOneRecord()
	{
		$order = MtmOrder::finder()->findByPk(1, 10);

		$this->assertSame(['red', 'small'], $this->titles($order->tags));
		$this->assertSame([], MtmOrder::finder()->findByPk(1, 11)->tags);
		$this->assertSame(['north-ten', 'south-ten'], $this->titles(MtmTag::finder()->findByPk('size', 1)->orders));

		$tag = $order->tags[0];
		$this->assertFalse($tag->getIsModified(), 'A loaded related record holds the values of its row.');
		$this->assertSame(MtmRecord::$conn, $tag->getDbConnection());
		$tag->title = 'renamed';
		$this->assertTrue($tag->save());
		$this->assertEquals(1, MtmRecord::$conn->createCommand("SELECT COUNT(*) FROM mtm_tag WHERE title = 'renamed'")->queryScalar());
	}

	public function testCompositeKeys_oneQueryLoadsTheRelationOfEveryRecord()
	{
		$orders = MtmOrder::query()->orderBy('region')->orderBy('num')->all();

		$this->assertSame(['red', 'small'], $this->titles($orders[0]->tags));
		$this->assertTrue($orders[1]->getIsRelationLoaded('tags'));
		$this->assertSame([], $orders[1]->tags);
		$this->assertSame(['large', 'small'], $this->titles($orders[2]->tags));

		$eager = MtmOrder::query()->with('tags')->orderBy('region')->orderBy('num')->all();
		$this->assertSame(['large', 'small'], $this->titles($eager[2]->tags));
		$legacy = MtmOrder::finder()->withTags()->findAll();
		$this->assertCount(3, $legacy);
		$this->assertSame(['red', 'small'], $this->titles($legacy[0]->tags));
	}

	public function testCompositeKeys_relationQueryAndJoin()
	{
		$order = MtmOrder::finder()->findByPk(2, 10);

		$this->assertSame(['large'], $this->titles($order->tags()->where('code', 2)->all()));
		$this->assertSame(2, $order->tags()->count());
		$this->assertSame(
			['north-ten', 'south-ten'],
			$this->titles(MtmOrder::query()->join('tags')->where('tags.title', 'small')->all())
		);
	}

	public function testCompositeKeys_linkTakesRecordsNamedKeysAndKeysInOrder()
	{
		$order = MtmOrder::finder()->findByPk(1, 11);

		$order->linkRelation('tags', MtmTag::finder()->findByPk('hue', 1));
		$order->linkRelation('tags', [['code' => 2, 'kind' => 'size']]);
		$order->linkRelation('tags', [['size', 1]]);

		$this->assertSame(['1-10:hue-1', '1-10:size-1', '1-11:hue-1', '1-11:size-1', '1-11:size-2', '2-10:size-1', '2-10:size-2'], $this->links());
	}

	public function testCompositeKeys_unlinkRemovesTheRowsOfThisRecordOnly()
	{
		$order = MtmOrder::finder()->findByPk(1, 10);

		$this->assertSame(1, $order->unlinkRelation('tags', [['size', 1]]));
		$this->assertSame(['1-10:hue-1', '2-10:size-1', '2-10:size-2'], $this->links());
		$this->assertSame(0, $order->unlinkRelation('tags', [['size', 2]]));
		$this->assertSame(1, $order->unlinkRelation('tags'));
		$this->assertSame(['2-10:size-1', '2-10:size-2'], $this->links());
	}

	public function testCompositeKeys_syncAddsAndRemovesForThisRecordOnly()
	{
		$order = MtmOrder::finder()->findByPk(1, 10);

		$result = $order->syncRelation('tags', [['size', 2], ['hue', 1]]);

		$this->assertSame(['1-10:hue-1', '1-10:size-2', '2-10:size-1', '2-10:size-2'], $this->links());
		$this->assertEquals([['t_kind' => 'size', 't_code' => 2]], $result['linked']);
		$this->assertEquals([['t_kind' => 'size', 't_code' => 1]], $result['unlinked']);
		$this->assertNull(MtmRecord::$conn->getCurrentTransaction());

		$this->assertSame(['linked' => [], 'unlinked' => []], $order->syncRelation('tags', [['hue', 1], ['size', '2']]));
	}

	public function testSync_insideATransactionReportsTheErrorOfTheStatementAndLeavesTheTransactionOpen()
	{
		$order = MtmOrder::finder()->findByPk(1, 10);
		$transaction = MtmRecord::$conn->beginTransaction();
		try {
			$order->syncRelation('tags', [['none', 9]]);
			$this->fail('No tag has the key.');
		} catch (\Prado\Exceptions\TDbException $e) {
			$this->assertTrue($transaction->getActive());
		} finally {
			$transaction->rollback();
		}
		$this->assertSame(['1-10:hue-1', '1-10:size-1', '2-10:size-1', '2-10:size-2'], $this->links());
	}

	public function testSync_outsideATransactionRollsBackOnAnError()
	{
		$order = MtmOrder::finder()->findByPk(1, 10);
		try {
			$order->syncRelation('tags', [['none', 9]]);
			$this->fail('No tag has the key.');
		} catch (\Prado\Exceptions\TDbException) {
		}
		$this->assertNull(MtmRecord::$conn->getCurrentTransaction());
		$this->assertSame(['1-10:hue-1', '1-10:size-1', '2-10:size-1', '2-10:size-2'], $this->links());
	}

	public function testCompositeKeys_saveWithWritesNewRecordsAndTheirRows()
	{
		$order = new MtmOrder(['region' => 3, 'num' => 30, 'label' => 'east']);
		$order->tags = [
			MtmTag::finder()->findByPk('hue', 1),
			new MtmTag(['kind' => 'hue', 'code' => 2, 'title' => 'blue']),
		];

		$this->assertTrue($order->saveWith('tags'));
		$this->assertTrue($order->saveWith('tags'), 'Rows that exist are not written again.');

		$this->assertContains('3-30:hue-1', $this->links());
		$this->assertContains('3-30:hue-2', $this->links());
		$this->assertCount(6, $this->links());
		$this->assertSame(['blue', 'red'], $this->titles(MtmOrder::finder()->findByPk(3, 30)->tags));
	}

	// ----- association table without foreign keys -----

	public function testNamedColumns_loadWithoutForeignKeyMetadata()
	{
		$this->assertSame(['chess', 'golf'], $this->titles(MtmPerson::finder()->findByPk(1)->clubs));
		$this->assertSame(['ann', 'ben'], $this->titles(MtmClub::finder()->findByPk(2)->people));

		$people = MtmPerson::query()->with('clubs')->orderBy('id')->all();
		$this->assertSame(['golf'], $this->titles($people[1]->clubs));
		$this->assertSame(['ann'], $this->titles(MtmClub::finder()->findByPk(1)->people()->all()));
	}

	public function testNamedColumns_writes()
	{
		$ben = MtmPerson::finder()->findByPk(2);

		$ben->linkRelation('clubs', 1);
		$this->assertSame(['1:1', '1:2', '2:1', '2:2'], $this->members());
		$this->assertSame(1, $ben->unlinkRelation('clubs', [2]));
		$this->assertSame(['1:1', '1:2', '2:1'], $this->members());
		MtmClub::finder()->findByPk(2)->syncRelation('people', [2]);
		$this->assertSame(['1:1', '2:1', '2:2'], $this->members());
	}

	public function testCompositeKeys_saveWithReportsARelatedRecordThatWasNotSaved()
	{
		$order = MtmOrder::finder()->findByPk(1, 11);
		$vetoed = MtmTag::finder()->findByPk('size', 1);
		$vetoed->title = 'veto';
		$order->tags = [$vetoed, MtmTag::finder()->findByPk('size', 2)];

		$this->assertFalse($order->saveWith('tags'));

		$order->tags = [MtmTag::finder()->findByPk('size', 2), $vetoed];
		$this->assertFalse($order->saveWith('tags'));
		$this->assertEquals(0, MtmRecord::$conn->createCommand("SELECT COUNT(*) FROM mtm_tag WHERE title = 'veto'")->queryScalar());
	}

	public function testLoadedRecords_shareAResultSetOnlyWhenThereAreSeveral()
	{
		$this->assertNull(MtmPerson::finder()->findByPk(2)->clubs[0]->getRecordSet());
		$clubs = MtmPerson::finder()->findByPk(1)->clubs;
		$this->assertNotNull($clubs[0]->getRecordSet());
		$this->assertSame($clubs[0]->getRecordSet(), $clubs[1]->getRecordSet());
	}

	// ----- self-referencing relation that names its association column -----

	private function edges(): array
	{
		return MtmRecord::$conn->createCommand("SELECT from_id || '>' || to_id FROM mtm_edge ORDER BY 1")->queryColumn();
	}

	public function testSelfReference_readsBothDirections()
	{
		$this->assertSame(['left', 'right'], $this->titles(MtmNode::finder()->findByPk(1)->children));
		$this->assertSame([], MtmNode::finder()->findByPk(1)->parents);
		$this->assertSame(['root'], $this->titles(MtmNode::finder()->findByPk(2)->parents));
		$this->assertSame(['root'], $this->titles(MtmNode::finder()->findByPk(3)->parents()->all()));
		$nodes = MtmNode::query()->with('parents')->orderBy('id')->all();
		$this->assertSame([[], ['root'], ['root']], array_map(fn ($node) => $this->titles($node->parents), $nodes));
	}

	public function testSelfReference_writesUseTheNamedColumnForTheRelatedRecord()
	{
		$right = MtmNode::finder()->findByPk(3);

		$right->linkRelation('parents', 2);
		$this->assertSame(['1>2', '1>3', '2>3'], $this->edges());
		$right->linkRelation('children', 2);
		$this->assertSame(['1>2', '1>3', '2>3', '3>2'], $this->edges());
		$this->assertSame(1, $right->unlinkRelation('parents', [1]));
		$this->assertSame(['1>2', '2>3', '3>2'], $this->edges());
		$right->syncRelation('children', [1]);
		$this->assertSame(['1>2', '2>3', '3>1'], $this->edges());

		$left = MtmNode::finder()->findByPk(2);
		$left->parents = [MtmNode::finder()->findByPk(3)];
		$this->assertTrue($left->saveWith('parents'));
		$this->assertSame(['1>2', '2>3', '3>1', '3>2'], $this->edges());
	}

	// ----- helpers of the two-query load -----

	private function handlerOf(TActiveRecord $record, string $relation): object
	{
		return (new \ReflectionMethod($record, 'createRelationContext'))->invoke($record, $relation)->getRelationHandler();
	}

	private function invoke(string $method, mixed ...$args): mixed
	{
		$handler = $this->handlerOf(MtmOrder::finder()->findByPk(1, 10), 'tags');
		return (new \ReflectionMethod($handler, $method))->invoke($handler, ...$args);
	}

	public function testMatchRowKeys_renamesKeysThatDifferByCaseOnly()
	{
		$this->assertSame(['b' => 2, 'a' => 1, 'c' => 3], $this->invoke('matchRowKeys', ['A' => 1, 'b' => 2, 'C' => 3], ['a', 'b', 'c']));
		$this->assertSame(['a' => 1, 'A' => 9], $this->invoke('matchRowKeys', ['a' => 1, 'A' => 9], ['a']));
		$this->assertSame(['a' => 1, 'b' => 2], $this->invoke('matchRowKeys', ['a' => 1, 'B' => 2], ['a', 'b']));
		$this->assertSame(['x' => 1], $this->invoke('matchRowKeys', ['x' => 1], ['a']));
		$this->assertSame(['B' => 2, 'a' => 1], $this->invoke('matchRowKeys', ['A' => 1, 'B' => 2], ['a']));
	}

	public function testExtractTuples_keepTheColumnOrderAndEachTupleOnce()
	{
		$this->assertSame([3, 1], $this->invoke('extractTuple', ['x' => 1, 'y' => 2, 'z' => 3], ['z', 'x']));
		$this->assertSame([1, null], $this->invoke('extractTuple', ['x' => 1], ['x', 'q']));
		$rows = [['x' => 1, 'y' => 'a'], ['x' => 2, 'y' => 'a'], ['x' => 1, 'y' => 'a'], ['x' => 1, 'y' => 'b']];
		$this->assertSame([[1, 'a'], [2, 'a'], [1, 'b']], $this->invoke('extractDistinctTuples', $rows, ['x', 'y']));
		$this->assertSame([['a'], ['b']], $this->invoke('extractDistinctTuples', $rows, ['y']));
	}

	public function testResolvePivotForeignColumns_namedColumnReplacesTheMetadataColumn()
	{
		$this->assertSame([['t_kind', 't_code'], ['kind', 'code']], $this->invoke('resolvePivotForeignColumns', ['t_kind' => 'kind', 't_code' => 'code']));

		$handler = $this->handlerOf(MtmNode::finder()->findByPk(1), 'parents');
		(new \ReflectionMethod($handler, 'getAssociationColumns'))->invoke($handler);
		$this->assertSame([['from_id'], ['id']], (new \ReflectionMethod($handler, 'resolvePivotForeignColumns'))->invoke($handler, ['to_id' => 'id']));
	}
}
