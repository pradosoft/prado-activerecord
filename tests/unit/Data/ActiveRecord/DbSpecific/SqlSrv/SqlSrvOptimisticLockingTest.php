<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\SqlSrv;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\OptimisticLockingTestCase;

class SqlSrvOptimisticLockingTest extends OptimisticLockingTestCase
{
	use SqlSrvConnectionTrait;
}
