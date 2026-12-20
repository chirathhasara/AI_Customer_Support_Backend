<?php

namespace App\Ai\Rag;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Smalot\PdfParser\Parser;
use ZipArchive;

class DocumentTextExtractor
{
    public function extract(string $filePath, string $originalName): string
    {
        if (! Storage::disk('local')->exists($filePath)) {
            throw new RuntimeException('Uploaded document file could not be found in storage.');
        }

        $absolutePath = Storage::disk('local')->path($filePath);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        $rawText = match ($extension) {
            'pdf' => $this->extractPdf($absolutePath),
            'docx' => $this->extractDocx($absolutePath),
            'txt', 'md', 'csv' => (string) file_get_contents($absolutePath),
            default => throw new RuntimeException("Unsupported document format: .{$extension}"),
        };

        $normalized = $this->normalizeText($rawText);

        if ($normalized === '') {
            throw new RuntimeException(
                'No readable text could be extracted from this document. If this is a scanned PDF, please upload a text-based PDF or TXT/DOCX file.',
            );
        }

        return $normalized;
    }

    private function extractPdf(string $absolutePath): string
    {
        $parser = new Parser;
        $pdf = $parser->parseFile($absolutePath);

        return $pdf->getText();
    }

    private function extractDocx(string $absolutePath): string
    {
        $zip = new ZipArchive;
        if ($zip->open($absolutePath) !== true) {
            throw new RuntimeException('Unable to open DOCX archive.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (! is_string($xml)) {
            throw new RuntimeException('DOCX archive does not contain word/document.xml.');
        }

        $withBreaks = preg_replace('/<\/w:p>/', "\n\n", $xml) ?? $xml;

        return html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        return trim($text);
    }
}
