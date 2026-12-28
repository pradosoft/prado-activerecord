<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Mysql;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\OptimisticLockingTestCase;

class OptimisticLockingTest extends OptimisticLockingTestCase
{
	use MysqlConnectionTrait;
}
