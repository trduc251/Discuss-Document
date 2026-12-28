<?php

namespace Modules\Documents\Enums;

enum FolderStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
    case Trashed = 'trashed';
}
