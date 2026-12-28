<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Firebird;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\OptimisticLockingTestCase;

class FirebirdOptimisticLockingTest extends OptimisticLockingTestCase
{
	use FirebirdConnectionTrait;
}
