<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Pgsql;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\OptimisticLockingTestCase;

class PgsqlOptimisticLockingTest extends OptimisticLockingTestCase
{
	use PgsqlConnectionTrait;
}
