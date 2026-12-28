<?php

namespace Modules\Documents\Enums;

enum PermissionSubjectType: string
{
    case User = 'user';
    case Role = 'role';
}
