<?php

namespace Prado\Test\Unit\Data\ActiveRecord;

use PHPUnit\Framework\TestCase;
use Prado\Data\ActiveRecord\TActiveRecordGateway;
use Prado\Data\TDbConnection;

class GwtGateway extends TActiveRecordGateway
{
	/** @var int[] */
	public array $waits = [];

	protected function waitBeforeRetry(int $attempt): void
	{
		$this->waits[] = $attempt;
	}
}

/**
 * Covers TActiveRecordGateway::transaction(): the savepoint statements of each driver
 * family, the savepoint depth, and which exceptions run the function again.
 */
class TActiveRecordGatewayTransactionTest extends TestCase
{
	/**
	 * Runs nested transaction() calls on a connection that reports a driver name.
	 * @param string $driver the driver name.
	 * @param callable $work receives the gateway and the connection, inside a transaction.
	 * @return string[] the savepoint statements.
	 */
	private function savepointStatements(string $driver, callable $work): array
	{
		$connection = new DriverNameConnection($driver);
		$connection->setActive(true);
		$transaction = $connection->beginTransaction();
		$connection->recorder = new RecordingPdo();
		try {
			$work(new GwtGateway(\Prado\Data\ActiveRecord\TActiveRecordManager::getInstance()), $connection);
			return $connection->recorder->statements;
		} finally {
			$connection->recorder = null;
			$transaction->rollback();
			$connection->setActive(false);
		}
	}

	public static function provideDrivers(): array
	{
		return [
			'standard' => ['sqlite', ['SAVEPOINT arsp1', 'RELEASE SAVEPOINT arsp1'], 'ROLLBACK TO SAVEPOINT arsp1'],
			'mysql' => ['mysql', ['SAVEPOINT arsp1', 'RELEASE SAVEPOINT arsp1'], 'ROLLBACK TO SAVEPOINT arsp1'],
			'sqlsrv' => ['sqlsrv', ['SAVE TRANSACTION arsp1'], 'ROLLBACK TRANSACTION arsp1'],
			'mssql in upper case' => ['MSSQL', ['SAVE TRANSACTION arsp1'], 'ROLLBACK TRANSACTION arsp1'],
			'dblib' => ['dblib', ['SAVE TRANSACTION arsp1'], 'ROLLBACK TRANSACTION arsp1'],
			'oci' => ['oci', ['SAVEPOINT arsp1'], 'ROLLBACK TO SAVEPOINT arsp1'],
			'ibm' => ['ibm', ['SAVEPOINT arsp1 ON ROLLBACK RETAIN CURSORS', 'RELEASE SAVEPOINT arsp1'], 'ROLLBACK TO SAVEPOINT arsp1'],
		];
	}

	/**
	 * @dataProvider provideDrivers
	 */
	public function testNestedCall_usesTheSavepointStatementsOfTheDriver(string $driver, array $statements, string $rollback)
	{
		$this->assertSame($statements, $this->savepointStatements($driver, function ($gateway, $connection) {
			$this->assertSame('done', $gateway->transaction($connection, fn ($given) => $given === $connection ? 'done' : 'other'));
		}));

		$this->assertSame([$statements[0], $rollback], $this->savepointStatements($driver, function ($gateway, $connection) {
			try {
				$gateway->transaction($connection, fn () => throw new \RuntimeException('stop'));
				$this->fail('The exception of the function is thrown.');
			} catch (\RuntimeException $e) {
				$this->assertSame('stop', $e->getMessage());
			}
		}));
	}

	public function testNestedCall_numbersTheSavepointsByDepth()
	{
		$statements = $this->savepointStatements('pgsql', function ($gateway, $connection) {
			$gateway->transaction($connection, function () use ($gateway, $connection) {
				$gateway->transaction($connection, fn () => null);
				try {
					$gateway->transaction($connection, fn () => throw new \RuntimeException('inner'));
				} catch (\RuntimeException) {
				}
				$gateway->transaction($connection, fn () => null);
			});
			$gateway->transaction($connection, fn () => null);
		});

		$this->assertSame([
			'SAVEPOINT arsp1',
			'SAVEPOINT arsp2', 'RELEASE SAVEPOINT arsp2',
			'SAVEPOINT arsp2', 'ROLLBACK TO SAVEPOINT arsp2',
			'SAVEPOINT arsp2', 'RELEASE SAVEPOINT arsp2',
			'RELEASE SAVEPOINT arsp1',
			'SAVEPOINT arsp1', 'RELEASE SAVEPOINT arsp1',
		], $statements);
	}

	public function testNestedCall_countsTheDepthPerConnection()
	{
		$gateway = new GwtGateway(\Prado\Data\ActiveRecord\TActiveRecordManager::getInstance());
		$first = new DriverNameConnection('sqlite');
		$second = new DriverNameConnection('sqlite');
		foreach ([$first, $second] as $connection) {
			$connection->setActive(true);
			$connection->beginTransaction();
			$connection->recorder = new RecordingPdo();
		}

		$gateway->transaction($first, fn () => $gateway->transaction($second, fn () => null));

		$this->assertSame(['SAVEPOINT arsp1', 'RELEASE SAVEPOINT arsp1'], $first->recorder->statements);
		$this->assertSame(['SAVEPOINT arsp1', 'RELEASE SAVEPOINT arsp1'], $second->recorder->statements);
	}

	public function testNestedCall_releasesNothingWhenTheFunctionEndedTheTransaction()
	{
		$gateway = new GwtGateway(\Prado\Data\ActiveRecord\TActiveRecordManager::getInstance());
		$connection = new DriverNameConnection('sqlite');
		$connection->setActive(true);
		$outer = $connection->beginTransaction();
		$recorder = $connection->recorder = new RecordingPdo();

		$gateway->transaction($connection, function () use ($connection, $outer, $recorder) {
			$connection->recorder = null;
			$outer->rollback();
			$connection->recorder = $recorder;
		});

		$this->assertSame(['SAVEPOINT arsp1'], $recorder->statements);
	}

	public function testOuterCall_opensTheConnectionCommitsAndReturnsTheValue()
	{
		$connection = new TDbConnection('sqlite::memory:');
		$gateway = new GwtGateway(\Prado\Data\ActiveRecord\TActiveRecordManager::getInstance());

		$value = $gateway->transaction($connection, function ($given) {
			$given->createCommand('CREATE TABLE gwt_item (id integer PRIMARY KEY)')->execute();
			$given->createCommand('INSERT INTO gwt_item VALUES (1)')->execute();
			return 'kept';
		});

		$this->assertSame('kept', $value);
		$this->assertTrue($connection->getActive());
		$this->assertNull($connection->getCurrentTransaction());
		$this->assertEquals(1, $connection->createCommand('SELECT COUNT(*) FROM gwt_item')->queryScalar());

		try {
			$gateway->transaction($connection, function ($given) {
				$given->createCommand('INSERT INTO gwt_item VALUES (2)')->execute();
				throw new \LogicException('undo');
			});
			$this->fail('The exception of the function is thrown.');
		} catch (\LogicException) {
		}
		$this->assertNull($connection->getCurrentTransaction());
		$this->assertEquals(1, $connection->createCommand('SELECT COUNT(*) FROM gwt_item')->queryScalar());
		$this->assertSame([], $gateway->waits);
	}

	private static function pdoException(string $state, string $message = 'driver error'): \PDOException
	{
		$exception = new \PDOException($message);
		$exception->errorInfo = [$state, 0, ''];
		return $exception;
	}

	public static function provideRetryable(): array
	{
		return [
			'state 40001' => [self::pdoException('40001'), true],
			'state 40P01' => [self::pdoException('40P01'), true],
			'another state' => [self::pdoException('23000'), false],
			'state in the second place only' => [(function () {
				$exception = new \PDOException('driver error');
				$exception->errorInfo = ['23000', '40001', ''];
				return $exception;
			})(), false],
			'state text in the message' => [new \RuntimeException('SQLSTATE[40001]: Serialization failure'), true],
			'postgres state text' => [new \RuntimeException('SQLSTATE[40P01]: deadlock detected'), true],
			'ORA-00060' => [new \RuntimeException('ORA-00060: resource busy'), true],
			'ORA-08177' => [new \RuntimeException('ORA-08177: cannot serialize'), true],
			'the word deadlock' => [new \RuntimeException('Transaction was Deadlocked on lock resources'), true],
			'lock wait timeout' => [new \RuntimeException('Lock wait timeout exceeded'), true],
			'database is locked' => [new \RuntimeException('database is locked'), true],
			'database table is locked' => [new \RuntimeException('database table is locked'), true],
			'previous exception' => [new \RuntimeException('wrapped', 0, self::pdoException('40001')), true],
			'previous message' => [new \LogicException('outer', 0, new \RuntimeException('inner', 0, new \RuntimeException('deadlock'))), true],
			'another error' => [new \RuntimeException('syntax error'), false],
			'state of another class' => [new \RuntimeException('SQLSTATE[42000]: syntax'), false],
		];
	}

	/**
	 * @dataProvider provideRetryable
	 */
	public function testRetry_runsAgainAfterADeadlockOnly(\Throwable $exception, bool $retried)
	{
		$connection = new TDbConnection('sqlite::memory:');
		$gateway = new GwtGateway(\Prado\Data\ActiveRecord\TActiveRecordManager::getInstance());
		$runs = 0;

		$work = function () use (&$runs, $exception) {
			if (++$runs === 1) {
				throw $exception;
			}
			return 'second';
		};

		if ($retried) {
			$this->assertSame('second', $gateway->transaction($connection, $work, 1));
			$this->assertSame(2, $runs);
			$this->assertSame([1], $gateway->waits);
		} else {
			try {
				$gateway->transaction($connection, $work, 1);
				$this->fail('An exception that is no deadlock is thrown at once.');
			} catch (\Throwable $e) {
				$this->assertSame($exception, $e);
			}
			$this->assertSame(1, $runs);
			$this->assertSame([], $gateway->waits);
		}
		$this->assertNull($connection->getCurrentTransaction());
	}

	public function testRetry_stopsAfterTheGivenNumberAndDefaultsToNone()
	{
		$connection = new TDbConnection('sqlite::memory:');
		$gateway = new GwtGateway(\Prado\Data\ActiveRecord\TActiveRecordManager::getInstance());
		$runs = 0;
		$work = function () use (&$runs) {
			$runs++;
			throw new \RuntimeException('deadlock');
		};

		try {
			$gateway->transaction($connection, $work, 2);
			$this->fail('The last exception is thrown.');
		} catch (\RuntimeException) {
		}
		$this->assertSame(3, $runs);
		$this->assertSame([1, 2], $gateway->waits);

		$runs = 0;
		$gateway->waits = [];
		try {
			$gateway->transaction($connection, $work);
			$this->fail('Without retries the exception is thrown.');
		} catch (\RuntimeException) {
		}
		$this->assertSame(1, $runs);
		$this->assertSame([], $gateway->waits);
	}

	public function testRetry_doesNotApplyToANestedCall()
	{
		$connection = new TDbConnection('sqlite::memory:');
		$gateway = new GwtGateway(\Prado\Data\ActiveRecord\TActiveRecordManager::getInstance());
		$runs = 0;

		try {
			$gateway->transaction($connection, function () use ($gateway, $connection, &$runs) {
				$gateway->transaction($connection, function () use (&$runs) {
					$runs++;
					throw new \RuntimeException('deadlock');
				}, 3);
			});
			$this->fail('The outer call has no retries.');
		} catch (\RuntimeException) {
		}
		$this->assertSame(1, $runs);
	}
}
