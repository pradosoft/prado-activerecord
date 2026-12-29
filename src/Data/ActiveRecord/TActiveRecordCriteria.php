<?php

declare(strict_types=1);

/**
 * TActiveRecordCriteria class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

use Prado\Data\DataGateway\TSqlCriteria;

/**
 * TActiveRecordCriteria class
 *
 * Search criteria for Active Record.
 *
 * Criteria object for active record finder methods. Usage:
 * ```php
 * $criteria = new TActiveRecordCriteria;
 * $criteria->Condition = 'username = :name AND password = :pass';
 * $criteria->Parameters[':name'] = 'admin';
 * $criteria->Parameters[':pass'] = 'prado';
 * $criteria->OrdersBy['level'] = 'desc';
 * $criteria->OrdersBy['name'] = 'asc';
 * $criteria->Limit = 10;
 * $criteria->Offset = 20;
 * ```
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TActiveRecordCriteria extends TSqlCriteria
{
	private TActiveRecordDeletedRows $_deletedRows = TActiveRecordDeletedRows::Exclude;

	/**
	 * @return TActiveRecordDeletedRows the rows of a soft-deleting record class the
	 *   criteria reads; `Exclude` by default. A class without
	 *   {@see Attributes\TRecordDeletedAt} ignores it.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function getDeletedRows(): TActiveRecordDeletedRows
	{
		return $this->_deletedRows;
	}

	/**
	 * @param string|TActiveRecordDeletedRows $value `Exclude`, `Include`, or `Only`.
	 * @since 2.0.0 of prado-activerecord
	 */
	public function setDeletedRows(string|TActiveRecordDeletedRows $value): void
	{
		$this->_deletedRows = is_string($value) ? TActiveRecordDeletedRows::from(ucfirst(strtolower($value))) : $value;
	}
}
