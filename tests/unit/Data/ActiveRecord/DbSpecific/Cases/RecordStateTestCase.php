<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordException;
use Prado\Data\ActiveRecord\TActiveRecordCriteria;
use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\DepSections;
use Prado\Test\Unit\Data\ActiveRecord\Records\DepartmentRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\GeneratedDepartmentRecord;
use Prado\Test\Unit\Data\ActiveRecord\Records\SimpleUser;

/**
 * Covers the record life cycle (insert, delete, the deleted state), the delete forms
 * that take several keys, record comparison and export, and criteria objects that the
 * finders leave unchanged. The inserted simple_users rows are removed by each test.
 */
abstract class RecordStateTestCase extends ActiveRecordDbTestCase
{
	private function insertUsers(string ...$names): void
	{
		foreach ($names as $name) {
			$this->assertTrue((new SimpleUser(['username' => $name]))->save());
		}
	}

	private function removeUsers(string ...$names): void
	{
		SimpleUser::finder()->deleteByPk($names);
	}

	public function test_generated_columns_are_read_back_after_a_write()
	{
		$this->requireFeature('identity', 'The driver reports no identity column, so the inserted row has no key to read by.');
		$department = new GeneratedDepartmentRecord(['name' => 'generated']);
		try {
			$this->assertTrue($department->save());
			$this->assertNotNull($department->department_id);
			$this->assertNotNull($department->sort_key, 'The column default is read back.');
			$this->assertEquals(0, $department->sort_key);
			$this->assertNotNull($department->active);
			$this->assertEquals(0, (int) $department->active);
			$this->assertFalse($department->getIsModified());

			static::$connection->createCommand('UPDATE departments SET sort_key = 7 WHERE name = \'generated\'')->execute();
			$department->description = 'changed';
			$this->assertTrue($department->save());
			$this->assertEquals(7, $department->sort_key, 'An update reads the column marked for it.');

			$given = new GeneratedDepartmentRecord(['name' => 'generated', 'sort_key' => 5]);
			$this->assertTrue($given->save());
			$this->assertEquals(5, $given->sort_key);
			$this->assertNotEquals($department->department_id, $given->department_id);
		} finally {
			static::$connection->createCommand('DELETE FROM departments WHERE name = \'generated\'')->execute();
		}
	}

	public function test_save_writes_a_changed_primary_key()
	{
		$this->insertUsers('key_old');
		try {
			$user = SimpleUser::finder()->findByPk('key_old');
			$this->assertSame(['key_old'], array_values($user->getRecordKeys()));

			$user->username = 'key_new';
			$this->assertTrue($user->save());
			$this->assertNull(SimpleUser::finder()->findByPk('key_old'));
			$this->assertNotNull(SimpleUser::finder()->findByPk('key_new'));

			// The saved record selects its row by the new key.
			$user->username = 'key_newer';
			$this->assertTrue($user->save());
			$this->assertNull(SimpleUser::finder()->findByPk('key_new'));
			$this->assertNotNull(SimpleUser::finder()->findByPk('key_newer'));
		} finally {
			$this->removeUsers('key_old', 'key_new', 'key_newer');
		}
	}

	public function test_inserted_record_saves_a_changed_primary_key()
	{
		try {
			$user = new SimpleUser(['username' => 'key_first']);
			$this->assertNull($user->getRecordKeys());
			$this->assertTrue($user->save());

			$user->username = 'key_second';
			$this->assertTrue($user->save());
			$this->assertNull(SimpleUser::finder()->findByPk('key_first'));
			$this->assertNotNull(SimpleUser::finder()->findByPk('key_second'));
		} finally {
			$this->removeUsers('key_first', 'key_second');
		}
	}

	public function test_delete_removes_the_row_the_record_was_read_from()
	{
		$this->insertUsers('key_loaded', 'key_other');
		try {
			$user = SimpleUser::finder()->findByPk('key_loaded');
			$user->username = 'key_other';
			$this->assertTrue($user->delete());
			$this->assertNull(SimpleUser::finder()->findByPk('key_loaded'));
			$this->assertNotNull(SimpleUser::finder()->findByPk('key_other'));
		} finally {
			$this->removeUsers('key_loaded', 'key_other');
		}
	}

	public function test_save_writes_a_changed_composite_primary_key()
	{
		$this->requireFeature('composite_pk_in', 'The driver does not support the composite key condition the gateway builds.');
		$section = new DepSections(['department_id' => 7, 'section_id' => 70, 'sort_key' => 1]);
		$this->assertTrue($section->save());
		try {
			$section = DepSections::finder()->findByPk(7, 70);
			$section->section_id = 71;
			$section->sort_key = 2;
			$this->assertTrue($section->save());
			$this->assertNull(DepSections::finder()->findByPk(7, 70));
			$moved = DepSections::finder()->findByPk(7, 71);
			$this->assertNotNull($moved);
			$this->assertEquals(2, $moved->sort_key);
		} finally {
			DepSections::finder()->deleteAll('department_id = ?', 7);
		}
	}

	public function test_delete_all_needs_a_condition()
	{
		$this->insertUsers('state_guard');
		try {
			$count = SimpleUser::finder()->count();
			try {
				SimpleUser::finder()->deleteAll();
				$this->fail('deleteAll() without a condition deletes no record');
			} catch (TActiveRecordException $e) {
				$this->assertStringContainsString('needs a condition', $e->getMessage());
			}
			$this->assertEquals($count, SimpleUser::finder()->count());
			$this->assertEquals(1, SimpleUser::finder()->deleteAll('username = ?', 'state_guard'));
		} finally {
			$this->removeUsers('state_guard');
		}
	}

	public function test_delete_all_by_pks_takes_arguments_or_array()
	{
		$this->insertUsers('state_a', 'state_b', 'state_c');
		try {
			$this->assertEquals(2, SimpleUser::finder()->deleteAllByPks('state_a', 'state_b'));
			$this->assertEquals(1, SimpleUser::finder()->deleteAllByPks(['state_c']));
			$this->assertNull(SimpleUser::finder()->findByPk('state_c'));
		} finally {
			$this->removeUsers('state_a', 'state_b', 'state_c');
		}
	}

	public function test_dynamic_delete_all_by()
	{
		$this->insertUsers('state_d');
		try {
			$this->assertEquals(0, SimpleUser::finder()->deleteAllBy_Username('state_none'));
			$this->assertEquals(1, SimpleUser::finder()->deleteAllByUsername('state_d'));
		} finally {
			$this->removeUsers('state_d');
		}
	}

	public function test_deleted_record_cannot_be_saved_or_deleted_again()
	{
		$this->insertUsers('state_e');
		$user = SimpleUser::finder()->findByPk('state_e');
		try {
			$this->assertTrue($user->delete());
			$this->assertNull(SimpleUser::finder()->findByPk('state_e'));
			try {
				$user->save();
				$this->fail('save() of a deleted record must throw.');
			} catch (TActiveRecordException $e) {
				$this->assertStringContainsString('SimpleUser', $e->getMessage());
			}
			$this->expectException(TActiveRecordException::class);
			$user->delete();
		} finally {
			$this->removeUsers('state_e');
		}
	}

	public function test_find_by_composite_pk_arguments()
	{
		$section = DepSections::finder()->findByPk(1, 2);
		$this->assertNotNull($section);
		$this->assertEquals(2, $section->sort_key);
	}

	public function test_equals_compares_primary_key()
	{
		$first = DepartmentRecord::finder()->findByPk(1);
		$this->assertTrue($first->equals(DepartmentRecord::finder()->findByPk(1)));
		$this->assertFalse($first->equals(DepartmentRecord::finder()->findByPk(2)));
		$this->assertFalse($first->equals(SimpleUser::finder()->findByPk('tom')));
	}

	public function test_to_array_and_json()
	{
		$department = DepartmentRecord::finder()->findByPk(2);
		$data = array_change_key_case($department->toArray());
		$this->assertSame(['department_id', 'name', 'description', 'active', 'sort_key'], array_keys($data));
		$this->assertSame('Marketing', $data['name']);
		$this->assertNull($data['description']);
		$this->assertSame('Marketing', array_change_key_case(json_decode($department->toJSON(), true))['name']);
	}

	public function test_finders_leave_criteria_unchanged()
	{
		$criteria = new TActiveRecordCriteria('department_id > ?', [0]);
		$criteria->OrdersBy['department_id'] = 'asc';
		$this->assertEquals(1, DepartmentRecord::finder()->find($criteria)->department_id);
		$this->assertNull($criteria->getLimit());
		$this->assertCount(8, DepartmentRecord::finder()->findAll($criteria));
		$this->assertSame('department_id > ?', $criteria->getCondition());
	}

	/**
	 * MySQL counts the rows an UPDATE changed, so a value the row already holds in
	 * another spelling reports zero rows. save() still succeeds.
	 */
	public function test_save_succeeds_when_the_row_already_holds_the_value()
	{
		$department = DepartmentRecord::finder()->findByPk(1);
		$this->assertNotNull($department);
		$key = $department->sort_key;
		$department->sort_key = '0' . $key;
		$this->assertTrue($department->getIsModified());

		$this->assertTrue((bool) $department->save());
		$this->assertSame((string) $key, (string) DepartmentRecord::finder()->findByPk(1)->sort_key);
	}
}
