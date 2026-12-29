<?php

namespace Modules\Documents\Services;

use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\NodeIterator;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use Modules\Documents\Models\DocumentVersion;

final class SafeMarkdownRenderer
{
    /**
     * Strictly allowlisted HTML tags after GFM conversion.
     *
     * @var list<string>
     */
    private const ALLOWED_TAGS = [
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'p', 'br', 'hr',
        'ul', 'ol', 'li',
        'blockquote', 'pre', 'code',
        'em', 'strong', 'del', 's', 'sup', 'sub',
        'a',
        'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'input',
    ];

    /**
     * Tags whose entire subtree must be dropped if somehow encountered.
     *
     * @var list<string>
     */
    private const DROP_SUBTREE_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed',
        'svg', 'math', 'template', 'noscript', 'textarea',
        'title', 'head', 'form', 'button', 'select', 'option',
    ];

    private ?GithubFlavoredMarkdownConverter $converter = null;

    public static function isMarkdownVersion(?DocumentVersion $version): bool
    {
        if (! $version) {
            return false;
        }

        $ext = strtolower((string) pathinfo((string) $version->original_filename, PATHINFO_EXTENSION));

        return $ext === 'md' || strtolower((string) $version->mime_type) === 'text/markdown';
    }

    public function render(string $markdown): string
    {
        $html = (string) $this->converter()->convert($markdown);

        return $this->sanitizeHtml($html);
    }

    private function converter(): GithubFlavoredMarkdownConverter
    {
        if ($this->converter !== null) {
            return $this->converter;
        }

        $converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 30,
        ]);

        // Block all image tags (external URLs, data URIs, javascript URIs, relative pixels)
        // to satisfy LOCAL-02 zero-egress preview requirements.
        $converter->getEnvironment()->addRenderer(Image::class, new class implements NodeRendererInterface
        {
            public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
            {
                Image::assertInstanceOf($node);

                $alt = '';
                foreach (new NodeIterator($node) as $child) {
                    if ($child instanceof StringContainerInterface) {
                        $alt .= $child->getLiteral();
                    } elseif ($child instanceof Newline) {
                        $alt .= ' ';
                    }
                }

                $alt = trim($alt);
                $label = '[Ảnh ngoài đã chặn: '.($alt !== '' ? $alt : 'không có mô tả').']';

                return htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
        }, 100);

        $this->converter = $converter;

        return $converter;
    }

    private function sanitizeHtml(string $html): string
    {
        if ($html === '') {
            return '';
        }

        $prevErrors = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument('1.0', 'UTF-8');
            $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="__safe_md__">'.$html.'</div></body></html>';
            $loaded = $dom->loadHTML($wrapped, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if (! $loaded) {
                return htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }

            $root = $dom->getElementById('__safe_md__');
            if (! $root) {
                return '';
            }

            $this->sanitizeChildren($root, $dom);

            $output = '';
            foreach ($root->childNodes as $child) {
                $output .= $dom->saveHTML($child);
            }

            return $output;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevErrors);
        }
    }

    private function sanitizeChildren(\DOMNode $parent, \DOMDocument $dom): void
    {
        $children = iterator_to_array($parent->childNodes);
        foreach ($children as $node) {
            if ($node instanceof \DOMComment || $node instanceof \DOMProcessingInstruction) {
                $parent->removeChild($node);

                continue;
            }

            if (! $node instanceof \DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);

            if ($tag === 'img') {
                $alt = trim($node->getAttribute('alt'));
                $label = '[Ảnh ngoài đã chặn: '.($alt !== '' ? $alt : 'không có mô tả').']';
                $parent->replaceChild($dom->createTextNode($label), $node);

                continue;
            }

            if (in_array($tag, self::DROP_SUBTREE_TAGS, true)) {
                $parent->removeChild($node);

                continue;
            }

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                $this->sanitizeChildren($node, $dom);
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            if ($tag === 'input' && strtolower($node->getAttribute('type')) !== 'checkbox') {
                $parent->removeChild($node);

                continue;
            }

            $this->sanitizeAttributes($node, $tag);
            $this->sanitizeChildren($node, $dom);
        }
    }

    private function sanitizeAttributes(\DOMElement $node, string $tag): void
    {
        $existing = [];
        foreach ($node->attributes as $attr) {
            $existing[strtolower($attr->name)] = $attr->value;
        }

        // Remove every attribute first, then re-apply strictly allowlisted ones.
        while ($node->attributes->length > 0) {
            $node->removeAttributeNode($node->attributes->item(0));
        }

        if ($tag === 'a') {
            if (isset($existing['href']) && $this->isSafeHref($existing['href'])) {
                $node->setAttribute('href', trim($existing['href']));
                $node->setAttribute('rel', 'noopener noreferrer nofollow');
            }
            if (isset($existing['title']) && $existing['title'] !== '') {
                $node->setAttribute('title', $existing['title']);
            }
        } elseif ($tag === 'code') {
            if (isset($existing['class']) && preg_match('/^language-[a-zA-Z0-9_+-]+$/', $existing['class']) === 1) {
                $node->setAttribute('class', $existing['class']);
            }
        } elseif ($tag === 'ol') {
            if (isset($existing['start']) && preg_match('/^\d+$/', $existing['start']) === 1) {
                $node->setAttribute('start', $existing['start']);
            }
        } elseif ($tag === 'th' || $tag === 'td') {
            if (isset($existing['align']) && in_array(strtolower($existing['align']), ['left', 'right', 'center'], true)) {
                $node->setAttribute('align', strtolower($existing['align']));
            }
            foreach (['colspan', 'rowspan'] as $spanAttr) {
                if (isset($existing[$spanAttr]) && preg_match('/^\d+$/', $existing[$spanAttr]) === 1) {
                    $node->setAttribute($spanAttr, $existing[$spanAttr]);
                }
            }
        } elseif ($tag === 'input') {
            $node->setAttribute('type', 'checkbox');
            $node->setAttribute('disabled', 'disabled');
            if (array_key_exists('checked', $existing)) {
                $node->setAttribute('checked', 'checked');
            }
        }
    }

    private function isSafeHref(string $raw): bool
    {
        $href = trim($raw);
        if ($href === '' || preg_match('/[\x00-\x1F\x7F\\\\]/', $href) === 1) {
            return false;
        }

        // Allow fragments and single-slash relative paths (reject protocol-relative "//").
        if (str_starts_with($href, '#')) {
            return true;
        }
        if (str_starts_with($href, '/')) {
            return ! str_starts_with($href, '//');
        }

        $compact = preg_replace('/[\x00-\x20\x7F]+/', '', $href) ?? '';
        if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.-]*):/', $compact, $m) === 1) {
            $scheme = strtolower($m[1]);
            if ($scheme === 'mailto') {
                return true;
            }
            if ($scheme === 'http' || $scheme === 'https') {
                return preg_match('/^https?:\/\/[^\/\s]+/i', $href) === 1;
            }

            return false;
        }

        // Reject ambiguous colon-bearing values or unsafe relative strings.
        return ! str_contains($compact, ':');
    }
}
