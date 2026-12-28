<?php

namespace Modules\Documents\Enums;

enum DocumentStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
    case Trashed = 'trashed';
    case PendingPurge = 'pending_purge';
}
