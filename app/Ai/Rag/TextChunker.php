<?php

namespace App\Ai\Rag;

class TextChunker
{
    /**
     * Split normalized text into overlapping chunks preserving paragraph/sentence boundaries where possible.
     *
     * @return list<array{index: int, text: string, token_estimate: int}>
     */
    public function chunk(string $text, int $maxChars = 900, int $overlap = 150): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        $length = mb_strlen($text);
        if ($length <= $maxChars) {
            return [[
                'index' => 0,
                'text' => $text,
                'token_estimate' => $this->estimateTokens($text),
            ]];
        }

        $chunks = [];
        $start = 0;
        $index = 0;
        $safeOverlap = min($overlap, (int) floor($maxChars / 3));

        while ($start < $length) {
            $end = min($start + $maxChars, $length);

            if ($end < $length) {
                $slice = mb_substr($text, $start, $end - $start);
                $breakPoint = $this->findBreakPoint($slice, (int) floor($maxChars * 0.6));
                if ($breakPoint !== null) {
                    $end = $start + $breakPoint;
                }
            }

            $chunkText = trim(mb_substr($text, $start, $end - $start));

            if ($chunkText !== '') {
                $chunks[] = [
                    'index' => $index++,
                    'text' => $chunkText,
                    'token_estimate' => $this->estimateTokens($chunkText),
                ];
            }

            if ($end >= $length) {
                break;
            }

            $nextStart = max($start + 1, $end - $safeOverlap);
            $start = $nextStart;
        }

        return $chunks;
    }

    private function findBreakPoint(string $slice, int $minOffset): ?int
    {
        foreach (["\n\n", "\n", '. ', '? ', '! ', ' '] as $delimiter) {
            $pos = mb_strrpos($slice, $delimiter);
            if ($pos !== false && $pos >= $minOffset) {
                return $pos + mb_strlen($delimiter);
            }
        }

        return null;
    }

    private function estimateTokens(string $text): int
    {
        return max(1, (int) ceil(mb_strlen($text) / 4));
    }
}
