<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use Prado\Data\ActiveRecord\Attributes\TRecordGenerated;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The departments table with the two columns that have a default marked as generated.
 */
class GeneratedDepartmentRecord extends TActiveRecord
{
	public const TABLE = 'departments';

	public static $COLUMN_MAPPING = [
		'DEPARTMENT_ID' => 'department_id',
		'NAME' => 'name',
		'DESCRIPTION' => 'description',
		'ACTIVE' => 'active',
		'SORT_KEY' => 'sort_key',
	];

	public $department_id;
	public $name;
	public $description;

	#[TRecordGenerated]
	public $active;

	#[TRecordGenerated(update: true)]
	public $sort_key;
}
