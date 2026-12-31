<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\Blogs;
use Prado\Test\Unit\Data\ActiveRecord\Records\DepartmentRecord;

/**
 * Insert into a table with an auto-increment primary key and read the key back.
 */
abstract class BlogRecordTestCase extends ActiveRecordDbTestCase
{
	public function test_find_first_blog()
	{
		$blog = Blogs::finder()->findByPk(1);
		$this->assertNotNull($blog);
	}

	public function test_insert_new_blog()
	{
		$this->requireFeature('identity', 'The driver metadata reports no auto-increment column, so the gateway cannot read the new primary key back.');
		$blog = new Blogs();
		$blog->blog_name = 'test1';
		$blog->blog_author = 'wei';
		$this->assertTrue($blog->save());
		$this->assertNotNull($blog->blog_id);

		$blog->blog_name = 'test2';
		$this->assertTrue($blog->save());

		$check = Blogs::finder()->findByPk($blog->blog_id);
		$this->assertSameBlog($check, $blog);

		$this->assertTrue($blog->delete());
	}

	/**
	 * A handler that inserts into another table while the blog is inserted leaves
	 * the blog its own generated key.
	 */
	public function test_insert_keeps_its_key_when_a_handler_inserts_another_record()
	{
		$this->requireFeature('identity', 'The driver metadata reports no auto-increment column, so the gateway cannot read the new primary key back.');
		$department = new DepartmentRecord(['name' => 'written by a handler']);
		$blog = new Blogs();
		$blog->blog_name = 'insert with handler';
		$blog->blog_author = 'wei';
		$blog->OnExecuteCommand[] = function () use ($department) {
			$department->save();
		};
		try {
			$this->assertTrue($blog->save());
			$this->assertNotNull($department->department_id);
			$this->assertNotEquals($department->department_id, $blog->blog_id);

			$check = Blogs::finder()->find('blog_name = ?', 'insert with handler');
			$this->assertNotNull($check);
			$this->assertEquals($check->blog_id, $blog->blog_id);
		} finally {
			Blogs::finder()->deleteAll('blog_name = ?', 'insert with handler');
			DepartmentRecord::finder()->deleteAll('name = ?', 'written by a handler');
		}
	}

	public function assertSameBlog($check, $blog)
	{
		$props = ['blog_id', 'blog_name', 'blog_author'];
		foreach ($props as $prop) {
			$this->assertEquals($check->{$prop}, $blog->{$prop});
		}
	}
}
