<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Str;

/** Deterministic local comparator for UTF-8 text. Scores are evidence, not probabilities. */
final class DocumentAnalyzer
{
    public const VERSION = 'vi-templates-v1';

    // [display name, heading / folder aliases, supporting phrases, expected fields]
    private const TYPES = [
        'invoice' => ['Hóa đơn', ['hoa don', 'invoice'], ['ma so thue', 'nguoi ban', 'thue gtgt', 'tong thanh toan', 'nguoi mua'],
            ['number', 'date', 'seller', 'total', 'items']],
        'contract' => ['Hợp đồng', ['hop dong', 'contract'], ['ben a', 'ben b', 'dieu khoan', 'ngay ky', 'gia tri hop dong'],
            ['number', 'date', 'party_a', 'party_b', 'total', 'signers']],
        'minutes' => ['Biên bản', ['bien ban', 'meeting minutes'], ['chu tri', 'thu ky', 'thanh phan', 'ket luan', 'cuoc hop'],
            ['number', 'date', 'chair', 'attendees', 'conclusion']],
        'purchase' => ['Đơn mua hàng', ['don mua hang', 'don dat hang', 'purchase order'], ['nha cung cap', 'ngay giao', 'dia chi giao', 'ngay dat'],
            ['number', 'date', 'supplier', 'total', 'items']],
    ];

    private const FIELDS = [
        'number' => ['Số hiệu', 'string', 'so|so hieu|so hoa don|so hop dong|so bien ban|ma don|invoice no'],
        'date' => ['Ngày', 'date', 'ngay|ngay lap|ngay ky|ngay hop|ngay dat|date'],
        'seller' => ['Người bán', 'string', 'nguoi ban|don vi ban hang|ben ban'],
        'total' => ['Tổng tiền', 'money', 'tong tien|tong cong|tong thanh toan|tong tien thanh toan|gia tri hop dong|thanh tien'],
        'items' => ['Mặt hàng', 'list', 'mat hang|hang hoa|san pham'],
        'party_a' => ['Bên A', 'string', 'ben a'],
        'party_b' => ['Bên B', 'string', 'ben b'],
        'signers' => ['Người ký', 'list', 'nguoi ky|dai dien'],
        'chair' => ['Chủ trì', 'string', 'chu tri|chu toa'],
        'attendees' => ['Thành viên', 'list', 'tham du|thanh phan|nguoi tham du|thanh vien'],
        'conclusion' => ['Kết luận', 'string', 'ket luan|thong nhat'],
        'supplier' => ['Nhà cung cấp', 'string', 'nha cung cap|don vi cung cap'],
    ];

    private function plain(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($s, 'vi'))));
    }

    public function analyze(string $text, array $folders, bool $extract): array
    {
        $lines = explode("\n", $text);
        $scores = $evidence = $matches = $headings = [];
        foreach (self::TYPES as $type => [, $aliases, $clues]) {
            $scores[$type] = 0;
            $matches[$type] = [];
        }
        foreach ($lines as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            $clean = ' '.$this->plain(mb_substr($line, 0, 1000)).' ';
            foreach (self::TYPES as $type => [, $aliases, $clues]) {
                foreach ([...$aliases, ...$clues] as $phrase) {
                    if (!str_contains($clean, " $phrase ")) {
                        continue;
                    }
                    $heading = in_array($phrase, $aliases, true) && str_starts_with($clean, " $phrase ");
                    if ($heading) {
                        $headings[$type] = true;
                    }
                    $weight = $heading ? 4 : 1;
                    $previous = $matches[$type][$phrase] ?? 0;
                    if ($previous >= $weight) {
                        continue;
                    }
                    $matches[$type][$phrase] = $weight;
                    $scores[$type] += $weight - $previous;
                    $evidence[$type][$i+1] = Str::limit(trim($line), 180);
                }
            }
        }
        arsort($scores);
        $type = array_key_first($scores);
        [$first, $second] = array_values($scores);
        if (count($headings) > 1 || $first < 3 || $first - $second < 2) {
            return ['reason' => $first < 3 ? 'Chưa đủ dấu hiệu để nhận diện loại tài liệu.' : 'Nội dung thuộc nhiều loại. Hãy đối chiếu bản gốc.'];
        }
        [$name, $aliases, , $keys] = self::TYPES[$type];
        $output = ['type' => $type, 'label' => $name, 'signals' => count($matches[$type]),
            'evidence' => array_slice($evidence[$type], 0, 4, true)];
        if (!$extract) {
            $candidates = [];
            foreach ($folders as $id => $folder) {
                $clean = ' '.$this->plain($folder).' ';
                foreach ($aliases as $alias) {
                    if (str_contains($clean, " $alias ")) {
                        $candidates[$id] = $folder;
                        break;
                    }
                }
            }
            return $output + ['candidates' => array_slice($candidates, 0, 5, true),
                'folder_id' => count($candidates) === 1 ? array_key_first($candidates) : null];
        }

        $fields = $missing = $warnings = [];
        foreach ($keys as $key) {
            [$label, $kind, $pattern] = self::FIELDS[$key];
            $values = $sources = [];
            foreach ($lines as $i => $line) {
                if (!preg_match('/^\s*[*#>\-\s]*([^:=]{1,65})[:=]\s*(.+)$/u', $line, $parts)
                    || !preg_match('/^(?:'.$pattern.')$/D', $this->plain($parts[1]))) {
                    continue;
                }
                $raw = trim($parts[2], " \t*");
                $value = $this->normalize($raw, $kind);
                if ($value === null || count($values) >= 25) {
                    $warnings[$key] = "$label cần đối chiếu định dạng hoặc số dòng.";
                    continue;
                }
                $values[] = $value;
                $sources[] = ['line' => $i + 1, 'quote' => $raw, 'start' => mb_strrpos($line, $raw),
                    'end' => mb_strrpos($line, $raw) + mb_strlen($raw)];
            }
            if ($kind !== 'list' && count(array_unique($values)) > 1) {
                $warnings[$key] = "$label có các giá trị mâu thuẫn.";
            }
            if (!$values || isset($warnings[$key])) {
                $missing[] = $label;
                continue;
            }
            $fields[$key] = ['label' => $label, 'type' => $kind, 'value' => $kind === 'list' ? $values : $values[0],
                'sources' => $sources];
        }
        if (!$fields) {
            return ['reason' => 'Không có trường hợp lệ. Dùng mỗi dòng một cặp “Tên trường: giá trị”.'];
        }
        return $output + ['fields' => $fields, 'missing' => $missing, 'warnings' => array_values($warnings)];
    }

    private function normalize(string $value, string $kind): ?string
    {
        if ($value === '' || mb_strlen($value) > 300 || preg_match('/^(?:-|n\/a|chưa rõ|không có|null)$/iu', $value)) {
            return null;
        }
        if ($kind === 'date') {
            if (preg_match('~^(\d{1,2})[./-](\d{1,2})[./-](\d{4})$~D', $value, $m)) {
                [, $d, $month, $year] = $m;
            } elseif (preg_match('~^(\d{4})-(\d{2})-(\d{2})$~D', $value, $m)) {
                [, $year, $month, $d] = $m;
            } else {
                return null;
            }
            return checkdate((int) $month, (int) $d, (int) $year) ? sprintf('%04d-%02d-%02d', $year, $month, $d) : null;
        }
        if ($kind === 'money') {
            if (!preg_match('/^(\d{1,3}(?:\.\d{3})+|\d+)\s*(VND|VNĐ|đ|₫)$/iuD', $value, $m)) {
                return null;
            }
            return str_replace('.', '', $m[1]).' VND';
        }
        return $value;
    }
}
