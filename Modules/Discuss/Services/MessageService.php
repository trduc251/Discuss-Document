<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Discuss\Enums\ChannelMemberRole;
use Modules\Discuss\Enums\MessageStatus;
use Modules\Discuss\Events\MessageCreated;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;
use Modules\Documents\Contracts\DocumentAccessContract;

final class MessageService
{
    public const ALLOWED_REACTIONS = ['👍', '❤️', '😂', '🎉', '👀', '🔥', '✅', '🙏'];

    public function __construct(
        private readonly ChannelAccessService $access,
        private readonly AttachmentService $attachments,
        private readonly MentionService $mentions,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Sends a message idempotently (keyed by channel_id + author_id + client_req_id).
     *
     * @param  array<int, UploadedFile>  $uploadedFiles
     * @return array{message: Message, duplicate: bool}
     */
    public function send(Channel $channel, User $actor, array $data, array $uploadedFiles = []): array
    {
        $actorId = (int) $actor->id;
        $files = array_values(array_filter($uploadedFiles, fn ($f) => $f instanceof UploadedFile));
        if ($files !== []) {
            $this->attachments->validateUploadedFiles($files);
        }

        $clientReqId = (string) ($data['client_req_id'] ?? $data['request_id'] ?? '');
        $body = (string) $data['body'];
        $replyId = isset($data['reply_to_id']) && $data['reply_to_id'] !== '' ? (int) $data['reply_to_id'] : (isset($data['reply']) && $data['reply'] !== '' ? (int) $data['reply'] : null);
        $docCode = isset($data['document_code']) && trim((string) $data['document_code']) !== '' ? trim((string) $data['document_code']) : null;
        $docVer = isset($data['document_version']) && $data['document_version'] !== '' ? (int) $data['document_version'] : null;

        $extraMentions = [];
        if (! empty($data['mention'])) {
            $extraMentions[] = (int) $data['mention'];
        }
        if (! empty($data['mentions']) && is_array($data['mentions'])) {
            $extraMentions = array_merge($extraMentions, array_map('intval', $data['mentions']));
        }

        $extraMentions = array_values(array_unique($extraMentions));
        sort($extraMentions);
        $uploads = array_map(fn (UploadedFile $file) => [
            $file->getClientOriginalName(), hash_file('sha256', $file->getRealPath()),
        ], $files);
        $fingerprint = hash('sha256', json_encode([
            $body, $replyId, $docCode, $docVer, $extraMentions, $uploads,
        ], JSON_THROW_ON_ERROR));

        $storedPaths = [];
        try {
            return DB::transaction(function () use ($channel, $actorId, $clientReqId, $body, $replyId, $docCode, $docVer, $extraMentions, $files, $fingerprint, &$storedPaths): array {
                $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, false);

                $existing = $locked->messages()
                    ->where('author_id', $actorId)
                    ->where('client_req_id', $clientReqId)
                    ->first();

                if ($existing) {
                    return $this->duplicate($existing, $fingerprint, $body, $replyId, $docCode, $docVer);
                }

                $docMeta = $this->attachments->validateDocumentReference($actorId, $docCode, $docVer);
                $replyTo = $replyId !== null
                    ? $locked->messages()->where('status', '!=', MessageStatus::Retracted->value)->findOrFail($replyId)
                    : null;

                $mentionedIds = $this->mentions->resolveAndValidate($locked, $body, $extraMentions);

                $hasAtt = $files !== [] || $docMeta !== null;
                $message = $locked->messages()->forceCreate([
                    'author_id' => $actorId,
                    'client_req_id' => $clientReqId,
                    'request_fingerprint' => $fingerprint,
                    'body' => $body,
                    'reply_to_id' => $replyTo?->id,
                    'status' => MessageStatus::Sent->value,
                    'edit_version' => 1,
                    'has_attachments' => $hasAtt,
                    'reply_count' => 0,
                    'sent_at' => now(),
                    'code' => bin2hex(random_bytes(16)),
                ]);

                if ($files !== []) {
                    $storedPaths = $this->attachments->storeUploads($locked, $message, $files, $actorId);
                }
                if ($docMeta !== null) {
                    $this->attachments->attachDocumentReference($locked, $message, $docMeta, $actorId);
                }

                if ($mentionedIds !== []) {
                    $this->mentions->storeForMessage($message, $mentionedIds);
                }

                if ($replyTo !== null) {
                    DB::table('dsc_messages')
                        ->where('id', $replyTo->id)
                        ->update([
                            'reply_count' => DB::raw('reply_count + 1'),
                            'last_reply_at' => $message->sent_at,
                            'updated_at' => now(),
                        ]);
                }

                $this->notifications->notifyForMessage($locked, $message, $mentionedIds, $replyTo, $actorId);

                $auditDetails = ['message' => (int) $message->id];
                if ($docMeta !== null) {
                    $auditDetails['document_code'] = (string) $docMeta['resolved_code'];
                    $auditDetails['document_version'] = (int) $docMeta['version_no'];
                }
                if ($mentionedIds !== []) {
                    $auditDetails['mentions'] = $mentionedIds;
                }
                $this->audit->log((int) $locked->id, 'send', $auditDetails, actorId: $actorId);

                $locked->touch();

                // Advance sender's read pointer so their own message is never unread for them.
                DB::table('dsc_channel_members')
                    ->where(['channel_id' => $locked->id, 'user_id' => $actorId, 'status' => 'active'])
                    ->update(['last_read_message_id' => (int) $message->id]);

                DB::afterCommit(static function () use ($locked, $message, $replyTo): void {
                    event(new MessageCreated((int) $locked->id, (int) $message->id, $replyTo ? (int) $replyTo->id : null));
                });

                return ['message' => $message->load(['attachments', 'replyTo']), 'duplicate' => false];
            });
        } catch (UniqueConstraintViolationException $e) {
            $this->attachments->cleanupPaths($storedPaths);
            // Retry lookup on concurrent unique violation for (channel_id, author_id, client_req_id).
            $existing = $this->access->requireActiveChannel((int) $channel->id, $actorId)->messages()
                ->where('author_id', $actorId)
                ->where('client_req_id', $clientReqId)
                ->first();
            if ($existing) {
                return $this->duplicate($existing, $fingerprint, $body, $replyId, $docCode, $docVer);
            }
            throw $e;
        } catch (\Throwable $e) {
            $this->attachments->cleanupPaths($storedPaths);
            throw $e;
        }
    }

    private function duplicate(Message $existing, string $fingerprint, string $body, ?int $replyId, ?string $code, ?int $version): array
    {
        if ($existing->request_fingerprint !== null) {
            $matches = hash_equals($existing->request_fingerprint, $fingerprint);
        } else {
            // Pre-migration messages have no original request fingerprint.
            $doc = $existing->attachments()->where('source_type', 'documents_ref')->first();
            $matches = $existing->body === $body && $existing->reply_to_id == $replyId
                && $doc?->ext_record_id === $code
                && ($version === null || (int) $doc?->ext_version_id === $version);
        }
        abort_unless($matches, 409, 'Mã yêu cầu đã được sử dụng cho một nội dung khác.');

        return ['message' => $existing->load(['attachments', 'replyTo']), 'duplicate' => true];
    }

    /**
     * Loads a message and its thread replies in chronological order.
     */
    public function thread(Channel $channel, int $parentId, int $viewerId): array
    {
        $locked = $this->access->requireActiveChannel((int) $channel->id, $viewerId, false, true);
        $parent = $locked->messages()->with(['attachments', 'replyTo'])->findOrFail($parentId);
        $replies = $locked->messages()
            ->with(['attachments'])
            ->where('reply_to_id', $parent->id)
            ->orderBy('id')
            ->limit(200)
            ->get();

        $all = collect([$parent])->concat($replies);
        $formatted = $this->formatCollection($locked, $all, $viewerId);

        return [
            'parent' => $formatted[0],
            'replies' => array_slice($formatted, 1),
        ];
    }

    /**
     * Formats a collection of Message models into safe JSON payloads without N+1 queries.
     *
     * @param  Collection<int, Message>  $messages
     * @return array<int, array<string, mixed>>
     */
    public function formatCollection(Channel $channel, Collection $messages, int $viewerId): array
    {
        if ($messages->isEmpty()) {
            return [];
        }

        $role = $this->access->roleOf($channel, $viewerId);
        abort_unless($role, 404);
        $msgIds = $messages->pluck('id')->all();
        $mentionRows = DB::table('dsc_message_mentions')
            ->whereIn('message_id', $msgIds)
            ->get(['message_id', 'user_id'])
            ->groupBy('message_id');
        $reactionRows = DB::table('dsc_message_reactions')
            ->whereIn('message_id', $msgIds)
            ->get(['message_id', 'user_id', 'emoji'])
            ->groupBy('message_id');
        $referencedIds = $messages->pluck('author_id')
            ->merge($messages->pluck('pinned_by'))
            ->merge($messages->map(fn ($m) => $m->relationLoaded('replyTo') ? $m->replyTo?->author_id : null))
            ->merge($mentionRows->flatten()->pluck('user_id'))->filter()->unique()->values();
        $userNames = User::query()
            ->whereIn('id', fn ($q) => $q->select('user_id')->from('dsc_channel_members')
                ->where('channel_id', $channel->id)->where('status', 'active'))
            ->whereIntegerInRaw('id', $referencedIds)
            ->pluck('name', 'id')->all();
        $memberRows = array_keys($userNames);

        if (method_exists($messages, 'loadMissing')) {
            $messages->loadMissing('attachments');
        }
        $attIds = $messages->flatMap(fn (Message $m) => $m->attachments->pluck('id'))->all();
        $revokedIds = $attIds !== []
            ? DB::table('dsc_attachment_revocations')
                ->whereIn('attachment_id', $attIds)
                ->where('user_id', $viewerId)
                ->whereNull('reinstated_at')
                ->pluck('attachment_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $contract = $this->attachments->documentAccess();

        return $messages->map(fn (Message $m) => $this->formatSingle(
            $channel,
            $m,
            $viewerId,
            $role,
            $memberRows,
            $userNames,
            $revokedIds,
            $mentionRows->get($m->id) ?? collect(),
            $reactionRows->get($m->id) ?? collect(),
            $contract
        ))->values()->all();
    }

    public function toggleReaction(Channel $channel, Message $message, int $userId, string $emoji): array
    {
        abort_unless(in_array($emoji, self::ALLOWED_REACTIONS, true), 422, 'Biểu tượng cảm xúc không được hỗ trợ.');

        return DB::transaction(function () use ($channel, $message, $userId, $emoji): array {
            $locked = $this->access->requireActiveChannel((int) $channel->id, $userId, false, false);
            $msg = $locked->messages()->findOrFail((int) $message->id);
            abort_if($msg->status === MessageStatus::Retracted, 409, 'Không thể thả cảm xúc cho tin đã thu hồi.');

            $existing = DB::table('dsc_message_reactions')
                ->where('message_id', $msg->id)
                ->where('user_id', $userId)
                ->where('emoji', $emoji)
                ->first();

            if ($existing) {
                DB::table('dsc_message_reactions')->where('id', $existing->id)->delete();
                $reacted = false;
            } else {
                DB::table('dsc_message_reactions')->insert([
                    'message_id' => $msg->id,
                    'user_id' => $userId,
                    'emoji' => $emoji,
                    'created_at' => now(),
                ]);
                $reacted = true;
            }

            $msg->forceFill(['updated_at' => now()])->save();
            $msg->load(['attachments', 'replyTo']);
            $formatted = $this->formatCollection($locked, collect([$msg]), $userId)[0];

            return ['reacted' => $reacted, 'emoji' => $emoji, 'message' => $formatted];
        });
    }

    public function togglePin(Channel $channel, Message $message, int $userId): array
    {
        return DB::transaction(function () use ($channel, $message, $userId): array {
            $locked = $this->access->requireActiveChannel((int) $channel->id, $userId, false, false);
            $msg = $locked->messages()->findOrFail((int) $message->id);
            abort_if($msg->status === MessageStatus::Retracted, 409, 'Không thể ghim tin đã thu hồi.');
            abort_unless($this->access->canPinMessage($locked, $msg, $userId), 403, 'Bạn không có quyền ghim tin nhắn này.');

            $pinned = $msg->pinned_at === null;
            $msg->forceFill([
                'pinned_at' => $pinned ? now() : null,
                'pinned_by' => $pinned ? $userId : null,
                'updated_at' => now(),
            ])->save();

            $this->audit->log((int) $locked->id, $pinned ? 'message.pinned' : 'message.unpinned', ['message' => (int) $msg->id], actorId: $userId);
            $msg->load(['attachments', 'replyTo']);
            $formatted = $this->formatCollection($locked, collect([$msg]), $userId)[0];

            return ['pinned' => $pinned, 'message' => $formatted];
        });
    }

    public function pinnedMessages(Channel $channel, int $viewerId): array
    {
        $locked = $this->access->requireActiveChannel((int) $channel->id, $viewerId, false, true);
        $rows = $locked->messages()->with(['attachments', 'replyTo'])
            ->whereNotNull('pinned_at')
            ->where('status', '!=', MessageStatus::Retracted->value)
            ->orderByDesc('pinned_at')
            ->limit(50)
            ->get();

        return $this->formatCollection($locked, $rows, $viewerId);
    }

    /**
     * Forwards a message to another channel where actor is an active member.
     * Re-checks DocumentAccessContract and attachment revocations so ACLs are never widened.
     */
    public function forward(
        Channel $sourceChannel,
        Message $sourceMessage,
        Channel $targetChannel,
        User $actor,
        ?string $note = null,
        bool $includeAttachments = true,
        ?string $clientReqId = null
    ): Message {
        $actorId = (int) $actor->id;
        $reqId = $clientReqId && $clientReqId !== '' ? $clientReqId : Str::uuid()->toString();

        return DB::transaction(function () use ($sourceChannel, $sourceMessage, $targetChannel, $actorId, $note, $includeAttachments, $reqId): Message {
            $src = $this->access->requireActiveChannel((int) $sourceChannel->id, $actorId, false, true);
            $dst = $this->access->requireActiveChannel((int) $targetChannel->id, $actorId, true, false);
            $msg = $src->messages()->with('attachments')->findOrFail((int) $sourceMessage->id);
            abort_if($msg->status === MessageStatus::Retracted, 409, 'Không thể chuyển tiếp tin nhắn đã thu hồi.');

            $existing = $dst->messages()->where('author_id', $actorId)->where('client_req_id', $reqId)->first();
            if ($existing) {
                return $existing->load(['attachments', 'replyTo']);
            }

            $srcAuthor = User::query()->whereKey($msg->author_id)->value('name');
            $authorLabel = $srcAuthor ? mb_substr((string) $srcAuthor, 0, 120) : 'Thành viên';
            $cleanNote = trim((string) ($note ?? ''));
            $forwardedBody = $cleanNote !== '' ? ($cleanNote."\n\n".$msg->body) : (string) $msg->body;
            $forwardedBody = mb_substr($forwardedBody, 0, (int) config('discuss.message.max_length', 6000));

            $attsToCopy = [];
            if ($includeAttachments && $msg->attachments->isNotEmpty()) {
                $contract = $this->attachments->documentAccess();
                $localIds = $msg->attachments->where('source_type', 'local_upload')->pluck('id')->all();
                $revokedIds = $localIds !== []
                    ? DB::table('dsc_attachment_revocations')
                        ->whereIn('attachment_id', $localIds)
                        ->where('user_id', $actorId)
                        ->whereNull('reinstated_at')
                        ->pluck('attachment_id')
                        ->map(fn ($id) => (int) $id)
                        ->all()
                    : [];
                foreach ($msg->attachments as $att) {
                    if ($att->source_type->value === 'documents_ref') {
                        abort_unless(
                            $contract && $contract->canDownloadVersion($actorId, (string) $att->ext_record_id, (int) $att->ext_version_id),
                            403,
                            'Bạn không có quyền chuyển tiếp tài liệu đính kèm này.'
                        );
                        $attsToCopy[] = ['type' => 'documents_ref', 'att' => $att];
                    } else {
                        abort_if(in_array((int) $att->id, $revokedIds, true), 403, 'Quyền truy cập tệp đính kèm đã bị thu hồi.');
                        abort_unless($att->storage_path && Storage::disk('local')->exists($att->storage_path), 404, 'Không tìm thấy tệp đính kèm gốc.');
                        $attsToCopy[] = ['type' => 'local_upload', 'att' => $att];
                    }
                }
            }

            $newMsg = $dst->messages()->forceCreate([
                'author_id' => $actorId,
                'client_req_id' => $reqId,
                'request_fingerprint' => hash('sha256', json_encode(['forward', $src->id, $msg->id, $cleanNote, $includeAttachments], JSON_THROW_ON_ERROR)),
                'body' => $forwardedBody,
                'forwarded_from_message_id' => (int) $msg->id,
                'forwarded_from_channel_id' => (int) $src->id,
                'forwarded_from_author_name' => $authorLabel,
                'status' => MessageStatus::Sent->value,
                'edit_version' => 1,
                'has_attachments' => $attsToCopy !== [],
                'reply_count' => 0,
                'sent_at' => now(),
                'code' => bin2hex(random_bytes(16)),
            ]);

            foreach ($attsToCopy as $entry) {
                $att = $entry['att'];
                if ($entry['type'] === 'documents_ref') {
                    $newMsg->attachments()->forceCreate([
                        'channel_id' => (int) $dst->id,
                        'source_type' => 'documents_ref',
                        'original_name' => (string) $att->original_name,
                        'ext_module' => 'Documents',
                        'ext_record_id' => (string) $att->ext_record_id,
                        'ext_version_id' => (int) $att->ext_version_id,
                        'uploaded_by' => $actorId,
                        'created_at' => now(),
                    ]);
                } else {
                    $ext = pathinfo((string) $att->original_name, PATHINFO_EXTENSION);
                    $newPath = 'discuss/attachments/'.Str::uuid()->toString().($ext ? '.'.$ext : '');
                    Storage::disk('local')->copy($att->storage_path, $newPath);
                    $newMsg->attachments()->forceCreate([
                        'channel_id' => (int) $dst->id,
                        'source_type' => 'local_upload',
                        'storage_path' => $newPath,
                        'original_name' => (string) $att->original_name,
                        'mime_type' => (string) $att->mime_type,
                        'size_bytes' => (int) $att->size_bytes,
                        'sha256' => (string) $att->sha256,
                        'uploaded_by' => $actorId,
                        'created_at' => now(),
                    ]);
                }
            }

            $this->audit->log((int) $dst->id, 'message.forwarded', [
                'message' => (int) $newMsg->id,
                'source_channel_id' => (int) $src->id,
                'source_message_id' => (int) $msg->id,
                'attachments_count' => count($attsToCopy),
            ], actorId: $actorId);

            $dst->touch();
            DB::table('dsc_channel_members')
                ->where(['channel_id' => $dst->id, 'user_id' => $actorId, 'status' => 'active'])
                ->update(['last_read_message_id' => (int) $newMsg->id]);

            DB::afterCommit(static function () use ($dst, $newMsg): void {
                event(new MessageCreated((int) $dst->id, (int) $newMsg->id, null));
            });

            return $newMsg->load(['attachments', 'replyTo']);
        });
    }

    private function formatSingle(
        Channel $channel,
        Message $m,
        int $viewerId,
        ChannelMemberRole $role,
        array $activeMemberIds,
        array $userNames,
        array $revokedIds,
        Collection $messageMentions,
        Collection $messageReactions,
        ?DocumentAccessContract $contract
    ): array {
        $isRetracted = $m->status === MessageStatus::Retracted;
        $isAuthorActive = in_array((int) $m->author_id, $activeMemberIds, true);
        $authorName = $isAuthorActive ? (string) ($userNames[$m->author_id] ?? 'Cựu thành viên') : 'Cựu thành viên';

        $attachments = [];
        if (! $isRetracted) {
            foreach ($m->attachments as $att) {
                $attachments[] = $this->attachments->formatForViewer($att, $viewerId, $revokedIds, $contract);
            }
        }

        $mentions = $isRetracted ? [] : $messageMentions->map(fn ($row) => [
            'user_id' => (int) $row->user_id,
            'name' => (string) ($userNames[$row->user_id] ?? '#'.$row->user_id),
        ])->values()->all();

        $replyPreview = null;
        if (! $isRetracted && $m->relationLoaded('replyTo') && $m->replyTo && (int) $m->replyTo->channel_id === (int) $channel->id) {
            $rp = $m->replyTo;
            $replyPreview = [
                'id' => (int) $rp->id,
                'author_name' => in_array((int) $rp->author_id, $activeMemberIds, true) ? ($userNames[$rp->author_id] ?? 'Cựu thành viên') : 'Cựu thành viên',
                'body' => $rp->status === MessageStatus::Retracted ? 'Tin nhắn đã được thu hồi' : mb_substr((string) $rp->body, 0, 140),
                'retracted' => $rp->status === MessageStatus::Retracted,
            ];
        }

        $reactions = [];
        if (! $isRetracted && $messageReactions->isNotEmpty()) {
            $grouped = $messageReactions->groupBy('emoji');
            foreach (self::ALLOWED_REACTIONS as $em) {
                $bucket = $grouped->get($em);
                if ($bucket && $bucket->isNotEmpty()) {
                    $reactions[] = [
                        'emoji' => $em,
                        'count' => $bucket->count(),
                        'reacted_by_me' => $bucket->contains(fn ($r) => (int) $r->user_id === $viewerId),
                    ];
                }
            }
        }

        return [
            'id' => (int) $m->id,
            'channel_id' => (int) $m->channel_id,
            'client_req_id' => (string) $m->client_req_id,
            'author_id' => (int) $m->author_id,
            'author_name' => $authorName,
            'body' => $isRetracted ? '' : (string) $m->body,
            'reply_to_id' => $m->reply_to_id !== null ? (int) $m->reply_to_id : null,
            'reply_preview' => $replyPreview,
            'reply_count' => (int) ($m->reply_count ?? 0),
            'status' => $m->status->value,
            'retracted' => $isRetracted,
            'edited' => $m->edit_version > 1 && ! $isRetracted,
            'edited_at' => $m->edited_at?->toIso8601String(),
            'edit_version' => (int) $m->edit_version,
            'pinned' => ! $isRetracted && $m->pinned_at !== null,
            'pinned_at' => ! $isRetracted ? $m->pinned_at?->toIso8601String() : null,
            'pinned_by_name' => (! $isRetracted && $m->pinned_by) ? (string) ($userNames[$m->pinned_by] ?? 'Thành viên') : null,
            'forwarded_from' => (! $isRetracted && $m->forwarded_from_message_id) ? [
                'message_id' => (int) $m->forwarded_from_message_id,
                'channel_id' => (int) $m->forwarded_from_channel_id,
                'author_name' => (string) ($m->forwarded_from_author_name ?? 'Thành viên'),
            ] : null,
            'reactions' => $reactions,
            'sent_at' => $m->sent_at?->toIso8601String(),
            'updated_at' => $m->updated_at?->toIso8601String(),
            'mentions' => $mentions,
            'attachments' => $attachments,
            ...$this->access->abilitiesForRole($channel, $m, $viewerId, $role),
        ];
    }
}
