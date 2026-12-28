<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Sqlite;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\TransactionTestCase;

class SqliteTransactionTest extends TransactionTestCase
{
	use SqliteConnectionTrait;
}
