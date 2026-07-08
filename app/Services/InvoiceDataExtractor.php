<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class InvoiceDataExtractor
{
    public function emptyResult(): array
    {
        return [
            'contractor' => ['name' => null, 'address' => null, 'nip' => null],
            'items' => null,
            'payment' => ['amount' => null, 'currency' => null, 'method' => null, 'date' => null],
        ];
    }

    /**
     * @return array{0: array, 1: ?string} [data, errorMessage]
     */
    public function extract(string $rawText): array
    {
        if ($rawText === '') {
            return [$this->emptyResult(), 'No text could be extracted from the file.'];
        }

        try {
            $response = Http::connectTimeout(5)
                ->timeout(600)
                ->post(config('extraction.ollama_url').'/api/generate', [
                    'model' => config('extraction.ollama_model'),
                    'prompt' => $this->prompt($rawText),
                    'stream' => false,
                    'format' => 'json',
                    'options' => ['temperature' => 0],
                ]);
        } catch (Throwable $e) {
            return [$this->emptyResult(), 'Ollama request failed: '.$e->getMessage()];
        }

        if (! $response->successful()) {
            return [$this->emptyResult(), 'Ollama request failed: HTTP '.$response->status()];
        }

        $decoded = json_decode((string) $response->json('response'), true);

        if (! is_array($decoded)) {
            return [$this->emptyResult(), 'Ollama returned a response that is not valid JSON.'];
        }

        return [$this->normalize($decoded), null];
    }

    private function prompt(string $rawText): string
    {
        return <<<PROMPT
            You are an invoice and receipt data extractor. Documents may be in any language, often Polish or English. Given the raw OCR text of an invoice or receipt, respond with ONLY a JSON object with exactly these keys:
            - "contractor": {"name": string or null, "address": string or null, "nip": string or null} — the seller. NIP is the Polish tax id, usually 10 digits, often labelled NIP.
            - "items": array of {"name": string, "quantity": number, "unitPrice": number, "value": number} or null. "value" is the line total (quantity times unitPrice).
            - "payment": {"amount": number or null, "currency": string or null, "method": string or null, "date": string or null}. "amount" is the final total paid (look for TOTAL / SUMA / RAZEM). "currency" like PLN or EUR. "method" like cash, card or transfer (GOTOWKA / KARTA / PRZELEW). "date" is the transaction date.
            Rules for items:
            - Include ONLY purchased products, one entry per product line.
            - Do NOT include tax lines (VAT, PTU), subtotals (Podsuma), totals, discounts, payment or change lines.
            - A line like "Milk 2 x 3.49 6.98" means quantity 2, unitPrice 3.49, value 6.98.
            - If a product line shows only one amount, use quantity 1 and that amount as both unitPrice and value.
            Use null for any value you cannot determine. Do not invent data.

            Document text:
            <<<
            $rawText
            >>>
            PROMPT;
    }

    private function normalize(array $raw): array
    {
        $result = $this->emptyResult();

        $contractor = is_array($raw['contractor'] ?? null) ? $raw['contractor'] : [];
        foreach (['name', 'address', 'nip'] as $key) {
            if (is_string($contractor[$key] ?? null) && trim($contractor[$key]) !== '') {
                $result['contractor'][$key] = trim($contractor[$key]);
            }
        }

        if (is_array($raw['items'] ?? null)) {
            $items = [];
            foreach ($raw['items'] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $items[] = [
                    'name' => is_string($item['name'] ?? null) ? $item['name'] : null,
                    'quantity' => $this->toNumber($item['quantity'] ?? null),
                    'unitPrice' => $this->toNumber($item['unitPrice'] ?? null),
                    'value' => $this->toNumber($item['value'] ?? null),
                ];
            }
            $result['items'] = $items !== [] ? $items : null;
        }

        $payment = is_array($raw['payment'] ?? null) ? $raw['payment'] : [];
        $result['payment']['amount'] = $this->toNumber($payment['amount'] ?? null);
        foreach (['currency', 'method', 'date'] as $key) {
            if (is_string($payment[$key] ?? null) && trim($payment[$key]) !== '') {
                $result['payment'][$key] = trim($payment[$key]);
            }
        }

        return $result;
    }

    private function toNumber(mixed $value): int|float|null
    {
        if (is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (float) $value;
        }

        return null;
    }
}
