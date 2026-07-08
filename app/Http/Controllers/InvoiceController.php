<?php

namespace App\Http\Controllers;

use App\Models\Contractor;
use App\Models\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(
            $request->user()->invoices()
                ->with(['contractor', 'items', 'payments'])
                ->orderByDesc('id')
                ->get()
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $invoice = DB::transaction(fn () => $this->saveInvoice($request, new Invoice, $data));

        return response()->json($invoice->load(['contractor', 'items', 'payments']), 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $invoice = $request->user()->invoices()
            ->with(['contractor', 'items', 'payments'])
            ->findOrFail($id);

        return response()->json($invoice);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $invoice = $request->user()->invoices()->findOrFail($id);
        $data = $this->validated($request);

        DB::transaction(fn () => $this->saveInvoice($request, $invoice, $data));

        return response()->json($invoice->fresh()->load(['contractor', 'items', 'payments']));
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $request->user()->invoices()->findOrFail($id)->delete();

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'invoice_date' => ['nullable', 'string', 'max:64'],
            'total_amount' => ['nullable', 'numeric'],
            'currency' => ['nullable', 'string', 'max:8'],
            'contractor' => ['nullable', 'array'],
            'contractor.name' => ['nullable', 'string', 'max:255'],
            'contractor.address' => ['nullable', 'string', 'max:255'],
            'contractor.nip' => ['nullable', 'string', 'max:32'],
            'items' => ['nullable', 'array'],
            'items.*.name' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['nullable', 'numeric'],
            'items.*.unit_price' => ['nullable', 'numeric'],
            'items.*.value' => ['nullable', 'numeric'],
            'payments' => ['nullable', 'array'],
            'payments.*.amount' => ['nullable', 'numeric'],
            'payments.*.currency' => ['nullable', 'string', 'max:8'],
            'payments.*.method' => ['nullable', 'string', 'max:64'],
            'payments.*.date' => ['nullable', 'string', 'max:64'],
        ]);
    }

    private function saveInvoice(Request $request, Invoice $invoice, array $data): Invoice
    {
        if (array_key_exists('contractor', $data) && is_array($data['contractor'])) {
            $contractor = $invoice->contractor ?? new Contractor(['user_id' => $request->user()->id]);
            $contractor->fill([
                'name' => $data['contractor']['name'] ?? null,
                'address' => $data['contractor']['address'] ?? null,
                'nip' => $data['contractor']['nip'] ?? null,
            ]);
            $contractor->user_id ??= $request->user()->id;
            $contractor->save();
            $invoice->contractor_id = $contractor->id;
        }

        $invoice->user_id = $request->user()->id;
        foreach (['invoice_date', 'total_amount', 'currency'] as $field) {
            if (array_key_exists($field, $data)) {
                $invoice->$field = $data[$field];
            }
        }
        $invoice->save();

        if (array_key_exists('items', $data)) {
            $invoice->items()->delete();
            foreach ($data['items'] ?? [] as $item) {
                $invoice->items()->create($item);
            }
        }

        if (array_key_exists('payments', $data)) {
            $invoice->payments()->delete();
            foreach ($data['payments'] ?? [] as $payment) {
                $invoice->payments()->create($payment);
            }
        }

        return $invoice;
    }
}
