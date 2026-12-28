<?php

namespace App\Services\Stamper;

use setasign\Fpdi\Tcpdf\Fpdi;

/** A blank TCPDF document, measured in points, that existing PDF pages are copied into. */
class StampPdf extends Fpdi
{
    /** No "Powered by TCPDF" line on the customer's invoice. */
    protected $tcpdflink = false;

    public function __construct()
    {
        parent::__construct('P', 'pt', 'A4', true, 'UTF-8');

        $this->setPrintHeader(false);
        $this->setPrintFooter(false);
        $this->setMargins(0, 0, 0);
        $this->setCellPaddings(0, 0, 0, 0);
        $this->setAutoPageBreak(false);
        $this->setFontSubsetting(true);
    }
}
