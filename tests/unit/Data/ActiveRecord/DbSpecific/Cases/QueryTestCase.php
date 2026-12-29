<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use DateTimeImmutable;
use Prado\Data\ActiveRecord\TActiveRecordQuery;
use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\CastItemPriority;
use Prado\Test\Unit\Data\ActiveRecord\Records\CastItemRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\CastItemStatus;

/**
 * Covers TActiveRecordQuery on a server: bound comparisons, NULL tests, IN lists,
 * ranges, groups, raw conditions, values that pass through a cast, ordering with a
 * limit and an offset, counts, aggregates, and delete. Each test writes the
 * cast_items rows 941 to 945 and removes them.
 */
abstract class QueryTestCase extends ActiveRecordDbTestCase
{
	private const IDS = [941, 942, 943, 944, 945];

	protected function getTestTables(): array
	{
		return ['cast_items'];
	}

	protected function getRecordClasses(): array
	{
		return [CastItemRecord::class];
	}

	protected function setUp(): void
	{
		parent::setUp();
		$this->removeItems();
		$this->insertItem(941, 'alpha', CastItemStatus::Active, CastItemPriority::Low, '2024-01-10 08:00:00');
		$this->insertItem(942, 'beta', CastItemStatus::Banned, CastItemPriority::High, '2024-02-10 08:00:00');
		$this->insertItem(943, 'gamma', CastItemStatus::Active, CastItemPriority::High, '2024-03-10 08:00:00');
		$this->insertItem(944, 'delta', CastItemStatus::Active, null, null);
		$this->insertItem(945, "o'neil?", CastItemStatus::Banned, CastItemPriority::Low, '2024-05-10 08:00:00');
	}

	protected function tearDown(): void
	{
		$this->removeItems();
		parent::tearDown();
	}

	private function insertItem(int $id, string $name, CastItemStatus $status, ?CastItemPriority $priority, ?string $created): void
	{
		$item = new CastItemRecord();
		$item->id = $id;
		$item->name = $name;
		$item->status = $status;
		if ($priority !== null) {
			$item->priority = $priority;
		}
		if ($created !== null) {
			$item->created = new DateTimeImmutable($created);
		}
		$this->assertTrue((bool) $item->save());
	}

	private function removeItems(): void
	{
		CastItemRecord::finder()->deleteByPk(self::IDS);
	}

	/** @return TActiveRecordQuery<CastItemRecord> a query over the rows of this case. */
	private function query(): TActiveRecordQuery
	{
		return CastItemRecord::query()->whereBetween('id', 941, 945);
	}

	private function ids(TActiveRecordQuery $query): array
	{
		return array_map(fn ($item) => $item->id, $query->orderBy('id')->all());
	}

	public function test_comparisons_bind_their_values()
	{
		$this->assertSame([941], $this->ids($this->query()->where('name', 'alpha')));
		$this->assertSame([945], $this->ids($this->query()->where('name', "o'neil?")));
		$this->assertSame([], $this->ids($this->query()->where('name', "x' OR '1'='1")));
		$this->assertSame([943, 944, 945], $this->ids($this->query()->where('id', '>', 942)));
		$this->assertSame([941, 942], $this->ids($this->query()->where('id', '<=', 942)));
		$this->assertSame([941, 943, 944, 945], $this->ids($this->query()->where('id', '<>', 942)));
		$this->assertSame([942, 944], $this->ids($this->query()->where('name', 'LIKE', '%ta')));
		$this->assertSame([941, 943, 945], $this->ids($this->query()->where('name', 'NOT LIKE', '%ta')));
		$this->assertSame([942], $this->ids($this->query()->where(['name' => 'beta', 'id' => 942])));
	}

	public function test_null_compares_without_a_parameter()
	{
		$this->assertSame([944], $this->ids($this->query()->where('priority', null)));
		$this->assertSame([944], $this->ids($this->query()->whereNull('created')));
		$this->assertSame([941, 942, 943, 945], $this->ids($this->query()->whereNotNull('priority')));
		$this->assertSame([941, 942, 943, 945], $this->ids($this->query()->where('created', '<>', null)));
		$this->assertSame([944], $this->ids($this->query()->where(['priority' => null, 'name' => 'delta'])));
	}

	public function test_in_lists()
	{
		$this->assertSame([941, 943], $this->ids($this->query()->whereIn('id', [941, 943, 999])));
		$this->assertSame([942, 944, 945], $this->ids($this->query()->whereNotIn('id', [941, 943])));
		$this->assertSame([941, 942], $this->ids($this->query()->whereIn('name', ['alpha', 'beta'])));
		$this->assertSame([], $this->ids($this->query()->whereIn('id', [])));
		$this->assertSame(5, $this->query()->whereNotIn('id', [])->count());
	}

	public function test_in_list_longer_than_one_list()
	{
		$ids = range(1, TActiveRecordQuery::IN_LIST_SIZE + 200);

		$this->assertSame(self::IDS, $this->ids($this->query()->whereIn('id', $ids)));
		$this->assertSame(0, $this->query()->whereNotIn('id', $ids)->count());
	}

	public function test_groups_and_or()
	{
		$query = $this->query()
			->where('status', CastItemStatus::Active)
			->where(fn (TActiveRecordQuery $q) => $q->where('name', 'alpha')->orWhere('priority', CastItemPriority::High));
		$this->assertSame([941, 943], $this->ids($query));

		$this->assertSame([941, 942, 945], $this->ids($this->query()->where('name', 'alpha')->orWhere('status', CastItemStatus::Banned)));
		$this->assertSame([941, 944], $this->ids($this->query()->where('name', 'alpha')->orWhereNull('priority')));
	}

	public function test_raw_condition_with_listed_and_named_values()
	{
		$this->assertSame([942, 943], $this->ids($this->query()->whereRaw('item_id > ? AND item_id < ?', [941, 944])));
		$this->assertSame([945], $this->ids($this->query()->whereRaw("item_name = 'o''neil?' AND item_id > ?", [900])));
		$this->assertSame([941, 945], $this->ids($this->query()->whereRaw('item_id = :first', [':first' => 941])->orWhereRaw('item_id = :last', ['last' => 945])));
	}

	public function test_values_pass_through_the_cast_of_the_property()
	{
		$this->assertSame([942, 945], $this->ids($this->query()->where('status', CastItemStatus::Banned)));
		$this->assertSame([942, 943], $this->ids($this->query()->where('priority', CastItemPriority::High)));
		$this->assertSame([941, 945], $this->ids($this->query()->whereIn('priority', [CastItemPriority::Low])));
		$this->assertSame([943, 945], $this->ids($this->query()->where('created', '>', new DateTimeImmutable('2024-02-20 00:00:00'))));
		$this->assertSame(
			[942, 943],
			$this->ids($this->query()->whereBetween('created', new DateTimeImmutable('2024-02-01 00:00:00'), new DateTimeImmutable('2024-04-01 00:00:00')))
		);
	}

	public function test_ordering_limit_and_offset()
	{
		$names = fn (TActiveRecordQuery $query) => array_map(fn ($item) => $item->name, $query->all());

		$this->assertSame(['gamma', 'delta', 'beta', 'alpha'], $names($this->query()->where('id', '<', 945)->orderBy('name', 'desc')));
		$this->assertSame(['gamma', 'delta'], $names($this->query()->where('id', '<', 945)->orderBy('name', 'desc')->limit(2)));
		$this->assertSame(['delta', 'beta'], $names($this->query()->where('id', '<', 945)->orderBy('name', 'desc')->limit(2)->offset(1)));
		$this->assertSame([945, 942, 943, 941], array_map(
			fn ($item) => $item->id,
			$this->query()->whereNotNull('priority')->orderBy(['status' => 'desc', 'id' => 'desc'])->all()
		));
		$this->assertSame('gamma', $this->query()->orderBy('id', 'desc')->where('status', CastItemStatus::Active)->where('priority', '<>', null)->one()->name);
		$this->assertNull($this->query()->where('name', 'none')->one());
	}

	public function test_count_exists_and_aggregates()
	{
		$this->assertSame(5, $this->query()->count());
		$this->assertSame(3, $this->query()->where('status', CastItemStatus::Active)->orderBy('name')->limit(1)->count());
		$this->assertTrue($this->query()->where('name', 'beta')->orderBy('name')->exists());
		$this->assertFalse($this->query()->where('name', 'none')->exists());
		$this->assertEquals(945, $this->query()->max('id'));
		$this->assertEquals(941, $this->query()->min('id'));
		$this->assertEquals(941 + 942, $this->query()->where('id', '<', 943)->sum('id'));
		$this->assertEquals(942, $this->query()->where('id', '<', 944)->avg('id'));
		$this->assertEquals(2, $this->query()->max('priority'));
		$this->assertNull($this->query()->where('name', 'none')->max('id'));
	}

	public function test_delete_removes_the_matching_rows()
	{
		$this->assertSame(2, $this->query()->where('status', CastItemStatus::Banned)->orderBy('id')->delete());
		$this->assertSame([941, 943, 944], $this->ids($this->query()));
		$this->assertSame(0, $this->query()->where('name', 'none')->delete());
	}

	public function test_rows_return_the_columns_by_property_name()
	{
		$rows = $this->query()->where('id', '<', 943)->orderBy('id')->rows();

		$this->assertCount(2, $rows);
		$this->assertSame(['id', 'name', 'status', 'priority', 'created', 'settings', 'note'], array_keys($rows[0]));
		$this->assertEquals(941, $rows[0]['id']);
		$this->assertSame('alpha', $rows[0]['name']);
		$this->assertSame('banned', $rows[1]['status'], 'A row holds the database value.');

		$rows = $this->query()->select('name', 'id')->orderBy('id', 'desc')->limit(2)->rows();
		$this->assertEquals([['name' => "o'neil?", 'id' => 945], ['name' => 'delta', 'id' => 944]], $rows);
		$rows = $this->query()->select('name')->orderBy('id')->limit(2)->offset(1)->rows();
		$this->assertSame([['name' => 'beta'], ['name' => 'gamma']], $rows);
	}

	public function test_group_by_with_aggregates_and_having()
	{
		$query = $this->query()
			->select('status')
			->selectAggregate('COUNT', '*', 'items')
			->selectAggregate('MAX', 'id', 'last_id')
			->groupBy('status')
			->orderBy('status');

		$this->assertEquals(
			[['status' => 'active', 'items' => 3, 'last_id' => 944], ['status' => 'banned', 'items' => 2, 'last_id' => 945]],
			$query->rows()
		);
		$this->assertSame(2, $query->count());
		$this->assertTrue($query->exists());

		$large = (clone $query)->havingAggregate('COUNT', '*', '>', 2);
		$this->assertEquals([['status' => 'active', 'items' => 3, 'last_id' => 944]], $large->rows());
		$this->assertSame(1, $large->count());
		$this->assertFalse((clone $query)->havingAggregate('COUNT', '*', '>', 9)->exists());
		$this->assertEquals([['status' => 'banned', 'items' => 2, 'last_id' => 945]], (clone $query)->limit(1)->offset(1)->rows());
		$this->assertEquals([['status' => 'active', 'items' => 3, 'last_id' => 944]], (clone $query)->limit(1)->rows());
	}

	public function test_distinct_rows_and_records()
	{
		$this->assertEquals(
			[['status' => 'active'], ['status' => 'banned']],
			$this->query()->select('status')->distinct()->orderBy('status')->rows()
		);
		$this->assertEquals([['status' => 'banned']], $this->query()->select('status')->distinct()->orderBy('status')->limit(1)->offset(1)->rows());
		$this->assertEquals([['status' => 'active']], $this->query()->select('status')->distinct()->orderBy('status')->limit(1)->rows());
		$this->assertSame(2, $this->query()->select('status')->distinct()->count());

		$items = $this->query()->distinct()->where('status', CastItemStatus::Banned)->orderBy('id')->all();
		$this->assertSame([942, 945], array_map(fn ($item) => $item->id, $items));
		$this->assertSame(CastItemStatus::Banned, $items[0]->status);
		$this->assertSame(942, $this->query()->distinct()->where('status', CastItemStatus::Banned)->orderBy('id')->one()->id);
		$this->assertSame(2, $this->query()->distinct()->where('status', CastItemStatus::Banned)->count());
	}

	public function test_chunk_each_and_stream()
	{
		$ids = fn (array $items) => array_map(fn ($item) => $item->id, $items);

		$byKey = iterator_to_array($this->query()->chunk(2));
		$this->assertSame([[941, 942], [943, 944], [945]], array_map($ids, $byKey));
		$this->assertSame(CastItemStatus::Banned, $byKey[0][1]->status);
		$this->assertSame([[941, 943], [944]], array_map($ids, iterator_to_array($this->query()->where('status', CastItemStatus::Active)->chunk(2))));
		$this->assertSame([[941, 942], [943]], array_map($ids, iterator_to_array($this->query()->limit(3)->chunk(2))));

		$byOffset = iterator_to_array($this->query()->orderBy('id', 'desc')->chunk(2));
		$this->assertSame([[945, 944], [943, 942], [941]], array_map($ids, $byOffset));
		$this->assertSame([[944, 943], [942]], array_map($ids, iterator_to_array($this->query()->orderBy('id', 'desc')->offset(1)->limit(3)->chunk(2))));

		$this->assertSame([941, 942, 943, 944, 945], $ids(iterator_to_array($this->query()->each(2))));

		$streamed = [];
		foreach ($this->query()->where('status', CastItemStatus::Banned)->orderBy('id', 'desc')->stream() as $item) {
			$streamed[] = $item->id . ':' . $item->status->value;
		}
		$this->assertSame(['945:banned', '942:banned'], $streamed);
		$this->assertSame([945], $ids(iterator_to_array($this->query()->orderBy('id', 'desc')->limit(1)->stream())));
	}

	public function test_batch_update()
	{
		$count = $this->query()->where('status', CastItemStatus::Active)->update([
			'status' => CastItemStatus::Banned,
			'priority' => null,
			'note' => 'bulk',
		]);

		$this->assertSame(3, $count);
		$this->assertSame(5, $this->query()->where('status', CastItemStatus::Banned)->count());
		$item = CastItemRecord::finder()->findByPk(943);
		$this->assertNull($item->priority);
		$this->assertSame('bulk', $item->note);
		$this->assertSame('none', CastItemRecord::finder()->findByPk(942)->note);
		$this->assertSame(0, $this->query()->where('id', 999)->update(['note' => 'x']));
	}

	public function test_batch_insert()
	{
		CastItemRecord::finder()->deleteByPk([951, 952, 953]);
		try {
			$count = CastItemRecord::query()->insert([
				['id' => 951, 'name' => 'one', 'status' => CastItemStatus::Banned, 'priority' => CastItemPriority::High, 'created' => new DateTimeImmutable('2024-06-01 09:30:00'), 'settings' => ['a' => 1]],
				['id' => 952, 'name' => "two's", 'status' => CastItemStatus::Active, 'priority' => null, 'created' => null, 'settings' => null],
				['id' => 953, 'name' => 'three', 'status' => CastItemStatus::Active, 'priority' => CastItemPriority::Low, 'created' => null, 'settings' => null],
			]);
			$this->assertSame(3, $count);

			$one = CastItemRecord::finder()->findByPk(951);
			$this->assertSame('one', $one->name);
			$this->assertSame(CastItemStatus::Banned, $one->status);
			$this->assertSame(CastItemPriority::High, $one->priority);
			$this->assertSame('2024-06-01 09:30:00', $one->created->format('Y-m-d H:i:s'));
			$this->assertSame(['a' => 1], $one->settings);
			$this->assertSame('none', $one->note, 'A column no row names takes its default.');
			$two = CastItemRecord::finder()->findByPk(952);
			$this->assertSame("two's", $two->name);
			$this->assertNull($two->priority);
			$this->assertNull($two->created);

			try {
				CastItemRecord::query()->insert([
					['id' => 954, 'name' => 'four'],
					['id' => 951, 'name' => 'duplicate key'],
				]);
				$this->fail('The primary key 951 exists.');
			} catch (\Throwable $e) {
				$this->assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
			}
			$this->assertNull(CastItemRecord::finder()->getDbConnection()->getCurrentTransaction());
			$this->assertNull(CastItemRecord::finder()->findByPk(954), 'The failed call wrote no row.');
		} finally {
			CastItemRecord::finder()->getDbConnection()->getCurrentTransaction()?->rollback();
			CastItemRecord::finder()->deleteByPk([951, 952, 953, 954]);
		}
	}
}
