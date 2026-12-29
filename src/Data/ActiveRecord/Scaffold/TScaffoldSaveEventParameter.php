<?php

declare(strict_types=1);

/**
 * TScaffoldSaveEventParameter class file.
 *
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Scaffold;

use Prado\Data\ActiveRecord\Exceptions\TActiveRecordStaleException;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\TEventParameter;

/**
 * TScaffoldSaveEventParameter class.
 *
 * The parameter of the `OnSaved` and `OnSaveFailed` events of {@see TScaffoldEditView}.
 * It holds the record the edit view saved or failed to save.
 *
 * @since 2.0.0 of prado-activerecord
 */
class TScaffoldSaveEventParameter extends TEventParameter
{
	/**
	 * @param TActiveRecord $record the record that holds the input values.
	 * @param ?TActiveRecordStaleException $exception the exception of a row that
	 *   changed since the record read it.
	 */
	public function __construct(private readonly TActiveRecord $record, private readonly ?TActiveRecordStaleException $exception = null)
	{
		parent::__construct();
	}

	/**
	 * @return TActiveRecord the record that holds the input values.
	 */
	public function getRecord(): TActiveRecord
	{
		return $this->record;
	}

	/**
	 * @return ?TActiveRecordStaleException the exception of a stale row; null when
	 *   the record is saved or `save()` returned false.
	 */
	public function getException(): ?TActiveRecordStaleException
	{
		return $this->exception;
	}
}
