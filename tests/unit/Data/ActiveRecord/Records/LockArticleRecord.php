<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Attributes\TRecordVersion;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The lock_articles table: an integer primary key the test assigns, a title, a body,
 * and the revision column that holds the version of the row. The attribute column
 * names match without regard to case, so the upper case identifiers of Firebird,
 * Oracle, and IBM DB2 reach the properties.
 */
#[TRecordTable('lock_articles')]
class LockArticleRecord extends TActiveRecord
{
	#[TRecordColumn('article_id')]
	public ?int $id = null;

	public ?string $title = null;

	public ?string $body = null;

	#[TRecordVersion]
	#[TRecordColumn('revision')]
	public ?int $version = null;
}
