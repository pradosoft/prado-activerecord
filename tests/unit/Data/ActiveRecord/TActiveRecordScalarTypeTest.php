<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\TDbConnection;

#[TRecordTable('st_item')]
class StItem extends TActiveRecord
{
	public ?int $id = null;
	public ?int $qty = null;
	public ?float $price = null;
	public ?bool $active = null;
	public ?string $code = null;
	public $loose;

	public static ?TDbConnection $conn = null;

	public function getDbConnection()
	{
		return self::$conn;
	}
}

/**
 * The package declares strict types, so a record converts the value a driver returns
 * to the declared scalar type of the property.
 */
class TActiveRecordScalarTypeTest extends TestCase
{
	protected function setUp(): void
	{
		StItem::$conn = new TDbConnection('sqlite::memory:');
		StItem::$conn->setActive(true);
		StItem::$conn->createCommand('CREATE TABLE st_item (id integer PRIMARY KEY, qty varchar(10), price varchar(10), active integer, code integer, loose varchar(10))')->execute();
	}

	public function testDefinition_listsTheScalarTypedProperties()
	{
		$this->assertSame(
			['id' => 'int', 'qty' => 'int', 'price' => 'float', 'active' => 'bool', 'code' => 'string'],
			StItem::getRecordDefinition()->getScalarPropertyTypes()
		);
	}

	public static function provideValues(): array
	{
		return [
			'numeric string to int' => ['qty', '12', 12],
			'whole decimal string to int' => ['qty', '12.0', 12],
			'whole float to int' => ['qty', 7.0, 7],
			'bool to int' => ['qty', true, 1],
			'int stays int' => ['qty', 3, 3],
			'numeric string to float' => ['price', '1.50', 1.5],
			'int to float' => ['price', 2, 2.0],
			'bool to float' => ['price', true, 1.0],
			'negative whole float to int' => ['qty', -3.0, -3],
			'exponent string to int' => ['qty', '1e2', 100],
			'int to bool' => ['active', 1, true],
			'zero to bool' => ['active', 0, false],
			'string to bool' => ['active', '0', false],
			'int to string' => ['code', 42, '42'],
			'float to string' => ['code', 1.5, '1.5'],
			'bool to string' => ['code', true, '1'],
			'null stays null' => ['qty', null, null],
			'untyped keeps the value' => ['loose', '12', '12'],
		];
	}

	/**
	 * @dataProvider provideValues
	 */
	public function testSetColumnValue_convertsToTheDeclaredType(string $property, mixed $value, mixed $expected)
	{
		$item = new StItem();
		$item->setColumnValue($property, $value);

		$this->assertSame($expected, $item->$property);
	}

	public static function provideMismatches(): array
	{
		return [
			'text into int' => ['qty', 'twelve'],
			'fraction into int' => ['qty', '1.5'],
			'fraction float into int' => ['qty', 1.5],
			'text into float' => ['price', 'cheap'],
			'float beyond the integer range into int' => ['qty', 1.0e30],
			'infinite float into int' => ['qty', INF],
			'array into float' => ['price', []],
			'array into bool' => ['active', []],
			'array into string' => ['code', []],
		];
	}

	/**
	 * @dataProvider provideMismatches
	 */
	public function testSetColumnValue_aValueThatDoesNotFitThrows(string $property, mixed $value)
	{
		$this->expectException(\TypeError::class);
		(new StItem())->setColumnValue($property, $value);
	}

	public function testFinder_readsStringsOfTheDriverIntoTypedProperties()
	{
		StItem::$conn->createCommand("INSERT INTO st_item VALUES (1, '5', '2.25', 1, 77, 'x')")->execute();

		$item = StItem::finder()->findByPk(1);

		$this->assertSame(5, $item->qty);
		$this->assertSame(2.25, $item->price);
		$this->assertTrue($item->active);
		$this->assertSame('77', $item->code);
		$this->assertFalse($item->getIsModified());

		$copy = new StItem(['id' => '9', 'qty' => '4']);
		$this->assertSame(9, $copy->id);
		$this->assertTrue($copy->save());
		$this->assertSame(4, StItem::finder()->findByPk(9)->qty);
	}
}
