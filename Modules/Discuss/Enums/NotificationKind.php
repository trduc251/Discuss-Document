<?php

namespace Modules\Discuss\Enums;

enum NotificationKind: string
{
    case Mention = 'mention';
    case Reply = 'reply';
    case ThreadReply = 'thread_reply';
    case ChannelInvite = 'channel_invite';
    case OwnershipTransferred = 'ownership_transferred';
    case Archive = 'archive';
    case AiReady = 'ai_ready';
    case External = 'external';
}
