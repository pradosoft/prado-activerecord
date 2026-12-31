<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\DepartmentRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\PartialDepartmentRecord;

abstract class ActiveRecordFinderTestCase extends ActiveRecordDbTestCase
{
	public function testFindBySQL_returns_one_record()
	{
		$department = DepartmentRecord::finder()->find('department_id < ?', 5);
		$this->assertNotNull($department);
	}

	public function testFindBySQL_returns_zero_records()
	{
		$department = DepartmentRecord::finder()->find('department_id > ?', 15);
		$this->assertNull($department);
	}

	public function test_find_by_sql_returns_iterator()
	{
		$deps = DepartmentRecord::finder()->findAll('department_id < :id', ['id' => 5]);
		$this->assertEquals(count($deps), 4);
	}

	public function test_find_by_multiple_parameters()
	{
		$department = DepartmentRecord::finder()->find('department_id < ? AND sort_key > ?', 5, 2);
		$this->assertNotNull($department);
	}

	public function test_find_by_array_parameter()
	{
		$department = DepartmentRecord::finder()->find('department_id < ? AND sort_key > ?', [5, 2]);
		$this->assertNotNull($department);
	}

	/**
	 * A record class that declares three of the five columns of its table reads
	 * and writes the columns it declares.
	 */
	public function test_finders_ignore_columns_the_record_does_not_declare()
	{
		$finder = PartialDepartmentRecord::finder();

		$department = $finder->findByPk(2);
		$this->assertEquals('Marketing', $department->name);
		$this->assertEquals(1, $department->active);
		$this->assertSame(['department_id', 'name', 'active'], array_keys($department->toArray()));

		$this->assertEquals('Sales', $finder->find('department_id = ?', 3)->name);
		$this->assertGreaterThanOrEqual(8, count($finder->findAll()));
		$this->assertCount(2, $finder->findAllByPks(1, 2));
		$this->assertEquals('Facilities', $finder->findBySql('SELECT * FROM departments WHERE department_id = ?', 1)->name);
	}

	public function test_save_writes_the_columns_the_record_declares()
	{
		$finder = PartialDepartmentRecord::finder();
		$department = new PartialDepartmentRecord(['name' => 'partial insert', 'active' => 1]);
		try {
			$this->assertTrue($department->save());

			$found = $finder->find('name = ?', 'partial insert');
			$this->assertNotNull($found);
			$found->name = 'partial update';
			$found->active = 0;
			$this->assertTrue($found->save());

			$full = DepartmentRecord::finder()->find('name = ?', 'partial update');
			$this->assertNotNull($full);
			$this->assertEquals(0, $full->active);
			// The undeclared column keeps the value the database gave it.
			$this->assertEquals(0, $full->sort_key);
		} finally {
			DepartmentRecord::finder()->deleteAll('name IN (?, ?)', 'partial insert', 'partial update');
		}
	}

	public function test_has_record_column()
	{
		$department = new PartialDepartmentRecord();
		$this->assertTrue($department->hasRecordColumn('name'));
		$this->assertTrue($department->hasRecordColumn('NAME'));
		$this->assertFalse($department->hasRecordColumn('sort_key'));
		$this->assertSame(['name' => 'x'], $department->getDeclaredColumnData(['name' => 'x', 'sort_key' => 4]));
	}
}
