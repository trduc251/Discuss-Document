<?php

namespace Modules\Discuss\Enums;

enum MessageStatus: string
{
    case Sent = 'sent';
    case Edited = 'edited';
    case Retracted = 'retracted';
    case Deleted = 'deleted';
}
