<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

class TextExtractor
{
    public function extract(string $path, string $mimeType): string
    {
        if (! is_file($path)) {
            throw new RuntimeException('Stored file is missing on disk.');
        }

        $command = $mimeType === 'application/pdf'
            ? ['pdftotext', '-layout', $path, '-']
            : ['tesseract', $path, 'stdout', '-l', config('extraction.tesseract_langs')];

        $process = new Process($command);
        $process->setTimeout(120);
        $process->run();

        if (! $process->isSuccessful()) {
            $tool = $command[0];
            throw new RuntimeException("$tool failed with exit code {$process->getExitCode()}");
        }

        return trim($process->getOutput());
    }
}
