<?php

namespace Tests\Unit\Rag;

use App\Ai\Rag\TextChunker;
use PHPUnit\Framework\TestCase;

class TextChunkerTest extends TestCase
{
    public function test_returns_empty_array_for_blank_text(): void
    {
        $chunker = new TextChunker;

        $this->assertSame([], $chunker->chunk("   \n\n  "));
    }

    public function test_splits_long_text_with_overlap_and_sequential_indexes(): void
    {
        $chunker = new TextChunker;
        $paragraph = str_repeat('Payment reconciliation synchronizes invoice status after webhook delivery. ', 30);

        $chunks = $chunker->chunk($paragraph, maxChars: 400, overlap: 80);

        $this->assertGreaterThan(2, count($chunks));
        $this->assertSame(0, $chunks[0]['index']);
        $this->assertSame(1, $chunks[1]['index']);
        $this->assertGreaterThan(0, $chunks[0]['token_estimate']);
        $this->assertLessThanOrEqual(420, mb_strlen($chunks[0]['text']));
    }
}
