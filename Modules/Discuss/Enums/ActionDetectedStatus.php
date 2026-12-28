<?php

namespace Modules\Discuss\Enums;

enum ActionDetectedStatus: string
{
    case Proposed = 'proposed';
    case Agreed = 'agreed';
    case Updated = 'updated';
    case Cancelled = 'cancelled';
    case Done = 'done';
}
