<?php

return [
    'documents' => [],
    'document_version_pattern' => '(?:[0-9]{1,19}|[\da-fA-F]{8}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{4}-[\da-fA-F]{12})',
    'revision_mail_enabled' => env('SOP_REVISION_MAIL_ENABLED', false),
    'related_units_default' => 'Seluruh unit layanan di lingkungan PT Krakatau Medika',
];
