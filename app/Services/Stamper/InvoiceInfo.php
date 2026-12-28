<?php

namespace App\Services\Stamper;

/** What was read from an uploaded invoice. */
class InvoiceInfo
{
    public string $invoiceNo = '';
    public string $billOfLading = '';
    public ?float $tableBottom = null;
    public bool $alreadyStamped = false;
    public string $error = '';
}
