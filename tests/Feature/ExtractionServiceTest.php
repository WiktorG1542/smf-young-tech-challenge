<?php

namespace Tests\Feature;

use App\Services\InvoiceDataExtractor;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExtractionServiceTest extends TestCase
{
    public function test_empty_text_short_circuits_without_calling_ollama(): void
    {
        Http::fake();

        [$data, $error] = app(InvoiceDataExtractor::class)->extract('');

        $this->assertSame(app(InvoiceDataExtractor::class)->emptyResult(), $data);
        $this->assertNotNull($error);
        Http::assertNothingSent();
    }

    public function test_numeric_strings_are_coerced_and_junk_items_dropped(): void
    {
        Http::fake(['*/api/generate' => Http::response($this->ollamaPayload([
            'contractor' => ['name' => '  Shop  ', 'address' => '', 'nip' => '123'],
            'items' => [
                ['name' => 'Tea', 'quantity' => '2', 'unitPrice' => 4.5, 'value' => '9.0'],
                'garbage',
            ],
            'payment' => ['amount' => '19.99', 'currency' => 'PLN', 'method' => null, 'date' => ''],
        ]))]);

        [$data, $error] = app(InvoiceDataExtractor::class)->extract('SUMA 19.99');

        $this->assertNull($error);
        $this->assertSame('Shop', $data['contractor']['name']);
        $this->assertNull($data['contractor']['address']);
        $this->assertCount(1, $data['items']);
        $this->assertSame(2.0, $data['items'][0]['quantity']);
        $this->assertSame(19.99, $data['payment']['amount']);
        $this->assertNull($data['payment']['date']);
    }

    public function test_invalid_model_json_returns_error(): void
    {
        Http::fake(['*/api/generate' => Http::response(['response' => 'not json at all', 'done' => true])]);

        [$data, $error] = app(InvoiceDataExtractor::class)->extract('some text');

        $this->assertSame(app(InvoiceDataExtractor::class)->emptyResult(), $data);
        $this->assertNotNull($error);
    }
}
