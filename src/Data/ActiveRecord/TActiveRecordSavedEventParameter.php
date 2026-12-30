<?php

declare(strict_types=1);

/**
 * TActiveRecordSavedEventParameter class file.
 *
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

/**
 * TActiveRecordSavedEventParameter class
 *
 * TActiveRecordSavedEventParameter is the parameter of the events a record raises
 * after a write: {@see TActiveRecord::onInserted OnInserted},
 * {@see TActiveRecord::onUpdated OnUpdated}, and {@see TActiveRecord::onSaved OnSaved}.
 *
 * | Write | Operation |
 * |---|---|
 * | `save()` on a new record, `insertOrIgnore()` | {@see INSERT} |
 * | `save()` on a loaded record | {@see UPDATE} |
 * | `upsert()` | {@see UPSERT} |
 *
 * @since 2.0.0 of prado-activerecord
 */
class TActiveRecordSavedEventParameter extends \Prado\TEventParameter
{
	/**
	 * The operation of `save()` on a new record and of `insertOrIgnore()`.
	 */
	public const INSERT = 'insert';
	/**
	 * The operation of `save()` on a loaded record.
	 */
	public const UPDATE = 'update';
	/**
	 * The operation of `upsert()`.
	 */
	public const UPSERT = 'upsert';

	/**
	 * @param string $_operation {@see INSERT}, {@see UPDATE}, or {@see UPSERT}.
	 * @param string[] $_modifiedPropertyNames the column properties whose values differed from the loaded row before the write.
	 */
	public function __construct(private string $_operation, private array $_modifiedPropertyNames = [])
	{
		parent::__construct();
	}

	/**
	 * @return string {@see INSERT}, {@see UPDATE}, or {@see UPSERT}.
	 */
	public function getOperation(): string
	{
		return $this->_operation;
	}

	/**
	 * @return bool true when the write was an insert.
	 */
	public function getIsInsert(): bool
	{
		return $this->_operation === self::INSERT;
	}

	/**
	 * @return string[] the column properties whose values differed from the loaded row
	 *   before the write; every column property for a record that was new.
	 */
	public function getModifiedPropertyNames(): array
	{
		return $this->_modifiedPropertyNames;
	}

	/**
	 * @param string $name a column property name.
	 * @return bool true when the write found the property modified.
	 */
	public function getIsPropertyModified(string $name): bool
	{
		return in_array($name, $this->_modifiedPropertyNames, true);
	}
}
