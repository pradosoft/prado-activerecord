<?php

namespace Prado\Test\Unit\Data\ActiveRecord\DbSpecific\Cases;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordStaleException;
use Prado\Test\Unit\Data\ActiveRecord\DbSpecific\ActiveRecordDbTestCase;
use Prado\Test\Unit\Data\ActiveRecord\Records\LockArticleRecord;

/**
 * Covers optimistic locking with TRecordVersion on a server: the version an insert
 * writes, the version condition and increment of an update, the version condition of
 * a delete, and TActiveRecordStaleException when another writer changed or deleted
 * the row. Each test writes the lock_articles rows it uses and removes them.
 */
abstract class OptimisticLockingTestCase extends ActiveRecordDbTestCase
{
	protected function getTestTables(): array
	{
		return ['lock_articles'];
	}

	protected function getRecordClasses(): array
	{
		return [LockArticleRecord::class];
	}

	private function insertArticle(int $id, string $title = 'first'): LockArticleRecord
	{
		$this->removeArticles($id);
		$article = new LockArticleRecord(['id' => $id, 'title' => $title, 'body' => 'text']);
		$this->assertTrue($article->save());
		return $article;
	}

	private function removeArticles(int ...$ids): void
	{
		LockArticleRecord::finder()->deleteByPk($ids);
	}

	private function findArticle(int $id): ?LockArticleRecord
	{
		return LockArticleRecord::finder()->findByPk($id);
	}

	public function test_insert_writes_version_one()
	{
		try {
			$article = $this->insertArticle(901);
			$this->assertSame(1, $article->version);

			$read = $this->findArticle(901);
			$this->assertSame(901, $read->id);
			$this->assertSame('first', $read->title);
			$this->assertSame(1, $read->version);
		} finally {
			$this->removeArticles(901);
		}
	}

	public function test_insert_keeps_a_given_version()
	{
		try {
			$this->removeArticles(902);
			$article = new LockArticleRecord(['id' => 902, 'title' => 'given', 'version' => 10]);
			$this->assertTrue($article->save());
			$this->assertSame(10, $this->findArticle(902)->version);
		} finally {
			$this->removeArticles(902);
		}
	}

	public function test_update_increments_the_version()
	{
		try {
			$this->insertArticle(903);
			$article = $this->findArticle(903);
			$article->title = 'changed';
			$this->assertTrue((bool) $article->save());
			$this->assertSame(2, $article->version);

			// The saved record holds the new version, so its next save succeeds.
			$article->body = 'again';
			$this->assertTrue((bool) $article->save());

			$read = $this->findArticle(903);
			$this->assertSame('changed', $read->title);
			$this->assertSame('again', $read->body);
			$this->assertSame(3, $read->version);
		} finally {
			$this->removeArticles(903);
		}
	}

	public function test_update_without_a_change_keeps_the_version()
	{
		try {
			$this->insertArticle(904);
			$article = $this->findArticle(904);
			$this->assertTrue($article->save());
			$this->assertSame(1, $article->version);
			$this->assertSame(1, $this->findArticle(904)->version);
		} finally {
			$this->removeArticles(904);
		}
	}

	public function test_update_of_a_row_another_writer_changed_throws()
	{
		try {
			$this->insertArticle(905);
			$mine = $this->findArticle(905);
			$theirs = $this->findArticle(905);
			$theirs->body = 'theirs';
			$theirs->save();

			$mine->title = 'mine';
			try {
				$mine->save();
				$this->fail('A stale record is not saved');
			} catch (TActiveRecordStaleException $e) {
				$this->assertStringContainsString('version 1', $e->getMessage());
			}
			$this->assertSame(1, $mine->version);
			$this->assertSame(['title'], $mine->getModifiedPropertyNames());

			$read = $this->findArticle(905);
			$this->assertSame('first', $read->title);
			$this->assertSame('theirs', $read->body);
			$this->assertSame(2, $read->version);

			// Reading the row again resolves the conflict.
			$read->title = 'mine';
			$this->assertTrue((bool) $read->save());
			$this->assertSame(3, $this->findArticle(905)->version);
		} finally {
			$this->removeArticles(905);
		}
	}

	public function test_update_of_a_deleted_row_throws()
	{
		try {
			$this->insertArticle(906);
			$article = $this->findArticle(906);
			$this->removeArticles(906);
			$article->title = 'late';
			$this->expectException(TActiveRecordStaleException::class);
			$article->save();
		} finally {
			$this->removeArticles(906);
		}
	}

	public function test_update_of_a_row_without_a_version_writes_one()
	{
		try {
			$this->removeArticles(907);
			static::$connection->createCommand("INSERT INTO lock_articles (article_id, title) VALUES (907, 'plain')")->execute();
			$article = $this->findArticle(907);
			$this->assertNull($article->version);

			$article->title = 'changed';
			$this->assertTrue((bool) $article->save());
			$this->assertSame(1, $article->version);

			$read = $this->findArticle(907);
			$this->assertSame('changed', $read->title);
			$this->assertSame(1, $read->version);
		} finally {
			$this->removeArticles(907);
		}
	}

	public function test_update_with_a_changed_primary_key_matches_the_loaded_key_and_version()
	{
		try {
			$this->removeArticles(909);
			$this->insertArticle(908);
			$article = $this->findArticle(908);
			$article->id = 909;
			$this->assertTrue((bool) $article->save());

			$this->assertNull($this->findArticle(908));
			$this->assertSame(2, $this->findArticle(909)->version);
		} finally {
			$this->removeArticles(908, 909);
		}
	}

	public function test_delete_matches_the_version()
	{
		try {
			$this->insertArticle(910);
			$this->assertTrue($this->findArticle(910)->delete());
			$this->assertNull($this->findArticle(910));
		} finally {
			$this->removeArticles(910);
		}
	}

	public function test_delete_of_a_row_another_writer_changed_throws()
	{
		try {
			$this->insertArticle(911);
			$mine = $this->findArticle(911);
			$theirs = $this->findArticle(911);
			$theirs->body = 'theirs';
			$theirs->save();

			try {
				$mine->delete();
				$this->fail('A stale record is not deleted');
			} catch (TActiveRecordStaleException $e) {
				$this->assertStringContainsString('version 1', $e->getMessage());
			}
			$this->assertSame('theirs', $this->findArticle(911)->body);
		} finally {
			$this->removeArticles(911);
		}
	}
}
