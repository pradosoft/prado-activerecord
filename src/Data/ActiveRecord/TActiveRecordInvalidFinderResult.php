<?php

declare(strict_types=1);

/**
 * TActiveRecordInvalidFinderResult class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

/**
 * TActiveRecordInvalidFinderResult class
 *
 * TActiveRecordInvalidFinderResult defines the enumerable type for possible results
 * if an invalid {@see \Prado\Data\ActiveRecord\TActiveRecord::__call magic-finder} invoked.
 *
 * The following enumerable values are defined:
 * - Null: return null (the default of version 1)
 * - Exception: throws a TActiveRecordException (default since 2.0.0 of prado-activerecord)
 *
 * The setting covers a method name with none of the finder prefixes and a
 * `with<Property>()` call that names no relation.
 *
 * @author Yves Berkholz <godzilla80@gmx.net>
 * @see TActiveRecordManager::setInvalidFinderResult
 * @see TActiveRecordConfig::setInvalidFinderResult
 * @see TActiveRecord::setInvalidFinderResult
 * @since 3.1.5
 */
class TActiveRecordInvalidFinderResult extends \Prado\TEnumerable
{
	/**
	 * An unknown method name returns null.
	 */
	public const Null = 'Null';
	/**
	 * An unknown method name throws a `TActiveRecordException`.
	 */
	public const Exception = 'Exception';
}
