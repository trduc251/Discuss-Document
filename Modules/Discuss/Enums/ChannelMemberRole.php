<?php

namespace Modules\Discuss\Enums;

enum ChannelMemberRole: string
{
    case Owner = 'owner';
    case Moderator = 'moderator';
    case Member = 'member';
}
