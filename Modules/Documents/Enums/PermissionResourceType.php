<?php

namespace Modules\Documents\Enums;

enum PermissionResourceType: string
{
    case Folder = 'folder';
    case Document = 'document';
}
