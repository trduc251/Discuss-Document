<?php

namespace Modules\Discuss\Services;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Discuss\Enums\ChannelKind;
use Modules\Discuss\Enums\ChannelMemberRole;
use Modules\Discuss\Enums\ChannelMemberStatus;
use Modules\Discuss\Enums\ChannelStatus;
use Modules\Discuss\Enums\ChannelVisibility;
use Modules\Discuss\Enums\NotificationKind;
use Modules\Discuss\Events\ChannelUpdated;
use Modules\Discuss\Models\Channel;

final class ChannelService
{
    public function __construct(
        private readonly ChannelAccessService $access,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function create(User $actor, array $data, ?UploadedFile $avatar = null): Channel
    {
        $actorId = (int) $actor->id;
        $visibility = ($data['visibility'] ?? ChannelVisibility::Private->value) === ChannelVisibility::Public->value
            ? ChannelVisibility::Public
            : ChannelVisibility::Private;
        $unitKey = $this->access->unitKeyFor($actorId);
        $avatarPath = null;

        try {
            return DB::transaction(function () use ($actorId, $data, $visibility, $unitKey, $avatar, &$avatarPath): Channel {
                if ($avatar !== null) {
                    $avatarPath = $this->storeAvatar($avatar);
                }

                $channel = Channel::forceCreate([
                    'slug' => Str::uuid()->toString(),
                    'name' => trim((string) $data['name']),
                    'purpose' => isset($data['purpose']) && trim((string) $data['purpose']) !== '' ? trim((string) $data['purpose']) : null,
                    'kind' => ChannelKind::Channel->value,
                    'avatar_path' => $avatarPath,
                    'visibility' => $visibility->value,
                    'status' => ChannelStatus::Active->value,
                    'owner_id' => $actorId,
                    'unit_key' => $unitKey,
                    'row_version' => 1,
                ]);

                $channel->members()->forceCreate([
                    'user_id' => $actorId,
                    'role' => ChannelMemberRole::Owner->value,
                    'status' => ChannelMemberStatus::Active->value,
                    'joined_at' => now(),
                    'added_by' => $actorId,
                ]);

                $memberIds = array_unique(array_filter(
                    array_map('intval', $data['member_ids'] ?? []),
                    fn (int $uid) => $uid > 0 && $uid !== $actorId
                ));

                $invitedIds = [];
                if ($memberIds !== []) {
                    $candidates = User::whereIn('id', $memberIds)->get();
                    foreach ($candidates as $candidate) {
                        if (! $candidate->can('access Discuss')) {
                            continue;
                        }
                        if (! $this->access->sameUnit($channel, (int) $candidate->id)) {
                            continue;
                        }
                        $channel->members()->forceCreate([
                            'user_id' => (int) $candidate->id,
                            'role' => ChannelMemberRole::Member->value,
                            'status' => ChannelMemberStatus::Active->value,
                            'joined_at' => now(),
                            'added_by' => $actorId,
                        ]);
                        $invitedIds[] = (int) $candidate->id;
                    }
                }

                if ($invitedIds !== []) {
                    $this->notifications->notifyMany(
                        (int) $channel->id,
                        $invitedIds,
                        NotificationKind::ChannelInvite->value,
                        "invite:{$channel->id}:1",
                        null,
                        $actorId,
                        $channel->name
                    );
                }

                $this->audit->log((int) $channel->id, 'create', [
                    'name' => $channel->name,
                    'visibility' => $visibility->value,
                    'kind' => ChannelKind::Channel->value,
                    'unit_key' => $unitKey,
                    'invited_count' => count($invitedIds),
                ], actorId: $actorId);

                return $channel;
            });
        } catch (\Throwable $e) {
            if ($avatarPath !== null) {
                Storage::disk('local')->delete($avatarPath);
            }
            throw $e;
        }
    }

    public function update(Channel $channel, User $actor, array $data, ?UploadedFile $avatar = null, bool $removeAvatar = false): Channel
    {
        $actorId = (int) $actor->id;
        $newAvatarPath = null;
        $oldAvatarPath = null;

        try {
            $updated = DB::transaction(function () use ($channel, $actorId, $data, $avatar, $removeAvatar, &$newAvatarPath, &$oldAvatarPath): Channel {
                $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, true);
                abort_unless($this->access->canUpdateChannel($locked, $actorId), 403);
                abort_if($locked->archived_at !== null, 409, 'Kênh đã lưu trữ');
                abort_if($locked->row_version !== (int) $data['row_version'], 409, 'Kênh đã thay đổi, hãy tải lại trang.');

                $before = [
                    'name' => $locked->name,
                    'purpose' => $locked->purpose,
                    'avatar_path' => $locked->avatar_path,
                    'row_version' => $locked->row_version,
                ];

                $fill = [
                    'name' => trim((string) $data['name']),
                    'purpose' => array_key_exists('purpose', $data) && $data['purpose'] !== null && trim((string) $data['purpose']) !== ''
                        ? trim((string) $data['purpose'])
                        : null,
                    'row_version' => $locked->row_version + 1,
                ];

                if ($avatar !== null) {
                    $newAvatarPath = $this->storeAvatar($avatar);
                    $oldAvatarPath = $locked->avatar_path;
                    $fill['avatar_path'] = $newAvatarPath;
                } elseif ($removeAvatar && $locked->avatar_path !== null) {
                    $oldAvatarPath = $locked->avatar_path;
                    $fill['avatar_path'] = null;
                }

                $locked->forceFill($fill)->save();

                $after = [
                    'name' => $locked->name,
                    'purpose' => $locked->purpose,
                    'avatar_path' => $locked->avatar_path,
                    'row_version' => $locked->row_version,
                ];

                $this->audit->log((int) $locked->id, 'update_channel', $after, beforeState: $before, actorId: $actorId);

                DB::afterCommit(static function () use ($locked): void {
                    event(new ChannelUpdated((int) $locked->id, (int) $locked->row_version, 'updated'));
                });

                return $locked;
            });

            if ($oldAvatarPath !== null && $oldAvatarPath !== $newAvatarPath) {
                Storage::disk('local')->delete($oldAvatarPath);
            }

            return $updated;
        } catch (\Throwable $e) {
            if ($newAvatarPath !== null) {
                Storage::disk('local')->delete($newAvatarPath);
            }
            throw $e;
        }
    }

    public function changeVisibility(
        Channel $channel,
        User $actor,
        ChannelVisibility $target,
        int $rowVersion,
        bool $confirmed,
        string $reason
    ): Channel {
        if (! $confirmed) {
            throw ValidationException::withMessages(['confirmed' => 'Cần xác nhận trước khi thay đổi quyền riêng tư của kênh.']);
        }
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'Vui lòng nhập lý do thay đổi quyền riêng tư.']);
        }

        $actorId = (int) $actor->id;

        return DB::transaction(function () use ($channel, $actorId, $target, $rowVersion, $cleanReason): Channel {
            $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, true);
            abort_unless($this->access->canChangeVisibility($locked, $actorId), 403);
            abort_if($locked->archived_at !== null, 409, 'Kênh đã lưu trữ');
            abort_if($locked->row_version !== $rowVersion, 409, 'Kênh đã thay đổi, hãy tải lại trang.');

            if ($locked->visibility === $target) {
                return $locked;
            }

            $before = [
                'visibility' => $locked->visibility->value,
                'row_version' => $locked->row_version,
            ];
            $nextVersion = $locked->row_version + 1;
            $locked->forceFill([
                'visibility' => $target->value,
                'row_version' => $nextVersion,
            ])->save();
            $after = [
                'visibility' => $locked->visibility->value,
                'row_version' => $nextVersion,
            ];

            $this->audit->log((int) $locked->id, 'visibility_change', $after, $cleanReason, $before, actorId: $actorId);

            DB::afterCommit(static function () use ($locked, $nextVersion): void {
                event(new ChannelUpdated((int) $locked->id, $nextVersion, 'visibility_changed'));
            });

            return $locked;
        });
    }

    public function archive(Channel $channel, User $actor, bool $archived, ?int $rowVersion = null, ?string $reason = null): Channel
    {
        $actorId = (int) $actor->id;

        return DB::transaction(function () use ($channel, $actorId, $archived, $rowVersion, $reason): Channel {
            $locked = $this->access->requireActiveChannel((int) $channel->id, $actorId, true, true);
            abort_unless($this->access->canArchive($locked, $actorId), 403);
            abort_if($rowVersion !== null && $locked->row_version !== $rowVersion, 409, 'Kênh đã thay đổi, hãy tải lại trang.');

            $wasArchived = $locked->archived_at !== null;
            if ($wasArchived !== $archived) {
                $before = [
                    'status' => $locked->status->value,
                    'archived_at' => $locked->archived_at?->toIso8601String(),
                    'row_version' => $locked->row_version,
                ];
                $nextVersion = $locked->row_version + 1;
                $locked->forceFill([
                    'status' => $archived ? ChannelStatus::Archived->value : ChannelStatus::Active->value,
                    'archived_at' => $archived ? now() : null,
                    'archived_by' => $archived ? $actorId : null,
                    'row_version' => $nextVersion,
                ])->save();

                if ($archived) {
                    $recipientIds = $locked->members()
                        ->where('status', ChannelMemberStatus::Active->value)
                        ->where('user_id', '!=', $actorId)
                        ->pluck('user_id')
                        ->map(fn ($id) => (int) $id)
                        ->all();
                    $this->notifications->notifyMany(
                        (int) $locked->id,
                        $recipientIds,
                        NotificationKind::Archive->value,
                        "archive:{$locked->id}:{$nextVersion}",
                        null,
                        $actorId,
                        $locked->name
                    );
                }

                $this->audit->log(
                    (int) $locked->id,
                    $archived ? 'archive' : 'reopen',
                    ['status' => $locked->status->value, 'row_version' => $nextVersion],
                    $reason,
                    $before,
                    actorId: $actorId
                );

                DB::afterCommit(static function () use ($locked, $nextVersion, $archived): void {
                    event(new ChannelUpdated((int) $locked->id, $nextVersion, $archived ? 'archived' : 'reopened'));
                });
            }

            return $locked;
        });
    }

    public function softDelete(Channel $channel, User $actor, int $rowVersion, bool $confirmed, string $reason): Channel
    {
        if (! $confirmed) {
            throw ValidationException::withMessages(['confirmed' => 'Cần xác nhận trước khi xóa mềm kênh.']);
        }
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages(['reason' => 'Vui lòng nhập lý do xóa kênh.']);
        }
        $actorId = (int) $actor->id;

        return DB::transaction(function () use ($channel, $actorId, $rowVersion, $cleanReason): Channel {
            $locked = Channel::query()->lockForUpdate()->findOrFail((int) $channel->id);
            abort_if($locked->deleted_at !== null, 409, 'Kênh đã bị xóa mềm trước đó.');
            abort_unless($this->access->isActiveMember($locked, $actorId), 404);
            abort_unless($this->access->canSoftDeleteChannel($locked, $actorId), 403, 'Chỉ chủ kênh mới được xóa kênh.');
            abort_if($locked->row_version !== $rowVersion, 409, 'Kênh đã thay đổi, hãy tải lại trang.');

            $before = ['status' => $locked->status->value, 'deleted_at' => null, 'row_version' => $locked->row_version];
            $nextVersion = $locked->row_version + 1;
            $locked->forceFill([
                'deleted_at' => now(),
                'deleted_by' => $actorId,
                'delete_reason' => mb_substr($cleanReason, 0, 255),
                'row_version' => $nextVersion,
            ])->save();

            $this->audit->log((int) $locked->id, 'channel.soft_delete', [
                'deleted_at' => $locked->deleted_at?->toIso8601String(),
                'row_version' => $nextVersion,
            ], $cleanReason, $before, actorId: $actorId);

            return $locked;
        });
    }

    public function restore(Channel $channel, User $actor): Channel
    {
        $actorId = (int) $actor->id;

        return DB::transaction(function () use ($channel, $actorId): Channel {
            $locked = Channel::query()->lockForUpdate()->findOrFail((int) $channel->id);
            abort_unless($this->access->sameUnit($locked, $actorId) && $this->access->isOwner($locked, $actorId), 404);
            abort_if($locked->deleted_at === null, 409, 'Kênh không ở trạng thái đã xóa.');

            $before = ['deleted_at' => $locked->deleted_at?->toIso8601String(), 'delete_reason' => $locked->delete_reason, 'row_version' => $locked->row_version];
            $nextVersion = $locked->row_version + 1;
            $locked->forceFill([
                'deleted_at' => null,
                'deleted_by' => null,
                'delete_reason' => null,
                'row_version' => $nextVersion,
            ])->save();

            $this->audit->log((int) $locked->id, 'channel.restore', [
                'deleted_at' => null,
                'row_version' => $nextVersion,
            ], null, $before, actorId: $actorId);

            return $locked;
        });
    }

    private function storeAvatar(UploadedFile $file): string
    {
        $maxKb = (int) config('discuss.upload.avatar_max_kb', 2048);
        $ext = strtolower($file->getClientOriginalExtension());
        $allowedExt = config('discuss.upload.avatar_extensions', ['png', 'jpg', 'jpeg', 'webp']);
        $allowedMime = config('discuss.upload.avatar_mimes', ['image/png', 'image/jpeg', 'image/webp']);

        if (! in_array($ext, $allowedExt, true)) {
            throw ValidationException::withMessages(['avatar' => 'Ảnh đại diện chỉ hỗ trợ PNG, JPG hoặc WEBP.']);
        }
        if ($file->getSize() > $maxKb * 1024) {
            throw ValidationException::withMessages(['avatar' => 'Ảnh đại diện vượt quá giới hạn '.($maxKb / 1024).' MB.']);
        }
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $realMime = $finfo->file($file->getRealPath());
        if (! is_string($realMime) || ! in_array($realMime, $allowedMime, true)) {
            throw ValidationException::withMessages(['avatar' => 'Định dạng nội dung ảnh đại diện không hợp lệ.']);
        }

        $filename = Str::uuid()->toString().'.'.$ext;
        $path = $file->storeAs('discuss/avatars', $filename, 'local');
        abort_unless($path !== false, 500, 'Không thể lưu ảnh đại diện.');

        return $path;
    }
}
