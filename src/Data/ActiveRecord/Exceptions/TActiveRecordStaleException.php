<?php

declare(strict_types=1);

/**
 * TActiveRecordStaleException class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Exceptions;

/**
 * TActiveRecordStaleException class
 *
 * TActiveRecordStaleException is thrown when a record with a version property
 * ({@see \Prado\Data\ActiveRecord\Attributes\TRecordVersion}) is updated or deleted
 * and no row has its key and the version it read. Another writer changed or deleted
 * the row. The record keeps its values and its state; the application reads the row
 * again and decides what to write.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
class TActiveRecordStaleException extends TActiveRecordException
{
}
