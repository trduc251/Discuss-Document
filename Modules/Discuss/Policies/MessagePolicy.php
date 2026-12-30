<?php

namespace Modules\Discuss\Policies;

use App\Models\User;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;
use Modules\Discuss\Services\ChannelAccessService;

final class MessagePolicy
{
    public function __construct(private readonly ChannelAccessService $access) {}

    public function view(User $user, Message $message): bool
    {
        $channel = $message->relationLoaded('channel') ? $message->channel : Channel::find($message->channel_id);
        if (! $channel) {
            return false;
        }

        return $this->access->isActiveMember($channel, (int) $user->id);
    }

    public function edit(User $user, Message $message): bool
    {
        $channel = $message->relationLoaded('channel') ? $message->channel : Channel::find($message->channel_id);
        if (! $channel) {
            return false;
        }

        return $this->access->canEditMessage($channel, $message, (int) $user->id);
    }

    public function retract(User $user, Message $message): bool
    {
        $channel = $message->relationLoaded('channel') ? $message->channel : Channel::find($message->channel_id);
        if (! $channel) {
            return false;
        }

        return $this->access->canRetractMessage($channel, $message, (int) $user->id);
    }

    public function viewHistory(User $user, Message $message): bool
    {
        return $this->view($user, $message);
    }

    public function viewHistoryDiff(User $user, Message $message): bool
    {
        $channel = $message->relationLoaded('channel') ? $message->channel : Channel::find($message->channel_id);
        if (! $channel) {
            return false;
        }

        return $this->access->canViewHistoryDiff($channel, $message, (int) $user->id);
    }
}
