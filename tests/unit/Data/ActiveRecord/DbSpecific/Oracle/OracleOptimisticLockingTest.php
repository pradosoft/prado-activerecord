<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Oracle;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\OptimisticLockingTestCase;

class OracleOptimisticLockingTest extends OptimisticLockingTestCase
{
	use OracleConnectionTrait;
}
