<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Invoicing\DownloadDraftPdf;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Economic\Exceptions\EconomicException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * The draft's PDF as a download (invoices.view on the route; the action checks it again).
 */
final class InvoicePdfController
{
    public function __invoke(Request $request, Invoice $invoice, DownloadDraftPdf $downloadDraftPdf): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        try {
            $pdf = $downloadDraftPdf->handle($user, $invoice);
        } catch (EconomicException $exception) {
            abort(502, __('e-conomic could not deliver the PDF: :reason', ['reason' => $exception->getMessage()]));
        }

        // The reference comes from the source system: quoted and given an ASCII fallback.
        $name = sprintf('draft-%d-%s.pdf', $invoice->economic_draft_number, $invoice->reference);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, Str::ascii(str_replace(['"', '/', '\\', '%'], '-', $name))),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
