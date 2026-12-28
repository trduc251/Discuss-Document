<?php

namespace Modules\Discuss\Enums;

enum ChannelMemberStatus: string
{
    case Active = 'active';
    case Removed = 'removed';
    case Left = 'left';
}
