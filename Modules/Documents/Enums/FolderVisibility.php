<?php

namespace Modules\Documents\Enums;

enum FolderVisibility: string
{
    case Public = 'public';
    case Restricted = 'restricted';
}
