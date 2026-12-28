<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Sqlite;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\OptimisticLockingTestCase;

class SqliteOptimisticLockingTest extends OptimisticLockingTestCase
{
	use SqliteConnectionTrait;
}
