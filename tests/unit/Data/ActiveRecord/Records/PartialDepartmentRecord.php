<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * A record of the departments table that declares three of its five columns,
 * as a record class does while a column is being added to its table.
 */
class PartialDepartmentRecord extends TActiveRecord
{
	const TABLE = 'departments';

	public $department_id;
	public $name;
	public $active;

	public static function finder($className = __CLASS__)
	{
		return parent::finder($className);
	}
}
