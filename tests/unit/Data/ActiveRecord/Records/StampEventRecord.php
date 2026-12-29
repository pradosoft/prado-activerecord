<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use DateTime;
use DateTimeImmutable;
use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordCreatedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordDeletedAt;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Attributes\TRecordUpdatedAt;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The stamp_events table: an integer primary key the test assigns, a title, and three
 * columns of the server's date and time type for the insert, the last write, and the
 * soft delete. The properties hold date objects, which the casts store as text.
 */
#[TRecordTable('stamp_events')]
class StampEventRecord extends TActiveRecord
{
	/** @var string the time {@see createRecordTimestamp()} returns, `Y-m-d H:i:s`, for a test to set. */
	public static string $now = '2024-03-01 10:00:00';

	#[TRecordColumn('event_id')]
	public ?int $id = null;

	public ?string $title = null;

	#[TRecordCreatedAt]
	#[TRecordColumn('created_at')]
	public ?DateTimeImmutable $created = null;

	#[TRecordUpdatedAt]
	#[TRecordColumn('updated_at')]
	public ?DateTime $updated = null;

	#[TRecordDeletedAt]
	#[TRecordColumn('deleted_at')]
	public ?DateTimeImmutable $deleted = null;

	public function createRecordTimestamp(string $property, bool $database = false): mixed
	{
		if ($database) {
			return self::$now;
		}
		return $property === 'updated' ? new DateTime(self::$now) : new DateTimeImmutable(self::$now);
	}
}
