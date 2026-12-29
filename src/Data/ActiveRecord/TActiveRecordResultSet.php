<?php

declare(strict_types=1);

/**
 * TActiveRecordResultSet class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use WeakReference;

/**
 * TActiveRecordResultSet class.
 *
 * The records that one finder call or one relation query read together. Each of
 * the records holds the set ({@see TActiveRecord::getRecordSet()}), and the first
 * read of a relation property on one of them loads the relation for the others
 * ({@see TActiveRecordLazyLoading}).
 *
 * The set refers to its records weakly. A record that the application no longer
 * holds leaves the set, and the set does not keep a result in memory.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TActiveRecordResultSet implements \Countable
{
	/** @var WeakReference<TActiveRecord>[] */
	private array $_references = [];

	/**
	 * @param TActiveRecord[] $records the records of one result.
	 */
	public function __construct(array $records)
	{
		foreach ($records as $record) {
			if ($record instanceof TActiveRecord) {
				$this->_references[] = WeakReference::create($record);
			}
		}
	}

	/**
	 * @return TActiveRecord[] the records of the result that still exist, in result order.
	 */
	public function getRecords(): array
	{
		$records = [];
		foreach ($this->_references as $reference) {
			if (($record = $reference->get()) !== null) {
				$records[] = $record;
			}
		}
		return $records;
	}

	/**
	 * @return int the number of records of the result that still exist.
	 */
	public function count(): int
	{
		return count($this->getRecords());
	}
}
