<?php

return [
    'max_bytes' => (int) env('UPLOAD_MAX_BYTES', 5 * 1024 * 1024),
    'max_pdf_pages' => (int) env('UPLOAD_MAX_PDF_PAGES', 10),
    'imports_per_minute' => 3,
    'retention_days' => (int) env('UPLOAD_RETENTION_DAYS', 30),
    'docx_max_entries' => 500,
    'docx_max_uncompressed' => 30 * 1024 * 1024,
];
