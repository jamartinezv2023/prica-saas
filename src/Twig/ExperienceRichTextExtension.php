<?php

declare(strict_types=1);

namespace App\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class ExperienceRichTextExtension extends AbstractExtension
{
    /** @return list<TwigFilter> */
    public function getFilters(): array
    {
        return [new TwigFilter('experience_rich', self::render(...), ['is_safe' => ['html']])];
    }

    /**
     * Small, deliberately non-HTML format: escape first, emit only fixed tags.
     * No links, embeddings, raw HTML, or attributes from teacher input.
     */
    public static function render(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $lines = explode("\n", $value);
        $html = '';
        $list = '';
        foreach ($lines as $line) {
            $tag = '';
            if (preg_match('/^- (.*)$/u', $line, $matches) === 1) {
                $tag = 'ul';
                $line = $matches[1];
            } elseif (preg_match('/^[0-9]+\. (.*)$/u', $line, $matches) === 1) {
                $tag = 'ol';
                $line = $matches[1];
            }
            if ($tag !== $list) {
                if ($list !== '') {
                    $html .= '</' . $list . '>';
                }
                if ($tag !== '') {
                    $html .= '<' . $tag . '>';
                }
                $list = $tag;
            }
            if ($list !== '') {
                $html .= '<li>' . self::inline($line) . '</li>';
            } elseif (str_starts_with($line, '## ')) {
                $html .= '<h4>' . self::inline(substr($line, 3)) . '</h4>';
            } elseif ($line !== '') {
                $html .= '<p>' . self::inline($line) . '</p>';
            }
        }
        if ($list !== '') {
            $html .= '</' . $list . '>';
        }
        return $html;
    }

    private static function inline(string $value): string
    {
        // Match tokens on the original string, escape every captured fragment.
        $parts = preg_split('/(\*\*[^*\n]+\*\*|\*[^*\n]+\*)/u', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        $html = '';
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $bold = str_starts_with($part, '**');
                $tag = $bold ? 'strong' : 'em';
                $part = substr($part, $bold ? 2 : 1, $bold ? -2 : -1);
                $html .= '<' . $tag . '>' . htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</' . $tag . '>';
            } else {
                $html .= htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            }
        }
        return $html;
    }
}
