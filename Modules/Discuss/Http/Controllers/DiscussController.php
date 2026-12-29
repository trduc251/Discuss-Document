<?php

namespace Modules\Discuss\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Models\AttachmentRevocation;
use Modules\Discuss\Models\Channel;
use Modules\Discuss\Models\Message;
use Modules\Discuss\Models\MessageAttachment;

final class DiscussController
{
    private function joined()
    {
        return Channel::whereHas('members', fn ($q) => $q->where('user_id', auth()->id())->where('status', 'active'));
    }

    private function channel(Request $r, bool $owner = false, bool $allowArchived = false): Channel
    {
        $c = $this->joined()->lockForUpdate()->findOrFail($r->integer('channel'));
        abort_if($owner && $c->owner_id != auth()->id(), 403);
        abort_if(! $allowArchived && $c->archived_at, 409, 'Kênh đã lưu trữ');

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

    public function index(Request $r)
    {
        $r->validate([
            'q' => 'nullable|string|max:150',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'scope' => 'nullable|in:channel,all',
        ]);
        $scope = $r->input('scope', 'channel') === 'all' ? 'all' : 'channel';
        $hasSearch = $r->filled('q') || $r->filled('from') || $r->filled('to');
        $channels = $this->joined()->orderByDesc('updated_at')->get();
        $channel = $r->has('channel') ? $channels->firstWhere('id', $r->integer('channel')) : $channels->first();
        abort_if($r->has('channel') && ! $channel, 404);
        $members = collect();
        $messages = null;
        $searchNames = collect();
        $searchActiveByChannel = collect();
        if ($channel) {
            $members = User::whereIn('id', $channel->members()->where('status', 'active')->select('user_id'))
                ->orderBy('name')->pluck('name', 'id');
        }
        if ($scope === 'all') {
            $channelIds = $channels->pluck('id');
            $messages = Message::whereIn('channel_id', $channelIds)
                ->with(['channel', 'attachments', 'replyTo'])
                ->where('status', '!=', 'retracted')
                ->when($r->filled('q'), fn ($q) => $q->where('body', 'like', '%'.$r->q.'%'))
                ->when($r->filled('from'), fn ($q) => $q->whereDate('sent_at', '>=', $r->from))
                ->when($r->filled('to'), fn ($q) => $q->whereDate('sent_at', '<=', $r->to))
                ->latest('id')->simplePaginate(40)->withQueryString();
            if ($channelIds->isNotEmpty()) {
                $rows = DB::table('dsc_channel_members')
                    ->whereIn('channel_id', $channelIds)
                    ->where('status', 'active')
                    ->get(['channel_id', 'user_id']);
                $searchActiveByChannel = $rows->groupBy('channel_id')
                    ->map(fn ($group) => $group->pluck('user_id')->all());
                $searchNames = User::whereIn('id', $rows->pluck('user_id')->unique())
                    ->pluck('name', 'id');
            }
        } elseif ($channel) {
            $messages = $channel->messages()->with(['attachments', 'replyTo'])
                ->when($hasSearch, fn ($q) => $q->where('status', '!=', 'retracted'))
                ->when($r->filled('q'), fn ($q) => $q->where('body', 'like', '%'.$r->q.'%'))
                ->when($r->filled('from'), fn ($q) => $q->whereDate('sent_at', '>=', $r->from))
                ->when($r->filled('to'), fn ($q) => $q->whereDate('sent_at', '<=', $r->to))
                ->latest('id')->simplePaginate(40)->withQueryString();
        }
        $unread = DB::table('dsc_notifications')->where('user_id', auth()->id())
            ->whereIn('channel_id', $channels->pluck('id'))->whereNull('read_at')->where('muted', false)
            ->groupBy('channel_id')->selectRaw('channel_id,count(*) as total')->pluck('total', 'channel_id');
        $alerts = $channel ? DB::table('dsc_notifications')->where('user_id', auth()->id())
            ->where('channel_id', $channel->id)->whereNull('read_at')->where('muted', false)->whereNotNull('message_id')
            ->pluck('kind', 'message_id') : collect();
        $mutedChannels = DB::table('dsc_channel_members')->where('user_id', auth()->id())
            ->where('status', 'active')->whereIn('channel_id', $channels->pluck('id'))
            ->whereNotNull('muted_at')->pluck('channel_id')->all();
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

        return view('discuss::workspace', compact('alerts', 'archiveAlert', 'channels', 'channel', 'isMuted', 'members', 'messages', 'mutedChannels', 'unread', 'revocations', 'myRevokedAttachments', 'scope', 'searchNames', 'searchActiveByChannel'));
    }

    public function create(Request $r)
    {
        $data = $r->validate(['name' => 'required|string|max:160', 'purpose' => 'nullable|string|max:500']);

        return DB::transaction(function () use ($data) {
            $channel = Channel::forceCreate($data + ['owner_id' => auth()->id(), 'slug' => Str::uuid()->toString(), 'visibility' => 'private']);
            $channel->members()->forceCreate(['user_id' => auth()->id(), 'role' => 'owner', 'joined_at' => now()]);
            $this->audit($channel->id, 'create');

            return $this->open($channel->id);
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
            $c = $this->channel($r, true);
            abort_if($r->filled('row_version') && $c->row_version !== $r->integer('row_version'), 409, 'Kênh đã thay đổi, hãy tải lại trang.');
            if ($r->filled('remove')) {
                $id = $r->integer('remove');
                abort_if($id == $c->owner_id, 403);
                $c->members()->where('user_id', $id)->where('status', 'active')->firstOrFail()
                    ->forceFill(['status' => 'removed', 'removed_at' => now()])->save();
                $c->forceFill(['row_version' => $c->row_version + 1])->save();
                DB::table('dsc_notifications')->where(['channel_id' => $c->id, 'user_id' => $id])->update(['read_at' => now()]);
                $this->audit($c->id, 'remove', ['user' => $id, 'row_version' => $c->row_version]);
            } else {
                $user = User::where('email', $r->email)->first();
                if (! $user || ! $user->can('access Discuss') || $user->id == $c->owner_id) {
                    throw ValidationException::withMessages(['email' => 'Chọn tài khoản khác có quyền Discuss.']);
                }
                $entry = $c->members()->firstOrNew(['user_id' => $user->id]);
                if (! $entry->exists || $entry->removed_at) {
                    $entry->forceFill(['added_by' => auth()->id(), 'joined_at' => now(), 'removed_at' => null, 'status' => 'active', 'role' => 'member'])->save();
                    $c->forceFill(['row_version' => $c->row_version + 1])->save();
                    $this->notify($c->id, $user->id, 'channel_invite');
                    $this->audit($c->id, 'invite', ['user' => $user->id, 'row_version' => $c->row_version]);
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
            ->whereNotNull('muted_at')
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
            $member->forceFill(['muted_at' => $muted ? now() : null])->save();
            $this->audit($c->id, $muted ? 'mute' : 'unmute', ['user' => auth()->id(), 'muted' => $muted]);

            return $this->open($c->id);
        });
    }

    public function read(Request $r)
    {
        $c = $this->channel($r, false, true);
        DB::table('dsc_notifications')->where(['channel_id' => $c->id, 'user_id' => auth()->id()])
            ->whereNull('read_at')->update(['read_at' => now()]);

        return $this->open($c->id);
    }

    public function archive(Request $r)
    {
        $r->validate(['channel' => 'required|integer', 'archived' => 'nullable|boolean', 'row_version' => 'nullable|integer|min:1']);

        return DB::transaction(function () use ($r) {
            $c = $this->channel($r, true, true);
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

    public function send(Request $r)
    {
        $r->validate(['body' => 'required|string|max:6000', 'request_id' => 'required|uuid',
            'reply' => 'nullable|integer', 'mention' => 'nullable|integer',
            'attachment' => 'nullable|file|max:10240|extensions:pdf,txt,png,jpg,jpeg|mimes:pdf,txt,png,jpg,jpeg']);
        $path = null;
        try {
            return DB::transaction(function () use ($r, &$path) {
                $c = $this->channel($r);
                $key = ['author_id' => auth()->id(), 'client_req_id' => $r->request_id];
                if ($existing = $c->messages()->where($key)->first()) {
                    abort_if($existing->body !== $r->body || $existing->reply_to_id != $r->reply, 409);

                    return $this->open($c->id);
                }
                $reply = $r->filled('reply') ? $c->messages()->where('status', '!=', 'retracted')->findOrFail($r->integer('reply')) : null;
                $mention = $r->filled('mention') ? $c->members()->where('status', 'active')->where('user_id', $r->integer('mention'))->firstOrFail() : null;
                $m = $c->messages()->forceCreate($key + ['body' => $r->body, 'reply_to_id' => $reply?->id, 'sent_at' => now(), 'code' => bin2hex(random_bytes(16))]);
                if ($file = $r->file('attachment')) {
                    $path = $file->store('discuss', 'local');
                    abort_unless($path, 500);
                    $m->attachments()->forceCreate(['source_type' => 'local_upload', 'channel_id' => $c->id, 'storage_path' => $path,
                        'original_name' => Str::limit($file->getClientOriginalName(), 230), 'mime_type' => $file->getMimeType(),
                        'size_bytes' => $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'uploaded_by' => auth()->id(), 'created_at' => now()]);
                }
                if ($mention) {
                    $this->notify($c->id, $mention->user_id, 'mention', $m->id);
                }
                if ($reply && $reply->author_id != $mention?->user_id &&
                    $c->members()->where('status', 'active')->where('user_id', $reply->author_id)->exists()) {
                    $this->notify($c->id, $reply->author_id, 'reply', $m->id);
                }
                $this->audit($c->id, 'send', ['message' => $m->id]);
                $c->touch();

                return $this->open($c->id);
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    public function revise(Request $r)
    {
        $r->validate(['message' => 'required|integer', 'revision' => 'required|integer', 'body' => 'required_unless:retract,1|nullable|string|max:6000']);

        return DB::transaction(function () use ($r) {
            $c = $this->channel($r);
            $m = $c->messages()->where('author_id', auth()->id())->lockForUpdate()->findOrFail($r->integer('message'));
            abort_if($m->edit_version !== $r->integer('revision') || $m->status->value === 'retracted', 409);
            $action = $r->boolean('retract') ? 'retract' : 'edit';
            DB::table('dsc_message_revisions')->insert(['message_id' => $m->id, 'body_snapshot' => $m->body,
                'edit_version' => $m->edit_version, 'action' => $action, 'acted_by' => auth()->id(), 'created_at' => now()]);
            $m->forceFill(['body' => $action === 'edit' ? $r->body : '', 'status' => $action === 'edit' ? 'edited' : 'retracted', 'edit_version' => $m->edit_version + 1])->save();
            $this->audit($c->id, $action, ['message' => $m->id]);

            return $this->open($c->id);
        });
    }

    public function download(int $id)
    {
        $a = DB::table('dsc_message_attachments')->where('id', $id)->where('source_type', 'local_upload')->firstOrFail();
        $c = $this->joined()->findOrFail($a->channel_id);
        $c->messages()->where('status', '!=', 'retracted')->findOrFail($a->message_id);
        abort_if(DB::table('dsc_attachment_revocations')->where(['attachment_id' => $id, 'user_id' => auth()->id()])
            ->whereNull('reinstated_at')->exists(),404);

        return Storage::disk('local')->download($a->storage_path,$a->original_name,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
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
            $c = $this->joined()->lockForUpdate()->findOrFail($attachment->channel_id);
            abort_unless($c->owner_id == auth()->id() || $attachment->uploaded_by == auth()->id(), 403);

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
