<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;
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
}
