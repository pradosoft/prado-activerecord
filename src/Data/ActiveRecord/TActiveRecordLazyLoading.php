<?php

declare(strict_types=1);

/**
 * TActiveRecordLazyLoading class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

/**
 * TActiveRecordLazyLoading class
 *
 * TActiveRecordLazyLoading defines what the first read of a relation property does
 * when the record was read with other records in one result
 * ({@see TActiveRecordResultSet}) and several of them have not loaded the relation.
 *
 * | Value | The read |
 * |---|---|
 * | Batch | loads the relation for every such record of the result with one query (the default) |
 * | Single | loads the relation for the one record, as version 1 does |
 * | Log | loads as Batch and logs a warning that names the class and the relation |
 * | Exception | throws a {@see \Prado\Data\ActiveRecord\Exceptions\TActiveRecordException} (`ar_lazy_load_guard`) |
 *
 * A record that was read alone, such as by `findByPk()`, loads its relation in every mode.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @see TActiveRecordManager::setLazyLoading
 * @see TActiveRecordConfig::setLazyLoading
 * @since 2.0.0 of prado-activerecord
 */
class TActiveRecordLazyLoading extends \Prado\TEnumerable
{
	/**
	 * The read loads the relation for every record of the result with one query.
	 */
	public const Batch = 'Batch';
	/**
	 * The read loads the relation for the one record.
	 */
	public const Single = 'Single';
	/**
	 * The read loads as `Batch` and logs a warning that names the class and the relation.
	 */
	public const Log = 'Log';
	/**
	 * The read throws a `TActiveRecordException` (`ar_lazy_load_guard`).
	 */
	public const Exception = 'Exception';
}
