<?php

declare(strict_types=1);

/**
 * TActiveRecordDeletedRows class file.
 *
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord;

/**
 * TActiveRecordDeletedRows enum
 *
 * TActiveRecordDeletedRows states which rows of a soft-deleting record class a
 * criteria or a query reads ({@see Attributes\TRecordDeletedAt}).
 *
 * | Case | Rows |
 * |---|---|
 * | `Exclude` | the rows that are not deleted; the default |
 * | `Include` | every row |
 * | `Only` | the deleted rows |
 *
 * @since 2.0.0 of prado-activerecord
 */
enum TActiveRecordDeletedRows: string
{
	/**
	 * Reads the rows that are not deleted.
	 */
	case Exclude = 'Exclude';
	/**
	 * Reads every row.
	 */
	case Include = 'Include';
	/**
	 * Reads the deleted rows.
	 */
	case Only = 'Only';
}
