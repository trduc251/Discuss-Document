# REVERB_INTEGRATION_PROPOSAL.md — Đề xuất tích hợp Laravel Reverb vào ERP.Core

- **Trạng thái hiện tại:** `🔒 BLOCKED` (không được phép chỉnh sửa `PrivateCore/Runtime/composer.json` và `config/` dùng chung trong phạm vi hiện tại).
- **Những gì Discuss đã chuẩn bị sẵn 100%:**
  1. 5 Broadcast Events dạng signal-then-fetch (chỉ gửi ID tín hiệu, **không lộ nội dung tin nhắn** qua WebSocket): `MessageCreated`, `MessageUpdated`, `ChannelUpdated`, `MembershipChanged`, `NotificationCreated`.
  2. `Modules/Discuss/Routes/channels.php` đã đăng ký **Private Channel** (`discuss.channel.{channelId}`, `discuss.user.{userId}`) và **Presence Channel** (`discuss.presence.{channelId}`) kiểm tra quyền `can('access Discuss')`, `whereNull('deleted_at')`, và `isActiveMember()`.
  3. Frontend `discuss-transport.js` đã hỗ trợ adapter `driver: 'reverb'` với fallback tự động sang Adaptive Polling (`2s → 15s`) khi mất WebSocket và backfill chống trùng theo `id` + `edit_version`.

## Các bước tích hợp khi Leader cho phép cập nhật ERP.Core
```bash
# 1. Cài đặt Reverb trong ERP.Core Runtime
composer require laravel/reverb
php artisan reverb:install

# 2. Cấu hình .env (tắt khi chưa chạy Reverb daemon)
BROADCAST_CONNECTION=reverb
DISCUSS_REALTIME_DRIVER=reverb
REVERB_APP_ID=...
REVERB_APP_KEY=...
REVERB_APP_SECRET=...
REVERB_HOST=127.0.0.1
REVERB_PORT=8081
REVERB_SCHEME=http

# 3. Khởi động Reverb server (hoặc bật profile 'reverb' trong deploy/docker/compose.yaml)
php artisan reverb:start --host=0.0.0.0 --port=8081
```

## Kiểm thử nghiệm thu đề xuất
- Mở 2 phiên đăng nhập độc lập (`sv.discuss.01`, `sv.discuss.02`), xác minh độ trễ tin nhắn `< 200 ms`, user bị gỡ khỏi kênh bị từ chối authorize Private/Presence Channel (`HTTP 403`), và khi tắt Reverb server, giao diện tự động fallback về Adaptive Polling không mất/trùng tin.
