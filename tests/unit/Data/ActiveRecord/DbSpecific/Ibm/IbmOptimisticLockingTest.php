<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Ibm;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\OptimisticLockingTestCase;

class IbmOptimisticLockingTest extends OptimisticLockingTestCase
{
	use IbmConnectionTrait;
}
