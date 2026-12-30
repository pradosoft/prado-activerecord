<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\TDbConnection;

abstract class KeyCheckRecord extends TActiveRecord
{
	public static ?TDbConnection $conn = null;

	public function getDbConnection()
	{
		return self::$conn;
	}
}

#[TRecordTable('kc_one')]
class KeyCheckOne extends KeyCheckRecord
{
	public ?int $id = null;
	public ?string $name = null;
}

#[TRecordTable('kc_two')]
class KeyCheckTwo extends KeyCheckRecord
{
	public ?int $a = null;
	public ?int $b = null;
	public ?string $v = null;
}

#[TRecordTable('kc_none')]
class KeyCheckNone extends KeyCheckRecord
{
	public ?int $a = null;
	public ?string $b = null;
}

/**
 * Covers the errors for a finder of the base class, a record without a connection,
 * a table without a primary key, and primary key values that do not fit the key.
 */
class TActiveRecordKeyCheckTest extends TestCase
{
	private TDbConnection $_connection;

	protected function setUp(): void
	{
		$this->_connection = new TDbConnection('sqlite::memory:');
		$this->_connection->setActive(true);
		foreach ([
			'CREATE TABLE kc_one (id INTEGER PRIMARY KEY, name VARCHAR(20))',
			'CREATE TABLE kc_two (a INTEGER, b INTEGER, v VARCHAR(20), PRIMARY KEY (a, b))',
			'CREATE TABLE kc_none (a INTEGER, b VARCHAR(20))',
			"INSERT INTO kc_one VALUES (1, 'x')",
			"INSERT INTO kc_one VALUES (2, 'y')",
			"INSERT INTO kc_two VALUES (1, 2, 'x')",
			"INSERT INTO kc_two VALUES (3, 4, 'y')",
			"INSERT INTO kc_none VALUES (1, 'x')",
		] as $sql) {
			$this->_connection->createCommand($sql)->execute();
		}
		KeyCheckRecord::$conn = $this->_connection;
	}

	protected function tearDown(): void
	{
		KeyCheckRecord::$conn = null;
		$this->_connection->setActive(false);
	}

	private function rowCount(string $table): int
	{
		return (int) $this->_connection->createCommand('SELECT COUNT(*) FROM ' . $table)->queryScalar();
	}

	private function assertCode(string $code, callable $call, string $text = ''): void
	{
		try {
			$call();
		} catch (TActiveRecordException $e) {
			$this->assertSame($code, $e->getErrorCode());
			$this->assertStringNotContainsString($code, $e->getMessage());
			if ($text !== '') {
				$this->assertStringContainsString($text, $e->getMessage());
			}
			return;
		}
		$this->fail('No exception with the code ' . $code . '.');
	}

	public function testFinder_ofTheBaseClassThrows()
	{
		$this->assertCode('ar_invalid_finder_class_name', fn () => TActiveRecord::finder(), "'TActiveRecord'");
		$this->assertCode('ar_invalid_finder_class_name', fn () => TActiveRecord::finder(TActiveRecord::class));
		$this->assertInstanceOf(KeyCheckOne::class, KeyCheckOne::finder());
		$this->assertInstanceOf(KeyCheckOne::class, TActiveRecord::finder(KeyCheckOne::class));
	}

	public function testRecordWithoutAConnectionThrows()
	{
		KeyCheckRecord::$conn = null;
		$this->assertCode('ar_invalid_db_connection', fn () => KeyCheckOne::finder()->findByPk(1), KeyCheckOne::class);
		$this->assertCode('ar_invalid_db_connection', fn () => (new KeyCheckOne(['name' => 'z']))->save(), KeyCheckOne::class);
	}

	public function testDelete_ofARowWithoutPrimaryKeyThrows()
	{
		$record = KeyCheckNone::finder()->find('a = 1');
		$this->assertInstanceOf(KeyCheckNone::class, $record);
		$this->assertCode('ar_no_primary_key_found', fn () => $record->delete(), 'kc_none');
		$this->assertSame(1, $this->rowCount('kc_none'));
	}

	public function testFindByPk_singleKeyAcceptsOneValue()
	{
		$this->assertSame('x', KeyCheckOne::finder()->findByPk(1)->name);
		$this->assertSame('y', KeyCheckOne::finder()->findByPk([2])->name);
		$this->assertSame('y', KeyCheckOne::finder()->findByPk(['id' => 2])->name);
		$this->assertNull(KeyCheckOne::finder()->findByPk(9));
		$this->assertNull(KeyCheckOne::finder()->findByPk(null));
	}

	public function testFindByPk_singleKeyRefusesSeveralValues()
	{
		$this->assertCode('ar_primary_key_is_scalar', fn () => KeyCheckOne::finder()->findByPk(1, 2), "'id'");
		$this->assertCode('ar_primary_key_is_scalar', fn () => KeyCheckOne::finder()->findByPk([1, 2]), '1, 2');
		$this->assertCode('ar_primary_key_is_scalar', fn () => KeyCheckOne::finder()->findByPk([1, 2]), 'kc_one');
	}

	public function testFindAllAndDelete_singleKeyTakeSeveralValues()
	{
		$this->assertCount(2, KeyCheckOne::finder()->findAllByPks(1, 2));
		$this->assertCount(2, KeyCheckOne::finder()->findAllByPks([1, 2]));
		$this->assertSame(2, KeyCheckOne::finder()->deleteByPk(1, 2));
		$this->assertSame(0, $this->rowCount('kc_one'));
	}

	public function testFindByPk_compositeKeyAcceptsOneValuePerColumn()
	{
		$this->assertSame('x', KeyCheckTwo::finder()->findByPk(1, 2)->v);
		$this->assertSame('y', KeyCheckTwo::finder()->findByPk([3, 4])->v);
		$this->assertSame('y', KeyCheckTwo::finder()->findByPk(['a' => 3, 'b' => 4])->v);
		$this->assertCount(2, KeyCheckTwo::finder()->findAllByPks([1, 2], [3, 4]));
		$this->assertCount(2, KeyCheckTwo::finder()->findAllByPks([[1, 2], [3, 4]]));
		$this->assertCount(1, KeyCheckTwo::finder()->findAllByPks([1, 2]));
	}

	public static function mismatchProvider(): array
	{
		return [
			'find, too few' => [fn () => KeyCheckTwo::finder()->findByPk(1)],
			'find, too few in an array' => [fn () => KeyCheckTwo::finder()->findByPk([1])],
			'find, too many' => [fn () => KeyCheckTwo::finder()->findByPk(1, 2, 3)],
			'find all, too few' => [fn () => KeyCheckTwo::finder()->findAllByPks([1])],
			'find all, too many' => [fn () => KeyCheckTwo::finder()->findAllByPks([1, 2, 3])],
			'find all, second set short' => [fn () => KeyCheckTwo::finder()->findAllByPks([1, 2], [3])],
			'find all, second set long' => [fn () => KeyCheckTwo::finder()->findAllByPks([[1, 2], [3, 4, 5]])],
			'find all, second set scalar' => [fn () => KeyCheckTwo::finder()->findAllByPks([[1, 2], 3])],
			'delete, too few' => [fn () => KeyCheckTwo::finder()->deleteByPk([1])],
			'delete, too many' => [fn () => KeyCheckTwo::finder()->deleteByPk([1, 2, 3])],
			'delete, second set short' => [fn () => KeyCheckTwo::finder()->deleteByPk([1, 2], [3])],
			'delete all, second set short' => [fn () => KeyCheckTwo::finder()->deleteAllByPks([[1, 2], [3]])],
		];
	}

	/**
	 * @dataProvider mismatchProvider
	 */
	public function testCompositeKey_refusesAWrongValueCount(callable $call)
	{
		$this->assertCode('ar_pk_value_count_mismatch', $call, 'kc_two');
		$this->assertSame(2, $this->rowCount('kc_two'));
	}

	public function testDeleteByPk_compositeKeyDeletesTheRows()
	{
		$this->assertSame(1, KeyCheckTwo::finder()->deleteByPk([1, 2]));
		$this->assertSame(1, KeyCheckTwo::finder()->deleteByPk([[3, 4]]));
		$this->assertSame(0, $this->rowCount('kc_two'));
	}

	public function testEmptyValueListsAreLeftToTheCommand()
	{
		$this->assertSame(0, KeyCheckOne::finder()->deleteAllByPks([]));
		$this->assertSame(0, KeyCheckTwo::finder()->deleteAllByPks([]));
		$this->assertSame(2, $this->rowCount('kc_one'));
		$this->assertSame(2, $this->rowCount('kc_two'));
	}
}
