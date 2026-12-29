<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Sqlite;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\TimestampTestCase;

class SqliteTimestampTest extends TimestampTestCase
{
	use SqliteConnectionTrait;
}
