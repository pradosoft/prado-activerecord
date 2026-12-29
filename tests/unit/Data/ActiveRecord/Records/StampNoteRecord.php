<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordCreatedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Attributes\TRecordUpdatedAt;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The stamp_notes table: an integer primary key the test assigns, a title, and three
 * integer columns that hold the Unix times of the insert, the last write, and the
 * soft delete. The class soft-deletes.
 */
#[TRecordTable('stamp_notes')]
class StampNoteRecord extends TActiveRecord
{
	/** @var int the time {@see createRecordTimestamp()} returns, for a test to set. */
	public static int $now = 1700000000;

	#[TRecordColumn('note_id')]
	public ?int $id = null;

	public ?string $title = null;

	#[TRecordCreatedAt]
	#[TRecordColumn('created_at')]
	public ?int $created = null;

	#[TRecordUpdatedAt]
	#[TRecordColumn('updated_at')]
	public ?int $updated = null;

	#[TRecordDeletedAt]
	#[TRecordColumn('deleted_at')]
	public ?int $deleted = null;

	public function createRecordTimestamp(string $property, bool $database = false): mixed
	{
		return self::$now;
	}
}
