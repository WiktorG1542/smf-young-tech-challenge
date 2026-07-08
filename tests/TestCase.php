<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function makePdf(array $lines): string
    {
        $content = "BT /F1 12 Tf 72 720 Td 14 TL\n";
        foreach ($lines as $line) {
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);
            $content .= "($escaped) Tj T*\n";
        }
        $content .= 'ET';

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R '
               .'/Resources << /Font << /F1 5 0 R >> >> >>',
            4 => '<< /Length '.strlen($content)." >>\nstream\n$content\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "$num 0 obj\n$body\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\n";
        $pdf .= "startxref\n$xrefPos\n%%EOF\n";

        return $pdf;
    }

    protected function tinyPng(): string
    {
        return base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        );
    }

    protected function ollamaPayload(array $extracted): array
    {
        return [
            'model' => 'stub',
            'response' => json_encode($extracted),
            'done' => true,
        ];
    }

    protected function sampleExtraction(): array
    {
        return [
            'contractor' => [
                'name' => 'Biedronka 123',
                'address' => 'ul. Kwiatowa 15, Warszawa',
                'nip' => '5262831503',
            ],
            'items' => [
                ['name' => 'Mleko 2%', 'quantity' => 2, 'unitPrice' => 3.49, 'value' => 6.98],
                ['name' => 'Chleb', 'quantity' => 1, 'unitPrice' => 5.20, 'value' => 5.20],
            ],
            'payment' => [
                'amount' => 12.18,
                'currency' => 'PLN',
                'method' => 'card',
                'date' => '2026-07-05',
            ],
        ];
    }
}
