<?php

namespace Modules\Documents\Services;

final class DocxTextExtractor
{
    public const MAX_DOCUMENT_XML_BYTES = 5 * 1024 * 1024;

    private const MAX_CONTENT_TYPES_BYTES = 1 * 1024 * 1024;

    private const CHUNK_BYTES = 65536;

    private const WORD_NS = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public const ALLOWED_MIMES = [
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/zip',
    ];

    public function validateFile(string $path, string $originalFilename, string $mimeType): ?string
    {
        $ext = strtolower((string) pathinfo($originalFilename, PATHINFO_EXTENSION));
        if ($ext === 'docm') {
            return 'Không chấp nhận tệp .docm có chứa macro.';
        }
        if ($ext !== 'docx') {
            return 'Phần mở rộng tệp Word phải là .docx.';
        }
        if (! in_array(strtolower($mimeType), self::ALLOWED_MIMES, true)) {
            return 'Định dạng MIME của tệp .docx không hợp lệ.';
        }
        if (! $this->hasZipMagicBytes($path)) {
            return 'Tệp .docx thiếu chữ ký ZIP hợp lệ (PK\\x03\\x04).';
        }
        if (! class_exists(\ZipArchive::class)) {
            return 'Máy chủ thiếu phần mở rộng PHP zip để kiểm tra tệp .docx.';
        }

        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return 'Không thể mở cấu trúc nén của tệp .docx.';
        }

        try {
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('word/document.xml') === false) {
                return 'Tệp .docx thiếu [Content_Types].xml hoặc word/document.xml.';
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = strtolower((string) $zip->getNameIndex($i));
                if (str_ends_with($name, 'vbaproject.bin')) {
                    return 'Không chấp nhận tệp .docx chứa macro (vbaProject.bin).';
                }
            }

            $contentTypes = $this->readZipEntryLimited($zip, '[Content_Types].xml', self::MAX_CONTENT_TYPES_BYTES);
            if (stripos($contentTypes, 'macroEnabled') !== false) {
                return 'Không chấp nhận tệp Word có bật macro.';
            }

            // Stream-read word/document.xml to catch zip bombs at upload time as well.
            $this->readZipEntryLimited($zip, 'word/document.xml', self::MAX_DOCUMENT_XML_BYTES);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        } finally {
            $zip->close();
        }

        return null;
    }

    public function extractText(string $path): string
    {
        if (! $this->hasZipMagicBytes($path)) {
            throw new \RuntimeException('Tệp DOCX không có chữ ký ZIP hợp lệ.');
        }

        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Không thể mở tệp DOCX.');
        }

        try {
            if ($zip->locateName('[Content_Types].xml') === false || $zip->locateName('word/document.xml') === false) {
                throw new \RuntimeException('Tệp DOCX thiếu [Content_Types].xml hoặc word/document.xml.');
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = strtolower((string) $zip->getNameIndex($i));
                if (str_ends_with($name, 'vbaproject.bin')) {
                    throw new \RuntimeException('Không chấp nhận tệp DOCX chứa macro.');
                }
            }

            $contentTypes = $this->readZipEntryLimited($zip, '[Content_Types].xml', self::MAX_CONTENT_TYPES_BYTES);
            if (stripos($contentTypes, 'macroEnabled') !== false) {
                throw new \RuntimeException('Không chấp nhận tệp Word có bật macro.');
            }

            $xml = $this->readZipEntryLimited($zip, 'word/document.xml', self::MAX_DOCUMENT_XML_BYTES);
        } finally {
            $zip->close();
        }

        if (preg_match('/<!\s*(DOCTYPE|ENTITY)\b/i', $xml) === 1) {
            throw new \RuntimeException('Tệp DOCX chứa khai báo XML không an toàn.');
        }

        $prevErrors = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument;
            $dom->resolveExternals = false;
            $dom->substituteEntities = false;
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if (! $loaded) {
                throw new \RuntimeException('Nội dung XML trong tệp DOCX không hợp lệ.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
        }

        $buffer = '';
        $this->walkNode($dom->documentElement, $buffer);

        return rtrim(str_replace(["\r\n", "\r"], "\n", $buffer), "\n");
    }

    private function hasZipMagicBytes(string $path): bool
    {
        if (! is_file($path)) {
            return false;
        }
        $fp = @fopen($path, 'rb');
        if (! $fp) {
            return false;
        }
        try {
            $magic = fread($fp, 4);

            return $magic === "PK\x03\x04";
        } finally {
            fclose($fp);
        }
    }

    private function readZipEntryLimited(\ZipArchive $zip, string $entryName, int $maxBytes): string
    {
        $stream = $zip->getStream($entryName);
        if (! $stream) {
            throw new \RuntimeException("Không thể đọc thành phần $entryName trong tệp DOCX.");
        }

        $data = '';
        $totalBytes = 0;

        try {
            while (! feof($stream)) {
                $chunk = fread($stream, self::CHUNK_BYTES);
                if ($chunk === false) {
                    throw new \RuntimeException("Lỗi khi đọc thành phần $entryName trong tệp DOCX.");
                }
                $totalBytes += strlen($chunk);
                if ($totalBytes > $maxBytes) {
                    $limitMb = max(1, (int) round($maxBytes / (1024 * 1024)));
                    throw new \RuntimeException("Tệp DOCX vượt giới hạn giải nén {$limitMb} MB.");
                }
                $data .= $chunk;
            }
        } finally {
            fclose($stream);
        }

        return $data;
    }

    private function walkNode(?\DOMNode $node, string &$buffer): void
    {
        if (! $node instanceof \DOMElement) {
            return;
        }

        $ns = (string) $node->namespaceURI;
        $local = (string) $node->localName;
        $isWordNode = $ns === '' || $ns === self::WORD_NS;

        if ($isWordNode) {
            if ($local === 't') {
                $buffer .= $node->textContent;

                return;
            }
            if ($local === 'tab') {
                $buffer .= "\t";

                return;
            }
            if ($local === 'br' || $local === 'cr') {
                $buffer .= "\n";

                return;
            }
            if ($local === 'delText') {
                return;
            }
        }

        foreach ($node->childNodes as $child) {
            $this->walkNode($child, $buffer);
        }

        if ($isWordNode && $local === 'p') {
            $buffer .= "\n";
        }
    }
}
