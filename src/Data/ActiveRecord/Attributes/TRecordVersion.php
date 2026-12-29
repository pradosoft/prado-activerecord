<?php

declare(strict_types=1);

/**
 * TRecordVersion class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-activerecord
 * @license https://github.com/pradosoft/prado-activerecord/blob/main/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordVersion class
 *
 * TRecordVersion marks the integer column property that counts the writes of a row.
 * A {@see \Prado\Data\ActiveRecord\TActiveRecord} class with a version property uses
 * optimistic locking.
 *
 * ```php
 * #[TRecordTable('articles')]
 * class ArticleRecord extends TActiveRecord
 * {
 *     public ?int $id = null;
 *     public ?string $title = null;
 *
 *     #[TRecordVersion]
 *     public ?int $version = null;
 * }
 * ```
 *
 * | Operation | Version |
 * |---|---|
 * | insert | a null version is written as 1 |
 * | update | the row is matched by its key and the version the record read; the version is written one higher |
 * | delete | the row is matched by its key and the version the record read |
 *
 * An update or delete that matches no row throws
 * {@see \Prado\Data\ActiveRecord\Exceptions\TActiveRecordStaleException}: another
 * writer changed or deleted the row after the record read it.
 *
 * A record class has at most one version property. {@see TRecordColumn} names its
 * column when the column name differs from the property name.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TRecordVersion
{
}
