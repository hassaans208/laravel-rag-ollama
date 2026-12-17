<?php

namespace App\Services\Rag;

/**
 * Splits document text into overlapping chunks, preferring paragraph
 * boundaries so related sentences stay together. Paragraphs longer than
 * maxWords are further split into overlapping word windows so no chunk
 * ever blows past the embedding model's effective context.
 */
class TextChunker
{
    public function __construct(
        private readonly int $maxWords = 220,
        private readonly int $overlapWords = 40,
    ) {}

    /**
     * @return array<int, string>
     */
    public function chunk(string $text): array
    {
        $paragraphs = $this->splitIntoParagraphs($text);

        $chunks = [];
        $bufferWords = [];

        foreach ($paragraphs as $paragraph) {
            $paragraphWords = $this->words($paragraph);

            if (count($paragraphWords) > $this->maxWords) {
                if ($bufferWords !== []) {
                    $chunks[] = implode(' ', $bufferWords);
                    $bufferWords = [];
                }

                foreach ($this->splitLongParagraph($paragraphWords) as $window) {
                    $chunks[] = $window;
                }

                continue;
            }

            $wouldBeWords = array_merge($bufferWords, $paragraphWords);

            if (count($wouldBeWords) > $this->maxWords && $bufferWords !== []) {
                $chunks[] = implode(' ', $bufferWords);
                $bufferWords = array_merge($this->tail($bufferWords, $this->overlapWords), $paragraphWords);

                continue;
            }

            $bufferWords = $wouldBeWords;
        }

        if ($bufferWords !== []) {
            $chunks[] = implode(' ', $bufferWords);
        }

        return array_values(array_filter(array_map('trim', $chunks), fn ($c) => $c !== ''));
    }

    /**
     * @return array<int, string>
     */
    private function splitIntoParagraphs(string $text): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        $raw = preg_split('/\n\s*\n+/', $normalized) ?: [$normalized];

        return array_values(array_filter(array_map('trim', $raw), fn ($p) => $p !== ''));
    }

    /**
     * @return array<int, string>
     */
    private function words(string $text): array
    {
        return preg_split('/\s+/', trim($text)) ?: [];
    }

    /**
     * @param  array<int, string>  $words
     * @return array<int, string>
     */
    private function splitLongParagraph(array $words): array
    {
        $windows = [];
        $step = max(1, $this->maxWords - $this->overlapWords);

        for ($start = 0; $start < count($words); $start += $step) {
            $windows[] = implode(' ', array_slice($words, $start, $this->maxWords));

            if ($start + $this->maxWords >= count($words)) {
                break;
            }
        }

        return $windows;
    }

    /**
     * @param  array<int, string>  $words
     * @return array<int, string>
     */
    private function tail(array $words, int $count): array
    {
        if ($count <= 0) {
            return [];
        }

        return array_slice($words, -$count);
    }
}
