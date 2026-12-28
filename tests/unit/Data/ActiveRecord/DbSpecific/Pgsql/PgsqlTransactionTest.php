<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Pgsql;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases\TransactionTestCase;

class PgsqlTransactionTest extends TransactionTestCase
{
	use PgsqlConnectionTrait;
}
