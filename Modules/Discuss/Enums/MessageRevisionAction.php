<?php

namespace Modules\Discuss\Enums;

enum MessageRevisionAction: string
{
    case Edit = 'edit';
    case Retract = 'retract';
    case SoftDelete = 'soft_delete';
    case Restore = 'restore';
}
