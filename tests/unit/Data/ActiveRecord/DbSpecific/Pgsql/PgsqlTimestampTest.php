<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Pgsql;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\TimestampTestCase;

class PgsqlTimestampTest extends TimestampTestCase
{
	use PgsqlConnectionTrait;
}
