<?php

namespace Modules\Discuss\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** Offline, extractive baseline. Ranking scores are not calibrated probabilities. */
final class ThreadAnalyzer
{
    public const VERSION = 'lexrank-vi-rules-v2';

    public function summarize(array $messages): array
    {
        $vectors = $df = $notes = [];
        foreach ($messages as $m) {
            $body = trim($m->body);
            if (!preg_match('/\p{L}/u', $body) || preg_match('/^(ok|oke|ừ|dạ|vâng|cảm ơn|hello|hi|chào)[.! ]*$/iu', $body)) {
                continue;
            }
            $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($body), -1, PREG_SPLIT_NO_EMPTY);
            $terms = array_diff($words, ['là','và','các','có','đã','để','của','thì','cho','với','mình','bạn','nhé','ạ']);
            if (!$terms) {
                continue;
            }
            $id = $m->id;
            $vectors[$id] = array_count_values($terms);
            foreach ($vectors[$id] as $term => $_) {
                $df[$term] = ($df[$term] ?? 0) + 1;
            }
            $kind = match (true) {
                (bool) preg_match('/\?|chưa (chốt|thống nhất|rõ)|còn (vướng|chờ)|cần xác nhận|không (đồng ý|nhận|thống nhất)/iu', $body) => 'Còn mở',
                (bool) preg_match('/\b(hủy|huỷ|đổi|dời|hoãn|thay đổi|đính chính|không chốt)\b/iu', $body) => 'Điều chỉnh',
                (bool) preg_match('/\b(chốt|thống nhất|quyết định|đã duyệt|kết luận)\b/iu', $body) => 'Quyết định',
                default => 'Trao đổi',
            };
            $notes[$id] = ['kind' => $kind, 'quote' => Str::limit($body, 300),
                'author_id' => (int) $m->author_id, 'message_ids' => [$id]];
        }
        if (!$notes) {
            return [];
        }

        // L2-normalized TF-IDF, then a weighted random walk on message similarity.
        $n = count($vectors);
        foreach ($vectors as $id => $terms) {
            $norm = 0;
            foreach ($terms as $word => $tf) {
                $weight = (1 + log($tf)) * (1 + log(($n + 1) / ($df[$word] + 1)));
                $vectors[$id][$word] = $weight;
                $norm += $weight ** 2;
            }
            $vectors[$id] = array_map(fn ($w) => $w / sqrt($norm), $vectors[$id]);
        }
        $edges = $sums = [];
        foreach ($vectors as $i => $a) {
            foreach ($vectors as $j => $b) {
                if ($j === $i) {
                    break;
                }
                $similarity = 0;
                foreach (array_intersect_key($a, $b) as $term => $w) {
                    $similarity += $w * $b[$term];
                }
                $edges[$i][$j] = $edges[$j][$i] = $similarity;
            }
        }
        $rank = array_fill_keys(array_keys($notes), 1 / $n);
        foreach ($rank as $i => $_) {
            $sums[$i] = array_sum($edges[$i] ?? []);
        }
        for ($step = 0; $step < 15; $step++) {
            $sink = array_sum(array_intersect_key($rank, array_filter($sums, fn ($sum) => !$sum)));
            $next = array_fill_keys(array_keys($rank), (0.15 + 0.85 * $sink) / $n);
            foreach ($rank as $i => $score) {
                if ($sums[$i] > 0) {
                    foreach ($edges[$i] as $j => $weight) {
                        $next[$j] += 0.85 * $score * $weight / $sums[$i];
                    }
                }
            }
            $rank = $next;
        }

        // Prefer recent decisions and unresolved questions, penalize near duplicates.
        $selected = [];
        $scores = [];
        $max = max($rank);
        foreach (array_keys($notes) as $position => $id) {
            $scores[$id] = 0.35 * $rank[$id] / $max + 0.2 * ($position + 1) / $n
                + ($notes[$id]['kind'] === 'Trao đổi' ? 0 : 0.45);
        }
        while ($scores && count($selected) < min(5, max(2, (int) ceil($n / 2)))) {
            arsort($scores);
            $id = array_key_first($scores);
            if ($scores[$id] <= 0) {
                break;
            }
            $selected[$id] = $notes[$id];
            unset($scores[$id]);
            foreach ($scores as $j => $score) {
                $scores[$j] -= 0.6 * $edges[$id][$j];
            }
        }
        ksort($selected);
        return array_values($selected);
    }

    public function actions(array $messages, array $activeUsers): array
    {
        $actions = $roots = [];
        foreach ($messages as $m) {
            $text = trim($m->body);
            if (!$text || str_contains($text, '?') ||
                preg_match('/\b(nói đùa|đùa thôi|chưa đồng ý|chưa nhận|không nhận|chưa gửi|chưa nộp|không đồng ý|chưa quyết định|không phụ trách|chưa thể|không thể|chưa chốt|không phải|sẽ không|không (?:hủy|huỷ|dời|đổi|gửi|làm)|chưa hoàn thành)\b/iu', $text)) {
                continue;
            }
            $status = match (true) {
                (bool) preg_match('/\b(hủy|huỷ|không cần|dừng việc|bỏ việc)\b/iu', $text) => 'cancelled',
                (bool) preg_match('/\b(đã xong|đã hoàn thành|làm xong rồi|đã gửi|đã nộp)\b/iu', $text) => 'done',
                (bool) preg_match('/\b(dời|đổi hạn|đổi lịch|gia hạn|lùi hạn|hoãn)\b/iu', $text) => 'updated',
                (bool) preg_match('/\b(mình|tôi|em|tớ)\s+(sẽ|nhận|phụ trách|cam kết|đảm nhận)\b/iu', $text) => 'agreed',
                (bool) preg_match('/\b(nhờ|vui lòng|đề nghị|giao cho|phân công|cần làm|cần gửi|cần nộp|phụ trách|việc cần làm|todo|deadline)\b/iu', $text) => 'proposed',
                default => null,
            };
            if (!$status) {
                continue;
            }
            $parent = $roots[$m->reply_to_id] ?? null;
            $acceptsProposal = $parent && $status === 'agreed' && $actions[$parent]['detected_status'] === 'proposed';
            $key = $parent && ($acceptsProposal || in_array($status, ['updated', 'done', 'cancelled'], true)) ? $parent : $m->id;
            if (isset($actions[$key]) && in_array($actions[$key]['detected_status'], ['done', 'cancelled'], true)) {
                continue;
            }
            $roots[$m->id] = $key;
            $old = $actions[$key] ?? [];
            // A mention is not consent. Only an explicit first-person commitment can infer an owner.
            $self = preg_match('/^(mình|tôi|em|tớ)\s+(sẽ|nhận|phụ trách|cam kết|đảm nhận)\b/iu', $text);
            $owner = $self && in_array((int) $m->author_id, $activeUsers, true) ? (int) $m->author_id : null;
            $due = $this->due($text, $m->sent_at);
            if ($acceptsProposal && $due === null && ! preg_match('/[0-9]|ngày|mai|hôm nay/iu', $text)) {
                $due = $old['due_at'] ?? null;
            }
            $actions[$key] = [
                'title' => $old['title'] ?? Str::limit($text, 220),
                'owner_id' => $owner ?? ($old['owner_id'] ?? null),
                'due_at' => in_array($status, ['done', 'cancelled'], true) ? null : $due,
                'detected_status' => $status,
                'source_message_ids' => [...($old['source_message_ids'] ?? []), $m->id],
            ];
        }
        return array_values($actions);
    }

    private function due(string $text, string $sent): ?string
    {
        $base = CarbonImmutable::parse($sent, date_default_timezone_get())->setTimezone('Asia/Ho_Chi_Minh');
        $day = null;
        if (preg_match('/\b(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})\b/u', $text, $m)) {
            if (!checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return null;
            }
            $day = $base->setDate((int) $m[3], (int) $m[2], (int) $m[1]);
        } elseif (preg_match('/\b(ngày mai|sáng mai|chiều mai|tối mai|mai|hôm nay)\b/iu', $text, $m)) {
            $day = mb_strtolower($m[1]) === 'hôm nay' ? $base : $base->addDay();
        }
        // Never invent midnight for an unspecified hour.
        if (!$day || !preg_match('/\b([01]?\d|2[0-3])(?:\s*(?:h|giờ)(?:\s*([0-5]\d))?(?!\s*\d)|:([0-5]\d))\b/iu', $text, $time)) {
            return null;
        }
        $hour = (int) $time[1];
        if ($hour < 12 && preg_match('/\b(chiều|tối)\b/iu', $text)) {
            $hour += 12;
        }

        return $day->setTime($hour, (int) ($time[3] ?? $time[2] ?? 0))->toDateTimeString();
    }
}
