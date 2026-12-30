<?php

namespace Modules\Discuss\Policies;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\MessageAttachment;
use Modules\Discuss\Services\ChannelAccessService;

final class AttachmentPolicy
{
    public function __construct(private readonly ChannelAccessService $access) {}

    public function download(User $user, MessageAttachment $attachment): bool
    {
        $channel = $attachment->relationLoaded('channel') ? $attachment->channel : Channel::find($attachment->channel_id);
        if (! $channel || ! $this->access->isActiveMember($channel, (int) $user->id)) {
            return false;
        }

        return ! DB::table('dsc_attachment_revocations')
            ->where('attachment_id', $attachment->id)
            ->where('user_id', (int) $user->id)
            ->whereNull('reinstated_at')
            ->exists();
    }

    public function manageRevocation(User $user, MessageAttachment $attachment): bool
    {
        $channel = $attachment->relationLoaded('channel') ? $attachment->channel : Channel::find($attachment->channel_id);
        if (! $channel) {
            return false;
        }

        return $this->access->canManageAttachment($channel, $attachment, (int) $user->id);
    }
}
