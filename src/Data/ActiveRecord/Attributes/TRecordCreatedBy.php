<?php

declare(strict_types=1);

/**
 * TRecordCreatedBy class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordCreatedBy class.
 *
 * Marks the property that an insert sets to the identity of the current user when it is null. {@see \Prado\Data\ActiveRecord\TActiveRecordManager::getCurrentUserId()} gives the identity.
 *
 * ```php
 * class ArticleRecord extends TActiveRecord
 * {
 *     #[TRecordCreatedBy]
 *     public ?string $created_by = null;
 * }
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class TRecordCreatedBy
{
}
