<?php

namespace Modules\Discuss\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Enums\ChannelMemberRole;
use Modules\Discuss\Models\AttachmentRevocation;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;
use Modules\Discuss\Models\MessageAttachment;
use Modules\Discuss\Services\AttachmentService;
use Modules\Discuss\Services\ChannelAccessService;
use Modules\Discuss\Services\MessageRevisionService;
use Modules\Discuss\Services\MessageService;
use Modules\Discuss\Services\SearchService;
use Modules\Discuss\Services\SyncService;
use Modules\Documents\Contracts\DocumentAccessContract;

final class DiscussController
{
    public function __construct(
        private readonly ChannelAccessService $access,
        private readonly AttachmentService $attachments,
        private readonly SyncService $sync,
    ) {}

    private function docAccess(): ?DocumentAccessContract
    {
        return app()->bound(DocumentAccessContract::class)
            ? app(DocumentAccessContract::class)
            : null;
    }

    private function joined()
    {
        return $this->access->joinedChannelsQuery((int) auth()->id());
    }

    private function channel(Request $r, bool $owner = false, bool $allowArchived = false): Channel
    {
        $c = $this->access->requireActiveChannel($r->integer('channel'), (int) auth()->id(), true, true);
        abort_if($owner && ! $this->access->isOwner($c, (int) auth()->id()), 403);
        abort_if(! $allowArchived && $c->archived_at !== null, 409, 'Kênh đã lưu trữ');

        return $c;
    }

    private function audit($id, $action, $details = [], ?string $reason = null, ?array $before = null, string $entityType = 'channel'): void
    {
        DB::table('dsc_audit_logs')->insert([
            'entity_type' => $entityType,
            'entity_id' => $id,
            'actor_id' => auth()->id(),
            'action' => $action,
            'before_state' => $before !== null ? json_encode($before) : null,
            'after_state' => json_encode($details),
            'reason' => $reason !== null ? Str::limit($reason, 255, '') : null,
            'created_at' => now(),
        ]);
    }

    private function open($id)
    {
        return to_route('modules.discuss.index', ['channel' => $id]);
    }

    public function index(Request $r, SearchService $search)
    {
        $filters = $r->validate([
            'author_id' => 'nullable|integer|min:1',
            'has_attachments' => 'nullable|boolean',
            'around' => 'nullable|integer|min:1',
            'q' => 'nullable|string|max:150',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'scope' => 'nullable|in:channel,all,notifications',
        ]);
        $scope = in_array($r->input('scope'), ['all', 'notifications'], true) ? $r->input('scope') : 'channel';
        $hasSearch = $r->anyFilled(['q', 'from', 'to', 'author_id', 'has_attachments']);
        $channels = $this->joined()->with('directPair')->orderByDesc('updated_at')->get();
        $channel = $scope === 'notifications'
            ? null
            : ($r->has('channel') ? $channels->firstWhere('id', $r->integer('channel')) : $channels->first());
        abort_if($scope !== 'notifications' && $r->has('channel') && ! $channel, 404);
        $viewerId = (int) auth()->id();
        $aroundId = $scope === 'channel' && ! $hasSearch && $r->filled('around') ? $r->integer('around') : null;
        $revisionCursor = $channel && $scope === 'channel' && ! $hasSearch
            ? app(SyncService::class)->revisionCursor((int) $channel->id) : 0;
        $publicChannels = $channels->filter(fn ($c) => $c->isPublic())->values();
        $privateChannels = $channels->filter(fn ($c) => ! $c->isDirect() && ! $c->isPublic())->values();
        $directChannels = $channels->filter(fn ($c) => $c->isDirect())->values();
        $discoverablePublic = $this->access->discoverablePublicQuery($viewerId)->orderBy('name')->limit(30)->get();
        $dmPeerIds = $directChannels->map(function ($c) use ($viewerId) {
            if (! $c->directPair) {
                return null;
            }

            return (int) ($c->directPair->user_low_id === $viewerId ? $c->directPair->user_high_id : $c->directPair->user_low_id);
        })->filter()->unique()->values()->all();
        $dmPeerNames = $dmPeerIds !== [] ? User::whereIn('id', $dmPeerIds)->pluck('name', 'id')->all() : [];
        $dmDisplayNames = [];
        $dmPeerOnline = [];
        $onlineDmPeers = $this->sync->onlineUserIds($dmPeerIds);
        foreach ($directChannels as $dc) {
            if ($dc->directPair) {
                $peerId = (int) ($dc->directPair->user_low_id === $viewerId ? $dc->directPair->user_high_id : $dc->directPair->user_low_id);
                $dmDisplayNames[(int) $dc->id] = (string) ($dmPeerNames[$peerId] ?? $dc->name);
                $dmPeerOnline[(int) $dc->id] = in_array($peerId, $onlineDmPeers, true);
            } else {
                $dmDisplayNames[(int) $dc->id] = (string) $dc->name;
                $dmPeerOnline[(int) $dc->id] = false;
            }
        }
        $this->sync->touchPresence($viewerId, $channel ? (int) $channel->id : null);
        $unitKey = $this->access->unitKeyFor($viewerId) ?? 'default';
        $canLeaveChannel = $channel ? $this->access->canLeave($channel, $viewerId) : false;
        $members = collect();
        $memberRoles = [];
        $removableMemberIds = [];
        $manageableAttachmentIds = [];
        $isOwner = false;
        $isModerator = false;
        $canInvite = false;
        $messages = null;
        $searchNames = collect();
        $searchActiveByChannel = collect();
        if ($channel) {
            $activeMembers = $channel->members()->where('status', 'active')->get();
            $members = User::whereIn('id', $activeMembers->pluck('user_id'))
                ->orderBy('name')->pluck('name', 'id');
            $viewerRole = $this->access->roleOf($channel, $viewerId);
            foreach ($activeMembers as $memberRow) {
                $uid = (int) $memberRow->user_id;
                $memberRoles[$uid] = $this->access->isOwner($channel, $uid)
                    ? ChannelMemberRole::Owner->value
                    : $memberRow->role->value;
                if ($this->access->canRemoveWithRole($channel, $viewerRole, $memberRow)) {
                    $removableMemberIds[] = $uid;
                }
            }
            $isOwner = $this->access->canUpdateChannel($channel, $viewerId);
            $isModerator = $this->access->isModerator($channel, $viewerId);
            $canInvite = $this->access->canInviteMembers($channel, $viewerId);
        }
        $notificationItems = [];
        if ($scope === 'notifications') {
            $activeChannelMap = $channels->keyBy('id');
            $activeChannelIds = $activeChannelMap->keys()->map(fn ($id) => (int) $id)->all();
            $rawNotifications = DB::table('dsc_notifications')
                ->where('user_id', $viewerId)
                ->orderByDesc('id')
                ->limit(50)
                ->get();
            $accessibleMsgIds = $rawNotifications
                ->filter(fn ($n) => $n->message_id !== null && in_array((int) $n->channel_id, $activeChannelIds, true))
                ->pluck('message_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
            $accessibleMessages = ($accessibleMsgIds && $activeChannelIds)
                ? DB::table('dsc_messages')
                    ->whereIn('id', $accessibleMsgIds)
                    ->whereIn('channel_id', $activeChannelIds)
                    ->whereNull('deleted_at')
                    ->get(['id', 'channel_id', 'body', 'status'])
                    ->keyBy('id')
                : collect();
            $notificationItems = $rawNotifications->map(function ($ntf) use ($activeChannelMap, $accessibleMessages) {
                $chId = (int) $ntf->channel_id;
                $ch = $activeChannelMap->get($chId);
                if (! $ch) {
                    return [
                        'id' => (int) $ntf->id,
                        'kind' => (string) $ntf->kind,
                        'created_at' => $ntf->created_at,
                        'muted' => (bool) $ntf->muted,
                        'read_at' => $ntf->read_at,
                        'has_access' => false,
                        'channel_label' => 'Kênh không còn quyền truy cập',
                        'snippet' => null,
                        'link' => null,
                    ];
                }
                $snippet = null;
                $link = '?channel='.$chId;
                if ($ntf->message_id !== null) {
                    $msg = $accessibleMessages->get((int) $ntf->message_id);
                    if ($msg && (int) $msg->channel_id === $chId) {
                        $snippet = $msg->status === 'retracted'
                            ? 'Tin nhắn đã được thu hồi'
                            : Str::limit((string) $msg->body, 140);
                        $link .= '&around='.(int) $msg->id.'#m'.(int) $msg->id;
                    }
                }

                return [
                    'id' => (int) $ntf->id,
                    'kind' => (string) $ntf->kind,
                    'created_at' => $ntf->created_at,
                    'muted' => (bool) $ntf->muted,
                    'read_at' => $ntf->read_at,
                    'has_access' => true,
                    'channel_label' => '# '.$ch->name,
                    'snippet' => $snippet,
                    'link' => $link,
                ];
            })->all();
        } elseif ($scope === 'all') {
            $channelIds = $channels->pluck('id');
            $messages = $search->applyFilters(Message::whereIn('channel_id', $channelIds), $filters)
                ->with(['channel', 'attachments', 'replyTo'])
                ->where('status', '!=', 'retracted')
                ->latest('id')->simplePaginate(40)->withQueryString();
            if ($channelIds->isNotEmpty()) {
                $rows = DB::table('dsc_channel_members')
                    ->whereIn('channel_id', $messages->getCollection()->pluck('channel_id')->unique())
                    ->whereIn('user_id', $messages->getCollection()->pluck('author_id')->unique())
                    ->where('status', 'active')
                    ->get(['channel_id', 'user_id']);
                $searchActiveByChannel = $rows->groupBy('channel_id')
                    ->map(fn ($group) => $group->pluck('user_id')->all());
                $searchNames = User::whereIn('id', $rows->pluck('user_id')->unique())
                    ->pluck('name', 'id');
            }
        } elseif ($channel) {
            $page = null;
            if ($aroundId) {
                $channel->messages()->findOrFail($aroundId);
                $page = 1 + intdiv($channel->messages()->where('id', '>', $aroundId)->count(), 40);
            }
            $messages = $search->applyFilters($channel->messages()->getQuery(), $filters)
                ->with(['attachments', 'replyTo'])
                ->when($hasSearch, fn ($q) => $q->where('status', '!=', 'retracted'))
                ->latest('id')->simplePaginate(40, ['*'], 'page', $page)
                ->appends($r->except(['around', 'page']));
        }
        $unread = DB::table('dsc_notifications')->where('user_id', $viewerId)
            ->whereIn('channel_id', $channels->pluck('id'))->whereNull('read_at')->where('muted', false)
            ->groupBy('channel_id')->selectRaw('channel_id,count(*) as total')->pluck('total', 'channel_id');
        $unreadTotal = (int) $unread->sum();
        $alerts = $channel ? DB::table('dsc_notifications')->where('user_id', auth()->id())
            ->where('channel_id', $channel->id)->whereNull('read_at')->where('muted', false)->whereNotNull('message_id')
            ->pluck('kind', 'message_id') : collect();
        $mutedChannels = DB::table('dsc_channel_members')->where('user_id', auth()->id())
            ->where('status', 'active')->whereIn('channel_id', $channels->pluck('id'))
            ->where(fn ($q) => $q->whereNotNull('muted_at')->orWhere('muted_until', '>', now()))
            ->pluck('channel_id')->all();
        $isMuted = $channel && in_array($channel->id, $mutedChannels, true);
        $archiveAlert = $channel && DB::table('dsc_notifications')->where('user_id', auth()->id())
            ->where('channel_id', $channel->id)->where('kind', 'archive')
            ->whereNull('read_at')->where('muted', false)->exists();
        $attachmentIds = $messages ? $messages->getCollection()->flatMap(fn ($m) => $m->attachments->pluck('id'))->all() : [];
        $revocations = $attachmentIds ? DB::table('dsc_attachment_revocations')
            ->whereIn('attachment_id', $attachmentIds)->get()->groupBy('attachment_id') : collect();
        $myRevokedAttachments = $attachmentIds ? DB::table('dsc_attachment_revocations')
            ->whereIn('attachment_id', $attachmentIds)->where('user_id', auth()->id())
            ->whereNull('reinstated_at')->pluck('attachment_id')->all() : [];
        $docViews = [];
        if ($messages) {
            $access = $this->docAccess();
            foreach ($messages->getCollection() as $m) {
                foreach ($m->attachments as $att) {
                    if ($scope === 'channel' && $channel && ! $channel->archived_at && $this->access->canManageAttachmentWithRole($channel, $att, $viewerId, $viewerRole)) {
                        $manageableAttachmentIds[] = (int) $att->id;
                    }
                    if ($att->source_type->value !== 'documents_ref') {
                        continue;
                    }
                    if (in_array($att->id, $myRevokedAttachments, true) || ! $access || $att->ext_module !== 'documents' || ! $att->ext_record_id) {
                        $docViews[$att->id] = ['allowed' => false, 'label' => 'Tài liệu bị giới hạn', 'can_download' => false];
                        continue;
                    }
                    $ver = $att->ext_version_id !== null && $att->ext_version_id !== '' ? (int) $att->ext_version_id : null;
                    $desc = $access->describe($viewerId, (string) $att->ext_record_id, $ver);
                    if ($desc === null) {
                        $docViews[$att->id] = ['allowed' => false, 'label' => 'Tài liệu bị giới hạn', 'can_download' => false];
                    } else {
                        $docViews[$att->id] = [
                            'allowed' => true,
                            'label' => $desc['title'].' (v'.$desc['version_no'].') · '.$desc['filename'],
                            'can_download' => $access->canDownloadVersion($viewerId, (string) $att->ext_record_id, $ver),
                        ];
                    }
                }
            }
        }

        $auditLogs = collect();
        $auditActors = collect();
        if ($scope === 'channel' && $channel && $this->access->canViewAudit($channel, $viewerId)) {
            $channelAttachmentIds = DB::table('dsc_message_attachments')
                ->where('channel_id', $channel->id)
                ->pluck('id');
            $auditLogs = DB::table('dsc_audit_logs')
                ->where(function ($q) use ($channel, $channelAttachmentIds) {
                    $q->where(fn ($sub) => $sub->where('entity_type', 'channel')->where('entity_id', $channel->id));
                    if ($channelAttachmentIds->isNotEmpty()) {
                        $q->orWhere(fn ($sub) => $sub->where('entity_type', 'attachment')->whereIn('entity_id', $channelAttachmentIds));
                    }
                })
                ->orderByDesc('id')
                ->limit(30)
                ->get();
            $actorIds = $auditLogs->pluck('actor_id')->filter()->unique()->values();
            if ($actorIds->isNotEmpty()) {
                $auditActors = User::whereIn('id', $actorIds)->pluck('name', 'id');
            }
        }

        $onlineUserIds = $channel ? $this->sync->onlineUserIds($members->keys()->map(fn ($id) => (int) $id)->all()) : [];
        $allowedReactions = MessageService::ALLOWED_REACTIONS;
        $pinnedCount = ($channel && $scope === 'channel')
            ? (int) $channel->messages()->whereNotNull('pinned_at')->where('status', '!=', 'retracted')->count()
            : 0;
        $pageMsgIds = $messages ? $messages->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all() : [];
        $reactionsByMessage = [];
        if ($pageMsgIds !== []) {
            $rawReactions = DB::table('dsc_message_reactions')
                ->whereIn('message_id', $pageMsgIds)
                ->get(['message_id', 'user_id', 'emoji'])
                ->groupBy('message_id');
            foreach ($rawReactions as $mid => $rows) {
                $groupedEmoji = $rows->groupBy('emoji');
                $list = [];
                foreach ($allowedReactions as $em) {
                    $bucket = $groupedEmoji->get($em);
                    if ($bucket && $bucket->isNotEmpty()) {
                        $list[] = [
                            'emoji' => $em,
                            'count' => $bucket->count(),
                            'reacted_by_me' => $bucket->contains(fn ($row) => (int) $row->user_id === $viewerId),
                        ];
                    }
                }
                $reactionsByMessage[(int) $mid] = $list;
            }
        }

        return view('discuss::workspace', compact('allowedReactions', 'dmPeerOnline', 'onlineUserIds', 'pinnedCount', 'reactionsByMessage', 'revisionCursor', 'hasSearch', 'alerts', 'archiveAlert', 'aroundId', 'auditActors', 'auditLogs', 'canInvite', 'canLeaveChannel', 'channels', 'channel', 'directChannels', 'discoverablePublic', 'dmDisplayNames', 'docViews', 'isModerator', 'isMuted', 'isOwner', 'manageableAttachmentIds', 'memberRoles', 'members', 'messages', 'mutedChannels', 'notificationItems', 'privateChannels', 'publicChannels', 'removableMemberIds', 'unread', 'unreadTotal', 'unitKey', 'revocations', 'myRevokedAttachments', 'scope', 'searchNames', 'searchActiveByChannel'));
    }

    public function create(Request $r)
    {
        $data = $r->validate(['name' => 'required|string|max:160', 'purpose' => 'nullable|string|max:500']);

        return DB::transaction(function () use ($data) {
            $channel = Channel::forceCreate($data + ['unit_key' => $this->access->unitKeyFor((int) auth()->id()), 'owner_id' => auth()->id(), 'slug' => Str::uuid()->toString(), 'visibility' => 'private']);
            $channel->members()->forceCreate(['user_id' => auth()->id(), 'role' => 'owner', 'joined_at' => now()]);
            $this->audit($channel->id, 'create');

            return $this->open($channel->id);
        });
    }

    public function updateChannel(Request $r)
    {
        $data = $r->validate([
            'channel' => 'required|integer|min:1',
            'name' => 'required|string|max:160',
            'purpose' => 'nullable|string|max:500',
            'row_version' => 'required|integer|min:1',
        ]);

        return DB::transaction(function () use ($data) {
            $actorId = (int) auth()->id();
            $c = $this->access->requireActiveChannel((int) $data['channel'], $actorId, true, true);
            abort_unless($this->access->canUpdateChannel($c, $actorId), 403);
            abort_if($c->archived_at !== null, 409, 'Kênh đã lưu trữ');
            abort_if($c->row_version !== (int) $data['row_version'], 409, 'Kênh đã thay đổi, hãy tải lại trang.');

            $before = [
                'name' => $c->name,
                'purpose' => $c->purpose,
                'row_version' => $c->row_version,
            ];
            $nextVersion = $c->row_version + 1;
            $c->forceFill([
                'name' => $data['name'],
                'purpose' => $data['purpose'] ?? null,
                'row_version' => $nextVersion,
            ])->save();
            $after = [
                'name' => $c->name,
                'purpose' => $c->purpose,
                'row_version' => $c->row_version,
            ];
            $this->audit($c->id, 'update_channel', $after, before: $before);

            return $this->open($c->id);
        });
    }

    public function updateMemberRole(Request $r)
    {
        $data = $r->validate([
            'channel' => 'required|integer|min:1',
            'user' => 'required|integer|min:1',
            'role' => 'required|in:member,moderator',
            'row_version' => 'required|integer|min:1',
        ]);

        return DB::transaction(function () use ($data) {
            $actorId = (int) auth()->id();
            $c = $this->access->requireActiveChannel((int) $data['channel'], $actorId, true, true);
            abort_unless($this->access->canManageRoles($c, $actorId), 403);
            abort_if($c->archived_at !== null, 409, 'Kênh đã lưu trữ');
            abort_if($c->row_version !== (int) $data['row_version'], 409, 'Kênh đã thay đổi, hãy tải lại trang.');

            $targetId = (int) $data['user'];
            abort_if($this->access->isOwner($c, $targetId), 403, 'Không thể đổi vai trò chủ kênh.');
            $member = $c->members()->where('user_id', $targetId)->where('status', 'active')->lockForUpdate()->firstOrFail();
            abort_unless($this->access->canChangeMemberRole($c, $actorId, $member), 403);

            $before = [
                'user' => $targetId,
                'role' => $member->role->value,
                'row_version' => $c->row_version,
            ];
            $nextVersion = $c->row_version + 1;
            $member->forceFill(['role' => $data['role']])->save();
            $c->forceFill(['row_version' => $nextVersion])->save();
            $this->audit($c->id, 'member_role', [
                'user' => $targetId,
                'role' => $data['role'],
                'row_version' => $nextVersion,
            ], before: $before);

            return $this->open($c->id);
        });
    }

    public function members(Request $r)
    {
        $r->validate([
            'email' => 'required_without:remove|email',
            'remove' => 'nullable|integer',
            'row_version' => 'nullable|integer|min:1',
        ]);

        return DB::transaction(function () use ($r) {
            $actorId = (int) auth()->id();
            $c = $this->access->requireActiveChannel($r->integer('channel'), $actorId, true, true);
            abort_unless($this->access->canInviteMembers($c, $actorId), 403);
            abort_if($c->archived_at !== null, 409, 'Kênh đã lưu trữ');
            abort_if($r->filled('row_version') && $c->row_version !== $r->integer('row_version'), 409, 'Kênh đã thay đổi, hãy tải lại trang.');
            if ($r->filled('remove')) {
                $id = $r->integer('remove');
                abort_if($this->access->isOwner($c, $id), 403);
                $target = $c->members()->where('user_id', $id)->where('status', 'active')->lockForUpdate()->firstOrFail();
                abort_unless($this->access->canRemoveMember($c, $actorId, $target), 403, 'Điều phối viên không được gỡ chủ kênh hoặc điều phối viên khác.');
                $before = [
                    'user' => $id,
                    'role' => $target->role->value,
                    'status' => $target->status->value,
                    'row_version' => $c->row_version,
                ];
                $target->forceFill(['status' => 'removed', 'removed_at' => now()])->save();
                $c->forceFill(['row_version' => $c->row_version + 1])->save();
                DB::table('dsc_notifications')->where(['channel_id' => $c->id, 'user_id' => $id])->update(['read_at' => now()]);
                $this->audit($c->id, 'remove', ['user' => $id, 'status' => 'removed', 'row_version' => $c->row_version], before: $before);
            } else {
                $user = User::where('email', $r->email)->first();
                if (! $user || ! $user->can('access Discuss') || $user->id == $c->owner_id || ! $this->access->sameUnit($c, (int) $user->id)) {
                    throw ValidationException::withMessages(['email' => 'Chọn tài khoản khác có quyền Discuss.']);
                }
                $entry = $c->members()->firstOrNew(['user_id' => $user->id]);
                if (! $entry->exists || $entry->removed_at) {
                    $entry->forceFill(['added_by' => $actorId, 'joined_at' => now(), 'removed_at' => null, 'status' => 'active', 'role' => 'member'])->save();
                    $c->forceFill(['row_version' => $c->row_version + 1])->save();
                    $this->notify($c->id, $user->id, 'channel_invite');
                    $this->audit($c->id, 'invite', ['user' => $user->id, 'role' => 'member', 'row_version' => $c->row_version]);
                }
            }

            return $this->open($c->id);
        });
    }

    private function notify($channel, $user, $kind, $message = null, ?string $eventKey = null): void
    {
        if ($user == auth()->id()) {
            return;
        }
        $muted = DB::table('dsc_channel_members')
            ->where(['channel_id' => $channel, 'user_id' => $user, 'status' => 'active'])
            ->where(fn ($q) => $q->whereNotNull('muted_at')->orWhere('muted_until', '>', now()))
            ->exists();
        DB::table('dsc_notifications')->insertOrIgnore([
            'channel_id' => $channel,
            'user_id' => $user,
            'kind' => $kind,
            'message_id' => $message,
            'event_key' => $eventKey ?? ($message ? "$kind:$message:$user" : (string) Str::uuid()),
            'muted' => $muted,
            'created_at' => now(),
        ]);
    }

    public function mute(Request $r)
    {
        $r->validate(['channel' => 'required|integer', 'muted' => 'nullable|boolean']);

        return DB::transaction(function () use ($r) {
            $c = $this->channel($r, false, true);
            $muted = $r->boolean('muted');
            $member = $c->members()->where('user_id', auth()->id())->where('status', 'active')->lockForUpdate()->firstOrFail();
            $member->forceFill(['muted_at' => $muted ? now() : null, 'muted_until' => null])->save();
            $this->audit($c->id, $muted ? 'mute' : 'unmute', ['user' => auth()->id(), 'muted' => $muted]);

            return $this->open($c->id);
        });
    }

    public function read(Request $r)
    {
        $c = $this->channel($r, false, true);
        app(SyncService::class)->markRead($c, (int) auth()->id());

        return $this->open($c->id);
    }

    public function readNotification(Request $r)
    {
        $r->validate([
            'notification' => 'nullable|integer|min:1',
            'all' => 'nullable|boolean',
        ]);
        $userId = (int) auth()->id();
        if ($r->boolean('all')) {
            DB::table('dsc_notifications')
                ->where('user_id', $userId)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        } elseif ($r->filled('notification')) {
            $id = $r->integer('notification');
            $row = DB::table('dsc_notifications')
                ->where('id', $id)
                ->where('user_id', $userId)
                ->first();
            abort_if(! $row, 404);
            if ($row->read_at === null) {
                DB::table('dsc_notifications')
                    ->where('id', $id)
                    ->where('user_id', $userId)
                    ->whereNull('read_at')
                    ->update(['read_at' => now()]);
            }
        } else {
            throw ValidationException::withMessages(['notification' => 'Chọn thông báo hoặc chọn đánh dấu tất cả.']);
        }

        return to_route('modules.discuss.index', ['scope' => 'notifications']);
    }

    public function poll(Request $r)
    {
        $data = $r->validate([
            'channel' => 'required|integer|min:1',
            'after_id' => 'nullable|integer|min:0',
            'since_version' => 'nullable|integer|min:0',
        ]);
        $viewerId = (int) auth()->id();
        $c = $this->access->requireActiveChannel((int) $data['channel'], $viewerId, allowArchived: true);

        $joinedIds = $this->access->joinedChannelsQuery($viewerId)->pluck('id');
        $unreadTotal = (int) DB::table('dsc_notifications')
            ->where('user_id', $viewerId)
            ->whereIn('channel_id', $joinedIds)
            ->whereNull('read_at')
            ->where('muted', false)
            ->count();
        $channelUnread = (int) DB::table('dsc_notifications')
            ->where('user_id', $viewerId)
            ->where('channel_id', $c->id)
            ->whereNull('read_at')
            ->where('muted', false)
            ->count();

        $afterId = $r->filled('after_id') ? $r->integer('after_id') : null;
        $sinceVersion = $r->filled('since_version') ? $r->integer('since_version') : null;

        $rows = ($afterId !== null && $afterId > 0)
            ? $c->messages()->with('attachments')->where('id', '>', $afterId)->orderBy('id')->limit(50)->get()
            : $c->messages()->with('attachments')->latest('id')->limit(50)->get()->reverse()->values();

        $retractedIds = $c->messages()
            ->where('status', 'retracted')
            ->latest('id')
            ->limit(50)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $activeMemberIds = $c->members()->where('status', 'active')->pluck('user_id');
        $memberNames = $activeMemberIds->isNotEmpty()
            ? User::whereIn('id', $activeMemberIds)->pluck('name', 'id')
            : collect();

        $attachmentIds = $rows->flatMap(fn ($m) => $m->attachments->pluck('id'))->all();
        $myRevoked = $attachmentIds ? DB::table('dsc_attachment_revocations')
            ->whereIn('attachment_id', $attachmentIds)
            ->where('user_id', $viewerId)
            ->whereNull('reinstated_at')
            ->pluck('attachment_id')
            ->map(fn ($id) => (int) $id)
            ->all() : [];

        $docAccess = $this->docAccess();
        $messagesPayload = $rows->map(function ($m) use ($memberNames, $myRevoked, $docAccess, $viewerId) {
            $isRetracted = $m->status->value === 'retracted';
            $attachments = [];
            if (! $isRetracted) {
                foreach ($m->attachments as $att) {
                    $attId = (int) $att->id;
                    $revoked = in_array($attId, $myRevoked, true);
                    if ($att->source_type->value === 'documents_ref') {
                        if ($revoked || ! $docAccess || $att->ext_module !== 'documents' || ! $att->ext_record_id) {
                            $attachments[] = [
                                'id' => $attId,
                                'source_type' => 'documents_ref',
                                'label' => 'Tài liệu bị giới hạn',
                                'allowed' => false,
                                'can_download' => false,
                                'revoked' => $revoked,
                            ];
                        } else {
                            $ver = $att->ext_version_id !== null && $att->ext_version_id !== '' ? (int) $att->ext_version_id : null;
                            $desc = $docAccess->describe($viewerId, (string) $att->ext_record_id, $ver);
                            if ($desc === null) {
                                $attachments[] = [
                                    'id' => $attId,
                                    'source_type' => 'documents_ref',
                                    'label' => 'Tài liệu bị giới hạn',
                                    'allowed' => false,
                                    'can_download' => false,
                                    'revoked' => false,
                                ];
                            } else {
                                $attachments[] = [
                                    'id' => $attId,
                                    'source_type' => 'documents_ref',
                                    'label' => $desc['title'].' (v'.$desc['version_no'].') · '.$desc['filename'],
                                    'allowed' => true,
                                    'can_download' => $docAccess->canDownloadVersion($viewerId, (string) $att->ext_record_id, $ver),
                                    'revoked' => false,
                                ];
                            }
                        }
                    } else {
                        $attachments[] = [
                            'id' => $attId,
                            'source_type' => 'local_upload',
                            'label' => $revoked ? 'Tệp đã bị thu hồi quyền truy cập' : (string) $att->original_name,
                            'allowed' => ! $revoked,
                            'can_download' => ! $revoked,
                            'revoked' => $revoked,
                        ];
                    }
                }
            }

            return [
                'id' => (int) $m->id,
                'author_id' => (int) $m->author_id,
                'author_name' => (string) ($memberNames[$m->author_id] ?? 'Cựu thành viên'),
                'body' => $isRetracted ? '' : (string) $m->body,
                'reply_to_id' => $m->reply_to_id !== null ? (int) $m->reply_to_id : null,
                'status' => $m->status->value,
                'retracted' => $isRetracted,
                'edit_version' => (int) $m->edit_version,
                'sent_at' => $m->sent_at?->toIso8601String(),
                'attachments' => $attachments,
            ];
        })->values()->all();

        return response()->json([
            'channel' => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
                'row_version' => (int) $c->row_version,
                'archived' => $c->archived_at !== null,
            ],
            'channel_changed' => $sinceVersion !== null && (int) $c->row_version !== $sinceVersion,
            'unread_total' => $unreadTotal,
            'channel_unread' => $channelUnread,
            'messages' => $messagesPayload,
            'retracted_ids' => $retractedIds,
        ]);
    }

    public function archive(Request $r)
    {
        $r->validate(['channel' => 'required|integer', 'archived' => 'nullable|boolean', 'row_version' => 'nullable|integer|min:1']);

        return DB::transaction(function () use ($r) {
            $actorId = (int) auth()->id();
            $c = $this->access->requireActiveChannel($r->integer('channel'), $actorId, true, true);
            abort_unless($this->access->canArchive($c, $actorId), 403);
            abort_if($r->filled('row_version') && $c->row_version !== $r->integer('row_version'), 409, 'Kênh đã thay đổi, hãy tải lại trang.');
            $archived = $r->boolean('archived');
            $wasArchived = $c->archived_at !== null;
            if ($wasArchived !== $archived) {
                $nextVersion = $c->row_version + 1;
                $c->forceFill([
                    'status' => $archived ? 'archived' : 'active',
                    'archived_at' => $archived ? now() : null,
                    'archived_by' => $archived ? auth()->id() : null,
                    'row_version' => $nextVersion,
                ])->save();
                if ($archived) {
                    $recipientIds = $c->members()->where('status', 'active')->where('user_id', '!=', auth()->id())->pluck('user_id');
                    foreach ($recipientIds as $recipientId) {
                        $this->notify($c->id, $recipientId, 'archive', null, "archive:{$c->id}:{$nextVersion}:{$recipientId}");
                    }
                }
                $this->audit($c->id, $archived ? 'archive' : 'reopen', ['row_version' => $nextVersion]);
            }

            return $this->open($c->id);
        });
    }

    public function send(Request $r, MessageService $messages)
    {
        $data = $r->validate([
            'body' => 'required|string|max:6000',
            'request_id' => 'required|uuid',
            'reply' => 'nullable|integer',
            'mention' => 'nullable|integer',
            'attachment' => 'nullable|file|max:10240|extensions:pdf,txt,png,jpg,jpeg|mimes:pdf,txt,png,jpg,jpeg',
            'document_code' => 'nullable|string|max:64',
            'document_version' => 'nullable|integer|min:1',
        ]);
        $channel = $this->channel($r);
        $messages->send($channel, $r->user(), $data, $r->hasFile('attachment') ? [$r->file('attachment')] : []);

        return $this->open($channel->id);
    }

    public function revise(Request $r, MessageRevisionService $revisions)
    {
        $r->validate([
            'message' => 'required|integer', 'revision' => 'required|integer',
            'body' => 'required_unless:retract,1|nullable|string|max:6000',
            'retract' => 'nullable|boolean', 'reason' => 'nullable|string|max:255',
        ]);
        $channel = $this->channel($r);
        $message = $channel->messages()->where('author_id', auth()->id())->findOrFail($r->integer('message'));
        abort_if($message->status->value === 'retracted', 409);
        if ($r->boolean('retract')) {
            // Existing HTML clients allow authors to retract their own message without a reason.
            $revisions->retract($channel, $message, $r->user(), $r->integer('revision'), $r->input('reason'), false);
        } else {
            $revisions->edit($channel, $message, $r->user(), $r->input('body'), $r->integer('revision'), $r->input('reason'));
        }

        return $this->open($channel->id);
    }

    public function download(Request $r, int $id)
    {
        return $this->attachments->serve($id, $r->user(), $r->boolean('inline'));
    }

    public function revokeAttachment(Request $r)
    {
        $r->validate([
            'attachment' => 'required|integer',
            'channel' => 'nullable|integer',
            'user' => 'required|integer',
            'reason' => 'nullable|string|max:255',
            'reinstate' => 'nullable|boolean',
        ]);

        return DB::transaction(function () use ($r) {
            $attachment = MessageAttachment::lockForUpdate()->findOrFail($r->integer('attachment'));
            if ($r->filled('channel') && $r->integer('channel') !== (int) $attachment->channel_id) {
                abort(404);
            }
            $actorId = (int) auth()->id();
            $c = $this->access->requireActiveChannel((int) $attachment->channel_id, $actorId, true, true);
            abort_unless($this->access->canManageAttachment($c, $attachment, $actorId), 403);
            abort_if($c->archived_at !== null, 409, 'Kênh đã lưu trữ');

            $targetId = $r->integer('user');
            $isMember = $c->members()->where('user_id', $targetId)->exists();
            if (! $isMember) {
                throw ValidationException::withMessages(['user' => 'Thành viên không thuộc kênh này.']);
            }

            $reinstate = $r->boolean('reinstate');
            $reason = $r->filled('reason') ? trim((string) $r->input('reason')) : null;
            $rev = AttachmentRevocation::where('attachment_id', $attachment->id)
                ->where('user_id', $targetId)
                ->lockForUpdate()
                ->first();
            $before = $rev ? [
                'revoked_at' => $rev->revoked_at?->toIso8601String(),
                'reinstated_at' => $rev->reinstated_at?->toIso8601String(),
                'reason' => $rev->reason,
            ] : null;

            if ($reinstate) {
                if ($rev && $rev->reinstated_at === null) {
                    $rev->forceFill([
                        'reinstated_at' => now(),
                        'reason' => $reason ?? $rev->reason,
                    ])->save();
                    $this->audit($attachment->id, 'attachment_reinstate', [
                        'channel' => $c->id,
                        'attachment' => $attachment->id,
                        'user' => $targetId,
                        'reinstated_at' => $rev->reinstated_at->toIso8601String(),
                    ], $reason, $before, 'attachment');
                }
            } else {
                $rev ??= new AttachmentRevocation;
                $rev->forceFill([
                    'attachment_id' => $attachment->id,
                    'user_id' => $targetId,
                    'reason' => $reason,
                    'revoked_by' => auth()->id(),
                    'revoked_at' => now(),
                    'reinstated_at' => null,
                ])->save();
                $this->audit($attachment->id, 'attachment_revoke', [
                    'channel' => $c->id,
                    'attachment' => $attachment->id,
                    'user' => $targetId,
                    'revoked_at' => $rev->revoked_at->toIso8601String(),
                ], $reason, $before, 'attachment');
            }

            return $this->open($c->id);
        });
    }
}
