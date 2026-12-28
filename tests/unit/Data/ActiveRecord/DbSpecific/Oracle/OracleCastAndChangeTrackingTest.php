<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Oracle;

use Prado\Data\TDbConnection;
use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\CastAndChangeTrackingTestCase;

class OracleCastAndChangeTrackingTest extends CastAndChangeTrackingTestCase
{
	use OracleConnectionTrait;

	/**
	 * Oracle converts between text and a TIMESTAMP column with the session's
	 * NLS_TIMESTAMP_FORMAT, so the session uses the format of TDateTimeCast.
	 */
	protected function configureConnection(TDbConnection $connection): void
	{
		$connection->createCommand("ALTER SESSION SET NLS_TIMESTAMP_FORMAT = 'YYYY-MM-DD HH24:MI:SS'")->execute();
	}
}
