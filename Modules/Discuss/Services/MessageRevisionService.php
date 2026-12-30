<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Enums\MessageRevisionAction;
use Modules\Discuss\Enums\MessageStatus;
use Modules\Discuss\Events\MessageUpdated;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;

final class MessageRevisionService
{
    public function __construct(
        private readonly ChannelAccessService $access,
        private readonly MentionService $mentions,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function edit(
        Channel $channel,
        Message $message,
        User $actor,
        string $newBody,
        int $expectedVersion,
        ?string $reason = null
    ): Message {
        $actorId = (int) $actor->id;
        $cleanReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
        if (config('discuss.message.require_edit_reason', false) && $cleanReason === null) {
            throw ValidationException::withMessages(['reason' => 'Vui lòng nhập lý do chỉnh sửa tin nhắn.']);
        }

        return DB::transaction(function () use ($channel, $message, $actorId, $newBody, $expectedVersion, $cleanReason): Message {
            $lockedChannel = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, true);
            $lockedMsg = $lockedChannel->messages()->lockForUpdate()->findOrFail($message->id);

            abort_unless((int) $lockedMsg->author_id === $actorId, 403, 'Chỉ tác giả mới có thể chỉnh sửa tin nhắn.');
            abort_if($lockedChannel->archived_at !== null, 409, 'Kênh đã lưu trữ');
            abort_if($lockedMsg->status === MessageStatus::Retracted, 409, 'Tin nhắn đã được thu hồi.');

            $windowMinutes = config('discuss.message.edit_window_minutes');
            if ($windowMinutes !== null && $lockedMsg->sent_at !== null && $lockedMsg->sent_at->copy()->addMinutes((int) $windowMinutes)->isPast()) {
                abort(403, "Đã quá thời hạn chỉnh sửa ({$windowMinutes} phút).");
            }

            if ($lockedMsg->edit_version !== $expectedVersion) {
                abort(409, 'Tin nhắn đã được cập nhật ở phiên khác (edit_version lệch).');
            }

            $mentionedIds = $this->mentions->resolveAndValidate($lockedChannel, $newBody);
            $beforeBody = (string) $lockedMsg->body;
            $beforeVersion = (int) $lockedMsg->edit_version;

            DB::table('dsc_message_revisions')->insert([
                'message_id' => (int) $lockedMsg->id,
                'edit_version' => $beforeVersion,
                'body_snapshot' => $beforeBody,
                'action' => MessageRevisionAction::Edit->value,
                'reason' => $cleanReason,
                'acted_by' => $actorId,
                'created_at' => now(),
            ]);

            $lockedMsg->forceFill([
                'body' => $newBody,
                'status' => MessageStatus::Edited->value,
                'edited_at' => now(),
                'edit_version' => $beforeVersion + 1,
            ])->save();

            $addedMentions = $this->mentions->syncOnEdit($lockedMsg, $mentionedIds);
            if ($addedMentions !== []) {
                $this->notifications->notifyForMessage($lockedChannel, $lockedMsg, $addedMentions, null, $actorId);
            }

            $this->audit->log(
                (int) $lockedChannel->id,
                'edit',
                [
                    'message' => (int) $lockedMsg->id,
                    'edit_version' => (int) $lockedMsg->edit_version,
                ],
                $cleanReason,
                [
                    'message' => (int) $lockedMsg->id,
                    'edit_version' => $beforeVersion,
                ],
                actorId: $actorId
            );

            DB::afterCommit(static function () use ($lockedChannel, $lockedMsg): void {
                event(new MessageUpdated(
                    (int) $lockedChannel->id,
                    (int) $lockedMsg->id,
                    (int) $lockedMsg->edit_version,
                    MessageStatus::Edited->value
                ));
            });

            return $lockedMsg->load(['attachments', 'replyTo']);
        });
    }

    public function retract(
        Channel $channel,
        Message $message,
        User $actor,
        int $expectedVersion,
        ?string $reason = null,
        ?bool $requireReason = null
    ): Message {
        $actorId = (int) $actor->id;
        $cleanReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        return DB::transaction(function () use ($channel, $message, $actorId, $expectedVersion, $cleanReason, $requireReason): Message {
            $lockedChannel = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, true);
            $lockedMsg = $lockedChannel->messages()->lockForUpdate()->findOrFail($message->id);

            $isAuthor = (int) $lockedMsg->author_id === $actorId;
            abort_unless($this->access->canRetractMessage($lockedChannel, $lockedMsg, $actorId), 403, 'Bạn không có quyền thu hồi tin nhắn này.');
            abort_if($lockedChannel->archived_at !== null, 409, 'Kênh đã lưu trữ');
            abort_if($lockedMsg->status === MessageStatus::Retracted, 409, 'Tin nhắn đã được thu hồi.');
            abort_if($lockedMsg->edit_version !== $expectedVersion, 409, 'Tin nhắn đã thay đổi (edit_version lệch).');

            $mustHaveReason = $requireReason ?? (! $isAuthor || (bool) config('discuss.message.require_retract_reason', true));
            if ($mustHaveReason && $cleanReason === null) {
                throw ValidationException::withMessages(['reason' => 'Vui lòng nhập lý do thu hồi tin nhắn.']);
            }

            $action = $isAuthor ? MessageRevisionAction::Retract->value : MessageRevisionAction::ModeratorRetract->value;
            $beforeVersion = (int) $lockedMsg->edit_version;

            DB::table('dsc_message_revisions')->insert([
                'message_id' => (int) $lockedMsg->id,
                'edit_version' => $beforeVersion,
                'body_snapshot' => (string) $lockedMsg->body,
                'action' => $action,
                'reason' => $cleanReason,
                'acted_by' => $actorId,
                'created_at' => now(),
            ]);

            $lockedMsg->forceFill([
                'body' => '',
                'status' => MessageStatus::Retracted->value,
                'retracted_by' => $actorId,
                'edit_version' => $beforeVersion + 1,
            ])->save();

            $this->mentions->clearForMessage($lockedMsg);

            $this->audit->log(
                (int) $lockedChannel->id,
                $action,
                [
                    'message' => (int) $lockedMsg->id,
                    'edit_version' => (int) $lockedMsg->edit_version,
                ],
                $cleanReason,
                [
                    'message' => (int) $lockedMsg->id,
                    'edit_version' => $beforeVersion,
                    'author_id' => (int) $lockedMsg->author_id,
                ],
                actorId: $actorId
            );

            DB::afterCommit(static function () use ($lockedChannel, $lockedMsg): void {
                event(new MessageUpdated(
                    (int) $lockedChannel->id,
                    (int) $lockedMsg->id,
                    (int) $lockedMsg->edit_version,
                    MessageStatus::Retracted->value
                ));
            });

            return $lockedMsg;
        });
    }

    /**
     * Returns revision timeline with strict visibility gating for before/after bodies.
     */
    public function history(Channel $channel, Message $message, User $viewer): array
    {
        $viewerId = (int) $viewer->id;
        $lockedChannel = $this->access->requireActiveChannel((int) $channel->id, $viewerId, false, true);
        $msg = $lockedChannel->messages()->findOrFail($message->id);

        $canSeeDiff = $this->access->canViewHistoryDiff($lockedChannel, $msg, $viewerId);
        $revisions = DB::table('dsc_message_revisions')
            ->where('message_id', $msg->id)
            ->orderBy('edit_version')
            ->get();

        $actorIds = $revisions->pluck('acted_by')->filter()->unique()->values()->all();
        $actorNames = $actorIds !== []
            ? User::query()->whereIn('id', $actorIds)->pluck('name', 'id')->all()
            : [];

        $items = [];
        $count = $revisions->count();
        for ($i = 0; $i < $count; $i++) {
            $rev = $revisions[$i];
            $nextSnapshot = ($i + 1 < $count)
                ? (string) $revisions[$i + 1]->body_snapshot
                : (string) $msg->body;

            $items[] = [
                'edit_version' => (int) $rev->edit_version,
                'action' => (string) $rev->action,
                'reason' => $rev->reason,
                'acted_by' => (int) $rev->acted_by,
                'actor_name' => (string) ($actorNames[$rev->acted_by] ?? '#'.$rev->acted_by),
                'created_at' => (string) $rev->created_at,
                'can_view_content' => $canSeeDiff,
                'before_body' => $canSeeDiff ? (string) $rev->body_snapshot : null,
                'after_body' => $canSeeDiff
                    ? ($rev->action === MessageRevisionAction::Edit->value ? $nextSnapshot : '')
                    : null,
            ];
        }

        return [
            'message_id' => (int) $msg->id,
            'status' => $msg->status->value,
            'current_version' => (int) $msg->edit_version,
            'can_view_content' => $canSeeDiff,
            'current_body' => $canSeeDiff && $msg->status !== MessageStatus::Retracted ? (string) $msg->body : null,
            'revisions' => $items,
        ];
    }
}
