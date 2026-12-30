<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

use Prado\Data\ActiveRecord\TActiveRecord;

/**
 * The scaffold_types table that ScaffoldTypeTestCase creates with the schema builder.
 */
class ScaffoldTypeRecord extends TActiveRecord
{
	public const TABLE = 'scaffold_types';

	public static $COLUMN_MAPPING = [
		'ITEM_ID' => 'item_id',
		'N_INT' => 'n_int',
		'N_BIG' => 'n_big',
		'T_STR' => 't_str',
		'T_TEXT' => 't_text',
		'F_BOOL' => 'f_bool',
		'N_DEC' => 'n_dec',
		'N_FLT' => 'n_flt',
		'D_DATE' => 'd_date',
		'D_TIME' => 'd_time',
	];

	public $item_id;
	public $n_int;
	public $n_big;
	public $t_str;
	public $t_text;
	public $f_bool;
	public $n_dec;
	public $n_flt;
	public $d_date;
	public $d_time;

	public static function finder($className = __CLASS__)
	{
		return parent::finder($className);
	}
}
