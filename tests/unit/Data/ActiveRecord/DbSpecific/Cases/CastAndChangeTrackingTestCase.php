<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use DateTimeImmutable;
use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\CastItemPriority;
use Prado\Test\Unit\Data\ActiveRecord\Records\CastItemRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\CastItemStatus;

/**
 * Covers the column casts and change tracking on a server: enum, date and time, and
 * JSON values written and read back, the database form of a value, and updates that
 * write the modified columns. Each test writes the cast_items rows it uses and
 * removes them.
 */
abstract class CastAndChangeTrackingTestCase extends ActiveRecordDbTestCase
{
	/** @var string[] the SQL of the commands created since {@see recordSql()}. */
	private array $sql = [];
	private $handler;

	protected function getTestTables(): array
	{
		return ['cast_items'];
	}

	protected function getRecordClasses(): array
	{
		return [CastItemRecord::class];
	}

	protected function tearDown(): void
	{
		if ($this->handler !== null) {
			TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand->remove($this->handler);
			$this->handler = null;
		}
		parent::tearDown();
	}

	private function recordSql(): void
	{
		$this->sql = [];
		if ($this->handler === null) {
			$this->handler = function ($sender, $param) {
				$this->sql[] = $param->getCommand()->getText();
			};
			TActiveRecordManager::getInstance()->getRecordGateway()->OnCreateCommand[] = $this->handler;
		}
	}

	private function assertUpdateWrites(array $written, array $untouched): void
	{
		$this->assertCount(1, $this->sql);
		$this->assertStringStartsWith('UPDATE', ltrim($this->sql[0]));
		foreach ($written as $column) {
			$this->assertTrue(stripos($this->sql[0], $column) !== false, "The update writes {$column}: " . $this->sql[0]);
		}
		foreach ($untouched as $column) {
			$this->assertFalse(stripos($this->sql[0], $column), "The update leaves {$column}: " . $this->sql[0]);
		}
	}

	private function insertItem(int $id, array $values = []): CastItemRecord
	{
		$this->removeItems($id);
		$item = new CastItemRecord();
		$item->id = $id;
		$item->name = 'item';
		foreach ($values as $name => $value) {
			$item->$name = $value;
		}
		$this->assertTrue($item->save());
		return $item;
	}

	private function removeItems(int ...$ids): void
	{
		CastItemRecord::finder()->deleteByPk($ids);
	}

	private function findItem(int $id): ?CastItemRecord
	{
		return CastItemRecord::finder()->findByPk($id);
	}

	private function scalar(string $column, int $id)
	{
		return static::$connection->createCommand("SELECT {$column} FROM cast_items WHERE item_id = {$id}")->queryScalar();
	}

	public function test_enum_values_are_stored_as_their_backing_values()
	{
		try {
			$this->insertItem(921, ['status' => CastItemStatus::Banned, 'priority' => CastItemPriority::High]);
			$this->assertSame('banned', $this->scalar('item_status', 921));
			$this->assertEquals(2, $this->scalar('priority', 921));

			$item = $this->findItem(921);
			$this->assertSame(921, $item->id);
			$this->assertSame(CastItemStatus::Banned, $item->status);
			$this->assertSame(CastItemPriority::High, $item->priority);
			$this->assertSame('banned', $item->getColumnValue('item_status'));
			$this->assertFalse($item->getIsModified());
		} finally {
			$this->removeItems(921);
		}
	}

	public function test_unset_values_read_as_the_defaults_and_null()
	{
		try {
			$this->insertItem(922);
			$item = $this->findItem(922);
			$this->assertSame(CastItemStatus::Active, $item->status);
			$this->assertNull($item->priority);
			$this->assertNull($item->created);
			$this->assertNull($item->settings);
			$this->assertSame('none', $item->note);
		} finally {
			$this->removeItems(922);
		}
	}

	public function test_date_time_round_trips_through_the_server_type()
	{
		try {
			$created = new DateTimeImmutable('2024-03-05 10:20:30');
			$this->insertItem(923, ['created' => $created]);

			$item = $this->findItem(923);
			$this->assertInstanceOf(DateTimeImmutable::class, $item->created);
			$this->assertSame('2024-03-05 10:20:30', $item->created->format('Y-m-d H:i:s'));
			$this->assertFalse($item->getIsModified());

			$item->created = $item->created->modify('+1 day');
			$this->recordSql();
			$this->assertTrue((bool) $item->save());
			$this->assertUpdateWrites(['created_at'], ['item_name', 'item_status', 'settings']);
			$this->assertSame('2024-03-06 10:20:30', $this->findItem(923)->created->format('Y-m-d H:i:s'));
		} finally {
			$this->removeItems(923);
		}
	}

	public function test_json_round_trips_and_a_change_in_place_is_written()
	{
		try {
			$settings = ['theme' => 'dark', 'sizes' => [1, 2], 'nested' => ['on' => true]];
			$this->insertItem(924, ['settings' => $settings]);

			$item = $this->findItem(924);
			$this->assertEquals($settings, $item->settings);
			$this->assertFalse($item->getIsModified());

			$this->recordSql();
			$this->assertTrue($item->save());
			$this->assertSame([], $this->sql);

			$item->settings['theme'] = 'light';
			$this->assertSame(['settings'], $item->getModifiedPropertyNames());
			$this->assertTrue((bool) $item->save());
			$this->assertUpdateWrites(['settings'], ['item_name', 'item_status', 'created_at']);

			$settings['theme'] = 'light';
			$this->assertEquals($settings, $this->findItem(924)->settings);
		} finally {
			$this->removeItems(924);
		}
	}

	public function test_update_writes_the_modified_columns()
	{
		try {
			$this->insertItem(925, ['status' => CastItemStatus::Banned, 'priority' => CastItemPriority::Low]);
			$item = $this->findItem(925);

			$this->recordSql();
			$this->assertTrue($item->save());
			$this->assertSame([], $this->sql);

			$item->name = 'renamed';
			$this->assertTrue($item->getIsColumnModified('item_name'));
			$this->assertSame('item', $item->getOriginalColumnValue('item_name'));
			$this->assertTrue((bool) $item->save());
			$this->assertUpdateWrites(['item_name'], ['item_status', 'priority', 'created_at', 'settings', 'note']);
			$this->assertFalse($item->getIsModified());

			$item->status = CastItemStatus::Active;
			$item->priority = CastItemPriority::High;
			$this->recordSql();
			$this->assertTrue((bool) $item->save());
			$this->assertUpdateWrites(['item_status', 'priority'], ['item_name', 'created_at', 'settings', 'note']);

			$read = $this->findItem(925);
			$this->assertSame('renamed', $read->name);
			$this->assertSame(CastItemStatus::Active, $read->status);
			$this->assertSame(CastItemPriority::High, $read->priority);
		} finally {
			$this->removeItems(925);
		}
	}

	public function test_inserted_record_updates_the_modified_columns_and_keeps_a_column_default()
	{
		try {
			$item = $this->insertItem(926);
			$this->assertFalse($item->getIsModified());
			$this->assertNull($item->note);

			$item->name = 'renamed';
			$this->recordSql();
			$this->assertTrue((bool) $item->save());
			$this->assertUpdateWrites(['item_name'], ['note', 'item_status']);
			$this->assertSame('none', $this->scalar('note', 926));
		} finally {
			$this->removeItems(926);
		}
	}

	public function test_two_records_of_a_row_keep_each_others_changes()
	{
		try {
			$this->insertItem(927);
			$first = $this->findItem(927);
			$second = $this->findItem(927);

			$first->name = 'first';
			$first->save();
			$second->status = CastItemStatus::Banned;
			$second->save();

			$read = $this->findItem(927);
			$this->assertSame('first', $read->name);
			$this->assertSame(CastItemStatus::Banned, $read->status);
		} finally {
			$this->removeItems(927);
		}
	}

	public function test_a_value_set_to_null_is_written()
	{
		$this->requireFeature('null_parameters', 'The driver does not bind a NULL parameter.');
		try {
			$this->insertItem(928, ['priority' => CastItemPriority::High, 'settings' => ['a' => 1], 'created' => new DateTimeImmutable('2024-03-05 10:20:30')]);
			$item = $this->findItem(928);
			$item->priority = null;
			$item->settings = null;
			$item->created = null;
			$this->recordSql();
			$this->assertTrue((bool) $item->save());
			$this->assertUpdateWrites(['priority', 'settings', 'created_at'], ['item_name', 'item_status']);

			$read = $this->findItem(928);
			$this->assertNull($read->priority);
			$this->assertNull($read->settings);
			$this->assertNull($read->created);
		} finally {
			$this->removeItems(928);
		}
	}

	public function test_a_record_without_a_snapshot_writes_every_column()
	{
		try {
			$this->insertItem(929, ['priority' => CastItemPriority::Low]);
			$item = $this->findItem(929);
			$item->setRecordSnapshot(null);
			$item->name = 'renamed';
			$this->recordSql();
			$this->assertTrue((bool) $item->save());
			$this->assertUpdateWrites(['item_name', 'item_status', 'priority'], []);
			$this->assertSame('renamed', $this->findItem(929)->name);
		} finally {
			$this->removeItems(929);
		}
	}
}
