<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordVersion;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\ActiveRecord\TActiveRecordCriteria;
use Prado\Data\ActiveRecord\TActiveRecordDeletedRows;
use Prado\Data\DataGateway\TSqlCriteria;
use Prado\Data\TDbConnection;

#[TRecordTable('ck_item')]
class CkItem extends TActiveRecord
{
	public static ?TDbConnection $conn = null;

	public ?int $a = null;
	public ?int $b = null;
	public ?string $name = null;

	#[TRecordDeletedAt]
	public ?int $deleted_at = null;

	public function getDbConnection()
	{
		return self::$conn;
	}
}

#[TRecordTable('ck_note')]
class CkNote extends TActiveRecord
{
	public ?int $id = null;
	public ?string $title = null;

	#[TRecordDeletedAt]
	public ?int $deleted_at = null;

	public function getDbConnection()
	{
		return CkItem::$conn;
	}
}

#[TRecordTable('ck_upper')]
class CkUpper extends TActiveRecord
{
	#[TRecordColumn('ID')]
	public ?int $id = null;

	#[TRecordColumn('TITLE')]
	public ?string $title = null;

	#[TRecordColumn('VER')]
	#[TRecordVersion]
	public ?int $ver = null;

	#[TRecordColumn('GONE_AT')]
	#[TRecordDeletedAt]
	public ?int $goneAt = null;

	public function getDbConnection()
	{
		return CkItem::$conn;
	}
}

/**
 * Covers the shapes of a composite primary key that the finders and deleteByPk()
 * accept, on a class that soft-deletes.
 */
class TActiveRecordCompositeKeyTest extends TestCase
{
	protected function setUp(): void
	{
		CkItem::$conn = new TDbConnection('sqlite::memory:');
		CkItem::$conn->setActive(true);
		CkItem::$conn->getPdoInstance()->exec(<<<'SQL'
			CREATE TABLE ck_item (a integer NOT NULL, b integer NOT NULL, name varchar(20), deleted_at integer, PRIMARY KEY (a, b));
			INSERT INTO ck_item VALUES (1, 2, 'one-two', NULL);
			INSERT INTO ck_item VALUES (1, 3, 'one-three', NULL);
			INSERT INTO ck_item VALUES (2, 2, 'two-two', NULL);
			INSERT INTO ck_item VALUES (2, 3, 'gone', 50);
			CREATE TABLE ck_note (id integer PRIMARY KEY, title varchar(20), deleted_at integer);
			CREATE TABLE ck_upper (ID integer PRIMARY KEY, TITLE varchar(20), VER integer, GONE_AT integer);
			INSERT INTO ck_upper VALUES (1, 'first', 4, NULL);
			INSERT INTO ck_note VALUES (1, 'one', NULL);
			INSERT INTO ck_note VALUES (2, 'two', NULL);
			INSERT INTO ck_note VALUES (3, 'three', NULL);
			INSERT INTO ck_note VALUES (4, 'old', 50);
			SQL);
	}

	protected function tearDown(): void
	{
		CkItem::$conn->setActive(false);
		CkItem::$conn = null;
	}

	private function live(): array
	{
		return CkItem::$conn->createCommand('SELECT name FROM ck_item WHERE deleted_at IS NULL ORDER BY a, b')->queryColumn();
	}

	public function testFindByPk_takesTheKeyAsArgumentsOrAsOneArray()
	{
		$this->assertSame('one-three', CkItem::finder()->findByPk(1, 3)->name);
		$this->assertSame('two-two', CkItem::finder()->findByPk([2, 2])->name);
		$this->assertNull(CkItem::finder()->findByPk([3, 3]));
		$this->assertNull(CkItem::finder()->findByPk([2, 3]), 'A deleted row is not read.');
	}

	public function testFindAllByPks_takesAListOfKeys()
	{
		$names = fn (array $records) => array_map(fn ($record) => $record->name, $records);

		$this->assertSame(['one-two', 'two-two'], $names(CkItem::finder()->findAllByPks([1, 2], [2, 2], [2, 3])));
		$this->assertSame(['one-three'], $names(CkItem::finder()->findAllByPks([[1, 3], [9, 9]])));
		$this->assertSame(['one-two'], $names(CkItem::finder()->findAllByPks([1, 2])));
	}

	public function testDeleteByPk_oneKeyMarksOneRow()
	{
		$this->assertSame(1, CkItem::finder()->deleteByPk([1, 2]));
		$this->assertSame(['one-three', 'two-two'], $this->live());
		$this->assertEquals(4, CkItem::$conn->createCommand('SELECT COUNT(*) FROM ck_item')->queryScalar());

		$this->assertSame(0, CkItem::finder()->deleteByPk([1, 2]), 'The row is deleted already.');
		$this->assertSame(1, CkItem::finder()->deleteByPk(1, 3));
		$this->assertSame(['two-two'], $this->live());
	}

	public function testDeleteByPk_aListOfKeysMarksEachRow()
	{
		$this->assertSame(2, CkItem::finder()->deleteByPk([[1, 2], [2, 2], [2, 3], [9, 9]]));
		$this->assertSame(['one-three'], $this->live());
		$this->assertEquals(50, CkItem::$conn->createCommand('SELECT deleted_at FROM ck_item WHERE a = 2 AND b = 3')->queryScalar());
		$this->assertEquals(4, CkItem::$conn->createCommand('SELECT COUNT(*) FROM ck_item')->queryScalar());
	}

	public function testAListWithOneCompositeKey()
	{
		$this->assertSame('one-three', CkItem::finder()->findAllByPks([[1, 3]])[0]->name);
		$this->assertSame(1, CkItem::finder()->deleteByPk([[1, 2]]));
		$this->assertSame(['one-three', 'two-two'], $this->live());
	}

	private function liveNotes(): array
	{
		return CkItem::$conn->createCommand('SELECT title FROM ck_note WHERE deleted_at IS NULL ORDER BY id')->queryColumn();
	}

	public function testSingleKey_aListOfValuesIsAListOfKeys()
	{
		$this->assertSame(2, CkNote::finder()->deleteByPk([1, 2, 4]));
		$this->assertSame(['three'], $this->liveNotes());
		$this->assertEquals(50, CkItem::$conn->createCommand('SELECT deleted_at FROM ck_note WHERE id = 4')->queryScalar());
		$this->assertSame(1, CkNote::finder()->deleteByPk(3));
		$this->assertSame([], $this->liveNotes());
	}

	public function testGateway_takesOneKeyValueThatIsNoArray()
	{
		$finder = CkNote::finder();
		$gateway = $finder->getRecordGateway();

		$rows = [];
		foreach ($gateway->findRecordsByPks($finder, 2) as $row) {
			$rows[] = $row['title'];
		}
		$this->assertSame(['two'], $rows);
		$this->assertSame(1, $gateway->deleteRecordsByPk($finder, 2));
		$this->assertSame(['one', 'three'], $this->liveNotes());
	}

	public function testGateway_softDeleteByCriteriaSkipsDeletedRowsAndKeepsTheCriteria()
	{
		$finder = CkNote::finder();
		$gateway = $finder->getRecordGateway();
		$criteria = new TActiveRecordCriteria('id > ?', 2);
		$criteria->setDeletedRows(TActiveRecordDeletedRows::Include);

		$this->assertSame(1, (int) $gateway->deleteRecordsByCriteria($finder, $criteria));

		$this->assertSame(['one', 'two'], $this->liveNotes());
		$this->assertEquals(50, CkItem::$conn->createCommand('SELECT deleted_at FROM ck_note WHERE id = 4')->queryScalar(), 'A deleted row keeps its time.');
		$this->assertSame(TActiveRecordDeletedRows::Include, $criteria->getDeletedRows());
		$this->assertSame('id > ?', $criteria->getCondition());
	}

	public function testGateway_findByCriteriaKeepsTheCriteriaAndAcceptsABlankCondition()
	{
		$finder = CkNote::finder();
		$gateway = $finder->getRecordGateway();
		$criteria = new TSqlCriteria('id < ?', 3);

		$this->assertCount(2, iterator_to_array($gateway->findRecordsByCriteria($finder, $criteria, true)));
		$this->assertSame('id < ?', $criteria->getCondition());

		$blank = new TSqlCriteria('   ');
		$this->assertCount(3, iterator_to_array($gateway->findRecordsByCriteria($finder, $blank, true)));
		$this->assertSame(3, (int) $gateway->countRecords($finder, $blank));
	}

	public static function provideKeyValues(): array
	{
		return [
			[1, '1', true], ['1', 1, true], [1, 1, true], ['a', 'a', true], [1.0, '1', true],
			[1, 2, false], ['a', 'b', false],
			[null, '', false], ['', null, false], [null, null, true],
			[[1], [1], true], [[1], ['1'], false], [[1], 1, false],
		];
	}

	/**
	 * @dataProvider provideKeyValues
	 */
	public function testGateway_comparesKeyValuesAsStrings(mixed $a, mixed $b, bool $same)
	{
		$gateway = CkNote::finder()->getRecordGateway();
		$method = new \ReflectionMethod($gateway, 'isSameKeyValue');

		$this->assertSame($same, $method->invoke($gateway, $a, $b));
	}

	public function testSoftDelete_anEmptyKeyListChangesNoRow()
	{
		$this->assertSame(0, (int) CkNote::finder()->getRecordGateway()->deleteRecordsByPk(CkNote::finder(), []));
		$this->assertSame(['one', 'two', 'three'], $this->liveNotes());
		$this->assertEquals(4, CkItem::$conn->createCommand('SELECT COUNT(*) FROM ck_note')->queryScalar());
	}

	public function testUpperCaseColumns_versionAndDeletedAtAreFoundThroughTheMapping()
	{
		$record = CkUpper::finder()->findByPk(1);
		$this->assertSame(4, $record->ver);

		$record->title = 'second';
		$this->assertTrue($record->save());
		$this->assertSame(5, $record->ver);
		$this->assertEquals(5, CkItem::$conn->createCommand('SELECT VER FROM ck_upper WHERE ID = 1')->queryScalar());

		$new = new CkUpper(['title' => 'new']);
		$new->save();
		$this->assertEquals(1, CkItem::$conn->createCommand('SELECT VER FROM ck_upper WHERE ID = ' . (int) $new->id)->queryScalar());

		$this->assertTrue($record->delete());
		$this->assertEquals(2, CkItem::$conn->createCommand('SELECT COUNT(*) FROM ck_upper')->queryScalar());
		$this->assertNotNull(CkItem::$conn->createCommand('SELECT GONE_AT FROM ck_upper WHERE ID = 1')->queryScalar());
		$this->assertNull(CkUpper::finder()->findByPk(1));
		$this->assertSame(1, CkUpper::finder()->deleteByPk($new->id));
		$this->assertEquals(2, CkItem::$conn->createCommand('SELECT COUNT(*) FROM ck_upper')->queryScalar());
		$this->assertSame(0, (int) CkUpper::finder()->count());
	}
}
