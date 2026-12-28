<?php

namespace Modules\Documents\Enums;

enum DocumentVisibility: string
{
    case Inherit = 'inherit';
    case Public = 'public';
    case Restricted = 'restricted';
}
