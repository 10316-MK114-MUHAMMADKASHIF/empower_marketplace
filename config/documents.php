<?php

return [

    /*
    | The Effective Date printed on every generated policy and manual. It reflects the most recent
    | regulatory review of the templates (not the day a client's copy is made — that's the "Date
    | Created"), so it only changes when the templates are updated for new regulations.
    */
    'effective_date' => env('DOCUMENTS_EFFECTIVE_DATE', 'November 2026'),

];
