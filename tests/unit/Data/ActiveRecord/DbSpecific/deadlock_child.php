<?php

/**
 * The second process of TransactionTestCase::test_retry_runs_again_after_a_real_deadlock().
 *
 * It locks lock_articles row 962, prints "ready", waits, and then asks for row 961,
 * which the test process holds while it asks for row 962. The database ends one of
 * the two transactions; that side runs again through the retries of
 * TActiveRecord::transaction(). The last line the process prints is
 * "done <attempts>" or "error <message>".
 *
 * The connection comes from the environment: AR_DEADLOCK_DSN, AR_DEADLOCK_USER,
 * AR_DEADLOCK_PASSWORD, and AR_DEADLOCK_SETTING, an optional session statement.
 */

use Prado\Data\ActiveRecord\TActiveRecordManager;
use Prado\Data\TDbConnection;
use Prado\Test\Unit\Data\ActiveRecord\Records\LockArticleRecord;

require __DIR__ . '/../../../../test_tools/phpunit_bootstrap.php';

try {
	$connection = new TDbConnection(getenv('AR_DEADLOCK_DSN'), (string) getenv('AR_DEADLOCK_USER'), (string) getenv('AR_DEADLOCK_PASSWORD'));
	$connection->setActive(true);
	if (($setting = (string) getenv('AR_DEADLOCK_SETTING')) !== '') {
		$connection->createCommand($setting)->execute();
	}
	TActiveRecordManager::getInstance()->setDbConnection($connection);
	LockArticleRecord::finder()->setDbConnection($connection);

	$attempts = 0;
	LockArticleRecord::transaction(function () use (&$attempts) {
		$attempts++;
		$second = LockArticleRecord::query()->where('id', 962)->lockForUpdate()->one();
		if ($attempts === 1) {
			echo "ready\n";
			flush();
			// The test process asks for row 962 during this wait.
			usleep(2000000);
		}
		$first = LockArticleRecord::query()->where('id', 961)->lockForUpdate()->one();
		$first->body = 'child';
		$first->save();
		$second->body = 'child';
		$second->save();
	}, 4);
	echo "done {$attempts}\n";
} catch (\Throwable $e) {
	echo 'error ' . str_replace("\n", ' ', $e->getMessage()) . "\n";
}
