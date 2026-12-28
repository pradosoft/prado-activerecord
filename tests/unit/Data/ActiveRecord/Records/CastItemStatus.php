<?php

namespace Prado\Test\Unit\Data\ActiveRecord\Records;

/** The values of cast_items.item_status. */
enum CastItemStatus: string
{
	case Active = 'active';
	case Banned = 'banned';
}
