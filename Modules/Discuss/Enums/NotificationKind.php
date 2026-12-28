<?php

namespace Modules\Discuss\Enums;

enum NotificationKind: string
{
    case Mention = 'mention';
    case Reply = 'reply';
    case ChannelInvite = 'channel_invite';
    case Archive = 'archive';
    case AiReady = 'ai_ready';
}
