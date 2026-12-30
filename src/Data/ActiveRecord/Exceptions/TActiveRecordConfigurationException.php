<?php

declare(strict_types=1);

/**
 * TActiveRecordException class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\ActiveRecord\Exceptions;

/**
 * TActiveRecordConfigurationException class
 *
 * TActiveRecordConfigurationException reports a mistake in the declaration of a
 * record class or in the module configuration, such as two version properties on
 * one class or an event handler attribute on a static method.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TActiveRecordConfigurationException extends TActiveRecordException
{
}
