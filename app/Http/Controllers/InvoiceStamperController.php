<?php

namespace App\Http\Controllers;

use App\Services\InvoiceStamperService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InvoiceStamperController extends Controller
{
    public function __construct(
        private readonly InvoiceStamperService $service
    ) {}

    // ──────────────────────────────────────────────────────────────────────────
    //  GET /stamper
    // ──────────────────────────────────────────────────────────────────────────

    public function index(): View
    {
        return view('stamper.index', ['sheet' => $this->service->sheetInfo()]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  POST /stamper
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Start a batch, replacing the Excel sheet first if a new one was sent.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate(
            ['excel' => ['nullable', 'file', 'max:' . config('stamper.max_file_kb')]],
            ['excel.*' => 'تعذّر رفع ملف الإكسل، قد يكون حجمه كبيراً جداً']
        );

        try {
            if ($request->hasFile('excel')) {
                $this->service->saveSheet($request->file('excel'));
            }
            $id = $this->service->createJob($request->user()->id);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'upload_url' => route('stamper.upload', $id),
            'review_url' => route('stamper.review', $id),
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  POST /stamper/{job}/invoices
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Add invoices to a batch. The page sends them a few at a time, because PHP
     * silently drops everything after max_file_uploads (20) files in one request.
     */
    public function upload(Request $request, string $job): JsonResponse
    {
        $data = $this->job($request, $job);

        $request->validate(
            [
                'pdfs'   => ['required', 'array'],
                'pdfs.*' => ['file', 'max:' . config('stamper.max_file_kb')],
            ],
            ['*' => 'تعذّر رفع إحدى الفواتير، قد يكون حجمها كبيراً جداً']
        );

        try {
            $this->service->addInvoices($job, $data, $request->file('pdfs'));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  GET /stamper/{job}
    // ──────────────────────────────────────────────────────────────────────────

    public function review(Request $request, string $job): View
    {
        $items = collect($this->service->arrange($this->job($request, $job)['items']));

        return view('stamper.review', [
            'job'     => $job,
            'items'   => $items,
            'counts'  => $items->countBy('status'),
            'stamped' => $items->where('already_stamped', true)->count(),
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────────
    //  POST /stamper/{job}/download
    // ──────────────────────────────────────────────────────────────────────────

    /**
     * Stamp the batch and send a ZIP of PDFs. For JPG the browser converts them.
     */
    public function download(Request $request, string $job): BinaryFileResponse|JsonResponse
    {
        $data  = $this->job($request, $job);
        $input = $request->validate([
            'items'             => ['required', 'array'],
            'items.*.merchant'  => ['nullable', 'string', 'max:500'],
            'items.*.reference' => ['nullable', 'string', 'max:200'],
            'items.*.skip'      => ['nullable', 'boolean'],
        ]);

        try {
            $zip = $this->service->buildZip($job, $data, $input['items']);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()
            ->download($zip, 'invoices_' . now()->format('Ymd_Hi') . '.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    private function job(Request $request, string $id): array
    {
        return $this->service->findJob($id, $request->user()->id) ?? abort(404);
    }
}
