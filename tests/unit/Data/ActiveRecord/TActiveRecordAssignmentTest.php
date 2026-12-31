<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\TDbConnection;
use Prado\Exceptions\TInvalidOperationException;

class AsgOwner extends TActiveRecord
{
	public const TABLE = 'asg_owners';
	public static ?TDbConnection $conn = null;
	public $id;
	public $name;

	public function getDbConnection()
	{
		return self::$conn;
	}
}

class AsgItem extends TActiveRecord
{
	public const TABLE = 'asg_items';
	public static $COLUMN_MAPPING = ['note_text' => 'note'];
	public static $RELATIONS = ['owner' => [self::BELONGS_TO, AsgOwner::class, 'owner_id']];
	public static ?TDbConnection $conn = null;
	public static int $handled = 0;
	public static ?string $staticLabel = null;

	public $id;
	public $owner_id;
	public $name;

	public $note;

	public $owner;

	protected ?string $hidden = null;
	private ?string $_label = null;

	public function getDbConnection()
	{
		return self::$conn;
	}

	public function getLabel(): ?string
	{
		return $this->_label;
	}

	public function setLabel(?string $value): void
	{
		$this->_label = $value === null ? null : strtoupper($value);
	}

	public function getHidden(): ?string
	{
		return $this->hidden;
	}

	protected function setSecret($value): void
	{
		$this->hidden = $value;
	}

	public static function setShared($value): void
	{
		self::$staticLabel = $value;
	}
}

function asgHandler($sender, $param): void
{
	AsgItem::$handled++;
}

/**
 * Covers the names that data assigns to a record through the constructor,
 * copyFrom(), and setColumnValue(): columns, relations, and the setters of the
 * record class, and no member of the base classes.
 */
class TActiveRecordAssignmentTest extends TestCase
{
	private TDbConnection $_connection;

	protected function setUp(): void
	{
		$this->_connection = new TDbConnection('sqlite::memory:');
		$this->_connection->setActive(true);
		foreach ([
			'CREATE TABLE asg_owners (id INTEGER PRIMARY KEY, name VARCHAR(20))',
			'CREATE TABLE asg_items (id INTEGER PRIMARY KEY, owner_id INTEGER, name VARCHAR(20), note_text VARCHAR(20))',
			"INSERT INTO asg_owners VALUES (1, 'Ann')",
			"INSERT INTO asg_items VALUES (1, 1, 'kept', 'note')",
		] as $sql) {
			$this->_connection->createCommand($sql)->execute();
		}
		AsgItem::$conn = AsgOwner::$conn = $this->_connection;
		AsgItem::$handled = 0;
		AsgItem::$staticLabel = null;
	}

	protected function tearDown(): void
	{
		AsgItem::$conn = AsgOwner::$conn = null;
		$this->_connection->setActive(false);
	}

	private function state(TActiveRecord $record): int
	{
		return (new \ReflectionProperty(TActiveRecord::class, '_recordState'))->getValue($record);
	}

	private function storedName(int $id): ?string
	{
		$name = $this->_connection->createCommand('SELECT name FROM asg_items WHERE id = ' . $id)->queryScalar();
		return $name === false ? null : $name;
	}

	public function testData_setsColumnsRelationsAndRecordSetters()
	{
		$owner = new AsgOwner(['id' => 5, 'name' => 'Ben']);
		$item = new AsgItem(['name' => 'first', 'note_text' => 'mapped', 'owner' => $owner, 'Label' => 'tag']);

		$this->assertSame('first', $item->name);
		$this->assertSame('mapped', $item->note, 'A mapped column sets its property.');
		$this->assertSame($owner, $item->owner);
		$this->assertSame('TAG', $item->getLabel(), 'A setter of the record class is called.');

		$item->copyFrom(['NAME' => 'upper', 'Note_Text' => 'mixed', 'note' => 'by property', 'label' => 'lower']);
		$this->assertSame('upper', $item->name, 'A column name matches without regard to case.');
		$this->assertSame('by property', $item->note);
		$this->assertSame('LOWER', $item->getLabel(), 'A setter name matches without regard to case, as a PHP method does.');

		$item->setColumnValue('name', 'direct');
		$item->setColumnValue('Label', 'again');
		$this->assertSame('direct', $item->name);
		$this->assertSame('AGAIN', $item->getLabel(), 'An accepted name is accepted again.');
		$this->assertTrue($item->save());
		$this->assertSame('direct', $this->storedName((int) $item->id));
	}

	public function testData_copiesThePublicPropertiesOfAnObject()
	{
		$source = new AsgItem(['name' => 'source', 'note' => 'n']);
		$item = new AsgItem();
		$item->copyFrom($source);

		$this->assertSame('source', $item->name);
		$this->assertSame('n', $item->note);
		$this->assertSame(TActiveRecord::STATE_NEW, $this->state($item));
	}

	public static function refusedNameProvider(): array
	{
		return [
			'event' => ['OnInsert'],
			'event, lower case' => ['oninsert'],
			'event of a delete' => ['OnDelete'],
			'private state' => ['_recordState'],
			'private connection' => ['_connection'],
			'private snapshot' => ['_recordSnapshot'],
			'event list of the component' => ['_e'],
			'setter of TActiveRecord' => ['DbConnection'],
			'setter of TActiveRecord, lower case' => ['dbconnection'],
			'snapshot setter' => ['RecordSnapshot'],
			'record set setter' => ['RecordSet'],
			'invalid finder result setter' => ['InvalidFinderResult'],
			'protected property of the class' => ['hidden'],
			'protected setter of the class' => ['Secret'],
			'static setter of the class' => ['Shared'],
			'static property' => ['handled'],
			'unknown' => ['nope'],
			'empty' => [''],
			'not a name' => ['Label()'],
			'not a name, with a space' => ['Label x'],
			'number' => ['0'],
		];
	}

	/**
	 * @dataProvider refusedNameProvider
	 */
	public function testData_setsNoOtherMember(string $name)
	{
		$item = new AsgItem(['name' => 'new']);
		$this->assertFalse($item->getIsColumnAssignable($name));

		foreach ([fn () => $item->setColumnValue($name, 'asgHandler'), fn () => $item->copyFrom([$name => 'asgHandler']), fn () => new AsgItem([$name => 'asgHandler'])] as $assign) {
			try {
				$assign();
				$this->fail('Data set ' . $name . '.');
			} catch (TInvalidOperationException $e) {
				$this->assertSame('component_property_undefined', $e->getErrorCode());
			}
		}
		$this->assertTrue($item->save());
		$this->assertSame(0, AsgItem::$handled, 'No handler of the data runs.');
		$this->assertSame($this->_connection, $item->getDbConnection());
		$this->assertNull($item->getHidden());
		$this->assertNull(AsgItem::$staticLabel);
	}

	public function testData_attachesNoEventHandler()
	{
		$item = new AsgItem(['name' => 'new']);
		try {
			$item->copyFrom(['OnInsert' => 'Prado\\Test\\Unit\\Data\\ActiveRecord\\asgHandler']);
			$this->fail('An event was set.');
		} catch (TInvalidOperationException) {
		}
		$this->assertSame(0, $item->getEventHandlers('OnInsert')->getCount());
		$this->assertTrue($item->save());
		$this->assertSame(0, AsgItem::$handled);

		$other = new AsgItem(['name' => 'again']);
		$other->attachEventHandler('OnInsert', 'Prado\\Test\\Unit\\Data\\ActiveRecord\\asgHandler');
		$this->assertTrue($other->save());
		$this->assertSame(1, AsgItem::$handled, 'The application attaches a handler itself.');
	}

	public function testData_doesNotTurnANewRecordIntoAnUpdate()
	{
		try {
			new AsgItem(['id' => 1, 'name' => 'overwritten', '_recordState' => TActiveRecord::STATE_LOADED]);
			$this->fail('The record state was set.');
		} catch (TInvalidOperationException $e) {
			$this->assertSame('component_property_undefined', $e->getErrorCode());
		}
		$this->assertSame('kept', $this->storedName(1));

		$item = new AsgItem(['id' => 1, 'name' => 'overwritten']);
		$this->assertSame(TActiveRecord::STATE_NEW, $this->state($item));
		try {
			$item->save();
			$this->fail('The insert of an existing key ran.');
		} catch (\Throwable) {
		}
		$this->assertSame('kept', $this->storedName(1), 'A new record inserts; it does not replace row 1.');
	}

	public function testRefusedNames_areNotKept()
	{
		$item = new AsgItem();
		$item->getIsColumnAssignable('name');
		$property = new \ReflectionProperty(TActiveRecord::class, '_assignableNames');
		$before = $property->getValue()[AsgItem::class];
		$this->assertArrayHasKey('name', $before);

		for ($i = 0; $i < 50; $i++) {
			$this->assertFalse($item->getIsColumnAssignable('made_up_' . $i));
		}
		$this->assertSame($before, $property->getValue()[AsgItem::class], 'Names from data do not grow the list of the class.');
		$this->assertTrue($item->getIsColumnAssignable('name'));
		$this->assertTrue($item->getIsColumnAssignable('owner'));
		$this->assertTrue($item->getIsColumnAssignable('Label'));
		$this->assertTrue($item->getIsColumnAssignable('Label'));
	}
}
