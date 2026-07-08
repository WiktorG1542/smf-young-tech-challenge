<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessReceipt;
use App\Models\Receipt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReceiptController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $receipts = $request->user()->receipts()
            ->orderByDesc('id')
            ->get()
            ->map(fn (Receipt $receipt) => $this->summary($receipt));

        return response()->json($receipts);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:15360', 'extensions:jpg,jpeg,png,pdf'],
        ], [
            'file.extensions' => 'Only JPG, PNG and PDF files are accepted.',
        ]);

        $file = $request->file('file');
        $mime = $file->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
            return response()->json([
                'message' => "File content does not look like JPG, PNG or PDF (detected: $mime).",
            ], 422);
        }

        $storedPath = $file->store('', 'receipts');

        $receipt = $request->user()->receipts()->create([
            'original_filename' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'mime_type' => $file->getMimeType(),
        ]);

        return response()->json($this->summary($receipt), 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $receipt = $this->findOrFail($request, $id);

        return response()->json([
            ...$this->summary($receipt),
            'extracted' => $receipt->extracted_json ? json_decode($receipt->extracted_json, true) : null,
            'invoice_id' => $receipt->invoice?->id,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $receipt = $this->findOrFail($request, $id);

        Storage::disk('receipts')->delete($receipt->stored_path);
        $receipt->delete();

        return response()->json(['ok' => true]);
    }

    public function process(Request $request, int $id): JsonResponse
    {
        $receipt = $this->findOrFail($request, $id);

        if (in_array($receipt->status, [Receipt::STATUS_QUEUED, Receipt::STATUS_PROCESSING], true)) {
            return response()->json(['status' => $receipt->status]);
        }

        $receipt->update(['status' => Receipt::STATUS_QUEUED, 'error_message' => null]);
        ProcessReceipt::dispatch($receipt->id);

        return response()->json(['status' => Receipt::STATUS_QUEUED], 202);
    }

    public function status(Request $request, int $id): JsonResponse
    {
        $receipt = $this->findOrFail($request, $id);

        return response()->json([
            'status' => $receipt->status,
            'error_message' => $receipt->error_message,
        ]);
    }

    public function json(Request $request, int $id): JsonResponse
    {
        $receipt = $this->findOrFail($request, $id);

        if ($receipt->extracted_json === null) {
            return response()->json([
                'message' => 'Receipt has not been processed yet.',
                'status' => $receipt->status,
            ], 409);
        }

        return response()->json(json_decode($receipt->extracted_json, true));
    }

    private function findOrFail(Request $request, int $id): Receipt
    {
        return $request->user()->receipts()->findOrFail($id);
    }

    private function summary(Receipt $receipt): array
    {
        return [
            'id' => $receipt->id,
            'original_filename' => $receipt->original_filename,
            'mime_type' => $receipt->mime_type,
            'uploaded_at' => $receipt->created_at?->toDateTimeString(),
            'status' => $receipt->status,
            'error_message' => $receipt->error_message,
            'has_json' => $receipt->extracted_json !== null,
        ];
    }
}
