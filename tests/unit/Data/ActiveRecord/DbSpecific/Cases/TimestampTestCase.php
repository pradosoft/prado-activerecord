<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\StampNoteRecord;

/**
 * Covers TRecordCreatedAt, TRecordUpdatedAt, and TRecordDeletedAt on a server: the
 * times a save writes, the soft delete of a record, of keys, and of a query, the rows
 * the finders and queries read, restore, and forceDelete. Each test writes the
 * stamp_notes rows 981 to 984 and removes them.
 */
abstract class TimestampTestCase extends ActiveRecordDbTestCase
{
	private const IDS = [981, 982, 983, 984];

	protected function getTestTables(): array
	{
		return ['stamp_notes'];
	}

	protected function getRecordClasses(): array
	{
		return [StampNoteRecord::class];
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
}
