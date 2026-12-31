<?php

namespace Modules\Discuss\Services;

use Modules\Discuss\Enums\MessageStatus;
use Modules\Discuss\Models\Channel;

/**
 * Generates concise Vietnamese quick-reply suggestions 100% offline
 * from the latest non-retracted messages in an authorized channel.
 */
final class ReplySuggestionService
{
    public function __construct(private readonly ChannelAccessService $access) {}

    /**
     * @return array<int, string>
     */
    public function suggest(Channel $channel, int $viewerId): array
    {
        $locked = $this->access->requireActiveChannel((int) $channel->id, $viewerId, false, true);
        if ($locked->archived_at !== null) {
            return [];
        }

        $latest = $locked->messages()
            ->where('status', '!=', MessageStatus::Retracted->value)
            ->orderByDesc('id')
            ->limit(5)
            ->get(['id', 'author_id', 'body']);

        if ($latest->isEmpty()) {
            return [
                'Chào mọi người, mình cập nhật tiến độ nhé.',
                'Nhờ cả nhóm xem qua nội dung mới nhất.',
                'Có vướng mắc gì mọi người nhắn ở đây nha.',
            ];
        }

        $lastBody = mb_strtolower(trim((string) $latest->first()->body));
        $ascii = $this->foldAscii($lastBody);

        if (str_contains($lastBody, '?') || preg_match('/\b(chua|nao|dau|ai |khong|sao |bao gio|khi nao)\b/', $ascii) === 1) {
            return [
                'Mình đang kiểm tra và sẽ phản hồi ngay.',
                'Mình xác nhận là ổn rồi nhé.',
                'Cần thêm thông tin chi tiết để trả lời chính xác hơn.',
            ];
        }

        if (preg_match('/\b(nho |de xuat|can |vui long|ho tro|giup|deadline|han |truoc )\b/', $ascii) === 1) {
            return [
                'Mình nhận phần này và sẽ cập nhật tiến độ.',
                'Mình chưa nhận kịp do trùng lịch, nhờ bạn khác hỗ trợ nhé.',
                'Rõ rồi, cho mình xác nhận lại thời hạn cụ thể.',
            ];
        }

        if (preg_match('/\b(chua dong y|khong dong y|phan doi|rui ro|loi |vuong|khoan)\b/', $ascii) === 1) {
            return [
                'Cảm ơn bạn đã góp ý, để mình rà soát lại phương án.',
                'Mình thống nhất tạm hoãn cho đến khi kiểm tra xong.',
                'Chúng ta họp nhanh 10 phút để chốt lại nhé.',
            ];
        }

        if (preg_match('/\b(chot|thong nhat|dong y|duyet|ket luan|ok |xong|hoan thanh)\b/', $ascii) === 1) {
            return [
                'Cảm ơn cả nhóm, mình đã nắm thông tin!',
                'OK, mình sẽ tiến hành theo phương án đã chốt.',
                'Đã ghi nhận và sẽ cập nhật kết quả sau khi hoàn tất.',
            ];
        }

        return [
            'Mình đã nhận thông tin nhé.',
            'Cảm ơn bạn đã chia sẻ!',
            'Mình sẽ xem lại và phản hồi sớm.',
        ];
    }

    private function foldAscii(string $text): string
    {
        $converted = strtr($text, [
            'à' => 'a', 'á' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a',
            'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
            'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
            'đ' => 'd', 'è' => 'e', 'é' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
            'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
            'ì' => 'i', 'í' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o',
            'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
            'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
            'ù' => 'u', 'ú' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
            'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
            'ỳ' => 'y', 'ý' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
        ]);

        return preg_replace('/\s+/', ' ', $converted) ?? $converted;
    }
}
