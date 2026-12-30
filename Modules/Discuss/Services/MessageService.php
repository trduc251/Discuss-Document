<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Discuss\Enums\MessageStatus;
use Modules\Discuss\Events\MessageCreated;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;
use Modules\Documents\Contracts\DocumentAccessContract;

final class MessageService
{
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

        $storedPaths = [];
        try {
            return DB::transaction(function () use ($channel, $actorId, $clientReqId, $body, $replyId, $docCode, $docVer, $extraMentions, $files, &$storedPaths): array {
                $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, false);

                $existing = $locked->messages()
                    ->where('author_id', $actorId)
                    ->where('client_req_id', $clientReqId)
                    ->first();

                if ($existing) {
                    $existingDoc = $existing->attachments()->where('source_type', 'documents_ref')->first();
                    abort_if(
                        $existing->body !== $body
                        || $existing->reply_to_id != $replyId
                        || ($existingDoc?->ext_record_id ?? null) !== $docCode
                        || ($docVer !== null && (int) ($existingDoc?->ext_version_id ?? 0) !== $docVer),
                        409,
                        'Mã yêu cầu đã được sử dụng cho một nội dung khác.'
                    );

                    return ['message' => $existing->load(['attachments', 'replyTo']), 'duplicate' => true];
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
        } catch (QueryException $e) {
            $this->attachments->cleanupPaths($storedPaths);
            // Retry lookup on concurrent unique violation for (channel_id, author_id, client_req_id).
            $existing = $channel->messages()
                ->where('author_id', $actorId)
                ->where('client_req_id', $clientReqId)
                ->first();
            if ($existing) {
                return ['message' => $existing->load(['attachments', 'replyTo']), 'duplicate' => true];
            }
            throw $e;
        } catch (\Throwable $e) {
            $this->attachments->cleanupPaths($storedPaths);
            throw $e;
        }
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

        $memberRows = DB::table('dsc_channel_members')
            ->where('channel_id', $channel->id)
            ->where('status', 'active')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $authorIds = $messages->pluck('author_id')->merge($memberRows)->unique()->values()->all();
        $userNames = $authorIds !== []
            ? User::query()->whereIn('id', $authorIds)->pluck('name', 'id')->all()
            : [];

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

        $msgIds = $messages->pluck('id')->all();
        $mentionRows = DB::table('dsc_message_mentions')
            ->whereIn('message_id', $msgIds)
            ->get(['message_id', 'user_id'])
            ->groupBy('message_id');

        $mentionedUserIds = $mentionRows->flatten()->pluck('user_id')->unique()->values()->all();
        if ($mentionedUserIds !== []) {
            $extraNames = User::query()->whereIn('id', $mentionedUserIds)->pluck('name', 'id')->all();
            foreach ($extraNames as $uid => $name) {
                $userNames[$uid] = $name;
            }
        }

        $contract = $this->attachments->documentAccess();

        return $messages->map(fn (Message $m) => $this->formatSingle(
            $channel,
            $m,
            $viewerId,
            $memberRows,
            $userNames,
            $revokedIds,
            $mentionRows->get($m->id) ?? collect(),
            $contract
        ))->values()->all();
    }

    private function formatSingle(
        Channel $channel,
        Message $m,
        int $viewerId,
        array $activeMemberIds,
        array $userNames,
        array $revokedIds,
        Collection $messageMentions,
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
        if ($m->relationLoaded('replyTo') && $m->replyTo) {
            $rp = $m->replyTo;
            $replyPreview = [
                'id' => (int) $rp->id,
                'author_name' => (string) ($userNames[$rp->author_id] ?? 'Cựu thành viên'),
                'body' => $rp->status === MessageStatus::Retracted ? 'Tin nhắn đã được thu hồi' : mb_substr((string) $rp->body, 0, 140),
                'retracted' => $rp->status === MessageStatus::Retracted,
            ];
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
            'sent_at' => $m->sent_at?->toIso8601String(),
            'updated_at' => $m->updated_at?->toIso8601String(),
            'mentions' => $mentions,
            'attachments' => $attachments,
            'can_edit' => $this->access->canEditMessage($channel, $m, $viewerId),
            'can_retract' => $this->access->canRetractMessage($channel, $m, $viewerId),
            'can_view_history_diff' => $this->access->canViewHistoryDiff($channel, $m, $viewerId),
        ];
    }
}
