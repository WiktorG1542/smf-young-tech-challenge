<?php

namespace App\Jobs;

use App\Models\Contractor;
use App\Models\Receipt;
use App\Services\InvoiceDataExtractor;
use App\Services\TextExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessReceipt implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public function __construct(public int $receiptId)
    {
    }

    public function handle(TextExtractor $ocr, InvoiceDataExtractor $extractor): void
    {
        $receipt = Receipt::find($this->receiptId);
        if (! $receipt) {
            return;
        }

        $receipt->update(['status' => Receipt::STATUS_PROCESSING]);

        try {
            $path = Storage::disk('receipts')->path($receipt->stored_path);
            $rawText = $ocr->extract($path, $receipt->mime_type);
            [$data, $error] = $extractor->extract($rawText);

            if ($error === null) {
                $this->storeInvoice($receipt, $data);
            }

            $receipt->update([
                'status' => Receipt::STATUS_DONE,
                'extracted_json' => json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                'error_message' => $error,
            ]);
        } catch (Throwable $e) {
            $receipt->update([
                'status' => Receipt::STATUS_ERROR,
                'error_message' => $e->getMessage(),
            ]);
        }
    }

    private function storeInvoice(Receipt $receipt, array $data): void
    {
        DB::transaction(function () use ($receipt, $data) {
            $receipt->invoice?->delete();

            $contractor = null;
            if (array_filter($data['contractor'])) {
                $contractor = $data['contractor']['nip']
                    ? Contractor::updateOrCreate(
                        ['user_id' => $receipt->user_id, 'nip' => $data['contractor']['nip']],
                        ['name' => $data['contractor']['name'], 'address' => $data['contractor']['address']],
                    )
                    : Contractor::create([
                        'user_id' => $receipt->user_id,
                        ...$data['contractor'],
                    ]);
            }

            $invoice = $receipt->invoice()->create([
                'user_id' => $receipt->user_id,
                'contractor_id' => $contractor?->id,
                'invoice_date' => $data['payment']['date'],
                'total_amount' => $data['payment']['amount'],
                'currency' => $data['payment']['currency'],
            ]);

            foreach ($data['items'] ?? [] as $item) {
                $invoice->items()->create([
                    'name' => $item['name'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unitPrice'],
                    'value' => $item['value'],
                ]);
            }

            $invoice->payments()->create($data['payment']);
        });
    }
}
