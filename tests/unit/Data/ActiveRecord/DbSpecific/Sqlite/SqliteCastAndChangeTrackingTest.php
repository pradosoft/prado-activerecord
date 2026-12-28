<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Sqlite;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\CastAndChangeTrackingTestCase;

class SqliteCastAndChangeTrackingTest extends CastAndChangeTrackingTestCase
{
	use SqliteConnectionTrait;
}
