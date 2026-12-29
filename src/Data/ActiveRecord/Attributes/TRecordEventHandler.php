<?php

declare(strict_types=1);

/**
 * TRecordEventHandler class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Attributes;

use Attribute;

/**
 * TRecordEventHandler class.
 *
 * Marks a method of a record class as a handler of a record event. The record calls
 * the method with the event parameter when it raises the event, before the handlers
 * attached to the record and to the finder of its class.
 *
 * ```php
 * class ArticleRecord extends TActiveRecord
 * {
 *     #[TRecordEventHandler('OnSaving')]
 *     protected function trimTitle($param): void
 *     {
 *         $this->title = trim($this->title);
 *     }
 *
 *     #[TRecordEventHandler('OnInserted')]
 *     #[TRecordEventHandler('OnUpdated')]
 *     protected function clearCache($param): void
 *     {
 *     }
 * }
 * ```
 *
 * | Rule | Detail |
 * |---|---|
 * | Events | `OnInsert`, `OnUpdate`, `OnDelete`, `OnSaving`, `OnInserted`, `OnUpdated`, `OnSaved`, `OnDeleted`, `OnLoaded` |
 * | Visibility | public or protected; the method is not static |
 * | Order | methods of a parent class first, then in the order the class declares them |
 * | Inheritance | a subclass inherits the handlers; a method it overrides keeps the attribute only when the override carries it |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 of prado-activerecord
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class TRecordEventHandler
{
	/** The events a record raises through its event methods. */
	public const EVENTS = ['OnInsert', 'OnUpdate', 'OnDelete', 'OnSaving', 'OnInserted', 'OnUpdated', 'OnSaved', 'OnDeleted', 'OnLoaded'];

	/**
	 * @param string $event the event name, without regard to case.
	 */
	public function __construct(private readonly string $event)
	{
	}

	/**
	 * @return string the event name as given.
	 */
	public function getEvent(): string
	{
		return $this->event;
	}
}
