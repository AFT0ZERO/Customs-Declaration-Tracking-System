<?php

/*
|--------------------------------------------------------------------------
| Invoice stamper
|--------------------------------------------------------------------------
|
| Writes the merchant name and reference number under the table of ACT
| invoices, looked up in an Excel sheet by bill of lading.
| All positions are in points, measured from the top left of the page.
|
*/

return [

    // Folder (under storage/app) for the Excel sheet and uploaded invoices
    'path' => storage_path('app/stamper'),

    // Uploaded invoices are deleted after this many hours
    'job_max_age_hours' => 6,

    // Largest accepted file, in KB. PHP's own upload limits also apply.
    'max_file_kb' => 20480,

    // Excel layout: fixed columns, no header row needed
    'columns' => [
        'bl'        => 'C',
        'reference' => 'D',
        'merchant'  => 'E',
    ],

    // Stamp appearance
    'font_size'       => 30,
    'line_height'     => 1.15,
    'min_scale'       => 0.5,   // long text shrinks down to this
    'gap_below_table' => 6,
    'left_limit_x'    => 120,   // long names wrap between the two edges
    'right_margin_x'  => 552,
    'footer_top_y'    => 755,   // never write over the footer line

    // JPG export (rendered in the browser)
    'jpg_dpi'     => 200,
    'jpg_quality' => 0.9,

];
