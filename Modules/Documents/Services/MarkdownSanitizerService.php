<?php

namespace Modules\Documents\Services;

final class MarkdownSanitizerService
{
    /**
     * Convert raw UTF-8 Markdown into sanitized HTML with warnings and line metadata.
     * Raw HTML is always escaped first so embedded <script>/<iframe>/on*=/javascript: can never execute.
     *
     * @return array{html: string, warnings: array<int, string>, line_count: int, lines: array<int, string>}
     */
    public function sanitizeAndRender(string $markdown): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $markdown);
        $warnings = [];

        if (preg_match('/<\s*(script|iframe|object|embed|style|svg)\b|on[a-z]+\s*=|javascript\s*:|data\s*:\s*text\/html/i', $normalized) === 1) {
            $warnings[] = 'sanitized_html';
        }

        if (mb_strlen(trim($normalized)) < 20 && trim($normalized) !== '') {
            $warnings[] = 'short_text';
        }

        $rawLines = explode("\n", $normalized);
        $htmlParts = [];
        $inCodeBlock = false;
        $codeBuffer = [];
        $inList = null;
        $inTable = false;

        $closeList = function () use (&$inList, &$htmlParts): void {
            if ($inList !== null) {
                $htmlParts[] = "</{$inList}>";
                $inList = null;
            }
        };

        $closeTable = function () use (&$inTable, &$htmlParts): void {
            if ($inTable) {
                $htmlParts[] = '</tbody></table></div>';
                $inTable = false;
            }
        };

        foreach ($rawLines as $idx => $rawLine) {
            $lineNo = $idx + 1;

            if (preg_match('/^\s*```([a-zA-Z0-9_-]*)\s*$/', $rawLine) === 1) {
                $closeList();
                $closeTable();
                if ($inCodeBlock) {
                    $code = htmlspecialchars(implode("\n", $codeBuffer), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $htmlParts[] = "<pre class=\"md-code\"><code>{$code}</code></pre>";
                    $codeBuffer = [];
                    $inCodeBlock = false;
                } else {
                    $inCodeBlock = true;
                }

                continue;
            }

            if ($inCodeBlock) {
                $codeBuffer[] = $rawLine;

                continue;
            }

            $trimmed = trim($rawLine);

            if ($trimmed === '') {
                $closeList();
                $closeTable();

                continue;
            }

            if (preg_match('/^(#{1,6})\s+(.*)$/', $rawLine, $m) === 1) {
                $closeList();
                $closeTable();
                $level = strlen($m[1]);
                $content = $this->formatInline($m[2]);
                $htmlParts[] = "<h{$level} id=\"src-line-{$lineNo}\" class=\"md-h{$level}\" data-line=\"{$lineNo}\">{$content}</h{$level}>";

                continue;
            }

            if (preg_match('/^([-*_])\1{2,}\s*$/', $trimmed) === 1) {
                $closeList();
                $closeTable();
                $htmlParts[] = '<hr class="md-hr">';

                continue;
            }

            if (preg_match('/^\s*>\s?(.*)$/', $rawLine, $m) === 1) {
                $closeList();
                $closeTable();
                $htmlParts[] = "<blockquote id=\"src-line-{$lineNo}\" data-line=\"{$lineNo}\">".$this->formatInline($m[1]).'</blockquote>';

                continue;
            }

            if (str_contains($trimmed, '|') && preg_match('/^\|?.+\|.+\|?$/', $trimmed) === 1) {
                $closeList();
                $cells = array_map('trim', explode('|', trim($trimmed, '|')));
                if (! $inTable && preg_match('/^\|?[\s:\-\|]+\|?$/', $trimmed) === 1) {
                    continue;
                }
                if (! $inTable) {
                    $nextLine = $rawLines[$idx + 1] ?? '';
                    $isHeader = preg_match('/^\|?[\s:\-\|]+\|?$/', trim($nextLine)) === 1;
                    $htmlParts[] = '<div class="md-table-wrap"><table class="md-table">';
                    if ($isHeader) {
                        $ths = implode('', array_map(fn ($c) => '<th>'.$this->formatInline($c).'</th>', $cells));
                        $htmlParts[] = "<thead><tr id=\"src-line-{$lineNo}\" data-line=\"{$lineNo}\">{$ths}</tr></thead><tbody>";
                        $inTable = true;

                        continue;
                    }
                    $htmlParts[] = '<tbody>';
                    $inTable = true;
                } elseif (preg_match('/^\|?[\s:\-\|]+\|?$/', $trimmed) === 1) {
                    continue;
                }

                $tds = implode('', array_map(fn ($c) => '<td>'.$this->formatInline($c).'</td>', $cells));
                $htmlParts[] = "<tr id=\"src-line-{$lineNo}\" data-line=\"{$lineNo}\">{$tds}</tr>";

                continue;
            }

            $closeTable();

            if (preg_match('/^\s*[-*+]\s+(.*)$/', $rawLine, $m) === 1) {
                if ($inList !== 'ul') {
                    $closeList();
                    $htmlParts[] = '<ul class="md-list">';
                    $inList = 'ul';
                }
                $htmlParts[] = "<li id=\"src-line-{$lineNo}\" data-line=\"{$lineNo}\">".$this->formatInline($m[1]).'</li>';

                continue;
            }

            if (preg_match('/^\s*\d+\.\s+(.*)$/', $rawLine, $m) === 1) {
                if ($inList !== 'ol') {
                    $closeList();
                    $htmlParts[] = '<ol class="md-list">';
                    $inList = 'ol';
                }
                $htmlParts[] = "<li id=\"src-line-{$lineNo}\" data-line=\"{$lineNo}\">".$this->formatInline($m[1]).'</li>';

                continue;
            }

            $closeList();
            $htmlParts[] = "<p id=\"src-line-{$lineNo}\" data-line=\"{$lineNo}\">".$this->formatInline($rawLine).'</p>';
        }

        if ($inCodeBlock) {
            $code = htmlspecialchars(implode("\n", $codeBuffer), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $htmlParts[] = "<pre class=\"md-code\"><code>{$code}</code></pre>";
        }
        $closeList();
        $closeTable();

        return [
            'html' => implode("\n", $htmlParts),
            'warnings' => array_values(array_unique($warnings)),
            'line_count' => count($rawLines),
            'lines' => $rawLines,
        ];
    }

    /**
     * Produce 1-indexed escaped source lines for provenance jumping (#src-line-N).
     *
     * @return array<int, array{line: int, text: string}>
     */
    public function renderNumberedLines(string $text): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        $rawLines = explode("\n", $normalized);
        $result = [];
        foreach ($rawLines as $idx => $line) {
            $result[] = [
                'line' => $idx + 1,
                'text' => $line,
            ];
        }

        return $result;
    }

    /**
     * Compute a bounded line-by-line diff between two text versions (DOC-MF-03).
     *
     * @return array<int, array{type: string, old_line: int|null, new_line: int|null, content: string}>
     */
    public function diffLines(string $oldText, string $newText, int $maxLines = 400): array
    {
        $a = array_slice(explode("\n", str_replace(["\r\n", "\r"], "\n", $oldText)), 0, $maxLines);
        $b = array_slice(explode("\n", str_replace(["\r\n", "\r"], "\n", $newText)), 0, $maxLines);
        $n = count($a);
        $m = count($b);

        if ($n * $m > 250000) {
            $out = [];
            $max = max($n, $m);
            for ($i = 0; $i < $max; $i++) {
                $old = $a[$i] ?? null;
                $new = $b[$i] ?? null;
                if ($old === $new) {
                    $out[] = ['type' => 'same', 'old_line' => $i + 1, 'new_line' => $i + 1, 'content' => (string) $new];
                } else {
                    if ($old !== null) {
                        $out[] = ['type' => 'removed', 'old_line' => $i + 1, 'new_line' => null, 'content' => $old];
                    }
                    if ($new !== null) {
                        $out[] = ['type' => 'added', 'old_line' => null, 'new_line' => $i + 1, 'content' => $new];
                    }
                }
            }

            return $out;
        }

        $dp = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                if ($a[$i] === $b[$j]) {
                    $dp[$i][$j] = $dp[$i + 1][$j + 1] + 1;
                } else {
                    $dp[$i][$j] = max($dp[$i + 1][$j], $dp[$i][$j + 1]);
                }
            }
        }

        $out = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $out[] = ['type' => 'same', 'old_line' => $i + 1, 'new_line' => $j + 1, 'content' => $a[$i]];
                $i++;
                $j++;
            } elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
                $out[] = ['type' => 'removed', 'old_line' => $i + 1, 'new_line' => null, 'content' => $a[$i]];
                $i++;
            } else {
                $out[] = ['type' => 'added', 'old_line' => null, 'new_line' => $j + 1, 'content' => $b[$j]];
                $j++;
            }
        }
        while ($i < $n) {
            $out[] = ['type' => 'removed', 'old_line' => $i + 1, 'new_line' => null, 'content' => $a[$i]];
            $i++;
        }
        while ($j < $m) {
            $out[] = ['type' => 'added', 'old_line' => null, 'new_line' => $j + 1, 'content' => $b[$j]];
            $j++;
        }

        return $out;
    }

    private function formatInline(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escaped = preg_replace('/`([^`]+)`/', '<code class="md-inline-code">$1</code>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $escaped) ?? $escaped;
        $escaped = preg_replace_callback(
            '/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/i',
            fn (array $m): string => '<a href="'.$m[2].'" rel="noopener noreferrer nofollow" target="_blank">'.$m[1].'</a>',
            $escaped
        ) ?? $escaped;

        return $escaped;
    }
}
