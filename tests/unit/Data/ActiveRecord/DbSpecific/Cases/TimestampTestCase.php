<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use DateTime;
use DateTimeImmutable;
use Prado\Test\Unit\Data\ActiveRecord\Records\StampEventRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\StampNoteRecord;

/**
 * Covers TRecordCreatedAt, TRecordUpdatedAt, and TRecordDeletedAt on a server: the
 * times a save writes, the soft delete of a record, of keys, and of a query, the rows
 * the finders and queries read, restore, and forceDelete. Each test writes the
 * stamp_notes rows 981 to 984 and removes them. The stamp_notes columns hold Unix
 * times; the stamp_events rows 991 to 993 repeat the writes over the server's date
 * and time column type.
 */
abstract class TimestampTestCase extends ActiveRecordDbTestCase
{
	private const IDS = [981, 982, 983, 984];

	protected function getTestTables(): array
	{
		return ['stamp_notes', 'stamp_events'];
	}

	protected function getRecordClasses(): array
	{
		return [StampNoteRecord::class, StampEventRecord::class];
	}

	protected function setUp(): void
	{
		parent::setUp();
		$this->removeNotes();
		StampNoteRecord::$now = 1700000000;
		foreach ([981 => 'one', 982 => 'two', 983 => 'three'] as $id => $title) {
			$this->assertTrue((new StampNoteRecord(['id' => $id, 'title' => $title]))->save());
		}
	}

	protected function tearDown(): void
	{
		$this->removeNotes();
		parent::tearDown();
	}

	private function removeNotes(): void
	{
		StampNoteRecord::query()->whereIn('id', self::IDS)->withDeleted()->forceDelete();
		StampEventRecord::query()->whereIn('id', [991, 992, 993])->withDeleted()->forceDelete();
	}

	private function saveEvent(int $id, string $title, string $now): StampEventRecord
	{
		StampEventRecord::$now = $now;
		$event = new StampEventRecord(['id' => $id, 'title' => $title]);
		$this->assertTrue($event->save());
		return $event;
	}

	private function findEvent(int $id): ?StampEventRecord
	{
		return StampEventRecord::query()->where('id', $id)->withDeleted()->one();
	}

	/** @return int[] the ids a query reads, in order. */
	private function ids($query): array
	{
		return array_map(fn ($note) => $note->id, $query->whereIn('id', self::IDS)->orderBy('id')->all());
	}

	public function test_save_writes_the_created_and_updated_times()
	{
		$note = StampNoteRecord::finder()->findByPk(981);
		$this->assertSame(1700000000, $note->created);
		$this->assertSame(1700000000, $note->updated);
		$this->assertNull($note->deleted);

		StampNoteRecord::$now = 1700000500;
		$this->assertTrue($note->save());
		$this->assertSame(1700000000, StampNoteRecord::finder()->findByPk(981)->updated, 'An unmodified record keeps its time.');

		$note->title = 'changed';
		$this->assertTrue($note->save());
		$read = StampNoteRecord::finder()->findByPk(981);
		$this->assertSame('changed', $read->title);
		$this->assertSame(1700000000, $read->created);
		$this->assertSame(1700000500, $read->updated);
	}

	public function test_delete_keeps_the_row_and_the_finders_leave_it_out()
	{
		StampNoteRecord::$now = 1700000900;
		$note = StampNoteRecord::finder()->findByPk(982);
		$this->assertTrue($note->delete());
		$this->assertTrue($note->getIsSoftDeleted());
		$this->assertSame(1700000900, $note->deleted);

		$finder = StampNoteRecord::finder();
		$previous = $finder->getInvalidFinderResult();
		$finder->setInvalidFinderResult('Null');
		try {
			$this->assertNull($finder->findByPk(982));
			$this->assertNull($finder->find('note_id = ?', 982));
		} finally {
			$finder->setInvalidFinderResult($previous);
		}
		$this->assertCount(2, $finder->findAllByPks(self::IDS));
		$this->assertCount(2, $finder->findAll('note_id >= ? AND note_id <= ?', 981, 984));
		$this->assertEquals(2, $finder->count('note_id >= ? AND note_id <= ?', 981, 984));
		$this->assertSame([981, 983], $this->ids(StampNoteRecord::query()));
		$this->assertSame([981, 982, 983], $this->ids(StampNoteRecord::query()->withDeleted()));
		$this->assertSame([982], $this->ids(StampNoteRecord::query()->onlyDeleted()));
		$this->assertSame(2, StampNoteRecord::query()->whereIn('id', self::IDS)->count());
		$this->assertSame(1, StampNoteRecord::query()->whereIn('id', self::IDS)->onlyDeleted()->count());
		$this->assertEquals([['id' => 981], ['id' => 983]], StampNoteRecord::query()->whereIn('id', self::IDS)->select('id')->orderBy('id')->rows());

		$deleted = StampNoteRecord::query()->where('id', 982)->onlyDeleted()->one();
		$this->assertSame(1700000900, $deleted->deleted);
		StampNoteRecord::$now = 1700001000;
		$this->assertTrue($deleted->restore());
		$this->assertFalse($deleted->getIsSoftDeleted());
		$read = StampNoteRecord::finder()->findByPk(982);
		$this->assertNull($read->deleted);
		$this->assertSame(1700001000, $read->updated);
	}

	public function test_finder_and_query_deletes_write_the_time()
	{
		StampNoteRecord::$now = 1700002000;
		$this->assertEquals(1, StampNoteRecord::finder()->deleteByPk(981));
		$this->assertEquals(0, StampNoteRecord::finder()->deleteByPk(981), 'A deleted row is not deleted again.');
		$this->assertEquals(1, StampNoteRecord::finder()->deleteAll('title = ?', 'two'));
		$this->assertSame([983], $this->ids(StampNoteRecord::query()));

		StampNoteRecord::$now = 1700003000;
		$this->assertSame(1, StampNoteRecord::query()->whereIn('id', self::IDS)->delete());
		$this->assertSame([], $this->ids(StampNoteRecord::query()));
		$times = [];
		foreach (StampNoteRecord::query()->whereIn('id', self::IDS)->onlyDeleted()->orderBy('id')->all() as $note) {
			$times[$note->id] = $note->deleted;
		}
		$this->assertSame([981 => 1700002000, 982 => 1700002000, 983 => 1700003000], $times);
	}

	public function test_force_delete_removes_the_row()
	{
		$note = StampNoteRecord::finder()->findByPk(981);
		$this->assertTrue($note->forceDelete());
		StampNoteRecord::finder()->findByPk(982)->delete();

		$this->assertSame([982, 983], $this->ids(StampNoteRecord::query()->withDeleted()));
		$this->assertSame(1, StampNoteRecord::query()->whereIn('id', self::IDS)->onlyDeleted()->forceDelete());
		$this->assertSame([983], $this->ids(StampNoteRecord::query()->withDeleted()));
	}

	public function test_set_based_writes_add_the_times()
	{
		StampNoteRecord::$now = 1700004000;
		$this->assertSame(1, StampNoteRecord::query()->insert([['id' => 984, 'title' => 'four']]));
		$four = StampNoteRecord::finder()->findByPk(984);
		$this->assertSame(1700004000, $four->created);
		$this->assertSame(1700004000, $four->updated);

		StampNoteRecord::finder()->findByPk(983)->delete();
		StampNoteRecord::$now = 1700005000;
		$this->assertSame(3, StampNoteRecord::query()->whereIn('id', self::IDS)->update(['title' => 'bulk']));
		$this->assertSame(1700005000, StampNoteRecord::finder()->findByPk(981)->updated);
		$three = StampNoteRecord::query()->where('id', 983)->onlyDeleted()->one();
		$this->assertSame('three', $three->title, 'update() leaves a deleted row.');
		$this->assertSame(1, StampNoteRecord::query()->where('id', 981)->update(['title' => 'kept', 'updated' => 5]));
		$this->assertSame(5, StampNoteRecord::finder()->findByPk(981)->updated);
	}

	public function test_date_columns_hold_the_created_and_updated_times()
	{
		$this->saveEvent(991, 'one', '2024-03-01 10:00:00');
		$event = $this->findEvent(991);
		$this->assertInstanceOf(DateTimeImmutable::class, $event->created);
		$this->assertInstanceOf(DateTime::class, $event->updated);
		$this->assertSame('2024-03-01 10:00:00', $event->created->format('Y-m-d H:i:s'));
		$this->assertSame('2024-03-01 10:00:00', $event->updated->format('Y-m-d H:i:s'));
		$this->assertNull($event->deleted);
		$this->assertFalse($event->getIsModified());

		StampEventRecord::$now = '2024-03-02 11:30:15';
		$this->assertTrue($event->save());
		$this->assertSame('2024-03-01 10:00:00', $this->findEvent(991)->updated->format('Y-m-d H:i:s'), 'An unmodified record keeps its time.');
		$event->title = 'changed';
		$this->assertTrue($event->save());
		$read = $this->findEvent(991);
		$this->assertSame('2024-03-01 10:00:00', $read->created->format('Y-m-d H:i:s'));
		$this->assertSame('2024-03-02 11:30:15', $read->updated->format('Y-m-d H:i:s'));

		$read->title = 'again';
		$read->updated = new DateTime('2020-02-02 02:02:02');
		$this->assertTrue($read->save());
		$this->assertSame('2020-02-02 02:02:02', $this->findEvent(991)->updated->format('Y-m-d H:i:s'), 'An assigned time is kept.');
	}

	public function test_date_columns_soft_delete_restore_and_purge()
	{
		$this->saveEvent(991, 'one', '2024-03-01 10:00:00');
		$this->saveEvent(992, 'two', '2024-03-01 10:00:00');
		$this->saveEvent(993, 'three', '2024-03-01 10:00:00');
		$ids = fn ($query) => array_map(fn ($e) => $e->id, $query->whereIn('id', [991, 992, 993])->orderBy('id')->all());

		StampEventRecord::$now = '2024-04-01 00:00:00';
		$this->assertTrue($this->findEvent(991)->delete());
		StampEventRecord::$now = '2024-06-01 12:00:00';
		$this->assertEquals(1, StampEventRecord::finder()->deleteByPk(992));
		$this->assertSame([993], $ids(StampEventRecord::query()));
		$this->assertSame([991, 992], $ids(StampEventRecord::query()->onlyDeleted()));
		$this->assertSame('2024-04-01 00:00:00', $this->findEvent(991)->deleted->format('Y-m-d H:i:s'));
		$this->assertSame('2024-06-01 12:00:00', $this->findEvent(992)->deleted->format('Y-m-d H:i:s'));
		$this->assertSame('2024-03-01 10:00:00', $this->findEvent(991)->updated->format('Y-m-d H:i:s'), 'A soft delete is not an update.');

		$this->assertSame([991], $ids(StampEventRecord::query()->onlyDeleted()->where('deleted', '<', new DateTimeImmutable('2024-05-01 00:00:00'))));
		StampEventRecord::$now = '2024-07-01 08:00:00';
		$this->assertSame(1, StampEventRecord::query()->where('id', 993)->delete());
		$this->assertSame('2024-07-01 08:00:00', $this->findEvent(993)->deleted->format('Y-m-d H:i:s'));

		StampEventRecord::$now = '2024-08-01 09:00:00';
		$two = $this->findEvent(992);
		$this->assertTrue($two->getIsSoftDeleted());
		$this->assertTrue($two->restore());
		$read = StampEventRecord::finder()->findByPk(992);
		$this->assertNull($read->deleted);
		$this->assertSame('2024-08-01 09:00:00', $read->updated->format('Y-m-d H:i:s'));

		$purged = StampEventRecord::query()->whereIn('id', [991, 992, 993])->onlyDeleted()
			->where('deleted', '<', new DateTimeImmutable('2024-05-01 00:00:00'))->forceDelete();
		$this->assertSame(1, $purged);
		$this->assertSame([992, 993], $ids(StampEventRecord::query()->withDeleted()));
	}

	public function test_date_columns_set_based_writes_add_the_times()
	{
		StampEventRecord::$now = '2024-09-01 07:00:00';
		$this->assertSame(2, StampEventRecord::query()->insert([
			['id' => 991, 'title' => 'one'],
			['id' => 992, 'title' => 'two'],
		]));
		$one = $this->findEvent(991);
		$this->assertSame('2024-09-01 07:00:00', $one->created->format('Y-m-d H:i:s'));
		$this->assertSame('2024-09-01 07:00:00', $one->updated->format('Y-m-d H:i:s'));

		$this->assertSame(1, StampEventRecord::query()->insert([
			['id' => 993, 'title' => 'three', 'created' => new DateTimeImmutable('2019-01-01 01:01:01')],
		]));
		$this->assertSame('2019-01-01 01:01:01', $this->findEvent(993)->created->format('Y-m-d H:i:s'));

		StampEventRecord::$now = '2024-09-02 08:00:00';
		$this->assertSame(2, StampEventRecord::query()->whereIn('id', [991, 992])->update(['title' => 'bulk']));
		$this->assertSame('2024-09-02 08:00:00', $this->findEvent(992)->updated->format('Y-m-d H:i:s'));
		$this->assertSame('2024-09-01 07:00:00', $this->findEvent(993)->updated->format('Y-m-d H:i:s'));
	}
}
