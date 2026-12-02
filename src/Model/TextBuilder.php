<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

/**
 * Turns product fields into the plain text that gets embedded. Pure logic, no I/O.
 */
class TextBuilder
{
    /**
     * Build the text.
     *
     * @param string $name
     * @param string[] $categories
     * @param array<string,string> $attributes Label => value
     * @param string $shortDescription HTML allowed
     * @param string $description HTML allowed
     * @param int $maxLength
     * @return string
     */
    public function build(
        string $name,
        array $categories,
        array $attributes,
        string $shortDescription,
        string $description,
        int $maxLength
    ): string {
        $parts = [$this->clean($name) . '.'];
        $categories = array_values(array_unique(array_filter(array_map([$this, 'clean'], $categories))));
        if ($categories) {
            $parts[] = 'Categories: ' . implode(', ', $categories) . '.';
        }
        foreach ($attributes as $label => $value) {
            $value = $this->clean($value);
            if ($value !== '') {
                $parts[] = $this->clean((string) $label) . ': ' . $value . '.';
            }
        }
        foreach ([$shortDescription, $description] as $html) {
            $text = $this->clean($html);
            if ($text !== '' && !str_contains(implode(' ', $parts), $text)) {
                $parts[] = $text;
            }
        }
        $text = implode(' ', $parts);
        if (mb_strlen($text) > $maxLength) {
            $text = rtrim(mb_substr($text, 0, $maxLength));
        }
        return $text;
    }

    /**
     * Strip HTML, Page Builder/widget directives and extra whitespace.
     *
     * @param string $value
     * @return string
     */
    public function clean(string $value): string
    {
        $value = preg_replace('/\{\{[^}]*\}\}/', ' ', $value) ?? $value;
        $value = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $value) ?? $value;
        $value = preg_replace('/<(br|\/p|\/div|\/li|\/h[1-6])\b[^>]*>/i', ' ', $value) ?? $value;
        // Plain text for the embedding model only; never output as HTML
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $value = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }
}
