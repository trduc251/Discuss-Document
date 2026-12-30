<?php

namespace Modules\Discuss\Enums;

enum MessageRevisionAction: string
{
    case Edit = 'edit';
    case Retract = 'retract';
    case ModeratorRetract = 'moderator_retract';
    case SoftDelete = 'soft_delete';
    case Restore = 'restore';
}
