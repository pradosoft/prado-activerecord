<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use DateTimeImmutable;
use Prado\Data\ActiveRecord\Attributes\TRecordColumn;
use Prado\Data\ActiveRecord\Attributes\TRecordTable;
use Prado\Data\ActiveRecord\Casts\TJsonCast;
use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The cast_items table: an integer primary key the test assigns, a name, a status with
 * a column default, an integer priority, the server's date and time column type, a
 * settings column that holds JSON (the JSON type on MySQL and PostgreSQL, text on the
 * other servers), and a note with a column default.
 */
#[TRecordTable('cast_items')]
class CastItemRecord extends TActiveRecord
{
	#[TRecordColumn('item_id')]
	public ?int $id = null;

	#[TRecordColumn('item_name')]
	public ?string $name = null;

	#[TRecordColumn('item_status')]
	public CastItemStatus $status = CastItemStatus::Active;

	public ?CastItemPriority $priority = null;

	#[TRecordColumn('created_at')]
	public ?DateTimeImmutable $created = null;

	#[TRecordColumn(cast: TJsonCast::class)]
	public ?array $settings = null;

	public ?string $note = null;
}
