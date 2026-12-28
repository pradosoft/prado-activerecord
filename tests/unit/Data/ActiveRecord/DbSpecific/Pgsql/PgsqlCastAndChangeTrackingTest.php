<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Pgsql;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\CastAndChangeTrackingTestCase;

class PgsqlCastAndChangeTrackingTest extends CastAndChangeTrackingTestCase
{
	use PgsqlConnectionTrait;
}
