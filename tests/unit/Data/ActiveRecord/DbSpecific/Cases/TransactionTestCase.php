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

	public function test_lock_for_update_reads_and_locks_rows_in_a_transaction()
	{
		$this->insert(961);
		$this->insert(962);
		$this->insert(963);
		$oracle = LockArticleRecord::finder()->getDbConnection()->getDriverName() === 'oci';
		$sql = [];
		$gateway = LockArticleRecord::finder()->getRecordGateway();
		$handler = function ($sender, $param) use (&$sql) {
			$sql[] = $param->getCommand()->getText();
		};
		$gateway->attachEventHandler('OnCreateCommand', $handler);
		try {
			LockArticleRecord::transaction(function () use ($oracle) {
				$query = LockArticleRecord::query()->whereIn('id', self::IDS)->orderBy('id', 'desc')->lockForUpdate();
				$this->assertSame([963, 962, 961], array_map(fn ($a) => $a->id, $query->all()));
				$this->assertEquals([963, 962, 961], array_column($query->rows(), 'id'));

				$article = $query->one();
				$this->assertSame(963, $article->id);
				$article->title = 'locked';
				$this->assertTrue($article->save());

				if (!$oracle) {
					$this->assertSame([962], array_map(fn ($a) => $a->id, (clone $query)->limit(1)->offset(1)->all()));
					$this->assertSame([963, 962], array_map(fn ($a) => $a->id, (clone $query)->limit(2)->all()));
				}
				$this->assertSame(3, $query->count());
			});
		} finally {
			$gateway->detachEventHandler('OnCreateCommand', $handler);
		}

		$this->assertSame('locked', LockArticleRecord::finder()->findByPk(963)->title);
		$clause = match (LockArticleRecord::finder()->getDbConnection()->getDriverName()) {
			'sqlite' => 'SELECT',
			'sqlsrv' => 'WITH (UPDLOCK, ROWLOCK)',
			'ibm' => 'WITH RS USE AND KEEP UPDATE LOCKS',
			'firebird' => 'WITH LOCK',
			default => 'FOR UPDATE',
		};
		$this->assertStringContainsString($clause, $sql[0]);
	}

	public function test_lock_for_update_with_a_limit_throws_on_oracle()
	{
		if (LockArticleRecord::finder()->getDbConnection()->getDriverName() !== 'oci') {
			$this->markTestSkipped('Only Oracle refuses a row limit with FOR UPDATE.');
		}
		$this->expectExceptionMessageMatches('/lockForUpdate/');
		LockArticleRecord::query()->whereIn('id', self::IDS)->lockForUpdate()->limit(1)->all();
	}

	public function test_transaction_retries_a_deadlock_report()
	{
		$attempts = 0;
		$result = LockArticleRecord::transaction(function () use (&$attempts) {
			$attempts++;
			$this->insert(960 + $attempts);
			if ($attempts < 2) {
				throw new \Prado\Exceptions\TDbException('SQLSTATE[40001]: Serialization failure: deadlock');
			}
			return $attempts;
		}, 2);

		$this->assertSame(2, $result);
		$this->assertSame([962], $this->ids());
	}

	/**
	 * Opens a second connection to the test database, with a lock wait of about one
	 * second where the driver has a session setting for it.
	 */
	private function openSecondConnection(): \Prado\Data\TDbConnection
	{
		$first = LockArticleRecord::finder()->getDbConnection();
		$second = new \Prado\Data\TDbConnection($first->getConnectionString(), $first->getUsername(), $first->getPassword());
		$second->setActive(true);
		$setting = match ($first->getDriverName()) {
			'mysql' => 'SET SESSION innodb_lock_wait_timeout = 1',
			'pgsql' => "SET lock_timeout = '1s'",
			'sqlsrv' => 'SET LOCK_TIMEOUT 1000',
			'ibm' => 'SET CURRENT LOCK TIMEOUT 1',
			default => null,
		};
		if ($setting !== null) {
			$second->createCommand($setting)->execute();
		}
		return $second;
	}

	/**
	 * Writes or locks row 961 on the second connection. Oracle has no lock wait
	 * setting for an UPDATE, so it locks the row with FOR UPDATE WAIT.
	 */
	private function touchRowOnSecondConnection(\Prado\Data\TDbConnection $second): void
	{
		if ($second->getDriverName() === 'oci') {
			$second->createCommand('SELECT article_id FROM lock_articles WHERE article_id = 961 FOR UPDATE WAIT 1')->queryScalar();
			return;
		}
		$second->createCommand("UPDATE lock_articles SET title = 'second' WHERE article_id = 961")->execute();
	}

	public function test_lock_for_update_makes_a_second_connection_wait()
	{
		$this->requireFeature('row_lock_timeout', 'The driver has no row lock with a wait limit that a second connection can observe.');
		$this->insert(961);
		$first = LockArticleRecord::finder()->getDbConnection();
		$gateway = LockArticleRecord::finder()->getRecordGateway();
		$second = $this->openSecondConnection();
		try {
			// A read without the lock leaves the row free.
			$transaction = $first->beginTransaction();
			$this->assertSame(961, LockArticleRecord::query()->where('id', 961)->one()->id);
			$gateway->transaction($second, fn () => $this->touchRowOnSecondConnection($second));
			$transaction->commit();

			// A locked read holds the row until the transaction ends.
			$transaction = $first->beginTransaction();
			$this->assertSame(961, LockArticleRecord::query()->where('id', 961)->lockForUpdate()->one()->id);
			$started = microtime(true);
			try {
				$gateway->transaction($second, fn () => $this->touchRowOnSecondConnection($second));
				$this->fail('The second connection wrote a row the first one holds with lockForUpdate().');
			} catch (\PHPUnit\Framework\AssertionFailedError $e) {
				throw $e;
			} catch (\Throwable $e) {
				$this->assertNull($second->getCurrentTransaction(), 'The failed transaction is rolled back.');
			}
			$this->assertGreaterThan(0.5, microtime(true) - $started, 'The second connection waited for the lock.');

			// The lock ends with the transaction.
			$transaction->commit();
			$gateway->transaction($second, fn () => $this->touchRowOnSecondConnection($second));
			$this->assertNull($second->getCurrentTransaction());
		} finally {
			$second->getCurrentTransaction()?->rollback();
			$second->setActive(false);
		}
	}

	public function test_retry_runs_again_after_a_real_lock_timeout()
	{
		$this->requireFeature('row_lock_timeout', 'The driver has no row lock with a wait limit that a second connection can observe.');
		$this->insert(961);
		$first = LockArticleRecord::finder()->getDbConnection();
		$gateway = LockArticleRecord::finder()->getRecordGateway();
		// The lock timeout of these drivers is an error the gateway retries.
		$retried = in_array($first->getDriverName(), ['mysql', 'ibm'], true);
		$second = $this->openSecondConnection();
		$transaction = $first->beginTransaction();
		try {
			$this->assertSame(961, LockArticleRecord::query()->where('id', 961)->lockForUpdate()->one()->id);
			$attempts = 0;
			$error = null;
			try {
				$gateway->transaction($second, function () use (&$attempts, $transaction, $second) {
					$attempts++;
					if ($attempts === 2) {
						// The first connection lets go before the second attempt.
						$transaction->commit();
					}
					$this->touchRowOnSecondConnection($second);
				}, 1);
			} catch (\Throwable $e) {
				$error = $e;
			}
			if ($retried) {
				$this->assertNull($error, 'The second attempt succeeds: ' . ($error?->getMessage() ?? ''));
				$this->assertSame(2, $attempts);
				$this->assertSame('second', LockArticleRecord::finder()->findByPk(961)->title);
			} else {
				$this->assertNotNull($error, 'The lock timeout of this driver is not an error the gateway retries.');
				$this->assertSame(1, $attempts);
			}
			$this->assertNull($second->getCurrentTransaction());
		} finally {
			if ($transaction->getActive()) {
				$transaction->rollback();
			}
			$second->getCurrentTransaction()?->rollback();
			$second->setActive(false);
		}
	}

	/**
	 * Two processes lock rows 961 and 962 in opposite order, so the database ends one
	 * of the two transactions as a deadlock victim. Both run through
	 * TActiveRecord::transaction() with retries; the victim runs again and both commit.
	 */
	public function test_retry_runs_again_after_a_real_deadlock()
	{
		$this->requireFeature('deadlock', 'The driver locks the whole database, so two connections do not deadlock on rows.');
		$this->insert(961);
		$this->insert(962);
		$connection = LockArticleRecord::finder()->getDbConnection();
		// A wait limit keeps a server that does not report the deadlock from holding the test.
		[$limit, $reset] = match ($connection->getDriverName()) {
			'mysql' => ['SET SESSION innodb_lock_wait_timeout = 40', 'SET SESSION innodb_lock_wait_timeout = 50'],
			'pgsql' => ["SET lock_timeout = '40s'", 'SET lock_timeout = 0'],
			'sqlsrv' => ['SET LOCK_TIMEOUT 40000', 'SET LOCK_TIMEOUT -1'],
			'ibm' => ['SET CURRENT LOCK TIMEOUT 40', 'SET CURRENT LOCK TIMEOUT NULL'],
			default => [null, null],
		};
		if ($limit !== null) {
			$connection->createCommand($limit)->execute();
		}
		$process = null;
		$pipes = [];
		$attempts = 0;
		try {
			LockArticleRecord::transaction(function () use (&$attempts, &$process, &$pipes, $connection, $limit) {
				$attempts++;
				$first = LockArticleRecord::query()->where('id', 961)->lockForUpdate()->one();
				if ($attempts === 1) {
					$process = proc_open(
						[PHP_BINARY, dirname(__DIR__) . '/deadlock_child.php'],
						[1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
						$pipes,
						null,
						array_merge(getenv(), [
							'AR_DEADLOCK_DSN' => $connection->getConnectionString(),
							'AR_DEADLOCK_USER' => (string) $connection->getUsername(),
							'AR_DEADLOCK_PASSWORD' => (string) $connection->getPassword(),
							'AR_DEADLOCK_SETTING' => (string) $limit,
						])
					);
					$this->assertIsResource($process);
					$this->assertSame('ready', $this->readChildLine($pipes[1], 60), 'The second process holds row 962.');
				}
				$second = LockArticleRecord::query()->where('id', 962)->lockForUpdate()->one();
				$first->body = 'parent';
				$first->save();
				$second->body = 'parent';
				$second->save();
			}, 4);

			$last = '';
			while (($line = $this->readChildLine($pipes[1], 120)) !== null) {
				$last = $line;
			}
			$this->assertMatchesRegularExpression('/^done \d+$/', $last, 'The second process committed: ' . $last . ' ' . stream_get_contents($pipes[2]));
			$childAttempts = (int) substr($last, 5);
			$this->assertGreaterThanOrEqual(3, $attempts + $childAttempts, 'One of the two transactions was ended and ran again.');
			$this->assertNull($connection->getCurrentTransaction());
			$bodies = [];
			foreach (LockArticleRecord::finder()->findAllByPks(961, 962) as $article) {
				$bodies[] = $article->body;
			}
			$this->assertCount(2, $bodies);
			$this->assertSame($bodies[0], $bodies[1], 'Each transaction wrote both rows or none.');
		} finally {
			if (is_resource($process)) {
				foreach ($pipes as $pipe) {
					fclose($pipe);
				}
				if (proc_get_status($process)['running']) {
					proc_terminate($process);
				}
				proc_close($process);
			}
			if ($reset !== null && $connection->getCurrentTransaction() === null) {
				$connection->createCommand($reset)->execute();
			}
		}
	}

	/**
	 * @param resource $pipe the output of the second process
	 * @param int $seconds the longest wait
	 * @return ?string the next line without its line end; null at the end of the output or after the wait
	 */
	private function readChildLine($pipe, int $seconds): ?string
	{
		$read = [$pipe];
		$write = $except = null;
		if (stream_select($read, $write, $except, $seconds) < 1) {
			return null;
		}
		$line = fgets($pipe);
		return $line === false ? null : rtrim($line, "\r\n");
	}
}
