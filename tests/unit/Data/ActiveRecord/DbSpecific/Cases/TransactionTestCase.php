<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\LockArticleRecord;

/**
 * Covers TActiveRecord::transaction() on a server: commit, rollback, and the
 * savepoint statements of the driver for nested calls. Each test writes the
 * lock_articles rows 961 to 965 and removes them.
 */
abstract class TransactionTestCase extends ActiveRecordDbTestCase
{
	private const IDS = [961, 962, 963, 964, 965];

	protected function getTestTables(): array
	{
		return ['lock_articles'];
	}

	protected function getRecordClasses(): array
	{
		return [LockArticleRecord::class];
	}

	protected function setUp(): void
	{
		parent::setUp();
		$this->removeArticles();
	}

	protected function tearDown(): void
	{
		$connection = LockArticleRecord::finder()->getDbConnection();
		if ($connection->getActive()) {
			$connection->getCurrentTransaction()?->rollback();
			$this->removeArticles();
		}
		parent::tearDown();
	}

	private function removeArticles(): void
	{
		LockArticleRecord::finder()->deleteByPk(self::IDS);
	}

	private function insert(int $id): void
	{
		$this->assertTrue((new LockArticleRecord(['id' => $id, 'title' => 't' . $id, 'body' => 'text']))->save());
	}

	/** @return int[] the ids of the rows the tests wrote, in order. */
	private function ids(): array
	{
		$ids = [];
		foreach (LockArticleRecord::finder()->findAllByPks(self::IDS) as $article) {
			$ids[] = $article->id;
		}
		sort($ids);
		return $ids;
	}

	public function test_transaction_commits_and_returns_the_value()
	{
		$connection = LockArticleRecord::finder()->getDbConnection();
		$result = LockArticleRecord::transaction(function ($passed) use ($connection) {
			$this->assertSame($connection, $passed);
			$this->assertNotNull($connection->getCurrentTransaction());
			$this->insert(961);
			return 'done';
		});

		$this->assertSame('done', $result);
		$this->assertNull($connection->getCurrentTransaction());
		$this->assertSame([961], $this->ids());
	}

	public function test_transaction_rolls_back_when_the_function_throws()
	{
		try {
			LockArticleRecord::transaction(function () {
				$this->insert(961);
				throw new \RuntimeException('stop');
			});
			$this->fail('The exception is thrown again.');
		} catch (\RuntimeException $e) {
			$this->assertSame('stop', $e->getMessage());
		}

		$this->assertNull(LockArticleRecord::finder()->getDbConnection()->getCurrentTransaction());
		$this->assertSame([], $this->ids());
	}

	public function test_nested_transaction_rolls_back_to_its_savepoint()
	{
		LockArticleRecord::transaction(function () {
			$this->insert(961);
			try {
				LockArticleRecord::transaction(function () {
					$this->insert(962);
					throw new \RuntimeException('inner');
				});
			} catch (\RuntimeException) {
			}
			LockArticleRecord::transaction(function () {
				$this->insert(963);
				LockArticleRecord::transaction(fn () => $this->insert(964));
			});
			$this->insert(965);
		});

		$this->assertSame([961, 963, 964, 965], $this->ids());
	}

	public function test_nested_exception_that_is_not_caught_rolls_back_everything()
	{
		try {
			LockArticleRecord::transaction(function () {
				$this->insert(961);
				LockArticleRecord::transaction(function () {
					$this->insert(962);
					throw new \RuntimeException('inner');
				});
			});
			$this->fail('The exception passes through both calls.');
		} catch (\RuntimeException) {
		}

		$this->assertSame([], $this->ids());
	}

	public function test_savepoint_inside_a_transaction_the_caller_began()
	{
		$transaction = LockArticleRecord::finder()->getDbConnection()->beginTransaction();
		try {
			LockArticleRecord::transaction(function () {
				$this->insert(961);
				throw new \RuntimeException('stop');
			});
		} catch (\RuntimeException) {
		}
		$this->assertTrue($transaction->getActive());
		LockArticleRecord::transaction(fn () => $this->insert(962));
		$transaction->commit();

		$this->assertSame([962], $this->ids());
	}
}
